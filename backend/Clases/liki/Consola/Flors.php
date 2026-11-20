<?php

namespace Liki\Consola;
use Liki\Consola\FlorsHttp;

class Flors
{
    // ============================================================
    // PROPIEDADES Y CONSTANTES
    // ============================================================
    
    private static ?array $cacheFlors = null;
    
    // ============================================================
    // MÉTODOS BASE: CARGA, BÚSQUEDA, REGISTRO
    // ============================================================
    
    /**
     * Carga flors.json (con caché en memoria)
     */
    public static function cargarFlors(): array
    {
        if (self::$cacheFlors !== null) {
            return self::$cacheFlors;
        }
        if (!file_exists(FLORS_FILE)) {
            $base = ['version' => '1.0', 'instalados' => []];
            file_put_contents(FLORS_FILE, json_encode($base, JSON_PRETTY_PRINT));
            self::$cacheFlors = $base;
            return $base;
        }
        $contenido = file_get_contents(FLORS_FILE);
        $data = json_decode($contenido, true);
        if (!is_array($data)) {
            $data = ['version' => '1.0', 'instalados' => []];
        }
        if (!isset($data['instalados'])) {
            $data['instalados'] = [];
        }
        self::$cacheFlors = $data;
        return $data;
    }
    
    /**
     * Guarda flors.json (invalida caché)
     */
    private static function guardarFlors(array $flors): void
    {
        file_put_contents(FLORS_FILE, json_encode($flors, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        self::$cacheFlors = null;
    }
    
    /**
     * Registra/actualiza un paquete en flors.json
     */
    public static function registrar(array $config, string $struct): void
    {
        $flors = self::cargarFlors();
        
        $nFlos = [
            'nombre'       => $config['nombre'],
            'version'      => $config['version'],
            'struct'       => $struct,
            'instalado_en' => date('Y-m-d H:i:s'),
        ];
        
        $existe = false;
        foreach ($flors['instalados'] as $id => $campo) {
            if ($campo['nombre'] === $config['nombre']) {
                $flors['instalados'][$id] = $nFlos;
                $existe = true;
                break;
            }
        }
        if (!$existe) {
            $flors['instalados'][] = $nFlos;
        }
        
        self::guardarFlors($flors);
        self::log("Registrado: {$config['nombre']} v{$config['version']}");
    }
    
    /**
     * Busca un paquete instalado por nombre
     */
    public static function buscar(string $nombre): ?array
    {
        $flors = self::cargarFlors();
        foreach ($flors['instalados'] as $p) {
            if ($p['nombre'] === $nombre) {
                return $p;
            }
        }
        return null;
    }
    
    /**
     * Desregistra un paquete de flors.json
     */
    public static function desregistrar(string $nombre): bool
    {
        $flors = self::cargarFlors();
        $encontrado = false;
        foreach ($flors['instalados'] as $id => $p) {
            if ($p['nombre'] === $nombre) {
                unset($flors['instalados'][$id]);
                $encontrado = true;
                break;
            }
        }
        $flors['instalados'] = array_values($flors['instalados']);
        self::guardarFlors($flors);
        if ($encontrado) {
            self::log("Desregistrado: $nombre");
        }
        return $encontrado;
    }
    
    // ============================================================
    // INSTALACIÓN (ZIP como formato principal)
    // ============================================================
    
    /**
     * Instala un paquete desde ZIP + struct.json
     */
    public static function instalar(string $struct, array $opciones = []): bool
    {
        self::log("=== Instalando paquete: $struct ===");
        
        $structPath = STRUCT_DIR . $struct . '.json';
        $zipPath    = STRUCT_DIR . 'paketes/' . $struct . '.zip';
        
        if (!file_exists($structPath)) {
            self::error("No existe struct: $structPath");
            return false;
        }
        if (!file_exists($zipPath)) {
            self::error("No existe ZIP: $zipPath");
            return false;
        }
        
        $config = json_decode(file_get_contents($structPath), true);
        if (!is_array($config)) {
            self::error("struct.json inválido");
            return false;
        }
        
        // Verificar si ya está instalado y si es update
        $yaInstalado = self::buscar($config['nombre']);
        if ($yaInstalado && empty($opciones['forzar'])) {
            if (version_compare($yaInstalado['version'], $config['version'], '>=')) {
                self::log("Ya instalado v{$yaInstalado['version']}, se omite (usa forzar=true para reinstalar)");
                return true;
            }
        }
        
        // Snapshot previo para rollback
        $snapshot = self::crearSnapshot($config['nombre']);
        
        // Extraer ZIP
        $tmpDir = STRUCT_DIR . 'extraido/' . $struct . '_' . time() . '/';
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0775, true) && !is_dir($tmpDir)) {
            self::error("No se pudo crear tmp: $tmpDir");
            return false;
        }
        
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            self::error("No se pudo abrir ZIP");
            return false;
        }
        $zip->extractTo($tmpDir);
        $zip->close();
        self::log("ZIP extraído en: $tmpDir");
        
