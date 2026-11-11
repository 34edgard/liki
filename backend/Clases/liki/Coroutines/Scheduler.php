<?php

namespace Liki\Coroutines;

use Generator;
use Throwable;

/**
 * Clase Scheduler - Planificador de tareas cooperativas.
 *
 * Protocolo de yield (lo que la corrutina puede ceder al scheduler):
 *   yield;                          -> ceder control (re-schedule inmediato)
 *   yield ['sleep' => $segundos];   -> dormir N segundos
 *   yield ['promise' => $promise];  -> esperar a que la Promise termine
 *
 * Cualquier otro valor cede control y se descarta (compatible con el comportamiento previo).
 */
class Scheduler
{
    /** @var array<int, array{coroutine: Generator, data: mixed, started: bool, paused: bool, exception: ?Throwable, wakeAt: ?float, waitPromise: mixed}> */
    private array $tasks = [];

    /** @var array<int, mixed> */
    private array $completedTasks = [];

    /** @var array<int, ?Throwable> */
    private array $taskExceptions = [];

    private int $taskIdCounter = 0;

    // ---------------------------------------------------------------------
    // Gestión de tareas
    // ---------------------------------------------------------------------

    public function addTask(Generator $coroutine, $data = null): int
    {
        $taskId = ++$this->taskIdCounter;
    
        // Detectar si el generador ya fue iniciado SIN ejecutarlo
        $started = false;
        try {
            new \ReflectionGenerator($coroutine);
            $started = true;
        } catch (\ReflectionException $e) {
            $started = false;
        }
    
        $this->tasks[$taskId] = [
            'coroutine'    => $coroutine,
            'data'         => $data,
            'started'      => $started,
            'paused'       => false,
            'exception'    => null,
            'wakeAt'       => null,
            'waitPromise'  => null,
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
     * Para automáticamente si todas las tareas están dormidas (evita busy-wait).
     */
    public function run(): void
    {
        while (!empty($this->tasks)) {
            $progress = $this->tick();

            // Si no hubo progreso y hay timers pendientes, dormir hasta el próximo
            if (!$progress && $this->hasOnlySleepingTasks()) {
                $this->sleepUntilNextWake();
                continue;
            }

            // Si no hubo progreso y NO hay timers => todas pausadas/esperando promesa
            if (!$progress) {
                break;
            }
        }
    }

    /**
     * Ejecuta un solo paso del scheduler.
     * Devuelve true si al menos una tarea avanzó (o terminó).
     */
    public function tick(): bool
    {
        if (empty($this->tasks)) {
            return false;
        }

        $now = microtime(true);
        $progressed = false;

        // Tomamos una "foto" de los IDs para no iterar sobre mutaciones
        foreach (array_keys($this->tasks) as $taskId) {
            if (!isset($this->tasks[$taskId])) {
                continue; // fue removida durante la iteración
            }

            $task = $this->tasks[$taskId];

            // Saltar tareas pausadas
            if ($task['paused']) {
                continue;
            }

            // Saltar tareas dormidas
            if ($task['wakeAt'] !== null && $task['wakeAt'] > $now) {
                continue;
            }

            // Saltar tareas esperando Promise
            if ($task['waitPromise'] !== null) {
                /** @var Promise $p */
                $p = $task['waitPromise'];
                if ($p->isPending()) {
                    continue;
                }
                // Resuelta: limpiar y dejar que avance
                $this->tasks[$taskId]['waitPromise'] = null;
            }

            // Ejecutar un paso
            try {
                $coroutine = $task['coroutine'];
            
                if (!$task['started']) {
                    // PRIMER tick: iniciar y procesar lo que ceda (sin hacer next())
                    $coroutine->rewind();
                    $this->tasks[$taskId]['started'] = true;
                    $progressed = true;
            
                    if (!$coroutine->valid()) {
                        // Terminó sin yields
                        $this->completedTasks[$taskId] = $coroutine->getReturn();
                        unset($this->tasks[$taskId]);
                        continue;
                    }
            
                    // Procesar el primer yield y salir de este tick
                    $this->applyYield($taskId, $coroutine->current());
                    continue;
                }
            
                // Ticks sucesivos: avanzar un paso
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
     * Devuelve el resultado de la tarea o lanza si falló.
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
                if ($this->hasOnlySleepingTasks()) {
                    $this->sleepUntilNextWake();
                } else {
                    // Todo pausado o esperando promesas que nadie resolverá
                    break;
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

    /**
     * Interpreta lo que la corrutina cedió y configura el estado de la tarea.
     */
    private function applyYield(int $taskId, $yielded): void
    {
        // Reset por defecto
        $this->tasks[$taskId]['wakeAt'] = null;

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

    private function hasOnlySleepingTasks(): bool
    {
        if (empty($this->tasks)) {
            return false;
        }
        foreach ($this->tasks as $t) {
            if ($t['paused']) {
                return false;
            }
            // Dormida: tiene wakeAt
            if ($t['wakeAt'] !== null) {
                continue;
            }
            // Esperando Promise pendiente: también está "bloqueada"
            if ($t['waitPromise'] !== null && $t['waitPromise']->isPending()) {
                continue;
            }
            // Cualquier otra cosa: hay progreso posible
            return false;
        }
        return true;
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
            // Solo hay promises pendientes: ceder un poco para no busy-wait brutal
            usleep(1000); // 1ms
            return;
        }
        $delta = $next - microtime(true);
        if ($delta > 0) {
            usleep((int) ($delta * 1_000_000));
        }
    }
}