<?php
use Liki\Consola\Ai;

return [
    'ask'     => [Ai::class, 'ask'],
    'explain' => [Ai::class, 'explain'],
    'gen'     => [Ai::class, 'gen'],
    'review'  => [Ai::class, 'review'],   // revisar un archivo y sugerir mejoras
    'test'    => [Ai::class, 'genTest'],  // generar un TestBase para una clase
];