        // Copiar archivos
        $archivosCopiados = [];
        $ok = true;
        foreach ($config['archivos'] ?? [] as $archivo) {
            $origen  = $tmpDir . ltrim($archivo['origen'], '/');
            $destino = self::normalizarDestino($archivo['destino'] ?? $archivo['origen']);
            
            if (!file_exists($origen)) {
                self::error("Falta en ZIP: {$archivo['origen']}");
                $ok = false;
                break;
            }
            
            $dir = dirname($destino);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            
            if (!copy($origen, $destino)) {
                self::error("No se pudo copiar a: $destino");
                $ok = false;
                break;
            }
            $archivosCopiados[] = $destino;
            self::log("Copiado → $destino");
        }
        
        if (!$ok) {
            self::log("Fallo la instalación, ejecutando rollback...");
            self::rollbackSnapshot($snapshot);
            self::limpiarDir($tmpDir);
            return false;
        }
        
        // Registrar
        self::registrar($config, $struct);
        
        // Ejecutar scripts post-instalación
        if (!empty($config['scripts']['post_instalar'])) {
            self::ejecutarComandos($config['scripts']['post_instalar'], $config);
        }
        
        self::limpiarDir($tmpDir);
        self::log("=== Instalación completada: {$config['nombre']} ===");
        return true;
    }
    
    /**
     * Actualiza un paquete (instala nueva versión)
     */
    public static function actualizar(string $struct): bool
    {
        return self::instalar($struct, ['forzar' => false]);
    }
    
    /**
     * Remueve un paquete instalado
     */
    public static function remover(string $nombre): bool
    {
        self::log("=== Removiendo: $nombre ===");
        $paquete = self::buscar($nombre);
        if (!$paquete) {
            self::error("No instalado: $nombre");
            return false;
        }
        
        $structPath = STRUCT_DIR . $paquete['struct'] . '.json';
        if (!file_exists($structPath)) {
            self::error("No existe struct: $structPath");
            return false;
        }
        $struct = json_decode(file_get_contents($structPath), true);
        
        // Snapshot para poder revertir
        $snapshot = self::crearSnapshot($nombre);
        
        // Ejecutar scripts pre-remover
        if (!empty($struct['scripts']['pre_remover'])) {
            self::ejecutarComandos($struct['scripts']['pre_remover'], $struct);
        }
        
        foreach ($struct['archivos'] ?? [] as $archivo) {
            $destino = self::normalizarDestino($archivo['destino'] ?? $archivo['origen']);
            if (file_exists($destino)) {
                unlink($destino);
                self::log("Eliminado: $destino");
            }
        }
        
        self::desregistrar($nombre);
        self::limpiarSnapshotsViejos();
        self::log("=== Removido: $nombre ===");
        return true;
    }
    
    // ============================================================
    // SISTEMA DE SNAPSHOTS (ROLLBACK)
    // ============================================================
    
    private static function dirSnapshots(): string
    {
        $dir = STRUCT_DIR . 'snapshots/';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }
    
    /**
     * Crea un snapshot de los archivos actuales antes de un despliegue
     */
    private static function crearSnapshot(string $nombre): ?string
    {
        $paquete = self::buscar($nombre);
        if (!$paquete) {
            return null;
        }
        
        $structPath = STRUCT_DIR . $paquete['struct'] . '.json';
        if (!file_exists($structPath)) {
            return null;
        }
        $struct = json_decode(file_get_contents($structPath), true);
        
        $id = date('YmdHis') . '_' . preg_replace('/[^a-z0-9_-]/i', '_', $nombre);
        $dir = self::dirSnapshots() . $id . '/';
        mkdir($dir . 'archivos/', 0775, true);
        
        $meta = [
            'id'        => $id,
            'paquete'   => $nombre,
            'version'   => $paquete['version'],
            'fecha'     => date('c'),
            'archivos'  => [],
        ];
        
        foreach ($struct['archivos'] ?? [] as $archivo) {
            $destino = self::normalizarDestino($archivo['destino'] ?? $archivo['origen']);
            if (file_exists($destino)) {
                $rel = str_replace(['./', '/'], ['', '_'], ltrim($destino, './'));
                $backup = $dir . 'archivos/' . $rel;
                copy($destino, $backup);
                $meta['archivos'][] = ['original' => $destino, 'backup' => 'archivos/' . $rel];
            }
        }
        
        file_put_contents($dir . 'meta.json', json_encode($meta, JSON_PRETTY_PRINT));
        self::log("Snapshot creado: $id");
        return $id;
    }
    
    /**
     * Restaura un snapshot (rollback)
     */
    public static function rollbackSnapshot(string $id): bool
    {
        $dir = self::dirSnapshots() . $id . '/';
        if (!is_dir($dir)) {
            self::error("Snapshot no encontrado: $id");
            return false;
        }
        
        $meta = json_decode(file_get_contents($dir . 'meta.json'), true);
        foreach ($meta['archivos'] as $a) {
            $backup = $dir . $a['backup'];
            if (file_exists($backup)) {
                $dirDest = dirname($a['original']);
                if (!is_dir($dirDest)) {
                    mkdir($dirDest, 0775, true);
                }
                copy($backup, $a['original']);
                self::log("Restaurado: {$a['original']}");
            }
        }
        self::log("Rollback completado: $id");
        return true;
    }
    
    /**
     * Lista snapshots disponibles
     */
    public static function listarSnapshots(): array
    {
        $dir = self::dirSnapshots();
        $snaps = [];
        foreach (glob($dir . '*/meta.json') as $metaFile) {
            $meta = json_decode(file_get_contents($metaFile), true);
            if ($meta) {
                $snaps[] = $meta;
            }
        }
        usort($snaps, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        return $snaps;
    }
    
    /**
     * Rollback del último despliegue de un paquete
     */
    public static function rollback(string $nombre): bool
    {
        foreach (self::listarSnapshots() as $snap) {
            if ($snap['paquete'] === $nombre) {
                return self::rollbackSnapshot($snap['id']);
            }
        }
        self::error("Sin snapshots para: $nombre");
        return false;
    }
    
    private static function limpiarSnapshotsViejos(int $dias = 30): void
    {
        $limite = time() - ($dias * 86400);
        foreach (self::listarSnapshots() as $snap) {
            if (strtotime($snap['fecha']) < $limite) {
                self::limpiarDir(self::dirSnapshots() . $snap['id'] . '/');
                self::log("Snapshot antiguo eliminado: {$snap['id']}");
            }
        }
    }
    
    // ============================================================
    // EJECUCIÓN DE COMANDOS / DESPLIEGUE
    // ============================================================
    
    /**
     * Ejecuta comandos en orden. Soporta strings y arrays de pasos.
     * Cada paso: string "comando" o ['cmd' => ..., 'cwd' => ..., 'fail_on_error' => bool]
     */
    public static function ejecutarComandos(array $comandos, array $contexto = []): bool
    {
        foreach ($comandos as $paso) {
            $cmd = is_array($paso) ? ($paso['cmd'] ?? '') : $paso;
            $cwd = is_array($paso) ? ($paso['cwd'] ?? getcwd()) : getcwd();
            $failOnError = is_array($paso) ? ($paso['fail_on_error'] ?? true) : true;
            
            // Interpolar variables del contexto: {{nombre}}, {{version}}
            foreach ($contexto as $k => $v) {
                if (is_scalar($v)) {
                    $cmd = str_replace('{{' . $k . '}}', $v, $cmd);
                }
            }
            
            if (trim($cmd) === '') {
                continue;
            }
            
            self::log("$ $cmd  (cwd: $cwd)");
            $output = [];
            $code = 0;
            exec('cd ' . escapeshellarg($cwd) . ' && ' . $cmd . ' 2>&1', $output, $code);
            
            foreach ($output as $linea) {
                echo "    $linea\n";
            }
            
            if ($code !== 0) {
                self::error("Comando falló (exit=$code): $cmd");
                if ($failOnError) {
                    return false;
                }
            }
        }
        return true;
    }
    
    /**
     * Despliegue completo: instalar + ejecutar scripts + probar
     */
    public static function desplegar(string $struct, bool $conTesting = true): bool
    {
        self::log("========== DESPLIEGUE: $struct ==========");
        
        if (!self::instalar($struct)) {
            self::error("Despliegue abortado en instalación");
            return false;
        }
        
        $config = json_decode(file_get_contents(STRUCT_DIR . $struct . '.json'), true);
        
        // Scripts de despliegue
        if (!empty($config['scripts']['desplegar'])) {
            self::log("--- Scripts de despliegue ---");
            if (!self::ejecutarComandos($config['scripts']['desplegar'], $config)) {
                self::error("Despliegue abortado en scripts");
                self::rollback($config['nombre']);
                return false;
            }
        }
        
        // Testing
        if ($conTesting && !empty($config['scripts']['testing'])) {
            self::log("--- Testing ---");
            if (!self::ejecutarComandos($config['scripts']['testing'], $config)) {
                self::error("¡TESTING FALLÓ! Ejecutando rollback...");
                self::rollback($config['nombre']);
                return false;
            }
            self::log("✓ Testing OK");
        }
        
        self::log("========== DESPLIEGUE EXITOSO ==========");
        return true;
    }
    
    // ============================================================
    // CREACIÓN DE PAQUETES
    // ============================================================
    
    /**
     * Crea un paquete ZIP a partir de una carpeta fuente.
     * 
     * @param string $nombre    Nombre del paquete
     * @param string $fuenteDir Carpeta con los archivos del paquete
     * @param array  $config    Config adicional (version, autor, scripts, etc.)
     * @return string|false     Ruta del ZIP generado o false
     */
    public static function crearPaquete(string $nombre, array $fuenteDir , array $config = []): string|false
    {
        
        $fuenteDir = $fuenteDir[0];
        self::log("=== Creando paquete: $nombre ===");
        
        if (!is_dir($fuenteDir)) {
            self::error("No existe carpeta fuente: $fuenteDir");
            return false;
        }
        
        // Asegurar directorios
        $paketesDir = STRUCT_DIR . 'paketes/';
        if (!is_dir($paketesDir)) {
            mkdir($paketesDir, 0775, true);
        }
        
        // Construir struct.json
        $archivos = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($fuenteDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($fuenteDir)));
                $rel = ltrim($rel, '/');
                $archivos[] = [
                    'origen'  => $rel,
                    'destino' => './' . $rel,
                    'tipo'    => self::detectarTipo($rel),
                ];
            }
        }
        
        $structData = array_merge([
            'nombre'      => $nombre,
            'version'     => '1.0.0',
            'descripcion' => '',
            'autor'       => '',
            'tipo'        => 'componente',
            'archivos'    => $archivos,
            'scripts'     => [],
        ], $config);
        
        // Guardar struct.json
        $structPath = STRUCT_DIR . $nombre . '.json';
        file_put_contents($structPath, json_encode($structData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        self::log("struct.json generado: $structPath");
        
        // Crear ZIP
        $zipPath = $paketesDir . $nombre . '.zip';
        if (file_exists($zipPath)) {
            unlink($zipPath);
        }
        
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            self::error("No se pudo crear ZIP");
            return false;
        }
        
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($fuenteDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($fuenteDir)));
                $rel = ltrim($rel, '/');
                $zip->addFile($file->getPathname(), $rel);
            }
        }
        $zip->close();
        
        self::log("✓ ZIP creado: $zipPath (" . filesize($zipPath) . " bytes)");
        return $zipPath;
    }
    
    /**
     * Valida que un paquete esté bien formado antes de instalar
     */
    public static function validar(string $struct): bool
    {
        $structPath = STRUCT_DIR . $struct . '.json';
        $zipPath    = STRUCT_DIR . 'paketes/' . $struct . '.zip';
        $errores    = [];
        
        if (!file_exists($structPath)) $errores[] = "Falta struct.json";
        if (!file_exists($zipPath))    $errores[] = "Falta ZIP";
        
        if (empty($errores)) {
            $config = json_decode(file_get_contents($structPath), true);
            foreach (['nombre', 'version'] as $campo) {
                if (empty($config[$campo])) $errores[] = "Falta campo: $campo";
            }
            if (empty($config['archivos'])) {
                $errores[] = "No hay archivos declarados";
            } else {
                $zip = new \ZipArchive();
                if ($zip->open($zipPath) === true) {
                    foreach ($config['archivos'] as $a) {
                        if ($zip->locateName($a['origen']) === false) {
                            $errores[] = "No está en ZIP: {$a['origen']}";
                        }
                    }
                    $zip->close();
                }
            }
        }
        
        if ($errores) {
            foreach ($errores as $e) self::error($e);
            return false;
        }
        self::log("✓ Paquete válido: $struct");
        return true;
    }
    
    // ============================================================
    // INTEGRACIÓN / CARGA MASIVA
    // ============================================================
    
    /**
     * Integra (instala + despliega) un paquete de una sola vez
     */
    public static function integrar(string $nombre, bool $conTesting = true): bool
    {
        return self::desplegar($nombre, $conTesting);
    }
    
    /**
     * Integra todos los paquetes no instalados de un directorio
     */
    public static function integrarTodo(string $dirPaketes = null): array
    {
        $dirPaketes = $dirPaketes ?? STRUCT_DIR . 'paketes/';
        $resultados = [];
        foreach (glob($dirPaketes . '*.zip') as $zip) {
            $nombre = basename($zip, '.zip');
            $resultados[$nombre] = self::desplegar($nombre);
        }
        return $resultados;
    }
    
    // ============================================================
    // UTILIDADES INTERNAS
    // ============================================================
    
    private static function normalizarDestino(string $ruta): string
    {
        $ruta = str_replace('\\', '/', $ruta);
        if (str_starts_with($ruta, './')) {
            return $ruta;
        }
        return './' . ltrim($ruta, '/');
    }
    
    private static function detectarTipo(string $archivo): string
    {
        $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        return match ($ext) {
            'php'            => 'php',
            'html', 'htm'    => 'html',
            'css'            => 'css',
            'js'             => 'js',
            'json'           => 'json',
            'md'             => 'markdown',
            default          => 'otro',
        };
    }
    
    private static function limpiarDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
    
    public static function log(string $msg): void
    {
        echo "[Flors] $msg\n";
    }
    
    public static function error(string $msg): void
    {
        fwrite(STDERR, "[Flors:ERROR] $msg\n");
    }
    
    // ============================================================
    // PROVEEDORES
    // ============================================================
    
    /**
     * Devuelve la URL base del proveedor o null si no existe.
     */
    private static function urlProveedor(string $proveedor): ?string
    {
        $provs = defined('FLORS_PROVEEDORES') ? FLORS_PROVEEDORES : [];
        if (!isset($provs[$proveedor])) {
            self::error("Proveedor desconocido: $proveedor");
            return null;
        }
        return rtrim($provs[$proveedor], '/');
    }
    
    /**
     * Lista los proveedores configurados.
     */
    public static function listarProveedores(): array
    {
        return defined('FLORS_PROVEEDORES') ? FLORS_PROVEEDORES : [];
    }
    
    /**
     * Obtiene el índice de paquetes de un proveedor (con caché local).
     *
     * @param string $proveedor  Nombre del proveedor (clave de FLORS_PROVEEDORES)
     * @param int    $ttlSegundos  Tiempo de vida de la caché (0 = forzar descarga)
     * @return array|null  ['proveedor'=>..., 'generado'=>..., 'paquetes'=>[...]]
     */
    public static function obtenerIndice(string $proveedor, int $ttlSegundos = 3600): ?array
    {
        $base = self::urlProveedor($proveedor);
        if ($base === null) {
            return null;
        }
        
        $cacheDir = FLORS_CACHE_DIR;
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0775, true);
        }
        $cacheFile = $cacheDir . 'indice_' . preg_replace('/[^a-z0-9_-]/i', '_', $proveedor) . '.json';
        
        // Servir desde caché si es fresca
        if ($ttlSegundos > 0 && file_exists($cacheFile)) {
            $edad = time() - filemtime($cacheFile);
            if ($edad < $ttlSegundos) {
                $data = json_decode(file_get_contents($cacheFile), true);
                if (is_array($data)) {
                    self::log("Índice de '$proveedor' desde caché ({$edad}s)");
                    return $data;
                }
            }
        }
        
        self::log("Descargando índice de '$proveedor'...");
        $data = FlorsHttp::getJson($base . '/index.json');
        if ($data === null) {
            self::error("No se pudo obtener index.json de '$proveedor'");
            // Fallback a caché aunque sea vieja
            if (file_exists($cacheFile)) {
                $data = json_decode(file_get_contents($cacheFile), true);
                if (is_array($data)) {
                    self::log("Usando caché de índice (obsoleta)");
                    return $data;
                }
            }
            return null;
        }
        
        file_put_contents($cacheFile, json_encode($data, JSON_PRETTY_PRINT));
        return $data;
    }
    
    /**
     * Obtiene info.json de un paquete en un proveedor.
     */
    public static function obtenerInfo(string $proveedor, string $paquete): ?array
    {
        $base = self::urlProveedor($proveedor);
        if ($base === null) return null;
        
        $url = $base . '/paquetes/' . rawurlencode($paquete) . '/info.json';
        $data = FlorsHttp::getJson($url);
        if ($data === null) {
            self::error("No se pudo obtener info.json de '$paquete' en '$proveedor'");
        }
        return $data;
    }
    
    /**
     * Obtiene la lista de versiones de un paquete.
     */
    public static function obtenerVersiones(string $proveedor, string $paquete): ?array
    {
        $base = self::urlProveedor($proveedor);
        if ($base === null) return null;
        
        $url = $base . '/paquetes/' . rawurlencode($paquete) . '/versions.json';
        return FlorsHttp::getJson($url);
    }
    
    /**
     * Busca un paquete en todos los proveedores (o en uno concreto).
     *
     * @return array  ['proveedor' => info_paquete, ...]
     */
    public static function buscarEnProveedores(string $paquete, ?string $proveedor = null): array
    {
        $resultados = [];
        $proveedores = $proveedor !== null
            ? [$proveedor => self::urlProveedor($proveedor)]
            : self::listarProveedores();
        
        foreach ($proveedores as $nombre => $base) {
            if ($base === null) continue;
            $info = self::obtenerInfo($nombre, $paquete);
            if ($info !== null) {
                $resultados[$nombre] = $info;
            }
        }
        return $resultados;
    }
}

