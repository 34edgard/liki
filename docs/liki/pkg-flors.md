# Módulo de Descarga y Proveedores para Flors

Te añado el sistema completo: constante de proveedores, método `descargar()`, cliente HTTP, y la especificación de la API de proveedores.

---

## 1. Constante de proveedores

Añade al bootstrap (o define en un archivo `flors.config.php`):

```php


---

## 2. Cliente HTTP mínimo (sin dependencias)

```php


---

## 3. Documentación de la API del proveedor

Un **proveedor** es cualquier servidor HTTP que implemente estas rutas bajo su URL base. El gestor las llama en este orden:

### Estructura de rutas esperada

```
{BASE_URL}/
│
├── /index.json                          → Índice de todos los paquetes
│
├── /paquetes/{nombre}/info.json         → Metadatos del paquete
├── /paquetes/{nombre}/struct.json       → struct.json de la última versión
├── /paquetes/{nombre}/{version}/struct.json  → struct.json de una versión concreta
├── /paquetes/{nombre}/{version}/paquete.zip  → ZIP de una versión concreta
├── /paquetes/{nombre}/latest/paquete.zip     → ZIP de la última versión
│
└── /paquetes/{nombre}/versions.json     → Lista de versiones disponibles
```

### 3.1. `GET /index.json`

Listado completo de paquetes del proveedor.

**Respuesta 200:**
```json
{
    "proveedor": "liki",
    "generado": "2026-11-18T10:00:00Z",
    "paquetes": [
        {
            "nombre": "liki-charts",
            "version": "1.0.0",
            "descripcion": "Gráficas con Chart.js",
            "autor": "34edgard",
            "tipo": "componente",
            "tags": ["ui", "charts"]
        },
        {
            "nombre": "liki-auth",
            "version": "0.2.0",
            "descripcion": "Autenticación",
            "autor": "34edgard",
            "tipo": "modulo"
        }
    ]
}
```

### 3.2. `GET /paquetes/{nombre}/info.json`

Metadatos del paquete (versión más reciente, dependencias, etc.).

**Respuesta 200:**
```json
{
    "nombre": "liki-charts",
    "version": "1.0.0",
    "descripcion": "Componentes de gráficas con Chart.js para Liki",
    "autor": "34edgard",
    "tipo": "componente",
    "licencia": "MIT",
    "homepage": "https://github.com/34edgard/liki-charts",
    "depende_de": ["liki-auth"],
    "versiones_disponibles": ["1.0.0", "0.9.2", "0.9.1"],
    "checksum_zip": "sha256:abc123...",
    "tamano_zip": 45231
}
```

### 3.3. `GET /paquetes/{nombre}/versions.json`

```json
{
    "nombre": "liki-charts",
    "versiones": [
        { "version": "1.0.0", "fecha": "2026-10-13", "estable": true },
        { "version": "0.9.2", "fecha": "2026-08-01", "estable": true },
        { "version": "0.9.1", "fecha": "2026-07-15", "estable": false }
    ]
}
```

### 3.4. `GET /paquetes/{nombre}/struct.json` (última versión)

Devuelve exactamente el mismo formato `struct.json` que ya usas:

```json
{
    "nombre": "liki-charts",
    "version": "1.0.0",
    "descripcion": "...",
    "autor": "34edgard",
    "tipo": "componente",
    "archivos": [
        { "origen": "frontend/Html/componentes/grafica.php", "tipo": "php" }
    ],
    "scripts": {
        "post_instalar": ["php -l frontend/Html/componentes/grafica.php"],
        "testing": ["php tests/graficas_test.php"]
    }
}
```

### 3.5. `GET /paquetes/{nombre}/{version}/struct.json`

Igual que el anterior, pero para una versión concreta. Útil para "instalar v0.9.2" aunque la última sea 1.0.0.

### 3.6. `GET /paquetes/{nombre}/latest/paquete.zip`

Descarga el ZIP de la última versión.

**Respuesta 200:** binario `application/zip`
**Respuesta 404:** paquete no existe

### 3.7. `GET /paquetes/{nombre}/{version}/paquete.zip`

Descarga el ZIP de una versión concreta.

**Respuesta 200:** binario `application/zip`
**Respuesta 404:** versión no existe

### Códigos de error esperados

| Código | Significado |
|---|---|
| `200` | OK |
| `404` | Paquete o versión no existe |
| `410` | Versión retirada (yanked) |
| `429` | Rate limit (respeta `Retry-After`) |
| `500/503` | Error del proveedor |

---

## 4. Métodos nuevos en `Flors`

```php
<?php
namespace Liki\Consola;


```

---

## 5. El método `descargar()` principal

