


---

## 🚀 Ejemplos de uso

### Gráfico de barras
```html
<canvas id="c1"></canvas>
<script>
const bar = new LikiChart('c1', {
  type: 'bar',
  title: 'Ventas por mes',
  width: 600,
  height: 400,
});
bar.setData([
  { label: 'Ene', value: 30 },
  { label: 'Feb', value: 55 },
  { label: 'Mar', value: 42 },
  { label: 'Abr', value: 70 },
]).render();
</script>
```

### Gráfico de pastel
```javascript
new LikiChart('c2', { type: 'pie', title: 'Distribución', width: 500, height: 500 })
  .setData([
    { label: 'A', value: 40 },
    { label: 'B', value: 25 },
    { label: 'C', value: 20 },
    { label: 'D', value: 15 },
  ])
  .render();
```

### Dona con colores personalizados
```javascript
new LikiChart('c3', {
  type: 'donut',
  donutInner: 0.6,
  colors: ['#ff6b6b', '#feca57', '#48dbfb', '#1dd1a1'],
}).setData([
  { label: 'Chrome', value: 65 },
  { label: 'Firefox', value: 15 },
  { label: 'Safari', value: 12 },
  { label: 'Otros', value: 8 },
]).render();
```

### Línea / Área
```javascript
new LikiChart('c4', { type: 'area', width: 600, height: 400 })
  .setData([
    { label: '1', value: 5 },
    { label: '2', value: 12 },
    { label: '3', value: 8 },
    { label: '4', value: 20 },
    { label: '5', value: 15 },
  ])
  .render();
```

### Cambiar tipo y exportar
```javascript
chart.setType('bar').render();
chart.download('mi-grafico', 'png');
```

---

## 📌 Resumen de la API

| Método | Descripción |
|---|---|
| `new LikiChart(id, options)` | Crea el gráfico sobre un canvas |
| `setData(array)` | Asigna `[{ label, value, color? }]` |
| `setType(type)` | `'bar'`, `'line'`, `'area'`, `'pie'`, `'donut'` |
| `render()` | Dibuja con animación (si está activa) |
| `download(name, type)` | Exporta como `png`/`jpeg`/`webp` |
| `toDataURL(type)` | Devuelve dataURL |
| `destroy()` | Limpia listeners y animación |

## ⚙️ Opciones principales

| Opción | Por defecto | Descripción |
|---|---|---|
| `type` | `'bar'` | Tipo de gráfico |
| `colors` | paleta | Colores por serie |
| `padding` | `40` | Margen interno |
| `background` | `null` | Fondo (`null` = transparente) |
| `title` | `null` | Título superior |
| `showGrid` | `true` | Rejilla horizontal (bar/line/area) |
| `showLegend` | `true` | Leyenda inferior |
| `showValues` | `true` | Valores sobre barras/porciones |
| `animated` | `true` | Animación de entrada |
| `animationDuration` | `600` | Duración en ms |
| `barGap` | `0.3` | Separación entre barras |
| `donutInner` | `0.55` | Radio interior del donut (0–1) |
| `tooltip` | `true` | Hover con tooltip |

## 💡 Notas

- **Hover:** el tooltip y el resaltado funcionan con `mousemove`, usando hit-testing sobre barras/puntos/slices.
- **Animación:** crece desde 0 hasta el valor final mediante `_animState.t`.
- **Donut y pie** usan la misma lógica; solo cambia el radio interior.
- **Colores:** acepta hex (`#rrggbb`); `_shade` y `_alpha` derivan variantes automáticamente.
- **Sin dependencias** más allá de `LikiCv`.
- Para **múltiples series** en líneas (varias líneas a la vez), habría que extender `setData` a `[{ label, values: [...] }]`; dime si lo necesitas y te lo añado.