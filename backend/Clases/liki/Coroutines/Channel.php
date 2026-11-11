<?php

namespace Liki\Coroutines;

use Generator;
use SplQueue;
use RuntimeException;

/**
 * Clase Channel - Canal de comunicación entre corrutinas.
 *
 * Modelo cooperativo por polling: send()/receive() ceden control
 * hasta que la operación puede completarse.
 *
 * Capacidad 0 => rendezvous (un sender espera a que llegue un receiver y viceversa).
 */
class Channel
{
    /** @var SplQueue */
    private SplQueue $queue;

    /** @var int */
    private int $capacity;

    /** @var bool */
    private bool $closed = false;

    public function __construct(int $capacity = 0)
    {
        if ($capacity < 0) {
            throw new \InvalidArgumentException('Capacity must be >= 0');
        }
        $this->capacity = $capacity;
        $this->queue = new SplQueue();
    }

    /**
     * Envía un valor al canal.
     *
     * - Capacidad > 0: bloquea mientras la cola esté llena.
     * - Capacidad 0:   espera a que haya hueco (rendezvous).
     *
     * @return Generator<void>
     */
    public function send($value): Generator
    {
        while (true) {
            if ($this->closed) {
                throw new RuntimeException('Cannot send on a closed channel');
            }

            // ¿Hay hueco? En capacity 0, "hueco" = cola vacía (rendezvous).
            if ($this->queue->count() < $this->capacity || $this->capacity === 0) {
                // En capacity 0 no encolamos: esperamos a un receiver.
                if ($this->capacity === 0) {
                    // Ceder hasta que alguien recoja (la cola esté vacía y haya demanda)
                    // Para simplificar en modelo polling: encolamos y cedemos hasta que se vacíe.
                    $this->queue->enqueue($value);
                    while (!$this->queue->isEmpty()) {
                        if ($this->closed) {
                            return; // el valor queda descartado
                        }
                        yield;
                    }
                    return;
                }

                $this->queue->enqueue($value);
                return;
            }

            // Cola llena: esperar hueco
            yield;
        }
    }

    /**
     * Recibe un valor del canal.
     *
     * @return Generator<mixed>
     */
    public function receive(): Generator
    {
        while (true) {
            if (!$this->queue->isEmpty()) {
                return $this->queue->dequeue();
            }

            if ($this->closed) {
                return null; // canal cerrado y vacío => null (EOF)
            }

            yield; // esperar a que llegue algo o se cierre
        }
    }

    /**
     * Cierra el canal. Los receivers pendientes recibirán null.
     */
    public function close(): void
    {
        $this->closed = true;
    }

    /**
     * Indica si el canal está cerrado.
     */
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Nº de elementos en cola (útil para tests).
     */
    public function size(): int
    {
        return $this->queue->count();
    }
}