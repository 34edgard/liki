<?php
namespace Liki\KitPHP;
use Liki\KitPHP\Http;
use RuntimeException;
use Liki\KitPHP\HttpClientException;

class HttpClient
{
    private Http $http;

    private array $defaultHeaders = ['Accept: application/json'];
    private array $queryParams = [];
    private array $formData = [];
    private ?array $jsonData = null;
    private int $timeout = 30;
    private int $maxRetries = 2;
    private int $retryDelayMs = 300;
    private array $retryableStatuses = [408, 429, 500, 502, 503, 504];
    private array $retryableMethods = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'];

    private ?string $baseUrl = null;
    private ?string $token = null;
    private ?string $basicAuth = null;

    private $logger = null;
    private $onRequest = null;
    private $onResponse = null;

    public function __construct(?string $baseUrl = null, int $timeout = 30)
    {
        $this->baseUrl = $baseUrl ? rtrim($baseUrl, '/') : null;
        $this->timeout = $timeout;
        $this->http = new Http();
    }

    // ---------- Configuración ----------

    public function setBaseUrl(string $baseUrl): self
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        return $this;
    }

    public function setTimeout(int $seconds): self
    {
        $this->timeout = max(1, $seconds);
        return $this;
    }

    public function setMaxRetries(int $retries, int $delayMs = 300): self
    {
        $this->maxRetries = max(0, $retries);
        $this->retryDelayMs = max(0, $delayMs);
        return $this;
    }

    public function setRetryableStatuses(array $statuses): self
    {
        $this->retryableStatuses = $statuses;
        return $this;
    }

    public function setRetryableMethods(array $methods): self
    {
        $this->retryableMethods = array_map('strtoupper', $methods);
        return $this;
    }

    public function withHeaders(array $headers): self
    {
        $this->defaultHeaders = array_values(array_unique(array_merge($this->defaultHeaders, $headers)));
        return $this;
    }

    public function withToken(string $token): self
    {
        $this->token = $token;
        $this->basicAuth = null;
        return $this;
    }

    public function withBasicAuth(string $user, string $pass): self
    {
        $this->basicAuth = base64_encode("{$user}:{$pass}");
        $this->token = null;
        return $this;
    }

    public function withQuery(array $params): self
    {
        $this->queryParams = array_merge($this->queryParams, $params);
        return $this;
    }

    public function withForm(array $data): self
    {
        $this->formData = array_merge($this->formData, $data);
        return $this;
    }

    public function withJson(array $data): self
    {
        $this->jsonData = $data;
        return $this;
    }

    public function withLogger(callable $logger): self
    {
        $this->logger = $logger;
        return $this;
    }

    public function onRequest(callable $cb): self
    {
        $this->onRequest = $cb;
        return $this;
    }

    public function onResponse(callable $cb): self
    {
        $this->onResponse = $cb;
        return $this;
    }

    // ---------- Utilidades ----------

    private function buildUrl(string $path): string
    {
        if ($this->baseUrl && !preg_match('#^https?://#i', $path)) {
            $path = $this->baseUrl . '/' . ltrim($path, '/');
        }
        if (!empty($this->queryParams)) {
            $path .= (str_contains($path, '?') ? '&' : '?') . http_build_query($this->queryParams);
        }
        return $path;
    }

    private function log(string $msg, array $ctx = []): void
    {
        if ($this->logger) {
            ($this->logger)($msg, $ctx);
        }
    }

    private function prepare(): void
    {
        
        
        $this->http = new Http();
        foreach ($this->defaultHeaders as $h) {
            $this->http->setHeader($h);
        }
        if ($this->token) {
            $this->http->setToken($this->token);
        } elseif ($this->basicAuth) {
            $this->http->setHeader("Authorization: Basic {$this->basicAuth}");
        }
    }

    private function resetRequestState(): void
    {
        $this->queryParams = [];
        $this->formData = [];
        $this->jsonData = null;
        $this->defaultHeaders = ['Accept: application/json'];
        $this->token = null;
        $this->basicAuth = null;
        $this->http = new Http();
    }

    // ---------- Núcleo ----------

    /**
     * Ejecuta una petición con reintentos y manejo de errores.
     *
     * @param string $method
     * @param string $path
     * @param array|null $payload     Datos a enviar (form o json)
     * @param bool $asJson            true => JSON, false => form-urlencoded
     * @param bool $throwOnError      Lanzar excepción si status != 2xx
     * @return array{ok:bool,codigo:int,datos:mixed,error?:string,intentos:int}
     */
    public function send(
        string $method,
        string $path,
        ?array $payload = null,
        bool $asJson = true,
        bool $throwOnError = true
    ): array {
        $method = strtoupper($method);
        $url = $this->buildUrl($path);

        // Determinar payload final
        if ($payload === null) {
            if ($this->jsonData !== null) {
                $payload = $this->jsonData;
                $asJson = true;
            } elseif (!empty($this->formData)) {
                $payload = $this->formData;
                $asJson = false;
            }
        }

        $this->prepare();

        if ($payload !== null && !$asJson) {
             $this->http->setHeader('Content-Type: application/x-www-form-urlencoded'); 
            $this->http->asForm(true); 
            }
         
        if ($this->onRequest) {
            ($this->onRequest)($method, $url, $payload);
        }

        $attempt = 0;
        $lastResponse = null;

        while ($attempt <= $this->maxRetries) {
            $attempt++;

            $this->log("HTTP {$method} {$url}", ['intento' => $attempt, 'payload' => $payload]);

            $respuesta = $this->http->request($method, $url, $payload);

            $this->log("HTTP respuesta", [
                'codigo' => $respuesta['codigo'] ?? 0,
                'ok'     => $respuesta['ok'] ?? false,
            ]);

            if ($this->onResponse) {
                ($this->onResponse)($respuesta);
            }

            $lastResponse = $respuesta;

            if (!empty($respuesta['ok'])) {
                $this->resetRequestState();
                return array_merge($respuesta, ['intentos' => $attempt]);
            }

            $codigo = $respuesta['codigo'] ?? 0;
            $puedeReintentar = in_array($method, $this->retryableMethods, true)
                && in_array($codigo, $this->retryableStatuses, true)
                && $attempt <= $this->maxRetries;

            if (!$puedeReintentar) {
                break;
            }

            $delay = $this->retryDelayMs * (2 ** ($attempt - 1));
            $this->log("Reintentando en {$delay}ms", ['codigo' => $codigo]);
            usleep($delay * 1000);
        }

        $this->resetRequestState();

        $mensaje = $lastResponse['error']
            ?? "HTTP {$method} {$url} falló con código {$lastResponse['codigo']}";

        if ($throwOnError) {
            throw new HttpClientException($mensaje, $lastResponse['codigo'] ?? 0, $lastResponse);
        }

        return array_merge($lastResponse, ['intentos' => $attempt]);
    }

    

    // ---------- Atajos REST ----------

    public function get(string $path, array $query = [], bool $throw = true): array
    {
        if (!empty($query)) $this->withQuery($query);
        return $this->send('GET', $path, null, true, $throw);
    }

    public function delete(string $path, array $query = [], bool $throw = true): array
    {
        if (!empty($query)) $this->withQuery($query);
        return $this->send('DELETE', $path, null, true, $throw);
    }

    public function post(string $path, array $data = [], bool $asJson = true, bool $throw = true): array
    {
        return $this->send('POST', $path, $data, $asJson, $throw);
    }

    public function put(string $path, array $data = [], bool $asJson = true, bool $throw = true): array
    {
        return $this->send('PUT', $path, $data, $asJson, $throw);
    }

    public function patch(string $path, array $data = [], bool $asJson = true, bool $throw = true): array
    {
        return $this->send('PATCH', $path, $data, $asJson, $throw);
    }

    // Helpers semánticos
    public function postJson(string $path, array $data = [], bool $throw = true): array
    {
        return $this->post($path, $data, true, $throw);
    }

    public function postForm(string $path, array $data = [], bool $throw = true): array
    {
        return $this->post($path, $data, false, $throw);
    }

    public function putJson(string $path, array $data = [], bool $throw = true): array
    {
        return $this->put($path, $data, true, $throw);
    }

    public function patchJson(string $path, array $data = [], bool $throw = true): array
    {
        return $this->patch($path, $data, true, $throw);
    }

    // ---------- Conveniencia ----------

    /**
     * Crea una copia independiente con la misma config base.
     * Útil para concurrencia o peticiones aisladas.
     */
    public function fork(): self
    {
        $clone = new self($this->baseUrl, $this->timeout);
        $clone->maxRetries = $this->maxRetries;
        $clone->retryDelayMs = $this->retryDelayMs;
        $clone->retryableStatuses = $this->retryableStatuses;
        $clone->retryableMethods = $this->retryableMethods;
        $clone->logger = $this->logger;
        $clone->onRequest = $this->onRequest;
        $clone->onResponse = $this->onResponse;
        return $clone;
    }
}