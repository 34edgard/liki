
class LikiCv {
  constructor(id, d = '2d') {
    this.canvas = document.getElementById(id);
    if (!this.canvas) {
      throw new Error(`❌ Canvas con id "${id}" no encontrado`);
    }
    this.ctx = this.canvas.getContext(d);

    this.styles = {};
    this.imgs = {};
    this.objects = {};

    // Capas (z-index por id de objeto)
    this.layers = {};
    this.defaultLayer = 0;

    // Cache de imágenes cargadas
    this.imgCache = {};

    // Listeners de eventos
    this._listeners = {};

    // Loop de animación
    this.loop = null;
  }

  // ============================================================
  // 🎞️ ANIMACIÓN
  // ============================================================
  animate(fn, fps = 60) {
    if (this.loop) clearInterval(this.loop);
    this.loop = setInterval(() => {
      this.clearCanvas();
      try {
        fn(this);
      } catch (e) {
        console.error('Error en función de animación:', e);
      }
    }, 1000 / fps);
    return this;
  }

  stopAnimation() {
    if (this.loop) {
      clearInterval(this.loop);
      this.loop = null;
    }
    return this;
  }

  // ============================================================
  // 🎨 ESTILOS
  // ============================================================
  loadStyles(styles) {
    this.styles = styles;
    return this;
  }

  style(styles = '') {
    const list = styles.split(' ').filter(Boolean);
    for (const prop of list) {
      const styleSet = this.styles[prop];
      if (!styleSet) continue;
      for (const id in styleSet) {
        this.ctx[id] = styleSet[id];
      }
    }
    return this;
  }

  // ============================================================
  // 🖼️ IMÁGENES
  // ============================================================
  /**
   * Precarga una imagen y la guarda en cache.
   * @returns {Promise<HTMLImageElement>}
   */
  loadImage(key, url) {
    return new Promise((resolve, reject) => {
      if (this.imgCache[key]) return resolve(this.imgCache[key]);
      const img = new Image();
      img.crossOrigin = 'anonymous'; // necesario para exportar canvas
      img.onload = () => {
        this.imgCache[key] = img;
        this.imgs[key] = img;
        resolve(img);
      };
      img.onerror = () => reject(new Error(`❌ No se pudo cargar la imagen: ${url}`));
      img.src = url;
    });
  }

  /**
   * Precarga un lote de imágenes: { key: url, ... }
   */
  async loadImgs(urls = {}) {
    const entries = Object.entries(urls);
    await Promise.all(entries.map(([k, url]) => this.loadImage(k, url)));
    return this;
  }

  /**
   * Dibuja una imagen usando cache. Si no está cacheada, la carga.
   * Firma compatible con la original + soporte de clave.
   */
  img(urlOrKey, sx = 0, sy = 0, sw = 100, sh = 100, dx = 50, dy = 50, dw = 100, dh = 100) {
    this.error(() => {
      const cached = this.imgCache[urlOrKey] || this.imgs[urlOrKey];
      if (cached) {
        this.ctx.drawImage(cached, sx, sy, sw, sh, dx, dy, dw, dh);
        return;
      }
      const imge = new Image();
      imge.crossOrigin = 'anonymous';
      imge.onload = () => {
        this.imgCache[urlOrKey] = imge;
        this.ctx.drawImage(imge, sx, sy, sw, sh, dx, dy, dw, dh);
      };
      imge.onerror = () => console.error(`❌ Error cargando imagen: ${urlOrKey}`);
      imge.src = urlOrKey;
    }, 'imagen');
    return this;
  }

  /**
   * Dibuja una imagen cacheada por clave, escalada a un rectángulo destino.
   */
  drawImage(key, dx, dy, dw, dh) {
    const img = this.imgCache[key] || this.imgs[key];
    if (!img) {
      console.warn(`⚠️ Imagen "${key}" no cargada. Usa loadImage()`);
      return this;
    }
    this.ctx.drawImage(img, dx, dy, dw, dh);
    return this;
  }

  // ============================================================
  // 📦 OBJETOS Y CAPAS
  // ============================================================
  object(id, object) {
    this.objects[id] = object;
    if (object.layer !== undefined) this.layers[id] = object.layer;
    return this;
  }

  setObjects(objects) {
    this.objects = objects;
    for (const id in objects) {
      if (objects[id].layer !== undefined) this.layers[id] = objects[id].layer;
    }
    return this;
  }

  getObjects() {
    return this.objects;
  }

  getObject(id) {
    return this.objects[id];
  }

  getObjectState(id) {
    return this.objects[id]?.state;
  }

  removeObject(id) {
    delete this.objects[id];
    delete this.layers[id];
    return this;
  }

  /** Asigna capa a un objeto (menor = más atrás). */
  setLayer(id, layer) {
    this.layers[id] = layer;
    if (this.objects[id]) this.objects[id].layer = layer;
    return this;
  }

