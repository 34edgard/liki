
```

---

## 📖 Ejemplos de uso

### 1. Cargar imágenes y capas
```javascript
const cv = new LikiCv('miCanvas');

await cv.loadImgs({
  hero: 'hero.png',
  fondo: 'bg.jpg'
});

cv.setLayer('fondo', 0)
  .setLayer('hero', 10)
  .object('fondo', {
    type: 'image',
    state: { position: { x: 0, y: 0 }, size: { w: 800, h: 600 }, imageKey: 'fondo' }
  })
  .object('hero', {
    type: 'image',
    state: { position: { x: 100, y: 100 }, size: { w: 64, h: 64 }, imageKey: 'hero' }
  });

cv.animate((c) => {
  c.getObjectState('hero').position.x += 2;
  c.drawAll();
}, 60);
```

### 2. Colisiones
```javascript
if (cv.collides('hero', 'enemigo')) {
  console.log('¡Colisión!');
}
if (cv.pointInObject('hero', mouse.x, mouse.y)) {
  console.log('Click sobre hero');
}
```

### 3. Eventos
```javascript
cv.on('click', (e, self) => {
  const { x, y } = self.getMousePos(e);
  console.log('Click en', x, y);
});

cv.onObjectClick('hero', (obj) => {
  console.log('Click en hero', obj);
});
```

### 4. Exportar
```javascript
cv.download('mi-escena', 'png');
await cv.toBlob('image/jpeg', 0.9);
cv.openInNewTab('image/png');
```

---

## 🔑 Puntos clave

| Método | Descripción |
|---|---|
| `loadImage/loadImgs` | Precarga y cachea imágenes (`crossOrigin='anonymous'` para exportar) |
| `setLayer/getSortedIds` | Sistema de capas: `drawAll` dibuja de atrás hacia adelante |
| `on/off/getMousePos` | Eventos con coordenadas relativas al canvas |
| `collides/aabbCollide/circleCollide/circleRectCollide` | Colisiones AABB, círculo-círculo y círculo-rectángulo |
| `pointInObject` | Hit-testing para clicks |
| `toDataURL/toBlob/download/toImage/openInNewTab` | Exportar a PNG/JPEG/WebP |
| `error(cb, msg)` | Envoltorio uniforme de errores |

⚠️ **Nota importante sobre exportación:** si usas imágenes externas (otro dominio), **deben** cargarse con `crossOrigin = 'anonymous'` (ya lo hace `loadImage`) y el servidor debe enviar cabeceras CORS válidas, de lo contrario `toDataURL()` lanzará un `SecurityError`.
