<?php

namespace Liki\Coroutines;

use Generator;
use Throwable;

class Scheduler
{
    /** @var array<int, array{coroutine: Generator, data: mixed, started: bool, paused: bool, exception: ?Throwable, wakeAt: ?float, waitPromise: mixed}> */
    private array $tasks = [];

    /** @var array<int, mixed> */
    private array $completedTasks = [];

    /** @var array<int, ?Throwable> */
    private array $taskExceptions = [];

    private int $taskIdCounter = 0;

    /** Intervalo máximo a dormir cuando hay promises pendientes sin timers (segundos). */
    private float $idleSpinInterval = 0.001; // 1ms

    // ---------------------------------------------------------------------
    // Gestión de tareas
    // ---------------------------------------------------------------------

    public function addTask(Generator $coroutine, $data = null): int
    {
        $taskId = ++$this->taskIdCounter;

        $started = false;
        try {
            new \ReflectionGenerator($coroutine);
            $started = true;
        } catch (\ReflectionException $e) {
            $started = false;
        }

        $this->tasks[$taskId] = [
            'coroutine'   => $coroutine,
            'data'        => $data,
            'started'     => $started,
            'paused'      => false,
            'exception'   => null,
            'wakeAt'      => null,
            'waitPromise' => null,
        ];

        return $taskId;
    }

    public function pauseTask(int $taskId): bool
    {
        if (!isset($this->tasks[$taskId])) {
            return false;
        }
        $this->tasks[$taskId]['paused'] = true;
        return true;
    }

    public function resumeTask(int $taskId): bool
    {
        if (!isset($this->tasks[$taskId])) {
            return false;
        }
        $this->tasks[$taskId]['paused'] = false;
        return true;
    }

    public function removeTask(int $taskId): bool
    {
        if (isset($this->tasks[$taskId])) {
            unset($this->tasks[$taskId]);
            return true;
        }
        return false;
    }

    // ---------------------------------------------------------------------
    // Ejecución
    // ---------------------------------------------------------------------

    /**
     * Ejecuta hasta que no queden tareas pendientes.
     * - Duerme hasta el próximo timer si todas están dormidas.
     * - Si solo quedan promises pendientes, cede en intervalos cortos
     *   (permitiendo que código externo / callbacks las resuelvan).
     * - Si todas están pausadas, termina.
     *
     * @param float $maxIdleSeconds Tiempo máximo total sin progreso antes de abortar.
     *                              0 = sin límite (comportamiento antiguo, puede colgarse).
     */
    public function run(float $maxIdleSeconds = 0.0): void
    {
        $idleSince = null;

        while (!empty($this->tasks)) {
            $progress = $this->tick();

            if ($progress) {
                $idleSince = null;
                continue;
            }

            // Sin progreso en este tick: decidir qué hacer
            $state = $this->classifyIdleState();

            if ($state === 'paused') {
                // Todo pausado -> no hay nada que hacer
                break;
            }

            if ($state === 'sleeping') {
                $this->sleepUntilNextWake();
                if ($maxIdleSeconds > 0.0) {
                    if ($idleSince === null) {
                        $idleSince = microtime(true);
                    } elseif (microtime(true) - $idleSince > $maxIdleSeconds) {
                        throw new \RuntimeException(
                            'Scheduler::run exceeded max idle time without progress'
                        );
                    }
                }
                continue;
            }

            // 'promises' -> ceder un poco para no busy-wait y permitir resolución externa
            usleep((int) ($this->idleSpinInterval * 1_000_000));

            if ($maxIdleSeconds > 0.0) {
                if ($idleSince === null) {
                    $idleSince = microtime(true);
                } elseif (microtime(true) - $idleSince > $maxIdleSeconds) {
                    throw new \RuntimeException(
                        'Scheduler::run exceeded max idle time without progress'
                    );
                }
            }
        }
    }

    /**
     * Ejecuta un solo paso del scheduler.
     * Devuelve true si al menos una tarea avanzó (o terminó/falló).
     */
    public function tick(): bool
    {
        if (empty($this->tasks)) {
            return false;
        }

        $now = microtime(true);
        $progressed = false;

        foreach (array_keys($this->tasks) as $taskId) {
            if (!isset($this->tasks[$taskId])) {
                continue;
            }

            $task = $this->tasks[$taskId];

            if ($task['paused']) {
                continue;
            }

            if ($task['wakeAt'] !== null && $task['wakeAt'] > $now) {
                continue;
            }

            if ($task['waitPromise'] !== null) {
                /** @var Promise $p */
                $p = $task['waitPromise'];
                if ($p->isPending()) {
                    continue;
                }
                $this->tasks[$taskId]['waitPromise'] = null;
            }

            // Limpiar wakeAt si ya venció (lo vamos a procesar)
            $this->tasks[$taskId]['wakeAt'] = null;

            try {
                $coroutine = $task['coroutine'];

                if (!$task['started']) {
                    $coroutine->rewind();
                    $this->tasks[$taskId]['started'] = true;
                    $progressed = true;

                    if (!$coroutine->valid()) {
                        $this->completedTasks[$taskId] = $coroutine->getReturn();
                        unset($this->tasks[$taskId]);
                        continue;
                    }

                    $this->applyYield($taskId, $coroutine->current());
                    continue;
                }

                if ($coroutine->valid()) {
                    $coroutine->next();
                    $progressed = true;
                }

                if (!$coroutine->valid()) {
                    $this->completedTasks[$taskId] = $coroutine->getReturn();
                    unset($this->tasks[$taskId]);
                    continue;
                }

                $this->applyYield($taskId, $coroutine->current());
            } catch (Throwable $e) {
                $this->taskExceptions[$taskId] = $e;
                $this->completedTasks[$taskId] = null;
                unset($this->tasks[$taskId]);
                $progressed = true;
            }
        }

        return $progressed;
    }

