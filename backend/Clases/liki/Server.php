<?php
namespace Liki;
declare(strict_types=1);

class Server
{
    /**
     * Datos cacheados del servidor.
     */
    private static ?array $data = null;

    /**
     * Inicializa la clase con los datos de $_SERVER.
     * Útil para testing o para inyectar datos manualmente.
     */
    public static function init(?array $data = null): void
    {
        self::$data = $data ?? $_SERVER;
    }

    /**
     * Obtiene los datos del servidor (inicializa si es necesario).
     */
    private static function data(): array
    {
        if (self::$data === null) {
            self::$data = $_SERVER;
        }
        return self::$data;
    }

    /**
     * Obtiene una clave específica de $_SERVER con valor por defecto.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return self::data()[$key] ?? $default;
    }

    /**
     * Verifica si una clave existe.
     */
    public static function has(string $key): bool
    {
        return isset(self::data()[$key]);
    }

    // -------------------------------------------------------
    // Métodos específicos para valores comunes
    // -------------------------------------------------------

    /**
     * Nombre del host (ej: www.ejemplo.com).
     */
    public static function host(): string
    {
        return (string) self::get('HTTP_HOST', 'localhost');
    }

    /**
     * Nombre del servidor.
     */
    public static function name(): string
    {
        return (string) self::get('SERVER_NAME', 'localhost');
    }

    /**
     * Dirección IP del cliente.
     */
    public static function ip(): string
    {
        return (string) self::get('REMOTE_ADDR', '0.0.0.0');
    }

    /**
     * Dirección IP real considerando proxies (Cloudflare, etc.).
     */
    public static function realIp(): string
    {
        $headers = [
            'HTTP_CF_CONNECTING_IP',  // Cloudflare
            'HTTP_X_FORWARDED_FOR',   // Proxy estándar
            'HTTP_X_REAL_IP',         // Nginx
            'REMOTE_ADDR',            // Fallback
        ];

        foreach ($headers as $header) {
            $value = self::get($header);
            if ($value) {
                // X-Forwarded-For puede tener múltiples IPs: "ip1, ip2"
                $ip = trim(explode(',', (string) $value)[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
    }

    /**
     * Puerto del servidor.
     */
    public static function port(): int
    {
        return (int) self::get('SERVER_PORT', 80);
    }

    /**
     * Protocolo (http o https).
     */
    public static function protocol(): string
    {
        $https = self::get('HTTPS');
        if (!empty($https) && $https !== 'off') {
            return 'https';
        }

        // Detectar tras proxy
        $forwarded = self::get('HTTP_X_FORWARDED_PROTO');
        if ($forwarded && strtolower((string) $forwarded) === 'https') {
            return 'https';
        }

        return 'http';
    }

    /**
     * Verifica si la conexión es segura (HTTPS).
     */
    public static function isSecure(): bool
    {
        return self::protocol() === 'https';
    }

    /**
     * Método HTTP (GET, POST, PUT, etc.).
     */
    public static function method(): string
    {
        return strtoupper((string) self::get('REQUEST_METHOD', 'GET'));
    }

    /**
     * URI solicitada (ej: /productos/123?foo=bar).
     */
    public static function uri(): string
    {
        return (string) self::get('REQUEST_URI', '/');
    }

    /**
     * Ruta sin query string.
     */
    public static function path(): string
    {
        $uri = self::uri();
        return strtok($uri, '?') ?: '/';
    }

    /**
     * Query string completa (sin el '?').
     */
    public static function queryString(): string
    {
        return (string) self::get('QUERY_STRING', '');
    }

    /**
     * URL completa actual.
     */
    public static function url(): string
    {
        return self::protocol() . '://' . self::host() . self::uri();
    }

    /**
     * URL base (protocolo + host).
     */
    public static function baseUrl(): string
    {
        return self::protocol() . '://' . self::host();
    }

    /**
     * User-Agent del cliente.
     */
    public static function userAgent(): string
    {
        return (string) self::get('HTTP_USER_AGENT', '');
    }

    /**
     * Referer (página de origen).
     */
    public static function referer(): ?string
    {
        return self::get('HTTP_REFERER');
    }

    /**
     * Script en ejecución (ej: /index.php).
     */
    public static function script(): string
    {
        return (string) self::get('SCRIPT_NAME', '');
    }

    /**
     * Ruta del sistema de archivos al script actual.
     */
    public static function scriptFile(): string
    {
        return (string) self::get('SCRIPT_FILENAME', '');
    }

    /**
     * Software del servidor (ej: Apache/2.4).
     */
    public static function software(): string
    {
        return (string) self::get('SERVER_SOFTWARE', '');
    }

    /**
     * Timestamp de la petición.
     */
    public static function requestTime(): int
    {
        return (int) self::get('REQUEST_TIME', time());
    }

    /**
     * Timestamp en formato float (microsegundos).
     */
    public static function requestTimeFloat(): float
    {
        return (float) self::get('REQUEST_TIME_FLOAT', microtime(true));
    }

    /**
     * Detecta si la petición es AJAX.
     */
    public static function isAjax(): bool
    {
        return strtolower((string) self::get('HTTP_X_REQUESTED_WITH', '')) === 'xmlhttprequest';
    }

    /**
     * Devuelve todos los datos del servidor.
     */
    public static function all(): array
    {
        return self::data();
    }

    /**
     * Resetea la caché (útil en testing).
     */
    public static function reset(): void
    {
        self::$data = null;
    }
}
