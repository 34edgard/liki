# Editor de Código PHP con HTMX + Bootstrap

Te presento una clase completa que implementa un mini-VSCode. La estructura está pensada para ser modular, configurable y extensible mediante plugins.

## 1. Estructura de archivos recomendada

```
/proyecto
├── index.php
├── Ruta.php                    (tu router existente)
├── CodeEditor.php              (la clase principal)
├── plugins/
│   ├── README.md
│   └── EjemploPlugin.php
├── workspace/                  (archivos editables)
└── assets/
    ├── editor.js
    └── editor.css
```

## 2. Clase `CodeEditor.php`

```php
```

## Puntos clave del diseño

| Característica | Implementación |
|---|---|
| **Resaltado de sintaxis** | Monaco Editor (el mismo motor de VSCode) vía CDN |
| **HTMX** | Carga del árbol de archivos (`/editor/tree`) y listado de plugins |
| **Bootstrap** | Toolbar, botones y estilos base |
| **Operaciones** | GET (leer), POST (guardar/crear/renombrar), PUT (guardar), DELETE (borrar) |
| **Configuración** | Todas las constantes en la cabecera de `CodeEditor` |
| **Seguridad** | `realpath` + verificación de prefijo (anti path-traversal), extensiones en whitelist, archivos protegidos, límite de tamaño |
| **Plugins** | Auto-descubrimiento en `/plugins/*.php`, hooks declarativos, métodos `meta()`, `hooks()`, `toolbar()` |
| **Router `Ruta`** | Se usa el tercer parámetro `['path']` para rutas con `{path}` |

El editor soporta: atajos (Ctrl+S), pestañas con indicador de cambios, minimap, formateo, buscar, guardado manual/automático, árbol navegable y extensiones por plugin sin tocar la clase principal.