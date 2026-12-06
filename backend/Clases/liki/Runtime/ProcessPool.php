<?php

declare(strict_types=1);

namespace App\Runtime;

/**
 * Ejecuta múltiples binarios en paralelo y recolecta resultados.
 */
final class ProcessPool
{
    /** @var ProcessRunner[] */
    private array $runners = [];
    /** @var ProcessResult[] */
    private array $results = [];

    public function add(string $key, ProcessRunner $runner): self
    {
        $this->runners[$key] = $runner;
        $runner->start();
        return $this;
    }

    /**
     * @return array<string, ProcessResult>
     */
    public function wait(): array
    {
        foreach ($this->runners as $key => $runner) {
            $this->results[$key] = $runner->finish();
        }
        return $this->results;
    }
}