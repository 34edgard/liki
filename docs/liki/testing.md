
## Ejemplo de uso

```php
<?php

use Liki\Testing\TestBase;

class CalculadoraTest extends TestBase
{
    protected function defineTests(): void
    {
        // Test 1: Suma correcta
        $this->runTest(
            'La suma de 2 + 2 debe ser 4',
            function (TestCase $t) {
                $resultado = 2 + 2;
                $t->assertEquals(4, $resultado);
            },
            'Obtener 4 como resultado'
        );

        // Test 2: División por cero debe lanzar excepción
        $this->runTest(
            'Dividir por cero debe lanzar DivisionByZeroError',
            function (TestCase $t) {
                $t->assertThrows(
                    DivisionByZeroError::class,
                    fn() => intdiv(10, 0)
                );
            },
            'Que lance DivisionByZeroError'
        );

        // Test 3: Test que falla a propósito
        $this->runTest(
            'Verificar string contiene "mundo"',
            function (TestCase $t) {
                $t->assertStringContains('mundo', 'Hola mundo');
            },
            'Que "Hola mundo" contenga "mundo"'
        );
    }
}

// Ejecutar
(new CalculadoraTest())->run();
```

## Salida esperada

```
======================================================================
  INICIANDO SUITE DE TESTS: CalculadoraTest
======================================================================

▶ TEST: La suma de 2 + 2 debe ser 4
   Esperado: Obtener 4 como resultado
   ✅ PASÓ (0.01ms)
----------------------------------------------------------------------
▶ TEST: Dividir por cero debe lanzar DivisionByZeroError
   Esperado: Que lance DivisionByZeroError
   ✅ PASÓ (0.01ms)
----------------------------------------------------------------------
▶ TEST: Verificar string contiene "mundo"
   Esperado: Que "Hola mundo" contenga "mundo"
   ✅ PASÓ (0.01ms)
----------------------------------------------------------------------

======================================================================
  RESUMEN DE RESULTADOS
======================================================================
  Total de tests : 3
  Pasados        : 3
  Fallidos       : 0
======================================================================

  ✅ TODOS LOS TESTS PASARON
```

## Características principales

- **`runTest()`**: método central que imprime el mensaje de **inicio** (qué se prueba y qué se espera) y el mensaje de **fin** (si pasó o falló, con el motivo y tiempo).
- **Asserts incluidos**: `assertEquals`, `assertSame`, `assertTrue`, `assertFalse`, `assertNull`, `assertNotNull`, `assertStringContains`, `assertArrayHasKey`, `assertThrows`.
- **Contadores automáticos** de tests pasados/fallidos.
- **Resumen final** con detalle de los tests fallidos.
- **Método abstracto `defineTests()`**: cada subclase define sus propios casos de prueba.
- **Captura de errores** con `\Throwable` para que un test fallido no detenga la suite.