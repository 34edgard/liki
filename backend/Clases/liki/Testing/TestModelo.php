<?php
namespace Liki\Testing;

use Liki\Modelo;

// Clase concreta de apoyo para probar la abstracta Modelo
class ModeloTest extends Modelo {
    protected string $tabla = 'estudiantes';
    protected array $campos = [
        'cedula'  => 'isInt',
        'nombres' => 'isString',
        'correo'  => 'isEmail',
    ];
}

class TestModelo extends TestBase {

    protected function defineTests(): void {
        $modelo = new ModeloTest();

        $this->runTest(
            'getTabla() devuelve el nombre de la tabla',
            function (TestBase $t) use ($modelo) {
                $t->assertSame('estudiantes', $modelo->getTabla());
            },
            'Devuelve "estudiantes"'
        );

        $this->runTest(
            'getCampos() devuelve el mapa de campos',
            function (TestBase $t) use ($modelo) {
                $campos = $modelo->getCampos();
                $t->assertArrayHasKey('cedula', $campos);
                $t->assertArrayHasKey('nombres', $campos);
                $t->assertSame('isInt', $campos['cedula']);
            },
            'Array con cedula, nombres y correo'
        );

        $this->runTest(
            'validarCampos() acepta campos existentes',
            function (TestBase $t) use ($modelo) {
                $modelo->validarCampos(['cedula', 'nombres']);
                $t->assertTrue(true); // no lanzó excepción
            },
            'No lanza excepción'
        );

        $this->runTest(
            'validarCampos() rechaza campos inexistentes',
            function (TestBase $t) use ($modelo) {
                $t->assertThrows(\Exception::class, function () use ($modelo) {
                    $modelo->validarCampos(['campo_falso']);
                });
            },
            'Lanza Exception'
        );

        $this->runTest(
            'validarValores() acepta valores con tipos correctos',
            function (TestBase $t) use ($modelo) {
                $modelo->validarValores([12345, 'Juan'], ['cedula', 'nombres']);
                $t->assertTrue(true);
            },
            'No lanza excepción'
        );

        $this->runTest(
            'validarValores() rechaza valores con tipo incorrecto',
            function (TestBase $t) use ($modelo) {
                $t->assertThrows(\InvalidArgumentException::class, function () use ($modelo) {
                    // cedula debe ser int, pasamos string
                    $modelo->validarValores(['no-es-int'], ['cedula']);
                });
            },
            'Lanza InvalidArgumentException'
        );
    }
}