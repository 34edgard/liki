<?php

declare(strict_types=1);

namespace Liki\Runtime;

/**
 * Orquestador de binarios externos desde PHP.
 * Permite ejecutar ejecutables (C, C++, Go, Rust, Dart) como si fueran
 * scripts de consola, con soporte para stdin/stdout/stderr, timeouts,
 * variables de entorno y paso de argumentos.
 */
final class ProcessRunner
{
    private string $binaryPath;
    private array $args = [];
    private array $env = [];
    private ?string $cwd = null;
    private ?float $timeout = null;
    private array $pipes = [];
    /** @var resource|null */
    private $process = null;
    private string $stdoutBuffer = '';
    private string $stderrBuffer = '';

    public function __construct(string $binaryPath)
    {
        if (!is_file($binaryPath)) {
            throw new \RuntimeException("Binario no encontrado: {$binaryPath}");
        }
        if (!is_executable($binaryPath)) {
            throw new \RuntimeException("Binario no ejecutable: {$binaryPath}");
        }
        $this->binaryPath = realpath($binaryPath) ?: $binaryPath;
    }

    public static function make(string $binaryPath): self
    {
        return new self($binaryPath);
    }

    public function args(array $args): self
    {
        $this->args = $args;
        return $this;
    }

    public function env(array $env): self
    {
        $this->env = array_merge($this->env, $env);
        return $this;
    }

    public function cwd(string $cwd): self
    {
        if (!is_dir($cwd)) {
            throw new \RuntimeException("Directorio de trabajo inválido: {$cwd}");
        }
        $this->cwd = $cwd;
        return $this;
    }

    public function timeout(float $seconds): self
    {
        $this->timeout = $seconds;
        return $this;
    }

    /**
     * Ejecuta el binario y devuelve el resultado completo.
     *
     * @param string|null $stdin Datos a enviar al stdin del proceso.
     */
    public function run(?string $stdin = null): ProcessResult
    {
        $this->start();

        if ($stdin !== null) {
            fwrite($this->pipes[0], $stdin);
        }
        fclose($this->pipes[0]);

        $this->readStreams();

        return $this->finish();
    }

    /**
     * Inicia el proceso de forma no bloqueante.
     */
    public function start(): self
    {
        $descriptors = [
            0 => ['pipe', 'r'], // stdin
            1 => ['pipe', 'w'], // stdout
            2 => ['pipe', 'w'], // stderr
        ];

        $env = array_merge($_ENV, $this->env);

        $this->process = proc_open(
            array_merge([$this->binaryPath], $this->args),
            $descriptors,
            $this->pipes,
            $this->cwd,
            $env
        );

        if (!is_resource($this->process)) {
            throw new \RuntimeException('No se pudo iniciar el proceso');
        }

        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);

        return $this;
    }

    /**
     * Envía datos al stdin del proceso en ejecución.
     */
    public function write(string $data): self
    {
        if (!isset($this->pipes[0]) || !is_resource($this->pipes[0])) {
            throw new \RuntimeException('El stdin del proceso no está disponible');
        }
        fwrite($this->pipes[0], $data);
        fflush($this->pipes[0]);
        return $this;
    }

    public function closeStdin(): void
    {
        if (isset($this->pipes[0]) && is_resource($this->pipes[0])) {
            fclose($this->pipes[0]);
        }
    }

    /**
     * Lee la salida disponible sin bloquear.
     * Devuelve ['stdout' => ..., 'stderr' => ..., 'eof' => bool].
     */
    public function poll(): array
    {
        $eof = false;
        foreach ([1, 2] as $fd) {
            if (!isset($this->pipes[$fd]) || !is_resource($this->pipes[$fd])) {
                continue;
            }
            $chunk = stream_get_contents($this->pipes[$fd]);
            if ($chunk !== false && $chunk !== '') {
                if ($fd === 1) {
                    $this->stdoutBuffer .= $chunk;
                } else {
                    $this->stderrBuffer .= $chunk;
                }
            }
            if (feof($this->pipes[$fd])) {
                $eof = true;
            }
        }
        return [
            'stdout' => $this->stdoutBuffer,
            'stderr' => $this->stderrBuffer,
            'eof'    => $eof,
        ];
    }

    /**
     * Espera a que termine el proceso respetando el timeout.
     */
    public function finish(): ProcessResult
    {
        $start = microtime(true);

        while (true) {
            $status = proc_get_status($this->process);
            $this->poll();

            if (!$status['running']) {
                // Drenar cualquier salida restante
                $this->drain();
                $exitCode = $status['exitcode'];
                $this->cleanup();
                return new ProcessResult($exitCode, $this->stdoutBuffer, $this->stderrBuffer, true);
            }

            if ($this->timeout !== null && (microtime(true) - $start) > $this->timeout) {
                $this->kill();
                $this->cleanup();
                return new ProcessResult(-1, $this->stdoutBuffer, $this->stderrBuffer, false, 'timeout');
            }

            usleep(1000);
        }
    }

    /**
     * Ejecuta un callback por cada línea que emita el proceso (streaming en tiempo real).
     */
    public function stream(callable $onLine, ?string $stdin = null): ProcessResult
    {
        $this->start();
        if ($stdin !== null) {
            $this->write($stdin);
        }
        $this->closeStdin();

        $start = microtime(true);
        $lineBuffer = '';

        while (true) {
            $status = proc_get_status($this->process);
            $chunk = stream_get_contents($this->pipes[1]);
            if ($chunk !== false && $chunk !== '') {
                $this->stdoutBuffer .= $chunk;
                $lineBuffer .= $chunk;
                while (($pos = strpos($lineBuffer, "\n")) !== false) {
                    $line = substr($lineBuffer, 0, $pos);
                    $lineBuffer = substr($lineBuffer, $pos + 1);
                    $onLine($line);
                }
            }

            $errChunk = stream_get_contents($this->pipes[2]);
            if ($errChunk !== false && $errChunk !== '') {
                $this->stderrBuffer .= $errChunk;
            }

            if (!$status['running']) {
                if ($lineBuffer !== '') {
                    $onLine($lineBuffer);
                }
                $this->drain();
                $exitCode = $status['exitcode'];
                $this->cleanup();
                return new ProcessResult($exitCode, $this->stdoutBuffer, $this->stderrBuffer, true);
            }

            if ($this->timeout !== null && (microtime(true) - $start) > $this->timeout) {
                $this->kill();
                $this->cleanup();
                return new ProcessResult(-1, $this->stdoutBuffer, $this->stderrBuffer, false, 'timeout');
            }

            usleep(1000);
        }
    }

    private function readStreams(): void
    {
        // Drenar stdout y stderr
        foreach ([1, 2] as $fd) {
            if (isset($this->pipes[$fd]) && is_resource($this->pipes[$fd])) {
                stream_set_blocking($this->pipes[$fd], true);
            }
        }
    }

    private function drain(): void
    {
        foreach ([1, 2] as $fd) {
            if (isset($this->pipes[$fd]) && is_resource($this->pipes[$fd])) {
                stream_set_blocking($this->pipes[$fd], false);
                $rest = stream_get_contents($this->pipes[$fd]);
                if ($rest !== false && $rest !== '') {
                    if ($fd === 1) {
                        $this->stdoutBuffer .= $rest;
                    } else {
                        $this->stderrBuffer .= $rest;
                    }
                }
            }
        }
    }

    public function kill(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, 9);
        }
    }

    private function cleanup(): void
    {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        $this->pipes = [];
        if (is_resource($this->process)) {
            proc_close($this->process);
        }
        $this->process = null;
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}