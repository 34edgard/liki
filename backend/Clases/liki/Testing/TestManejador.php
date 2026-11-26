<?php
namespace Liki\Testing;

use Liki\Manejadores\ManejadorBase;

// Implementación concreta mínima de ManejadorBase
class ManejadorTest extends ManejadorBase {
    public function run(array $p = [], array $f = []) {
        return 'ok';
    }
}

class TestManejador extends TestBase {

    protected function defineTests(): void {
        $this->runTest(
            '__invoke() almacena parámetros e input() los recupera',
            function (TestBase $t) {
                $m = new ManejadorTest();
                $m(['nombre' => 'Juan', 'edad' => 30], []);
                $t->assertSame('Juan', $m->input('nombre'));
                $t->assertSame(30, $m->input('edad'));
            },
            'input() devuelve los valores pasados a __invoke'
        );

        $this->runTest(
            'input() devuelve el default para claves inexistentes',
            function (TestBase $t) {
                $m = new ManejadorTest();
                $m([], []);
                $t->assertNull($m->input('no_existe'));
                $t->assertSame('defecto', $m->input('no_existe', 'defecto'));
            },
            'null sin default, "defecto" con default'
        );

        $this->runTest(
            'validar() aplica reglas de Validar sobre los parámetros',
            function (TestBase $t) {
                $m = new ManejadorTest();
                $m(['cedula' => 123, 'nombre' => 'Ana'], []);
                $res = $m->validar(['cedula' => 'isInt', 'nombre' => 'isString']);
                $t->assertSame(123, $res['cedula']);
                $t->assertSame('Ana', $res['nombre']);
            },
            'Devuelve los parámetros validados'
        );

        $this->runTest(
            'validar() lanza excepción con tipos incorrectos',
            function (TestBase $t) {
                $m = new ManejadorTest();
                $m(['cedula' => 'texto'], []);
                $t->assertThrows(\InvalidArgumentException::class, function () use ($m) {
                    $m->validar(['cedula' => 'isInt']);
                });
            },
            'Lanza InvalidArgumentException'
        );

        $this->runTest(
            'continuar() ejecuta la función registrada con sus argumentos',
            function (TestBase $t) {
                $m = new ManejadorTest();
                $m([], ['sumar' => fn($a, $b) => $a + $b]);
                $t->assertSame(7, $m->continuar('sumar', [3, 4]));
            },
            'Devuelve 7'
        );

        $this->runTest(
            'run() de la implementación concreta se puede invocar',
            function (TestBase $t) {
                $m = new ManejadorTest();
                $t->assertSame('ok', $m->run());
            },
            'Devuelve "ok"'
        );
    }
}