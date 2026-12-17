

### Ejemplo de uso

```javascript


// 1) Inicializar conexión creando los stores necesarios
const db = await FlowDB.conf('MiAppDB', 1, ['usuarios', 'productos']);

// 2) Insertar
await db.tabla('usuarios').post({ nombre: 'Ana', edad: 30 });
await db.tabla('usuarios').post({ nombre: 'Luis', edad: 25 });

// 3) Consultar con filtros encadenados
const mayores = await db
  .tabla('usuarios')
  .campos(['nombre', 'edad'])
  .where({ edad: ['>=', 28] })
  .orderBy('edad', 'DESC')
  .limit(10)
  .get();

// 4) Actualizar
await db
  .tabla('usuarios')
  .valores({ edad: 31 })
  .put({ nombre: 'Ana' });

// 5) Eliminar
await db.tabla('usuarios').delete({ edad: ['<', 26] });

// 6) Existe
const existe = await db.tabla('usuarios').head({ nombre: 'Ana' });
```

### Notas de diseño

- **Conexión singleton-like**: `FlowDB.conf()` abre la BD una vez; las operaciones usan `this.db`.
- **Stores auto-creados** en `onupgradeneeded` (con `keyPath: 'id'`, autoIncrement). Si necesitas otra clave, ajusta `_open`.
- **`where`** soporta `=`, `!=`, `>`, `<`, `>=`, `<=`, `LIKE`, `IN`, `BETWEEN`, `EXISTS` y `OR`. `IN_SUBQUERY` no tiene equivalente directo en IDB (se deja como `true`).
- **Joins**: se registran pero no se ejecutan en IDB nativo; puedes implementarlos en memoria tras `consultar()` si los necesitas.
- **`groupBy` / `having`**: se acumulan pero el `having` se trata como un `where` adicional; el `groupBy` requiere agregación manual en JS.
- **Encadenamiento**: igual que tu PHP (`tabla().campos().where().orderBy().limit().get()`), y `reset()` limpia todo excepto la tabla actual.
- **CRUD**:
  - `post(valores)` → `add`
  - `put(where)` → actualiza con `this.consultaArray.valores`
  - `patch(where, campos)` → actualiza y devuelve los campos indicados
  - `delete(where)` → elimina coincidencias
  - `head(where)` → `true` si existe al menos uno
  - `get(where)` → array de resultados

