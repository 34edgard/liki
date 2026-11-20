<?php

namespace Liki\Tools;
use Liki\Database\File;
use Liki\Routing\Ruta;    

/**
 * CodeEditor - Mini editor de código estilo VSCode
 * Uso: $editor = new CodeEditor($workspace, $pluginsDir);
 *      $editor->registrarRutas();
 */

class CodeEditor
{
    /* ============================================================
     * CONSTANTES GLOBALES DE CONFIGURACIÓN
     * (modificar solo estas para personalizar sin tocar la lógica)
     * ============================================================ */
    const VERSION            = '1.0.0';
    const MAX_FILE_SIZE      = 2097152;       // 2 MB
    const ALLOWED_EXTENSIONS = [
        'php','js','ts','json','html','htm','css','scss','sass','less',
        'md','txt','xml','yml','yaml','sql','py','rb','go','rs','java',
        'c','cpp','h','hpp','sh','env','ini','conf','log','twig','vue','jsx','tsx'
    ];
    const PROTECTED_FILES    = ['.htaccess', 'php.ini', '.env'];
    const THEME              = 'vs-dark';      // 'vs-dark' | 'light' | 'hc-black'
    const FONT_SIZE          = 14;
    const TAB_SIZE           = 4;
    const AUTO_SAVE          = false;
    const SHOW_MINIMAP       = true;
    const WORD_WRAP          = 'off';          // 'on' | 'off' | 'wordWrapColumn'
    const LINE_NUMBERS       = 'on';           // 'on' | 'off' | 'relative'
    const ENABLE_PLUGINS     = true;
    const PLUGIN_HOOKS       = [
        'before_save'  => true,
        'after_save'   => true,
        'on_open'      => true,
        'toolbar_extra'=> true,
    ];
    const MAX_HISTORY        = 30;             // archivos recientes

    /* ============================================================
     * PROPIEDADES
     * ============================================================ */
    private string $workspace;
    private string $pluginsDir;
    private array  $plugins = [];
    private array  $hooks   = [];

    /* ============================================================
     * CONSTRUCTOR
     * ============================================================ */
    public function __construct(string $workspace, string $pluginsDir)
    {
        $this->workspace  = rtrim(realpath($workspace) ?: $workspace, '/');
        $this->pluginsDir = rtrim(realpath($pluginsDir) ?: $pluginsDir, '/');

        if (!is_dir($this->workspace)) {
            @mkdir($this->workspace, 0755, true);
        }
        if (self::ENABLE_PLUGINS && !is_dir($this->pluginsDir)) {
            @mkdir($this->pluginsDir, 0755, true);
        }

        if (self::ENABLE_PLUGINS) {
            $this->cargarPlugins();
        }
    }

    /* ============================================================
     * REGISTRO DE RUTAS (Ruta::get/post/put/delete)
     * ============================================================ */
    public function registrarRutas(string $base = '/editor'): void
    {
        // Página principal
        Ruta::get($base, function () {
            echo $this->renderApp();
        });

        // Listado de archivos (árbol)
        Ruta::get($base . '/files', function () {
            $this->json($this->listarArchivos($this->workspace));
        });

        // Leer archivo
        Ruta::get($base . '/file/{path}', function ($p) {
            $this->json($this->leerArchivo($p['path']));
        });

        // Guardar archivo (POST)
        Ruta::post($base . '/file/{path}', function ($p) {
            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $this->json($this->guardarArchivo($p['path'], $body['content'] ?? ''));
        });

        // Guardar archivo (PUT, alias)
        Ruta::put($base . '/file/{path}', function ($p) {
            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $this->json($this->guardarArchivo($p['path'], $body['content'] ?? ''));
        });

        // Crear archivo / carpeta
        Ruta::post($base . '/create', function () {
            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $this->json($this->crear($body['path'] ?? '', $body['type'] ?? 'file'));
        });

        // Renombrar
        Ruta::post($base . '/rename', function () {
            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $this->json($this->renombrar($body['from'] ?? '', $body['to'] ?? ''));
        });

        // Eliminar (DELETE)
        Ruta::delete($base . '/delete/{path}', function ($p) {
            $this->json($this->eliminar($p['path']));
        });

        // Plugins: listar
        Ruta::get($base . '/plugins', function () {
            $this->json($this->listarPlugins());
        });

        // Plugins: ejecutar hook (POST)
        Ruta::post($base . '/plugin/{name}/{hook}', function ($p) {
            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $this->json($this->ejecutarPlugin($p['name'], $p['hook'], $body));
        });

        // Render de fragmento HTMX (árbol parcial)
        Ruta::get($base . '/tree', function () {
            header('Content-Type: text/html; charset=utf-8');
            echo $this->renderTree($this->listarArchivos($this->workspace));
        });
    }