    /**
     * Ejecuta hasta que se complete una tarea concreta o se agote el tiempo.
     */
    public function runUntil(int $taskId, float $timeout = 5.0)
    {
        $deadline = microtime(true) + $timeout;

        while (isset($this->tasks[$taskId]) || !array_key_exists($taskId, $this->completedTasks)) {
            if (microtime(true) > $deadline) {
                throw new \RuntimeException("Scheduler::runUntil timeout for task $taskId");
            }

            $progress = $this->tick();

            if (!$progress) {
                $state = $this->classifyIdleState();
                if ($state === 'paused') {
                    break;
                }
                if ($state === 'sleeping') {
                    $this->sleepUntilNextWake();
                } else {
                    // 'promises': ceder breve para permitir resolución externa
                    usleep((int) ($this->idleSpinInterval * 1_000_000));
                }
            }
        }

        if (isset($this->taskExceptions[$taskId])) {
            throw $this->taskExceptions[$taskId];
        }

        return $this->completedTasks[$taskId] ?? null;
    }

    // ---------------------------------------------------------------------
    // Consulta de resultados
    // ---------------------------------------------------------------------

    public function getCompletedTasks(): array
    {
        return $this->completedTasks;
    }

    public function getPendingTasks(): array
    {
        return $this->tasks;
    }

    public function isCompleted(int $taskId): bool
    {
        return array_key_exists($taskId, $this->completedTasks);
    }

    public function isPending(int $taskId): bool
    {
        return isset($this->tasks[$taskId]);
    }

    public function getTaskResult(int $taskId)
    {
        return $this->completedTasks[$taskId] ?? null;
    }

    public function getTaskException(int $taskId): ?Throwable
    {
        return $this->taskExceptions[$taskId] ?? null;
    }

    public function hasPendingTasks(): bool
    {
        foreach ($this->tasks as $t) {
            if (!$t['paused']) {
                return true;
            }
        }
        return false;
    }

    // ---------------------------------------------------------------------
    // Helpers privados
    // ---------------------------------------------------------------------

    private function applyYield(int $taskId, $yielded): void
    {
        // Reset explícito de ambos estados
        $this->tasks[$taskId]['wakeAt'] = null;
        $this->tasks[$taskId]['waitPromise'] = null;

        if (is_array($yielded)) {
            if (isset($yielded['sleep'])) {
                $this->tasks[$taskId]['wakeAt'] = microtime(true) + (float) $yielded['sleep'];
                return;
            }
            if (isset($yielded['promise']) && $yielded['promise'] instanceof Promise) {
                $this->tasks[$taskId]['waitPromise'] = $yielded['promise'];
                return;
            }
        }
        // Cualquier otro valor: re-schedule inmediato
    }

    /**
     * Clasifica el estado global cuando no hubo progreso:
     *  - 'paused'   : al menos una tarea pausada, ninguna activa
     *  - 'sleeping' : todas dormidas (con wakeAt) o esperando promises resueltas
     *  - 'promises' : solo promises pendientes (sin timers)
     *  - 'active'   : hay tareas listas para avanzar (no debería ocurrir si !progress)
     */
    private function classifyIdleState(): string
    {
        if (empty($this->tasks)) {
            return 'paused';
        }

        $anyPaused = false;
        $anySleeping = false;
        $anyPromise = false;

        foreach ($this->tasks as $t) {
            if ($t['paused']) {
                $anyPaused = true;
                continue;
            }
            if ($t['wakeAt'] !== null) {
                $anySleeping = true;
                continue;
            }
            if ($t['waitPromise'] !== null) {
                $anyPromise = true;
                continue;
            }
            // Tarea lista para correr
            return 'active';
        }

        // Prioridad: si hay pausadas pero también dormidas/promesas, seguimos avanzando
        if ($anySleeping) {
            return 'sleeping';
        }
        if ($anyPromise) {
            return 'promises';
        }
        if ($anyPaused) {
            return 'paused';
        }
        return 'paused';
    }

    private function sleepUntilNextWake(): void
    {
        $next = null;
        foreach ($this->tasks as $t) {
            if ($t['wakeAt'] !== null) {
                $next = $next === null ? $t['wakeAt'] : min($next, $t['wakeAt']);
            }
        }

        if ($next === null) {
            // No hay timers: ceder corto para permitir resolución de promises
            usleep((int) ($this->idleSpinInterval * 1_000_000));
            return;
        }

        // Si hay promises pendientes, no dormir más de idleSpinInterval
        // para reaccionar si se resuelven externamente.
        $hasPendingPromise = false;
        foreach ($this->tasks as $t) {
            if ($t['waitPromise'] !== null && $t['waitPromise']->isPending()) {
                $hasPendingPromise = true;
                break;
            }
        }

        $delta = $next - microtime(true);
        if ($hasPendingPromise && $delta > $this->idleSpinInterval) {
            $delta = $this->idleSpinInterval;
        }

        if ($delta > 0) {
            usleep((int) ($delta * 1_000_000));
        }
    }
}