# Gestor de Paquetes Flors 


## Ejemplo de `struct.json` con las nuevas capacidades

```json
{
    "nombre": "liki-charts",
    "version": "1.0.0",
    "descripcion": "Componentes de gráficas con Chart.js para Liki",
    "autor": "34edgard",
    "tipo": "componente",
    "archivos": [
        {
            "origen": "frontend/Html/componentes/grafica.php",
            "destino": "./frontend/Html/componentes/grafica.php",
            "tipo": "php"
        }
    ],
    "scripts": {
        "post_instalar": [
            "php -l frontend/Html/componentes/grafica.php"
        ],
        "desplegar": [
            "mkdir -p cache/graficas",
            "chmod -R 775 cache/graficas"
        ],
        "testing": [
            "php -l frontend/Html/componentes/grafica.php",
            "php tests/graficas_test.php"
        ],
        "pre_remover": [
            "rm -rf cache/graficas"
        ]
    }
}
```

## Resumen de métodos añadidos

| Método | Propósito |
|---|---|
| `cargarFlors()` | Carga con caché |
| `guardarFlors()` | Persiste e invalida caché |
| `buscar()` | Búsqueda por nombre |
| `desregistrar()` | Quita del registro |
| `instalar()` | Instalación con ZIP + validación + rollback |
| `actualizar()` | Update si hay versión nueva |
| `remover()` | Elimina archivos y registro |
| `crearSnapshot()` | Backup previo a despliegue |
| `rollbackSnapshot()` | Restaura un snapshot |
| `rollback()` | Rollback del último cambio |
| `listarSnapshots()` | Historial de cambios |
| `ejecutarComandos()` | Ejecuta scripts en orden con contexto |
| `desplegar()` | Instala + scripts + testing con rollback automático |
| `crearPaquete()` | Genera ZIP + struct.json desde carpeta |
| `validar()` | Verifica integridad del paquete |
| `integrar()` / `integrarTodo()` | Despliegue masivo |
| `cli()` | Interfaz de línea de comandos |

## Flujo típico de uso

```bash
# 1. Crear paquete desde carpeta fuente
php consol.php flors:crear liki-charts ./mi-codigo/

# 2. Validar
php consol.php flors:validar liki-charts

# 3. Desplegar con testing
php consol.php flors:desplegar liki-charts

# 4. Si algo falla, revertir
php consol.php flors:rollback liki-charts
```

