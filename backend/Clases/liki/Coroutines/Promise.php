<?php

namespace Liki\Coroutines;

use Generator;
use Throwable;
use Exception;
use RuntimeException;

/**
 * Clase Promise - Implementación de promesas para corrutinas.
 *
 * - Estados: pending, fulfilled, rejected (irreversibles).
 * - then() devuelve SIEMPRE una nueva Promise (encadenamiento correcto).
 * - await() devuelve un Generator que puede usarse con yield from.
 * - all() resuelve con array de resultados o rechaza con el primer error.
 */
class Promise
{
    private $value = null;
    private $error = null;
    private string $state = 'pending'; // pending | fulfilled | rejected

    /** @var array<int, array{onFulfilled: ?callable, onRejected: ?callable, next: Promise}> */
    private array $handlers = [];

    /**
     * Constructor clásico estilo ES6: recibe executor(resolve, reject).
     * También acepta ser llamado sin argumentos internamente.
     */
    public function __construct(?callable $executor = null)
    {
        if ($executor === null) {
            return;
        }

        $resolve = function ($value = null): void {
            $this->resolveWith($value);
        };
        $reject = function ($error): void {
            $this->rejectWith($error);
        };

        try {
            $executor($resolve, $reject);
        } catch (Throwable $e) {
            $reject($e);
        }
    }

    // ---------------------------------------------------------------------
    // API pública
    // ---------------------------------------------------------------------

    public static function resolve($value = null): self
    {
        $p = new self();
        $p->resolveWith($value);
        return $p;
    }

    public static function reject($error): self
    {
        $p = new self();
        $p->rejectWith($error);
        return $p;
    }

    /**
     * then() devuelve SIEMPRE una nueva Promise.
     */
    public function then(?callable $onFulfilled = null, ?callable $onRejected = null): self
    {
        $next = new self();

        $handler = [
            'onFulfilled' => $onFulfilled,
            'onRejected'  => $onRejected,
            'next'        => $next,
        ];

        if ($this->state === 'pending') {
            $this->handlers[] = $handler;
        } else {
            $this->scheduleHandler($handler);
        }

        return $next;
    }

    public function catch(?callable $onRejected): self
    {
        return $this->then(null, $onRejected);
    }

    /**
     * Equivalente a Promise.all de JS.
     * - Si el array está vacío, resuelve con [] inmediatamente.
     * - Si alguna rechaza, la promesa resultante rechaza con ese error.
     * - Preserva las claves del array original.
     */
    public static function all(array $promises): self
    {
        return new self(function ($resolve, $reject) use ($promises) {
            $count = count($promises);
            if ($count === 0) {
                $resolve([]);
                return;
            }

            $results = [];
            $remaining = $count;

            foreach ($promises as $key => $promise) {
                // Aceptar valores planos como promesas ya resueltas
                if (!$promise instanceof self) {
                    $promise = self::resolve($promise);
                }

                $promise->then(
                    function ($value) use ($key, &$results, &$remaining, $resolve) {
                        $results[$key] = $value;
                        $remaining--;
                        if ($remaining === 0) {
                            $resolve($results);
                        }
                    },
                    function ($error) use ($reject) {
                        $reject($error);
                    }
                );
            }
        });
    }

    /**
     * Espera la promesa desde una corrutina.
     *
     * Uso:
     *   $value = yield from $promise->await();
     *
     * Devuelve el valor si fulfilled, lanza si rejected.
     * @return Generator
     */
    public function await(): Generator
    {
        while ($this->state === 'pending') {
            yield;
        }

        if ($this->state === 'rejected') {
            throw ($this->error instanceof Throwable)
                ? $this->error
                : new RuntimeException((string) $this->error);
        }

        return $this->value;
    }

    // ---------------------------------------------------------------------
    // Resolución interna
    // ---------------------------------------------------------------------

    public function fulfill($value = null): void
    {
        $this->resolveWith($value);
    }

    public function fail($error): void
    {
        $this->rejectWith($error);
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function isPending(): bool
    {
        return $this->state === 'pending';
    }

    public function isFulfilled(): bool
    {
        return $this->state === 'fulfilled';
    }

    public function isRejected(): bool
    {
        return $this->state === 'rejected';
    }

    // ---------------------------------------------------------------------
    // Helpers privados
    // ---------------------------------------------------------------------

    private function resolveWith($value): void
    {
        if ($this->state !== 'pending') {
            return;
        }

        // Si nos resuelven con otra Promise, esperarla
        if ($value instanceof self) {
            $value->then(
                function ($v) { $this->resolveWith($v); },
                function ($e) { $this->rejectWith($e); }
            );
            return;
        }

        $this->state = 'fulfilled';
        $this->value = $value;
        $this->flushHandlers();
    }

    private function rejectWith($error): void
    {
        if ($this->state !== 'pending') {
            return;
        }
        $this->state = 'rejected';
        $this->error = $error;
        $this->flushHandlers();
    }

    private function flushHandlers(): void
    {
        $handlers = $this->handlers;
        $this->handlers = [];
        foreach ($handlers as $h) {
            $this->scheduleHandler($h);
        }
    }

    /**
     * Ejecuta el handler correspondiente y resuelve/rechaza $next.
     * Cada callback se ejecuta aislado: si lanza, $next se rechaza
     * pero los demás handlers NO se ven afectados.
     */
    private function scheduleHandler(array $handler): void
    {
        /** @var Promise $next */
        $next = $handler['next'];

        try {
            if ($this->state === 'fulfilled') {
                $cb = $handler['onFulfilled'];
                if ($cb === null) {
                    // Sin onFulfilled => propagar el valor tal cual
                    $next->resolveWith($this->value);
                    return;
                }
                $result = $cb($this->value);
                $next->resolveWith($result);
                return;
            }

            // rejected
            $cb = $handler['onRejected'];
            if ($cb === null) {
                // Sin onRejected => propagar el error tal cual
                $next->rejectWith($this->error);
                return;
            }
            $result = $cb($this->error);
            $next->resolveWith($result);
        } catch (Throwable $e) {
            $next->rejectWith($e);
        }
    }
}