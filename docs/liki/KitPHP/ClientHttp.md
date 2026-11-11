# Cliente HTTP Robusto (Capa de Abstracción)


- Reintentos con backoff exponencial
- Timeouts configurables por instancia
- Manejo estructurado de errores y excepciones
- Query params, form-data y JSON
- Autenticación Bearer y Básica
- Logging opcional de peticiones
- Interceptores simples (before/after)
- Encadenamiento fluido
- Métodos REST comunes (get, post, put, patch, delete) + `getJson`, `postJson`, etc.


## Ejemplo de uso

```php
use Liki\KitPHP\HttpClient;
use Liki\KitPHP\HttpClientException;

$client = (new HttpClient('https://api.ejemplo.com', 15))
    ->withToken('abc123')
    ->setMaxRetries(3, 500)
    ->withLogger(function ($msg, $ctx) {
        error_log($msg . ' ' . json_encode($ctx));
    });

try {
    // GET con query params
    $res = $client->get('/users', ['page' => 2, 'limit' => 20]);

    // POST JSON
    $res = $client->postJson('/users', ['name' => 'Ana', 'email' => 'ana@x.com']);

    // PUT
    $client->putJson('/users/1', ['name' => 'Ana María']);

    // DELETE
    $client->delete('/users/1');

    // Sin lanzar excepción, recibiendo el array completo
    $res = $client->get('/health', [], false);
    if (!$res['ok']) {
        // manejar
    }

    // Petición totalmente aislada
    $otro = $client->fork()->withBasicAuth('user', 'pass');
    $otro->get('/private');

} catch (HttpClientException $e) {
    echo "Error {$e->getStatusCode()}: {$e->getMessage()}\n";
    print_r($e->getResponse());
}
```

---

## Resumen de mejoras frente a `Http`

| Característica | `Http` | `HttpClient` |
|---|---|---|
| Reintentos con backoff | ❌ | ✅ |
| Timeout configurable | fijo 30s | ✅ por instancia |
| Query params | ❌ | ✅ |
| Form vs JSON | solo JSON | ✅ (con parche) |
| Bearer / Basic auth | solo Bearer | ✅ ambos |
| Excepciones tipadas | ❌ | ✅ `HttpClientException` |
| Logging | ❌ | ✅ callable |
| Interceptores | ❌ | ✅ onRequest/onResponse |
| Base URL | ❌ | ✅ |
| Reintentos solo en métodos idempotentes | ❌ | ✅ |
| Estado aislado por request | ❌ | ✅ `resetRequestState()` |
| Fork de configuración | ❌ | ✅ |