```php
/**
 * Descarga un paquete de un proveedor y lo deja listo para instalar.
 *
 * Flujo:
 *   1. Obtiene info.json (metadatos, checksum, dependencias)
 *   2. Descarga struct.json (de la versión pedida o la última)
 *   3. Descarga el ZIP correspondiente
 *   4. Valida checksum (si el proveedor lo aporta)
 *   5. Guarda struct.json y ZIP en STRUCT_DIR
 *
 * NO instala. Para instalar después: Flors::instalar($struct) o Flors::desplegar($struct).
 *
 * @param string      $paquete     Nombre del paquete
 * @param string      $proveedor   Nombre del proveedor (clave de FLORS_PROVEEDORES)
 * @param string|null $version     Versión concreta (null = última)
 * @param array       $opciones    ['forzar'=>bool, 'verificar_checksum'=>bool]
 * @return string|false  Ruta del struct.json descargado, o false si falla
 */
public static function descargar(
    string $paquete,
    string $proveedor,
    ?string $version = null,
    array $opciones = []
): string|false {
    self::log("=== Descargando '$paquete' desde '$proveedor' ===");
    
    $base = self::urlProveedor($proveedor);
    if ($base === null) return false;
    
    $forzar = $opciones['forzar'] ?? false;
    $verificarChecksum = $opciones['verificar_checksum'] ?? true;
    
    // --- 1. Metadatos ---
    $info = self::obtenerInfo($proveedor, $paquete);
    if ($info === null) {
        return false;
    }
    
    // Resolver versión
    $version = $version ?? ($info['version'] ?? null);
    if ($version === null) {
        self::error("No se pudo determinar la versión de '$paquete'");
        return false;
    }
    self::log("Versión objetivo: $version");
    
    // Comprobar si ya está instalado
    $instalado = self::buscar($paquete);
    if ($instalado && !$forzar) {
        if (version_compare($instalado['version'], $version, '>=')) {
            self::log("Ya instalado v{$instalado['version']} (usa forzar=true para bajar igual)");
            return false;
        }
        self::log("Actualización detectada: {$instalado['version']} → $version");
    }
    
    // --- 2. struct.json ---
    // Si piden la última versión usamos la ruta corta; si no, la versionada
    $esUltima = ($version === ($info['version'] ?? null));
    $urlStruct = $esUltima
        ? $base . '/paquetes/' . rawurlencode($paquete) . '/struct.json'
        : $base . '/paquetes/' . rawurlencode($paquete) . '/' . rawurlencode($version) . '/struct.json';
    
    self::log("Descargando struct.json...");
    $respStruct = FlorsHttp::get($urlStruct);
    if (!$respStruct || $respStruct['status'] !== 200) {
        self::error("No se pudo descargar struct.json (HTTP " . ($respStruct['status'] ?? '?') . ")");
        return false;
    }
    $structData = json_decode($respStruct['body'], true);
    if (!is_array($structData) || empty($structData['nombre'])) {
        self::error("struct.json inválido");
        return false;
    }
    if ($structData['nombre'] !== $paquete) {
        self::error("El struct.json es de otro paquete: {$structData['nombre']}");
        return false;
    }
    if (($structData['version'] ?? '') !== $version) {
        self::error("Versión del struct ({$structData['version']}) no coincide con la pedida ($version)");
        return false;
    }
    
    // --- 3. ZIP ---
    $urlZip = $esUltima
        ? $base . '/paquetes/' . rawurlencode($paquete) . '/latest/paquete.zip'
        : $base . '/paquetes/' . rawurlencode($paquete) . '/' . rawurlencode($version) . '/paquete.zip';
    
    $paketesDir = STRUCT_DIR . 'paketes/';
    if (!is_dir($paketesDir)) {
        mkdir($paketesDir, 0775, true);
    }
    $destinoZip = $paketesDir . $paquete . '.zip';
    $tmpZip = $destinoZip . '.download';
    
    self::log("Descargando ZIP desde: $urlZip");
    $respZip = FlorsHttp::get($urlZip, [], $tmpZip);
    if (!$respZip) {
        self::error("No se pudo descargar el ZIP");
        @unlink($tmpZip);
        return false;
    }
    
    // --- 4. Checksum ---
    if ($verificarChecksum && !empty($info['checksum_zip'])) {
        $esperado = $info['checksum_zip'];
        if (preg_match('/^sha256:([a-f0-9]+)$/i', $esperado, $m)) {
            $real = hash_file('sha256', $tmpZip);
            if (!hash_equals(strtolower($m[1]), strtolower($real))) {
                self::error("Checksum NO coincide. Esperado: {$m[1]}, obtenido: $real");
                @unlink($tmpZip);
                return false;
            }
            self::log("✓ Checksum SHA256 verificado");
        } else {
            self::log("Formato de checksum no reconocido, se omite verificación");
        }
    }
    
    // Mover ZIP definitivo
    rename($tmpZip, $destinoZip);
    self::log("ZIP guardado: $destinoZip (" . filesize($destinoZip) . " bytes)");
    
    // --- 5. Guardar struct.json ---
    $structPath = STRUCT_DIR . $paquete . '.json';
    file_put_contents($structPath, json_encode($structData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    self::log("struct.json guardado: $structPath");
    
    // --- 6. Validar paquete descargado ---
    if (!self::validar($paquete)) {
        self::error("El paquete descargado no pasó validación");
        return false;
    }
    
    self::log("=== Descarga completada: $paquete v$version ===");
    return $structPath;
}
```

