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

// ---------- Test 1: orden de ejecución intercalado ----------
echo "== Test 1: interleaving básico ==\n";
$sch = new Scheduler();

$sch->addTask((function () {
    for ($i = 1; $i <= 3; $i++) {
        echo "A$i ";
        yield;
    }
    return "A-done";
})());

$sch->addTask((function () {
    for ($i = 1; $i <= 3; $i++) {
        echo "B$i ";
        yield;
    }
    return "B-done";
})());

$sch->run();
echo "\nresultados: " . json_encode($sch->getCompletedTasks()) . "\n\n";

// ---------- Test 2: el primer valor no se pierde ----------
echo "== Test 2: no se pierde el primer valor ==\n";
$sch = new Scheduler();
$vistos = [];
$sch->addTask((function () use (&$vistos) {
    foreach (['x', 'y', 'z'] as $v) {
        $vistos[] = $v;
        yield;
    }
})());
$sch->run();
echo "vistos: " . implode(',', $vistos) . " (esperado x,y,z)\n\n";

// ---------- Test 3: excepción capturada ----------
echo "== Test 3: excepción en tarea ==\n";
$sch = new Scheduler();
$id = $sch->addTask((function () {
    yield;
    throw new RuntimeException("boom en tarea");
})());
$sch->run();
echo "¿completada? " . ($sch->isCompleted($id) ? "sí" : "no") . "\n";
echo "excepción: " . $sch->getTaskException($id)->getMessage() . "\n\n";

// ---------- Test 4: pause / resume ----------
echo "== Test 4: pause / resume ==\n";
$sch = new Scheduler();
$log = [];
$id = $sch->addTask((function () use (&$log) {
    for ($i = 1; $i <= 3; $i++) {
        $log[] = "paso$i";
        yield;
    }
})());

$sch->tick();                 // paso1
$sch->pauseTask($id);
$sch->tick(); $sch->tick();   // no avanza
echo "tras pausa: " . implode(',', $log) . "\n";
$sch->resumeTask($id);
$sch->run();
echo "tras resume: " . implode(',', $log) . " (esperado paso1,paso2,paso3)\n\n";

// ---------- Test 5: sleep sin busy-wait ----------
echo "== Test 5: sleep programado ==\n";
$t0 = microtime(true);
$sch = new Scheduler();
$sch->addTask((function () {
    echo "  antes de dormir\n";
    yield ['sleep' => 0.15];
    echo "  desperté\n";
})());
$sch->run();

printf("tiempo: %.3fs (esperado ~0.15s)\n\n", round(microtime(true) - $t0,5));

// ---------- Test 6: esperar Promise ----------
echo "== Test 6: esperar Promise ==\n";
$p = new Promise();
$sch = new Scheduler();

$sch->addTask((function () use ($p) {
    echo "  esperando promesa...\n";
    yield ['promise' => $p];
    echo "  promesa resuelta, sigo\n";
})());

$sch->addTask((function () use ($p) {
    yield ['sleep' => 0.05];
    $p->fulfill("ok");
})());

$sch->run();
echo "estado final de la promesa: " . $p->getState() . "\n\n";

// ---------- Test 7: runUntil ----------
echo "== Test 7: runUntil ==\n";
$sch = new Scheduler();
$id = $sch->addTask((function () {
    yield ['sleep' => 0.02];
    return "resultado final";
})());
$r = $sch->runUntil($id);
echo "runUntil devolvió: $r\n";