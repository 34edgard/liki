<?php
namespace Liki\Testing;

use Liki\Routing\Ruta;

class TestRuta extends TestBase {

    protected function defineTests(): void {
        // validar_parametros usa $_SERVER['REQUEST_URI'] en sus mensajes de error
        $_SERVER['REQUEST_URI']    = '/test';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->runTest(
            'separar_parametros_url() extrae parámetros dinámicos',
            function (TestBase $t) {
                $params = Ruta::separar_parametros_url('/users/{id}/posts/{postId}');
                $t->assertSame(['id', 'postId'], $params);
            },
            'Devuelve ["id", "postId"]'
        );

        $this->runTest(
            'separar_parametros_url() sin parámetros devuelve array vacío',
            function (TestBase $t) {
                $t->assertSame([], Ruta::separar_parametros_url('/users/list'));
            },
            'Devuelve []'
        );

        $this->runTest(
            'Ruta::get() registra la ruta con sus claves',
            function (TestBase $t) {
                $antes = count(Ruta::obtener_rutas());
                Ruta::get('/users/{id}', function () {}, ['extra']);
                $rutas = Ruta::obtener_rutas();

                $t->assertSame($antes + 1, count($rutas));
                $ruta = $rutas[$antes];
                $t->assertSame('GET', $ruta['method']);
                $t->assertSame('/users/{id}', $ruta['url_pattern']);
                $t->assertArrayHasKey('regex_pattern', $ruta);
                $t->assertArrayHasKey('parametros_esperados', $ruta);
                // el parámetro dinámico {id} se agrega a parametros_esperados
                $t->assertTrue(in_array('id', $ruta['parametros_esperados']));
                $t->assertTrue(in_array('extra', $ruta['parametros_esperados']));
            },
            'Ruta GET registrada con parámetros clasificados'
        );

        $this->runTest(
            'regex_pattern coincide con URLs válidas y no con inválidas',
            function (TestBase $t) {
                Ruta::get('/productos/{id}', function () {});
                $rutas = Ruta::obtener_rutas();
                $ruta  = end($rutas);

                $t->assertSame(1, preg_match($ruta['regex_pattern'], '/productos/abc123'));
                $t->assertSame(0, preg_match($ruta['regex_pattern'], '/productos'));
                $t->assertSame(0, preg_match($ruta['regex_pattern'], '/otros/abc'));
            },
            'El regex acepta /productos/abc123 y rechaza otras URLs'
        );

        $this->runTest(
            'validar_metodo() compara con REQUEST_METHOD',
            function (TestBase $t) {
                $t->assertTrue(Ruta::validar_metodo('GET'));
                $t->assertFalse(Ruta::validar_metodo('POST'));
            },
            'true para GET, false para POST'
        );

        $this->runTest(
            'validar_parametros() acepta parámetros presentes',
            function (TestBase $t) {
                $t->assertTrue(
                    Ruta::validar_parametros(['id', 'nombre'], ['id' => 1, 'nombre' => 'x'])
                );
            },
            'Devuelve true'
        );

        $this->runTest(
            'validar_parametros() lanza excepción si faltan parámetros',
            function (TestBase $t) {
                $t->assertThrows(\Exception::class, function () {
                    Ruta::validar_parametros(['id', 'nombre'], ['id' => 1]);
                });
            },
            'Lanza Exception por parámetros faltantes'
        );

        $this->runTest(
            'validar_parametros() lanza excepción si sobran parámetros',
            function (TestBase $t) {
                $t->assertThrows(\Exception::class, function () {
                    Ruta::validar_parametros(['id'], ['id' => 1, 'extra' => 2]);
                });
            },
            'Lanza Exception por parámetros demás'
        );

        $this->runTest(
            'validar_reglas() valida required, email y min',
            function (TestBase $t) {
                // Caso válido: no lanza
                Ruta::validar_reglas(
                    ['correo' => 'required|email', 'nombre' => 'min:3'],
                    ['correo' => 'a@b.com', 'nombre' => 'Juan']
                );
                $t->assertTrue(true);

                // Email inválido
                $t->assertThrows(\Exception::class, function () {
                    Ruta::validar_reglas(['correo' => 'email'], ['correo' => 'no-email']);
                });

                // min no cumplido
                $t->assertThrows(\Exception::class, function () {
                    Ruta::validar_reglas(['nombre' => 'min:5'], ['nombre' => 'ab']);
                });
            },
            'Acepta datos válidos y rechaza email/min inválidos'
        );

        $this->runTest(
            'prefix() agrega prefijo a las rutas nuevas',
            function (TestBase $t) {
                $antes = count(Ruta::obtener_rutas());
                Ruta::prefix('/api', function () {
                    Ruta::get('/items', function () {});
                });
                $rutas = Ruta::obtener_rutas();
                $t->assertSame('/api/items', $rutas[$antes]['url_pattern']);
                $t->assertSame(1, preg_match($rutas[$antes]['regex_pattern'], '/api/items'));
            },
            'La ruta queda registrada como /api/items'
        );
    }
}