---

## 6. Integración con `desplegar()` y CLI

### Desplegar desde un proveedor directamente

```php
/**
 * Descarga + despliega en un solo paso.
 */
public static function desplegarDesde(
    string $paquete,
    string $proveedor,
    ?string $version = null,
    bool $conTesting = true
): bool {
    $struct = self::descargar($paquete, $proveedor, $version);
    if ($struct === false) {
        return false;
    }
    return self::desplegar($paquete, $conTesting);
}
```

### Nuevos comandos CLI

Añade al `switch` de `cli()`:

```php

```

---

## 7. Ejemplos de uso

### Ver proveedores y explorar
```bash
php Flors.php proveedores
# liki        → https://paquetes.liki.dev
# comunidad   → https://flors.comunidad-php.org

php Flors.php indice liki
# Proveedor: liki  (generado: 2026-11-18T10:00:00Z)
#   liki-charts    1.0.0    Gráficas con Chart.js
#   liki-auth      0.2.0    Autenticación

php Flors.php buscar liki-charts
# [liki] liki-charts v1.0.0
#   Versiones: 1.0.0, 0.9.2, 0.9.1
# [comunidad] liki-charts v1.0.0
```

### Descargar e instalar
```bash
# Solo descarga (deja struct.json + zip listos)
php Flors.php descargar liki-charts liki

# Versión concreta
php Flors.php descargar liki-charts liki 0.9.2

# Descarga + despliegue completo con testing
php Flors.php instalar-remoto liki-charts liki

# Forzar aunque ya esté instalado
php Flors.php descargar liki-charts liki --forzar
```

### Uso programático
```php
// Búsqueda
$resultados = Flors::buscarEnProveedores('liki-charts');

// Descargar la última
Flors::descargar('liki-charts', 'liki');

// Descargar una versión concreta
Flors::descargar('liki-charts', 'liki', '0.9.2');

// Instalar después
Flors::instalar('liki-charts');

// O todo de una vez
Flors::desplegarDesde('liki-charts', 'liki', null, true);
```

---

## 8. Cómo crear tu propio proveedor (guía rápida)

Cualquiera puede montar un proveedor. Solo necesitas un servidor estático con esta estructura:

```
mi-proveedor/
├── index.json
└── paquetes/
    └── mi-paquete/
        ├── info.json
        ├── versions.json
        ├── struct.json                    ← última versión
        ├── latest/
        │   └── paquete.zip                ← última versión
        └── 1.0.0/
            ├── struct.json
            └── paquete.zip
        └── 0.9.2/
            ├── struct.json
            └── paquete.zip
```

**Un `index.json` mínimo:**
```json
{
    "proveedor": "mi-proveedor",
    "generado": "2026-11-18T00:00:00Z",
    "paquetes": [
        { "nombre": "mi-paquete", "version": "1.0.0", "descripcion": "..." }
    ]
}
```

**Un `info.json` mínimo:**
```json
{
    "nombre": "mi-paquete",
    "version": "1.0.0",
    "versiones_disponibles": ["1.0.0", "0.9.2"],
    "checksum_zip": "sha256:..."
}
```

Con eso, cualquiera puede añadirse al array `FLORS_PROVEEDORES`:
```php
define('FLORS_PROVEEDORES', [
    'liki'   => 'https://paquetes.liki.dev',
    'mio'    => 'https://mi-servidor.com/flors',
]);
```

Y desde ese momento:
```bash
php Flors.php indice mio
php Flors.php descargar mi-paquete mio
php Flors.php instalar-remoto mi-paquete mio
```

---

## Resumen del diseño

| Pieza | Función |
|---|---|
| `FLORS_PROVEEDORES` | Mapa `nombre => URL base` |
| `FlorsHttp::get/getJson` | Cliente HTTP sin dependencias (streams) |
| `obtenerIndice()` | Baja y cachea `index.json` (TTL configurable) |
| `obtenerInfo()` | Metadatos de un paquete |
| `obtenerVersiones()` | Lista de versiones |
| `buscarEnProveedores()` | Busca un paquete en uno o todos los proveedores |
| `descargar()` | Baja `struct.json` + ZIP, verifica checksum y valida |
| `desplegarDesde()` | Descarga + despliegue completo en un paso |
| Rutas API | `/index.json`, `/paquetes/{n}/info.json`, `/versions.json`, `/struct.json`, `/latest/paquete.zip`, `/{v}/paquete.zip` |

La clave del diseño es que **el proveedor es solo HTTP estático**: no necesita backend, ni autenticación (aunque puede añadirse vía headers), ni API dinámica. Eso hace trivial que cualquiera publique sus paquetes Flors con solo subir una carpeta a un servidor.