# Los procesadores en liki
son para casos especificos donde php no es suficiente, y con los procesadores se puede 
delegar ciertas tareas o procesos a un binario nativo de C/C++/Go/Rust/Dart para agilizar el trabajo 
sin necesidad de usar extenciones, se recomienda dart por su similitud en sintaxis con php y baja complejidad o vervocidad
siendo suficiente para la mayoria de casos.




## Ejemplos de uso

### 1. Ejecución simple con JSON

```php
use Liki\Runtime\ProcessRunner;

$result = ProcessRunner::make(PROSESADOR_DIR. 'procesador')
    ->args(['--input', '/tmp/data.bin', '--mode', 'fast'])
    ->env(['RUST_LOG' => 'warn'])
    ->timeout(30.0)
    ->cwd('/tmp')
    ->run();

if ($result->failed()) {
    fwrite(STDERR, "Error: {$result->stderr}\n");
    exit(1);
}

$data = $result->json();
print_r($data);
```

### 2. Streaming en tiempo real (como un CLI)

```php
ProcessRunner::make(PROSESADOR_DIR.'go-worker')
    ->args(['--job', 'etl'])
    ->timeout(120)
    ->stream(function (string $line) {
        echo "[worker] {$line}\n";
        flush();
    });
```

### 3. Comunicación bidireccional (stdin/stdout)

```php
$runner = ProcessRunner::make(PROSESADOR_DIR.'rust-repl')->start();
$runner->write("{\"op\":\"ping\"}\n");
$runner->write("{\"op\":\"stats\"}\n");
$runner->closeStdin();

$result = $runner->finish();
echo $result->stdout;
```

### 4. Paralelización (varios binarios a la vez)

```php
$pool = new ProcessPool();

foreach ($archivos as $i => $archivo) {
    $pool->add(
        "job_{$i}",
        ProcessRunner::make(PROSESADOR_DIR.'crunch')
            ->args([$archivo])
            ->timeout(60)
    );
}

$resultados = $pool->wait();

foreach ($resultados as $key => $result) {
    if ($result->success()) {
        echo "{$key}: {$result->stdout}\n";
    } else {
        echo "{$key} FALLÓ: {$result->stderr}\n";
    }
}
```



## Consideraciones clave

| Aspecto | Detalle |
|---|---|
| **Seguridad** | Nunca pases argumentos sin validar si vienen del usuario. `proc_open` con array (no string) evita inyección de shell. |
| **Timeouts** | `proc_terminate(..., 9)` envía `SIGKILL`; si necesitas limpieza graceful, envía `SIGTERM` (15) primero. |
| **Memoria** | Para salidas muy grandes usa `stream()` en lugar de `run()` para no acumular todo en memoria. |
| **Rendimiento** | `usleep(1000)` (1 ms) es un buen balance CPU/latencia. Para procesos rápidos considera `proc_close` directo. |
| **Windows** | `proc_open` con array requiere PHP 7.4+; para `SIGKILL` usa `proc_terminate()` sin señal. |
| **Binarios** | Compila con `-O2`/`--release`; Go/Rust ya enlazan estáticamente por defecto (portables). |



Con esta arquitectura, PHP actúa como **orquestador ligero** (I/O, HTTP, colas) mientras delega el cómputo pesado a binarios nativos, obteniendo así lo mejor de ambos mundos: la ergonomía de PHP para la capa web y el rendimiento de C/C++/Go/Rust/Dart para el procesamiento.