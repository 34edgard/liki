<?php

if (function_exists('opcache_invalidate')) {
    opcache_invalidate(__DIR__ . '/src/Scheduler.php', true);
    opcache_invalidate(__DIR__ . '/src/Coroutine.php', true);
    opcache_invalidate(__DIR__ . '/src/Channel.php', true);
    opcache_invalidate(__DIR__ . '/src/Promise.php', true);
}
require __DIR__ . '/Coroutine.php';
require __DIR__ . '/Channel.php';
require __DIR__ . '/Promise.php';
require __DIR__ . '/Scheduler.php';


use Liki\Coroutines\Coroutine;
use Liki\Coroutines\Channel;



use Liki\Coroutines\Promise;


use Liki\Coroutines\Scheduler;



$scheduler = new Scheduler();

// ---- T1: sleep ----
$t1 = $scheduler->addTask((function () {
    $t0 = microtime(true);
    $v = '7777';
    echo "[T1] inicio\n ".( microtime(true)-$t0);
    yield ['sleep' => 0.2];
    printf("[T1] % despertó tras %.3fs\n",$v,round($t0 - microtime(true) ,8));
    yield ['sleep' => 0.1];
    echo "[T1] fin\n";
    return 'resultado-T1';
})());


$scheduler->run(0.9);


/*
// ---- T2: esperar Promise, leer valor con then() ----
$promise = new Promise();
$promiseValue = null;

$t2 = $scheduler->addTask((function () use ($promise, &$promiseValue) {
    echo "[T2] inicio, esperando promise...\n";
    yield ['promise' => $promise];

    // Tu Promise NO tiene getValue(): usamos then() para capturar
    // (then() devuelve una NUEVA promesa; aquí solo queremos el valor)
    $promise->then(function ($v) use (&$promiseValue) {
        $promiseValue = $v;
    });

    // Si rechazó, await() lanzará; pero como ya sabemos que fulfilled,
    // podemos comprobar con isRejected():
    if ($promise->isRejected()) {
        // no tenemos getError(); await() lanzaría. Como no queremos
        // consumir la promesa aquí, solo informamos.
        throw new \RuntimeException("T2: promise rechazada");
    }

    echo "[T2] promise resuelta con: " . var_export($promiseValue, true) . "\n";
    return 'resultado-T2';
})());

// ---- T3: yield normal ----
$t3 = $scheduler->addTask((function () {
    for ($i = 0; $i < 3; $i++) {
        echo "[T3] paso $i\n";
        yield;
    }
    echo "[T3] fin\n";
    return 'resultado-T3';
})());

// ---- T4: pausada ----
$t4 = $scheduler->addTask((function () {
    echo "[T4] inicio\n";
    yield ['sleep' => 0.05];
    echo "[T4] fin\n";
    return 'resultado-T4';
})());
$scheduler->pauseTask($t4);

// ---- T5: excepción ----
$t5 = $scheduler->addTask((function () {
    echo "[T5] inicio\n";
    yield ['sleep' => 0.01];
    throw new \RuntimeException("boom en T5");
})());

// ---- T6: resolver promise tras 0.15s ----
$scheduler->addTask((function () use ($promise) {
    yield ['sleep' => 0.15];
    echo "[resolver] resolviendo promise\n";
    $promise->fulfill('valor-promesa'); // tu API: fulfill() o resolve()
})());

echo "=== Ejecutando scheduler ===\n";
$start = microtime(true);
$scheduler->run(5.0);
printf("=== Scheduler terminó en %.3fs ===\n\n", microtime(true) - $start);

foreach ([$t1, $t2, $t3, $t4, $t5] as $id) {
    printf("Task %d: %s", $id, $scheduler->isCompleted($id) ? 'completed' : 'pending');
    $r = $scheduler->getTaskResult($id);
    if ($r !== null) echo " | result=" . var_export($r, true);
    $e = $scheduler->getTaskException($id);
    if ($e !== null) echo " | exception=" . get_class($e) . ": " . $e->getMessage();
    echo "\n";
}
echo "Pendientes: " . count($scheduler->getPendingTasks()) . "\n";
*/