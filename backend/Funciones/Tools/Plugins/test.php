<?php

use Liki\Testing\TestModelo;
use Liki\Testing\TestRuta;
use Liki\Testing\TestManejador;
use Liki\Testing\TestBase;

// Mapa nombre => clase de test disponible
$tests = [
    'modelo'    => TestModelo::class,
    'ruta'      => TestRuta::class,
    'manejador' => TestManejador::class,
];

// Ejecuta una clase de test e imprime encabezado
$ejecutar = function (string $nombre, string $clase): bool {
    echo "\n=== Test: $nombre ($clase) ===\n";
    try {
        (new $clase())->run();
        return true;
    } catch (\Throwable $e) {
        echo "ERROR al ejecutar $clase: {$e->getMessage()}\n";
        return false;
    }
};

return [

    // php consol.php test:run <nombre>
    // php consol.php test:run          (ejecuta todos)
    'run' => function (string $nombre = '', array $extras = []) use ($tests, $ejecutar) {
        if ($nombre !== '') {
            if (!isset($tests[$nombre])) {
                echo "El test '$nombre' no existe.\n";
                echo "Disponibles: " . implode(', ', array_keys($tests)) . "\n";
                return;
            }
            $ejecutar($nombre, $tests[$nombre]);
            return;
        }
        // Sin nombre: correr toda la suite
        $fallidos = 0;
        foreach ($tests as $n => $clase) {
            if (!$ejecutar($n, $clase)) $fallidos++;
        }
        echo "\n=== Suite finalizada" . ($fallidos ? " con $fallidos test(s) con error" : " sin errores") . " ===\n";
    },

    // php consol.php test:list
    'list' => function () use ($tests) {
        echo "Tests disponibles:\n";
        foreach ($tests as $nombre => $clase) {
            echo "  - $nombre  ($clase)\n";
        }
    },

    // php consol.php test:ayuda
    'ayuda' => function () {
        echo <<<HELP
        Testing - Suite de pruebas de Liki

        Uso: php consol.php test:<accion> [nombre]

        Acciones:
          run [nombre]   Ejecuta un test (modelo|ruta|manejador) o todos si se omite
          list           Lista los tests disponibles
          ayuda          Muestra esta ayuda

        Ejemplos:
          php consol.php test:run modelo
          php consol.php test:run
        HELP;
    },
];