    /* ============================================================
     * OPERACIONES DE FICHEROS
     * ============================================================ */
    private function sanearRuta(string $rel): string
    {
        $rel = str_replace(['\\', "\0"], ['/', ''], $rel);
        $rel = ltrim($rel, '/');
        $full = realpath($this->workspace . '/' . $rel);

        // Prevención de path traversal
        if ($full === false || strpos($full, $this->workspace) !== 0) {
            $full = $this->workspace . '/' . $rel;
        }
        $real = realpath(dirname($full));
        if ($real === false || strpos($real, $this->workspace) !== 0) {
            throw new RuntimeException('Ruta no permitida');
        }
        return $full;
    }

    private function extValida(string $file): bool
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        return in_array($ext, self::ALLOWED_EXTENSIONS, true);
    }

    public function listarArchivos(string $dir, int $depth = 0): array
    {
        if ($depth > 12) return [];
        $items = [];
        $scan = @scandir($dir) ?: [];
        foreach ($scan as $f) {
            if ($f === '.' || $f === '..' || $f === '.git' || $f === 'node_modules') continue;
            $full = $dir . '/' . $f;
            $rel  = ltrim(str_replace($this->workspace, '', $full), '/');
            if (is_dir($full)) {
                $items[] = [
                    'type'   => 'dir',
                    'name'   => $f,
                    'path'   => $rel,
                    'children' => $this->listarArchivos($full, $depth + 1),
                ];
            } else {
                if (!$this->extValida($f)) continue;
                $items[] = [
                    'type' => 'file',
                    'name' => $f,
                    'path' => $rel,
                    'size' => filesize($full),
                    'mtime'=> filemtime($full),
                ];
            }
        }
        usort($items, fn($a,$b) =>
            $a['type'] === $b['type']
                ? strcasecmp($a['name'], $b['name'])
                : ($a['type'] === 'dir' ? -1 : 1)
        );
        return $items;
    }

    public function leerArchivo(string $rel): array
    {
        try {
            $full = $this->sanearRuta($rel);
            if (!is_file($full)) return ['ok' => false, 'error' => 'No existe'];
            if (filesize($full) > self::MAX_FILE_SIZE) {
                return ['ok' => false, 'error' => 'Archivo demasiado grande'];
            }
            $content = file_get_contents($full);
            $this->dispararHook('on_open', ['path' => $rel, 'content' => $content]);
            return [
                'ok'      => true,
                'path'    => $rel,
                'content' => $content,
                'ext'     => strtolower(pathinfo($full, PATHINFO_EXTENSION)),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function guardarArchivo(string $rel, string $content): array
    {
        try {
            $full = $this->sanearRuta($rel);
            if (in_array(basename($full), self::PROTECTED_FILES, true)) {
                return ['ok' => false, 'error' => 'Archivo protegido'];
            }
            if (strlen($content) > self::MAX_FILE_SIZE) {
                return ['ok' => false, 'error' => 'Contenido excede el máximo'];
            }
            $res = $this->dispararHook('before_save', ['path' => $rel, 'content' => $content]);
            if (isset($res['cancel']) && $res['cancel'] === true) {
                return ['ok' => false, 'error' => 'Guardado cancelado por plugin'];
            }
            file_put_contents($full, $content, LOCK_EX);
            $this->dispararHook('after_save', ['path' => $rel, 'content' => $content]);
            return ['ok' => true, 'path' => $rel, 'bytes' => strlen($content)];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function crear(string $rel, string $type = 'file'): array
    {
        try {
            $full = $this->sanearRuta($rel);
            if (file_exists($full)) return ['ok' => false, 'error' => 'Ya existe'];
            if ($type === 'dir') {
                mkdir($full, 0755, true);
            } else {
                if (!$this->extValida($full)) return ['ok' => false, 'error' => 'Extensión no permitida'];
                @mkdir(dirname($full), 0755, true);
                file_put_contents($full, '');
            }
            return ['ok' => true, 'path' => $rel];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function renombrar(string $from, string $to): array
    {
        try {
            $a = $this->sanearRuta($from);
            $b = $this->sanearRuta($to);
            if (!file_exists($a)) return ['ok' => false, 'error' => 'Origen no existe'];
            if (file_exists($b))  return ['ok' => false, 'error' => 'Destino ya existe'];
            rename($a, $b);
            return ['ok' => true, 'from' => $from, 'to' => $to];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function eliminar(string $rel): array
    {
        try {
            $full = $this->sanearRuta($rel);
            if (!file_exists($full)) return ['ok' => false, 'error' => 'No existe'];
            if (in_array(basename($full), self::PROTECTED_FILES, true)) {
                return ['ok' => false, 'error' => 'Archivo protegido'];
            }
            $this->rmrf($full);
            return ['ok' => true, 'path' => $rel];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function rmrf(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) as $f) {
                if ($f === '.' || $f === '..') continue;
                $this->rmrf($path . '/' . $f);
            }
            rmdir($path);
        } else {
            unlink($path);
        }
    }

    /* ============================================================
     * SISTEMA DE PLUGINS
     * ============================================================ */
    private function cargarPlugins(): void
    {
        foreach (File::glob($this->pluginsDir . '/*.php') as $file) {
            $name = basename($file, '.php');
            require_once $file;
            $class = 'EditorPlugin_' . $name;
            if (class_exists($class)) {
                $this->plugins[$name] = new $class();
                // Registrar hooks del plugin
                if (method_exists($this->plugins[$name], 'hooks')) {
                    foreach ($this->plugins[$name]->hooks() as $h) {
                        $this->hooks[$h][] = $name;
                    }
                }
            }
        }
    }

    private function dispararHook(string $hook, array $data): array
    {
        $result = [];
        foreach ($this->hooks[$hook] ?? [] as $plugin) {
            if (method_exists($this->plugins[$plugin], $hook)) {
                $r = $this->plugins[$plugin]->$hook($data);
                if (is_array($r)) $result = array_merge($result, $r);
            }
        }
        return $result;
    }

    public function ejecutarPlugin(string $name, string $hook, array $data): array
    {
        if (!isset($this->plugins[$name])) {
            return ['ok' => false, 'error' => 'Plugin no encontrado'];
        }
        if (!method_exists($this->plugins[$name], $hook)) {
            return ['ok' => false, 'error' => 'Hook no existe'];
        }
        try {
            $res = $this->plugins[$name]->$hook($data);
            return ['ok' => true, 'result' => $res];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function listarPlugins(): array
    {
        $out = [];
        foreach ($this->plugins as $name => $p) {
            $out[] = [
                'name'  => $name,
                'class' => get_class($p),
                'meta'  => method_exists($p, 'meta') ? $p->meta() : [],
            ];
        }
        return ['ok' => true, 'plugins' => $out];
    }

    /* ============================================================
     * RENDERIZADO
     * ============================================================ */
    public function renderApp(): string
    {
        $cfg = [
            'theme'       => self::THEME,
            'fontSize'    => self::FONT_SIZE,
            'tabSize'     => self::TAB_SIZE,
            'autoSave'    => self::AUTO_SAVE,
            'minimap'     => self::SHOW_MINIMAP,
            'wordWrap'    => self::WORD_WRAP,
            'lineNumbers' => self::LINE_NUMBERS,
            'base'        => '/editor',
            'version'     => self::VERSION,
            'plugins'     => array_keys($this->plugins),
            'extraToolbar'=> $this->renderToolbarExtra(),
        ];
        $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
     //   $css  = file_get_contents(__DIR__ . '/assets/editor.css');
     //   $js   = file_get_contents(__DIR__ . '/assets/editor.js');

        return <<<HTML
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Code Editor v{$cfg['version']}</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="/editor/css" rel="stylesheet" >
<style>{css}</style>
<script src="https://unpkg.com/htmx.org@1.9.12"></script>
<script src="https://cdn.jsdelivr.net/npm/monaco-editor@0.49.0/min/vs/loader.js"></script>
</head>
<body class="ce-body">
<div id="ce-app" data-cfg='{$json}'>
  <aside id="ce-sidebar">
    <div class="ce-sidebar-header">
      <span>EXPLORADOR</span>
      <div class="btn-group btn-group-sm">
        <button class="btn btn-outline-light" title="Nuevo archivo" onclick="CE.newFile()"><i class="bi bi-file-earmark-plus"></i></button>
        <button class="btn btn-outline-light" title="Nueva carpeta" onclick="CE.newFolder()"><i class="bi bi-folder-plus"></i></button>
        <button class="btn btn-outline-light" title="Recargar" hx-get="/editor/tree" hx-target="#ce-tree"><i class="bi bi-arrow-clockwise"></i></button>
      </div>
    </div>
    <div id="ce-tree" hx-get="/editor/tree" hx-trigger="load" hx-swap="innerHTML"></div>
    <div class="ce-plugins">
      <div class="ce-sidebar-header mt-2"><span>PLUGINS</span></div>
      <div id="ce-plugins-list" hx-get="/editor/plugins" hx-trigger="load" hx-swap="innerHTML"></div>
    </div>
  </aside>
  <main id="ce-main">
    <div id="ce-tabs" class="ce-tabs"></div>
    <div id="ce-toolbar" class="ce-toolbar">
      <button class="btn btn-sm btn-primary" onclick="CE.save()"><i class="bi bi-save"></i> Guardar</button>
      <button class="btn btn-sm btn-secondary" onclick="CE.format()"><i class="bi bi-braces"></i> Formatear</button>
      <button class="btn btn-sm btn-secondary" onclick="CE.find()"><i class="bi bi-search"></i> Buscar</button>
      <span class="ms-auto small text-muted" id="ce-status">Listo</span>
      {$cfg['extraToolbar']}
    </div>
    <div id="ce-editor"></div>
  </main>
</div>
<script>window.CE_CFG = {$json};</script>
<script src="/editor/js" ></script>
</body>
</html>
HTML;
    }

    private function renderTree(array $items): string
    {
        $html = '<ul class="ce-tree">';
        foreach ($items as $it) {
            $path = htmlspecialchars($it['path'], ENT_QUOTES);
            if ($it['type'] === 'dir') {
                $html .= '<li class="ce-dir"><details><summary><i class="bi bi-folder-fill"></i> '
                       . htmlspecialchars($it['name']) . '</summary>';
                $html .= $this->renderTree($it['children']);
                $html .= '</details></li>';
            } else {
                $ext = pathinfo($it['name'], PATHINFO_EXTENSION);
                $html .= '<li class="ce-file" data-path="' . $path . '" onclick="CE.open(\'' . $path . '\')">'
                       . '<i class="bi bi-file-earmark-code"></i> '
                       . htmlspecialchars($it['name']) . '</li>';
            }
        }
        $html .= '</ul>';
        return $html;
    }

    private function renderToolbarExtra(): string
    {
        $extra = '';
        foreach ($this->plugins as $name => $p) {
            if (method_exists($p, 'toolbar')) {
                $extra .= $p->toolbar();
            }
        }
        return $extra;
    }

    /* ============================================================
     * HELPERS
     * ============================================================ */
    private function json(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}



