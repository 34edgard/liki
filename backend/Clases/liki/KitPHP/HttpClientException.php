<?php
namespace Liki\KitPHP;
use Liki\KitPHP\Http;
use RuntimeException;

class HttpClientException extends RuntimeException
{
    protected array $response = [];
    protected int $statusCode = 0;

    public function __construct(string $message, int $statusCode = 0, array $response = [])
    {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
        $this->response = $response;
    }

    public function getStatusCode(): int { return $this->statusCode; }
    public function getResponse(): array { return $this->response; }
}
