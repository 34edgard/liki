<?php
namespace Liki\Consola;

class FlorsHttp
{
    /**
     * Petición GET. Devuelve ['status'=>int, 'headers'=>array, 'body'=>string] o null si falla.
     */
    public static function get(string $url, array $headers = [], ?string $destino = null): ?array
    {
        $timeout = defined('FLORS_HTTP_TIMEOUT') ? FLORS_HTTP_TIMEOUT : 30;
        
        $opts = [
            'http' => [
                'method'          => 'GET',
                'timeout'         => $timeout,
                'ignore_errors'   => true,   // capturamos también 404/500
                'follow_location' => 1,
                'max_redirects'   => 5,
                'header'          => array_merge([
                    'User-Agent: Flors-Package-Manager/1.0',
                    'Accept: application/json',
                ], $headers),
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ];
        
        $ctx = stream_context_create($opts);
        
        if ($destino !== null) {
            // Descarga a archivo (ZIPs)
            $tmp = $destino . '.part';
            $ok = @copy($url, $tmp, $ctx);
            if (!$ok || !file_exists($tmp) || filesize($tmp) === 0) {
                @unlink($tmp);
                return null;
            }
            rename($tmp, $destino);
            // Los headers no son accesibles con copy() en modo archivo;
            // para descargas binarias solo nos importa el éxito.
            return ['status' => 200, 'headers' => [], 'body' => '', 'archivo' => $destino];
        }
        
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return null;
        }
        
        $status = 0;
        $respHeaders = [];
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
                $status = (int)$m[1];
            } elseif (str_contains($h, ':')) {
                [$k, $v] = explode(':', $h, 2);
                $respHeaders[strtolower(trim($k))] = trim($v);
            }
        }
        
        return ['status' => $status, 'headers' => $respHeaders, 'body' => $body];
    }
    
    /**
     * GET + json_decode. Devuelve array o null.
     */
    public static function getJson(string $url): ?array
    {
        $resp = self::get($url, ['Accept: application/json']);
        if (!$resp || $resp['status'] < 200 || $resp['status'] >= 300) {
            return null;
        }
        $data = json_decode($resp['body'], true);
        return is_array($data) ? $data : null;
    }
}
