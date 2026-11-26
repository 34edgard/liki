<?php
namespace Liki\Consola;

use Liki\KitPHP\HttpClient;

class Ai {
    private static function client(): HttpClient {
        $c = new HttpClient(getenv('AI_BASE_URL') ?: 'http://localhost:11434/v1', 120);
        if ($key = getenv('AI_API_KEY')) $c->withToken($key);
        return $c;
    }

    private static function chat(string $prompt, string $system = ''): string {
        $messages = [];
        if ($system) $messages[] = ['role' => 'system', 'content' => $system];
        $messages[] = ['role' => 'user', 'content' => $prompt];

        $r = self::client()->postJson('/chat/completions', [
            'model'    => getenv('AI_MODEL') ?: 'qwen2.5-coder',
            'messages' => $messages,
        ]);
        return $r['datos']['choices'][0]['message']['content'] ?? '(sin respuesta)';
    }

    // php consol.php ai:ask "pregunta..."
    public static function ask(string $prompt = '', array $extras = []) {
        echo self::chat(implode(' ', array_filter([$prompt, ...$extras]))) . "\n";
    }

    // php consol.php ai:explain backend/Clases/liki/Modelo.php
    public static function explain(string $file = '') {
        if (!is_file($file)) { echo "Archivo no encontrado: $file\n"; return; }
        echo self::chat(
            "Explica qué hace este código PHP:\n\n" . file_get_contents($file),
            'Eres un experto en PHP. Responde en español, conciso.'
        ) . "\n";
    }

    // php consol.php ai:gen modelo Usuario "nombre,email,edad:int"
    public static function gen(string $tipo = '', string $nombre = '', array $extras = []) {
        $spec = implode(' ', $extras);
        $code = self::chat(
            "Genera un $tipo llamado $nombre para el framework Liki. Detalles: $spec. Devuelve SOLO código PHP.",
            'Generas código para Liki, un framework PHP con clases en backend/Clases.'
        );
        // extraer bloque ```php ... ``` si viene envuelto
        if (preg_match('/```(?:php)?\s*(.*?)```/s', $code, $m)) $code = $m[1];
        echo $code . "\n";
    }
}