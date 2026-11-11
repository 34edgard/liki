<?php
namespace Liki\Testing;


abstract class TestBase
{
    /**
     * Contador de tests ejecutados
     */
    private int $testsRun = 0;

    /**
     * Contador de tests pasados
     */
    private int $testsPassed = 0;

    /**
     * Contador de tests fallidos
     */
    private int $testsFailed = 0;

    /**
     * Almacena los resultados de cada test
     */
    private array $results = [];

    /**
     * Indica si el test actual falló
     */
    private bool $currentTestFailed = false;

    /**
     * Mensaje de error del test actual
     */
    private ?string $currentErrorMessage = null;

    /**
     * Método abstracto donde se definen los tests a ejecutar.
     * Aquí debes llamar a $this->runTest() por cada caso.
     */
    abstract protected function defineTests(): void;

    /**
     * Ejecuta todos los tests definidos
     */
    public function run(): void
    {
        $this->printHeader();
        $this->defineTests();
        $this->printSummary();
    }

    /**
     * Ejecuta un test individual.
     *
     * @param string   $description Descripción de lo que se está probando
     * @param callable $callback    Función que contiene las assertions
     * @param string   $expected    Texto que describe lo esperado
     */
    protected function runTest(string $description, callable $callback, string $expected = ''): void
    {
        $this->testsRun++;
        $this->currentTestFailed = false;
        $this->currentErrorMessage = null;

        $startTime = microtime(true);

        // Mensaje de inicio del test
        $this->printTestStart($description, $expected);

        try {
            $callback($this);
        } catch (\Throwable $e) {
            $this->currentTestFailed = true;
            $this->currentErrorMessage = $e->getMessage();
        }

        $elapsed = round((microtime(true) - $startTime) * 1000, 2);

        // Mensaje de fin del test
        $this->printTestEnd($elapsed);

        // Guardar resultado
        $this->results[] = [
            'description' => $description,
            'expected'    => $expected,
            'passed'      => !$this->currentTestFailed,
            'message'     => $this->currentErrorMessage,
            'time'        => $elapsed,
        ];

        if ($this->currentTestFailed) {
            $this->testsFailed++;
        } else {
            $this->testsPassed++;
        }
    }

    /**
     * Assert: verifica que dos valores sean iguales
     */
    protected function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected != $actual) {
            throw new \Exception(sprintf(
                '%s Esperado: %s | Obtenido: %s',
                $message ?: 'Los valores no son iguales.',
                $this->stringify($expected),
                $this->stringify($actual)
            ));
        }
    }

    /**
     * Assert: verifica igualdad estricta (tipo y valor)
     */
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \Exception(sprintf(
                '%s Esperado (estricto): %s | Obtenido: %s',
                $message ?: 'Los valores no son idénticos.',
                $this->stringify($expected),
                $this->stringify($actual)
            ));
        }
    }

    /**
     * Assert: verifica que una condición sea verdadera
     */
    protected function assertTrue(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new \Exception($message ?: 'Se esperaba TRUE pero se obtuvo FALSE.');
        }
    }

    /**
     * Assert: verifica que una condición sea falsa
     */
    protected function assertFalse(bool $condition, string $message = ''): void
    {
        if ($condition) {
            throw new \Exception($message ?: 'Se esperaba FALSE pero se obtuvo TRUE.');
        }
    }

    /**
     * Assert: verifica que un valor sea null
     */
    protected function assertNull(mixed $value, string $message = ''): void
    {
        if ($value !== null) {
            throw new \Exception($message ?: 'Se esperaba NULL pero se obtuvo: ' . $this->stringify($value));
        }
    }

    /**
     * Assert: verifica que un valor NO sea null
     */
    protected function assertNotNull(mixed $value, string $message = ''): void
    {
        if ($value === null) {
            throw new \Exception($message ?: 'Se esperaba un valor distinto de NULL.');
        }
    }

    /**
     * Assert: verifica que un string contenga otro
     */
    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new \Exception(sprintf(
                '%s No se encontró "%s" en "%s"',
                $message ?: 'El string no contiene el valor esperado.',
                $needle,
                $haystack
            ));
        }
    }

    /**
     * Assert: verifica que un array tenga una clave
     */
    protected function assertArrayHasKey(string|int $key, array $array, string $message = ''): void
    {
        if (!array_key_exists($key, $array)) {
            throw new \Exception($message ?: "El array no contiene la clave: {$key}");
        }
    }

    /**
     * Assert: verifica que se lance una excepción de un tipo específico
     */
    protected function assertThrows(string $exceptionClass, callable $callback, string $message = ''): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            throw new \Exception(sprintf(
                '%s Se lanzó %s, se esperaba %s',
                $message ?: 'Tipo de excepción incorrecto.',
                get_class($e),
                $exceptionClass
            ));
        }
        throw new \Exception($message ?: "No se lanzó ninguna excepción, se esperaba {$exceptionClass}.");
    }

    // =========================================================
    // Impresión en consola
    // =========================================================

    private function printHeader(): void
    {
        echo PHP_EOL;
        echo str_repeat('=', 70) . PHP_EOL;
        echo "  INICIANDO SUITE DE TESTS: " . static::class . PHP_EOL;
        echo str_repeat('=', 70) . PHP_EOL . PHP_EOL;
    }

    private function printTestStart(string $description, string $expected): void
    {
        echo "▶ TEST: {$description}" . PHP_EOL;
        if ($expected !== '') {
            echo "   Esperado: {$expected}" . PHP_EOL;
        }
    }

    private function printTestEnd(float $elapsed): void
    {
        if ($this->currentTestFailed) {
            echo "   ❌ FALLÓ ({$elapsed}ms)" . PHP_EOL;
            echo "   Motivo: {$this->currentErrorMessage}" . PHP_EOL;
        } else {
            echo "   ✅ PASÓ ({$elapsed}ms)" . PHP_EOL;
        }
        echo str_repeat('-', 70) . PHP_EOL;
    }

    private function printSummary(): void
    {
        echo PHP_EOL;
        echo str_repeat('=', 70) . PHP_EOL;
        echo "  RESUMEN DE RESULTADOS" . PHP_EOL;
        echo str_repeat('=', 70) . PHP_EOL;
        echo "  Total de tests : {$this->testsRun}" . PHP_EOL;
        echo "  Pasados        : {$this->testsPassed}" . PHP_EOL;
        echo "  Fallidos       : {$this->testsFailed}" . PHP_EOL;
        echo str_repeat('=', 70) . PHP_EOL;

        if ($this->testsFailed > 0) {
            echo PHP_EOL . "  TESTS FALLIDOS:" . PHP_EOL;
            foreach ($this->results as $r) {
                if (!$r['passed']) {
                    echo "  - {$r['description']}" . PHP_EOL;
                    echo "    → {$r['message']}" . PHP_EOL;
                }
            }
        }

        $status = $this->testsFailed === 0 ? '✅ TODOS LOS TESTS PASARON' : '❌ ALGUNOS TESTS FALLARON';
        echo PHP_EOL . "  {$status}" . PHP_EOL . PHP_EOL;
    }

    /**
     * Convierte cualquier valor a string legible para mensajes
     */
    private function stringify(mixed $value): string
    {
        return match (true) {
            is_null($value)   => 'NULL',
            is_bool($value)   => $value ? 'TRUE' : 'FALSE',
            is_array($value)  => json_encode($value),
            is_object($value) => get_class($value),
            default           => (string) $value,
        };
    }
}