  getLayer(id) {
    return this.layers[id] ?? this.defaultLayer;
  }

  /** Devuelve IDs ordenados por capa (de atrás hacia adelante). */
  getSortedIds() {
    return Object.keys(this.objects).sort(
      (a, b) => this.getLayer(a) - this.getLayer(b)
    );
  }

  // ============================================================
  // 🖌️ DIBUJO DE OBJETOS
  // ============================================================
  draw(id) {
    const obj = this.getObject(id);
    if (!obj) {
      console.warn(`⚠️ Objeto "${id}" no existe`);
      return this;
    }
    const { type, state } = obj;
    if (!state || !state.position) return this;

    try {
      if (type === 'rect') {
        this.rect(state.position.x, state.position.y, state.size.w, state.size.h);
      } else if (type === 'circle') {
        this.circle(state.position.x, state.position.y, state.size.r ?? state.size.w / 2);
      } else if (type === 'text') {
        this.text(state.text ?? id, state.position.x, state.position.y, state.size ?? 16, state.font);
      } else if (type === 'image' && state.imageKey) {
        this.drawImage(state.imageKey, state.position.x, state.position.y, state.size.w, state.size.h);
      } else if (typeof this[type] === 'function') {
        this[type](state.position.x, state.position.y, state.size.w, state.size.h);
      }
    } catch (e) {
      console.error(`Error dibujando objeto "${id}":`, e);
    }
    return this;
  }

  drawAll() {
    for (const id of this.getSortedIds()) {
      this.draw(id);
    }
    return this;
  }

  // ============================================================
  // ⚡ EVENTOS
  // ============================================================
  /**
   * Registra un evento del canvas.
   * @param {string} type - 'click' | 'mousedown' | 'mouseup' | 'mousemove' | 'keydown' etc.
   * @param {Function} handler
   */
  on(type, handler) {
    const bound = (e) => handler(e, this);
    this.canvas.addEventListener(type, bound);
    if (!this._listeners[type]) this._listeners[type] = [];
    this._listeners[type].push(bound);
    return this;
  }

  off(type, handler) {
    const list = this._listeners[type];
    if (!list) return this;
    if (!handler) {
      list.forEach((h) => this.canvas.removeEventListener(type, h));
      delete this._listeners[type];
    } else {
      const idx = list.indexOf(handler);
      if (idx > -1) {
        this.canvas.removeEventListener(type, list[idx]);
        list.splice(idx, 1);
      }
    }
    return this;
  }

  /**
   * Obtiene coordenadas del mouse/touch relativas al canvas.
   */
  getMousePos(e) {
    const rect = this.canvas.getBoundingClientRect();
    const clientX = e.touches ? e.touches[0].clientX : e.clientX;
    const clientY = e.touches ? e.touches[0].clientY : e.clientY;
    return {
      x: (clientX - rect.left) * (this.canvas.width / rect.width),
      y: (clientY - rect.top) * (this.canvas.height / rect.height),
    };
  }

  /** Hace clickeable un objeto. */
  onObjectClick(id, handler) {
    this.on('click', (e) => {
      const { x, y } = this.getMousePos(e);
      if (this.pointInObject(id, x, y)) handler(this.objects[id], e, this);
    });
    return this;
  }

  // ============================================================
  // 💥 COLISIONES
  // ============================================================
  /** Bounding box de un objeto. */
  getBounds(id) {
    const obj = this.getObject(id);
    if (!obj || !obj.state || !obj.state.position) return null;
    const { x, y } = obj.state.position;
    const { w = 0, h = 0, r } = obj.state.size || {};
    if (obj.type === 'circle' && r) {
      return { x: x - r, y: y - r, w: r * 2, h: r * 2, cx: x, cy: y, r };
    }
    return { x, y, w, h };
  }

  /** Colisión AABB (rectángulo-rectángulo). */
  aabbCollide(a, b) {
    return a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
  }

  /** Colisión círculo-círculo. */
  circleCollide(c1, c2) {
    const dx = c1.cx - c2.cx;
    const dy = c1.cy - c2.cy;
    const dist = Math.sqrt(dx * dx + dy * dy);
    return dist < c1.r + c2.r;
  }

  /** Colisión círculo-rectángulo. */
  circleRectCollide(circle, rect) {
    const nearestX = Math.max(rect.x, Math.min(circle.cx, rect.x + rect.w));
    const nearestY = Math.max(rect.y, Math.min(circle.cy, rect.y + rect.h));
    const dx = circle.cx - nearestX;
    const dy = circle.cy - nearestY;
    return dx * dx + dy * dy < circle.r * circle.r;
  }

  /** Colisión genérica entre dos objetos por id. */
  collides(idA, idB) {
    const a = this.getBounds(idA);
    const b = this.getBounds(idB);
    if (!a || !b) return false;
    const aCircle = 'r' in a;
    const bCircle = 'r' in b;
    if (aCircle && bCircle) return this.circleCollide(a, b);
    if (aCircle && !bCircle) return this.circleRectCollide(a, b);
    if (!aCircle && bCircle) return this.circleRectCollide(b, a);
    return this.aabbCollide(a, b);
  }

