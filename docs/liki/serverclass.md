

## Ejemplos de uso

```php
<?php

// Antes:
// $ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
// $host  = $_SERVER['HTTP_HOST'];
// $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

// Ahora:
$ip     = Server::ip();
$host   = Server::host();
$secure = Server::isSecure();
$url    = Server::url();
$method = Server::method();
$isAjax = Server::isAjax();

// Acceso genérico con fallback
$custom = Server::get('MY_CUSTOM_VAR', 'default');

// ¿Existe una clave?
if (Server::has('HTTP_AUTHORIZATION')) {
    $token = Server::get('HTTP_AUTHORIZATION');
}
```

## Ventajas del enfoque

| Ventaja | Descripción |
|---|---|
| **Testeable** | Puedes inyectar datos falsos con `Server::init([...])`. |
| **Seguro** | Valores por defecto evitan warnings/notices de claves inexistentes. |
| **Legible** | `Server::isSecure()` es más claro que comprobar `$_SERVER['HTTPS']`. |
| **Centralizado** | Toda la lógica de proxies, HTTPS, IP real en un solo lugar. |
| **Tipado** | Retornos con tipos (`string`, `bool`, `int`) gracias a `declare(strict_types=1)`. |

### Ejemplo en tests

```php
Server::init([
    'REQUEST_METHOD' => 'POST',
    'HTTP_HOST'      => 'test.local',
    'REMOTE_ADDR'    => '127.0.0.1',
    'HTTPS'          => 'on',
]);

assert(Server::method() === 'POST');
assert(Server::isSecure() === true);
assert(Server::host() === 'test.local');

Server::reset();
```

