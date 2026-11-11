<?php

namespace Liki\Coroutines;
use Liki\Coroutines\Channel;
use Generator;
use Exception;

/**
 * Clase Coroutine - Utilidades para trabajar con corrutinas
 */
class Coroutine
{
    /**
     * Pausa la ejecución por N segundos (simulada).
     * NOTA: busy-wait; para simulación es aceptable, en producción usar un scheduler real.
     */
    public static function sleep(float $seconds): Generator
    {
        $start = microtime(true);
        while (microtime(true) - $start < $seconds) {
            yield;
        }
    }

    /**
     * Espera a que múltiples corrutinas completen y devuelve sus resultados.
     *
     * @param array<string|int, Generator> $generators
     * @return Generator
     */
    public static function waitAll(array $generators): Generator
    {
        $results = [];
        $active  = [];

        // Inicializar todos los generadores
        foreach ($generators as $key => $generator) {
            if (!$generator instanceof Generator) {
                // Valor ya resuelto
                $results[$key] = $generator;
                continue;
            }
            $generator->rewind();
            if ($generator->valid()) {
                $active[$key] = $generator;
            } else {
                $results[$key] = $generator->getReturn();
            }
        }

        // Ejecutar cooperativamente
        while (!empty($active)) {
            foreach ($active as $key => $generator) {
                if ($generator->valid()) {
                    $generator->next();
                }

                // Después de next(), revisar si terminó
                if (!$generator->valid()) {
                    $results[$key] = $generator->getReturn();
                    unset($active[$key]);
                }

                yield; // Ceder control entre iteraciones
            }
        }

        return $results;
    }

    /**
     * Canal de comunicación entre corrutinas.
     */
    public static function channel(int $capacity = 0): Channel
    {
        return new Channel($capacity);
    }

    /**
     * Crea una corrutina que se repite cada intervalo.
     * Si el callback devuelve false, se detiene.
     */
    public static function interval(float $seconds, callable $callback): Generator
    {
        while (true) {
            yield from self::sleep($seconds);

            $result = $callback();
            if ($result === false) {
                break;
            }

            yield $result;
        }
    }

    /**
     * Timeout para una corrutina.
     * Devuelve el return del generador si termina a tiempo.
     * Lanza Exception si excede el tiempo.
     */
    public static function timeout(Generator $generator, float $seconds): Generator
    {
        $start = microtime(true);
        $generator->rewind();

        while ($generator->valid()) {
            if (microtime(true) - $start > $seconds) {
                throw new Exception("Timeout after {$seconds} seconds");
            }

            yield $generator->current(); // primero emitir el valor actual
            $generator->next();
        }

        return $generator->getReturn();
    }
}