  /** ¿Está el punto (x,y) dentro del objeto? */
  pointInObject(id, x, y) {
    const b = this.getBounds(id);
    if (!b) return false;
    if ('r' in b) {
      const dx = x - b.cx;
      const dy = y - b.cy;
      return dx * dx + dy * dy <= b.r * b.r;
    }
    return x >= b.x && x <= b.x + b.w && y >= b.y && y <= b.y + b.h;
  }

  // ============================================================
  // 📸 CAPTURAS / EXPORTACIÓN
  // ============================================================
  /**
   * Obtiene el canvas como DataURL.
   * @param {string} type - 'image/png' | 'image/jpeg' | 'image/webp'
   * @param {number} quality - 0..1 (solo jpeg/webp)
   */
  toDataURL(type = 'image/png', quality = 1) {
    try {
      return this.canvas.toDataURL(type, quality);
    } catch (e) {
      console.error('❌ Error exportando canvas (posible imagen cross-origin):', e);
      return null;
    }
  }

  /** Convierte el canvas en Blob. */
  toBlob(type = 'image/png', quality = 1) {
    return new Promise((resolve, reject) => {
      try {
        this.canvas.toBlob((blob) => {
          if (blob) resolve(blob);
          else reject(new Error('❌ No se pudo crear el Blob'));
        }, type, quality);
      } catch (e) {
        reject(e);
      }
    });
  }

  /**
   * Descarga el canvas en el formato indicado.
   * @param {string} filename - nombre sin extensión
   * @param {string} type - 'png' | 'jpeg' | 'webp'
   * @param {number} quality
   */
  download(filename = 'canvas', type = 'png', quality = 1) {
    const mime = `image/${type}`;
    try {
      const link = document.createElement('a');
      link.download = `${filename}.${type}`;
      link.href = this.canvas.toDataURL(mime, quality);
      link.click();
      return this;
    } catch (e) {
      console.error('❌ Error descargando canvas:', e);
      return this;
    }
  }

  /** Convierte el canvas a un elemento <img>. */
  toImage(type = 'image/png') {
    const img = new Image();
    img.src = this.toDataURL(type);
    return img;
  }

  /** Abre el canvas en una nueva pestaña. */
  openInNewTab(type = 'image/png') {
    const data = this.toDataURL(type);
    if (!data) return this;
    const win = window.open();
    if (win) win.document.write(`<img src="${data}" />`);
    return this;
  }

  // ============================================================
  // 🧹 UTILIDADES
  // ============================================================
  clearCanvas(x = 0, y = 0) {
    this.ctx.clearRect(x, y, this.canvas.width, this.canvas.height);
    return this;
  }

  resizeCanvas(width, height) {
    if (!this.canvas) return this;
    this.canvas.width = width ?? window.innerWidth * 0.8;
    this.canvas.height = height ?? window.innerHeight * 0.8;
    return this;
  }

  // ============================================================
  // ✏️ PRIMITIVAS DE DIBUJO
  // ============================================================
  rect(x, y, w, h) {
    try {
      this.ctx.fillRect(x, y, w, h);
      return this;
    } catch (e) {
      console.error('Error en rect:', e);
      return this;
    }
  }

  circle(x, y, r) {
    try {
      this.ctx.beginPath();
      this.ctx.arc(x, y, r, 0, Math.PI * 2);
      this.ctx.fill();
      return this;
    } catch (e) {
      console.error('Error en circle:', e);
      return this;
    }
  }

  line(x1, y1, x2, y2) {
    try {
      this.ctx.beginPath();
      this.ctx.moveTo(x1, y1);
      this.ctx.lineTo(x2, y2);
      this.ctx.stroke();
      return this;
    } catch (e) {
      console.error('Error en line:', e);
      return this;
    }
  }

  text(text, x = 0, y = 0, size = 16, font = 'Arial') {
    try {
      this.ctx.font = `${size}px ${font}`;
      this.ctx.fillText(text, x, y);
      return this;
    } catch (e) {
      console.error('Error en text:', e);
      return this;
    }
  }

  triangle(x1, y1, x2, y2, x3, y3) {
    try {
      this.ctx.beginPath();
      this.ctx.moveTo(x1, y1);
      this.ctx.lineTo(x2, y2);
      this.ctx.lineTo(x3, y3);
      this.ctx.closePath();
      this.ctx.fill();
      return this;
    } catch (e) {
      console.error('Error en triangle:', e);
      return this;
    }
  }

  // ============================================================
  // 🚨 MANEJO DE ERRORES
  // ============================================================
  error(callback, message) {
    try {
      callback();
    } catch (e) {
      console.error(`Error en ${message}:`, e);
    }
  }
}