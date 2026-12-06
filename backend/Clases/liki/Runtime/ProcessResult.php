<?php

declare(strict_types=1);

namespace Liki\Runtime;

final class ProcessResult
{
    public function __construct(
        public  int $exitCode,
        public  string $stdout,
        public  string $stderr,
        public  bool $completed,
        public  ?string $error = null
    ) {}

    public function success(): bool
    {
        return $this->completed && $this->exitCode === 0;
    }

    public function failed(): bool
    {
        return !$this->success();
    }

    /**
     * Decodifica stdout como JSON.
     */
    public function json(bool $assoc = true): mixed
    {
        $data = json_decode($this->stdout, $assoc);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('La salida no es JSON válido: ' . json_last_error_msg());
        }
        return $data;
    }

    /**
     * Devuelve stdout como array de líneas.
     */
    public function lines(): array
    {
        return array_values(array_filter(explode("\n", trim($this->stdout)), fn($l) => $l !== ''));
    }

    public function __toString(): string
    {
        return $this->stdout;
    }
}