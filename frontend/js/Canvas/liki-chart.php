class LikiChart {
  /**
   * @param {string} canvasId - id del canvas
   * @param {object} options - configuración general
   */
  constructor(canvasId, options = {}) {
    this.cv = new LikiCv(canvasId);

    this.opts = {
      type: 'bar',              // 'bar' | 'line' | 'pie' | 'donut' | 'area'
      width: null,              // si null, usa el tamaño actual del canvas
      height: null,
      padding: 40,              // margen interno
      colors: ['#4e79a7', '#f28e2b', '#e15759', '#76b7b2', '#59a14f', '#edc949', '#af7aa1', '#ff9da7'],
      background: null,         // color de fondo (null = transparente)
      title: null,
      titleColor: '#222',
      titleSize: 18,
      axisColor: '#888',
      axisTextColor: '#555',
      axisFontSize: 12,
      gridColor: '#eee',
      showGrid: true,
      showLegend: true,
      legendColor: '#333',
      legendSize: 12,
      showValues: true,         // mostrar valores sobre barras/porciones
      valueColor: '#222',
      valueSize: 12,
      animated: true,
      animationDuration: 600,   // ms
      fps: 60,
      barGap: 0.3,              // 0..1 separación entre barras
      lineWidth: 2,
      pointRadius: 3,
      donutInner: 0.55,         // 0..1 (para donut)
      tooltip: true,            // activa detección de hover
      ...options,
    };

    this.data = [];
    this._animState = { t: 0 };
    this._hoverIndex = -1;
    this._slices = [];          // cache para hover en pie/donut
    this._bars = [];            // cache para hover en bar
    this._bound = false;

    this._init();
  }

  // ==========================================================
  // 🛠️ INICIALIZACIÓN
  // ==========================================================
  _init() {
    if (this.opts.width || this.opts.height) {
      this.cv.resizeCanvas(this.opts.width, this.opts.height);
    } else {
      this.cv.resizeCanvas();
    }
    this._applyBackground();
    if (this.opts.tooltip) this._bindTooltip();
  }

  _applyBackground() {
    if (this.opts.background) {
      this.cv.ctx.save();
      this.cv.ctx.fillStyle = this.opts.background;
      this.cv.ctx.fillRect(0, 0, this.cv.canvas.width, this.cv.canvas.height);
      this.cv.ctx.restore();
    }
  }

  // ==========================================================
  // 📊 DATOS
  // ==========================================================
  /**
   * @param {Array} data - [{ label, value, color? }, ...]
   */
  setData(data) {
    if (!Array.isArray(data)) throw new Error('setData espera un array');
    this.data = data.map((d, i) => ({
      label: String(d.label ?? i),
      value: Number(d.value ?? 0),
      color: d.color || this.opts.colors[i % this.opts.colors.length],
    }));
    return this;
  }

  /** Cambia el tipo de gráfico y redibuja. */
  setType(type) {
    this.opts.type = type;
    return this.render();
  }

  // ==========================================================
  // 🎬 RENDER
  // ==========================================================
  render() {
    this._applyBackground();
    if (this.opts.animated) {
      this._animateIn();
    } else {
      this._animState.t = 1;
      this._draw();
    }
    return this;
  }

  _animateIn() {
    this.cv.stopAnimation();
    const start = performance.now();
    const dur = this.opts.animationDuration;
    this.cv.animate((c) => {
      const now = performance.now();
      this._animState.t = Math.min(1, (now - start) / dur);
      this._applyBackground();
      this._draw();
      if (this._animState.t >= 1) c.stopAnimation();
    }, this.opts.fps);
  }

  _draw() {
    const ctx = this.cv.ctx;
    const W = this.cv.canvas.width;
    const H = this.cv.canvas.height;

    // Título
    if (this.opts.title) {
      ctx.save();
      ctx.fillStyle = this.opts.titleColor;
      ctx.font = `bold ${this.opts.titleSize}px sans-serif`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'top';
      ctx.fillText(this.opts.title, W / 2, this.opts.padding / 2);
      ctx.restore();
    }

    const p = this.opts.padding;
    const topOffset = this.opts.title ? this.opts.titleSize + 10 : 0;

    if (this.opts.type === 'pie' || this.opts.type === 'donut') {
      this._drawPie(W / 2, H / 2 + topOffset / 2, Math.min(W, H) / 2 - p, topOffset);
    } else {
      const plot = {
        x: p,
        y: p + topOffset,
        w: W - p * 2,
        h: H - p * 2 - topOffset - (this.opts.showLegend ? 30 : 0),
      };
      if (this.opts.type === 'bar') this._drawBar(plot);
      else if (this.opts.type === 'line') this._drawLine(plot, false);
      else if (this.opts.type === 'area') this._drawLine(plot, true);
    }

    if (this.opts.showLegend) this._drawLegend(W, H);
  }

  // ==========================================================
  // 📈 BARRAS
  // ==========================================================
  _drawBar(plot) {
    const ctx = this.cv.ctx;
    const max = Math.max(...this.data.map((d) => d.value), 1);
    const n = this.data.length || 1;
    const slot = plot.w / n;
    const barW = slot * (1 - this.opts.barGap);
    const t = this._animState.t;

    // Grid + eje Y
    if (this.opts.showGrid) this._drawGridY(plot, max);

    this._bars = [];
    this.data.forEach((d, i) => {
      const x = plot.x + slot * i + (slot - barW) / 2;
      const h = (d.value / max) * plot.h * t;
      const y = plot.y + plot.h - h;

      ctx.save();
      ctx.fillStyle = i === this._hoverIndex ? this._shade(d.color, -20) : d.color;
      ctx.fillRect(x, y, barW, h);
      ctx.restore();

      this._bars.push({ x, y, w: barW, h, index: i, data: d });

      // Valor encima
      if (this.opts.showValues && t > 0.9) {
        ctx.save();
        ctx.fillStyle = this.opts.valueColor;
        ctx.font = `${this.opts.valueSize}px sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';
        ctx.fillText(d.value, x + barW / 2, y - 4);
        ctx.restore();
      }

      // Etiqueta eje X
      this._drawAxisLabel(d.label, x + barW / 2, plot.y + plot.h + 15);
    });

    this._drawAxisLines(plot);
  }

  // ==========================================================
  // 📉 LÍNEAS / ÁREA
  // ==========================================================
  _drawLine(plot, isArea) {
    const ctx = this.cv.ctx;
    if (!this.data.length) return;
    const max = Math.max(...this.data.map((d) => d.value), 1);
    const n = this.data.length;
    const step = n > 1 ? plot.w / (n - 1) : 0;
    const t = this._animState.t;

    if (this.opts.showGrid) this._drawGridY(plot, max);

    const points = this.data.map((d, i) => ({
      x: plot.x + step * i,
      y: plot.y + plot.h - (d.value / max) * plot.h * t,
      data: d,
    }));

    // Área
    if (isArea) {
      const grad = ctx.createLinearGradient(0, plot.y, 0, plot.y + plot.h);
      grad.addColorStop(0, this._alpha(this.data[0].color, 0.45));
      grad.addColorStop(1, this._alpha(this.data[0].color, 0.02));
      ctx.save();
      ctx.fillStyle = grad;
      ctx.beginPath();
      ctx.moveTo(points[0].x, plot.y + plot.h);
      points.forEach((p) => ctx.lineTo(p.x, p.y));
      ctx.lineTo(points[points.length - 1].x, plot.y + plot.h);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
    }

    // Línea
    ctx.save();
    ctx.strokeStyle = this.data[0].color;
    ctx.lineWidth = this.opts.lineWidth;
    ctx.lineJoin = 'round';
    ctx.beginPath();
    points.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
    ctx.stroke();
    ctx.restore();

    // Puntos
    this._bars = [];
    points.forEach((p, i) => {
      ctx.save();
      ctx.fillStyle = i === this._hoverIndex ? this._shade(p.data.color, -20) : p.data.color;
      ctx.beginPath();
      ctx.arc(p.x, p.y, this.opts.pointRadius + (i === this._hoverIndex ? 2 : 0), 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
      this._bars.push({ x: p.x - 8, y: p.y - 8, w: 16, h: 16, index: i, data: p.data });

      this._drawAxisLabel(p.data.label, p.x, plot.y + plot.h + 15);
    });

    this._drawAxisLines(plot);
  }

  // ==========================================================
  // 🥧 PIE / DONA
  // ==========================================================
  _drawPie(cx, cy, radius, topOffset) {
    const ctx = this.cv.ctx;
    const total = this.data.reduce((s, d) => s + d.value, 0) || 1;
    const t = this._animState.t;
    const inner = this.opts.type === 'donut' ? radius * this.opts.donutInner : 0;

    let angle = -Math.PI / 2;
    this._slices = [];

    this.data.forEach((d, i) => {
      const sweep = (d.value / total) * Math.PI * 2 * t;
      const end = angle + sweep;

      ctx.save();
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      if (inner > 0) {
        ctx.arc(cx, cy, radius, angle, end);
        ctx.arc(cx, cy, inner, end, angle, true);
      } else {
        ctx.arc(cx, cy, radius, angle, end);
      }
      ctx.closePath();
      ctx.fillStyle = i === this._hoverIndex ? this._shade(d.color, -20) : d.color;
      ctx.fill();
      ctx.restore();

      this._slices.push({ start: angle, end, index: i, data: d });

      // Etiqueta valor
      if (this.opts.showValues && t > 0.5 && sweep > 0.25) {
        const mid = (angle + end) / 2;
        const rMid = inner > 0 ? (radius + inner) / 2 : radius * 0.65;
        const lx = cx + Math.cos(mid) * rMid;
        const ly = cy + Math.sin(mid) * rMid;
        ctx.save();
        ctx.fillStyle = '#fff';
        ctx.font = `bold ${this.opts.valueSize}px sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(d.value, lx, ly);
        ctx.restore();
      }

      angle = end;
    });
  }

  // ==========================================================
  // 🏷️ LEYENDA
  // ==========================================================
  _drawLegend(W, H) {
    const ctx = this.cv.ctx;
    const items = this.data;
    const size = this.opts.legendSize;
    const box = 12;
    const gap = 16;

    ctx.save();
    ctx.font = `${size}px sans-serif`;
    ctx.textBaseline = 'middle';
    const widths = items.map((d) => ctx.measureText(d.label).width + box + 8);
    const total = widths.reduce((a, b) => a + b + gap, 0) - gap;
    let x = (W - total) / 2;
    const y = H - 18;

    items.forEach((d, i) => {
      ctx.fillStyle = d.color;
      ctx.fillRect(x, y - box / 2, box, box);
      ctx.fillStyle = this.opts.legendColor;
      ctx.fillText(d.label, x + box + 6, y);
      x += widths[i] + gap;
    });
    ctx.restore();
  }

  // ==========================================================
  // 🧭 EJES Y GRID
  // ==========================================================
  _drawAxisLines(plot) {
    const ctx = this.cv.ctx;
    ctx.save();
    ctx.strokeStyle = this.opts.axisColor;
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(plot.x, plot.y);
    ctx.lineTo(plot.x, plot.y + plot.h);
    ctx.lineTo(plot.x + plot.w, plot.y + plot.h);
    ctx.stroke();
    ctx.restore();
  }

  _drawGridY(plot, max) {
    const ctx = this.cv.ctx;
    const steps = 5;
    ctx.save();
    ctx.strokeStyle = this.opts.gridColor;
    ctx.fillStyle = this.opts.axisTextColor;
    ctx.font = `${this.opts.axisFontSize}px sans-serif`;
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    for (let i = 0; i <= steps; i++) {
      const v = (max / steps) * i;
      const y = plot.y + plot.h - (v / max) * plot.h;
      ctx.beginPath();
      ctx.moveTo(plot.x, y);
      ctx.lineTo(plot.x + plot.w, y);
      ctx.stroke();
      ctx.fillText(Math.round(v), plot.x - 6, y);
    }
    ctx.restore();
  }

  _drawAxisLabel(label, x, y) {
    const ctx = this.cv.ctx;
    ctx.save();
    ctx.fillStyle = this.opts.axisTextColor;
    ctx.font = `${this.opts.axisFontSize}px sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText(label, x, y);
    ctx.restore();
  }

  // ==========================================================
  // 🖱️ TOOLTIP / HOVER
  // ==========================================================
  _bindTooltip() {
    if (this._bound) return;
    this._bound = true;
    this.cv.on('mousemove', (e) => {
      const { x, y } = this.cv.getMousePos(e);
      const idx = this._hitTest(x, y);
      if (idx !== this._hoverIndex) {
        this._hoverIndex = idx;
        this._animState.t = 1;
        this._draw();
      }
      if (idx >= 0) {
        this.cv.canvas.style.cursor = 'pointer';
        this._showTooltip(e, this.data[idx]);
      } else {
        this.cv.canvas.style.cursor = 'default';
        this._hideTooltip();
      }
    });
    this.cv.on('mouseleave', () => {
      this._hoverIndex = -1;
      this._hideTooltip();
      this._draw();
    });
  }

  _hitTest(x, y) {
    if (this.opts.type === 'pie' || this.opts.type === 'donut') {
      const cx = this.cv.canvas.width / 2;
      const cy = this.cv.canvas.height / 2 + (this.opts.title ? (this.opts.titleSize + 10) / 2 : 0);
      const ang = Math.atan2(y - cy, x - cx);
      const norm = (ang + Math.PI / 2 + Math.PI * 2) % (Math.PI * 2);
      for (const s of this._slices) {
        const start = (s.start + Math.PI / 2 + Math.PI * 2) % (Math.PI * 2);
        const end = (s.end + Math.PI / 2 + Math.PI * 2) % (Math.PI * 2);
        if (start <= end ? norm >= start && norm < end : norm >= start || norm < end) {
          return s.index;
        }
      }
      return -1;
    }
    for (const b of this._bars) {
      if (x >= b.x && x <= b.x + b.w && y >= b.y && y <= b.y + b.h) return b.index;
    }
    return -1;
  }

  _showTooltip(e, item) {
    let tip = document.getElementById('liki-tooltip');
    if (!tip) {
      tip = document.createElement('div');
      tip.id = 'liki-tooltip';
      Object.assign(tip.style, {
        position: 'fixed',
        padding: '6px 10px',
        background: 'rgba(0,0,0,0.8)',
        color: '#fff',
        borderRadius: '6px',
        font: '12px sans-serif',
        pointerEvents: 'none',
        zIndex: 9999,
        transition: 'opacity .15s',
      });
      document.body.appendChild(tip);
    }
    tip.textContent = `${item.label}: ${item.value}`;
    tip.style.left = e.clientX + 12 + 'px';
    tip.style.top = e.clientY + 12 + 'px';
    tip.style.opacity = '1';
  }

  _hideTooltip() {
    const tip = document.getElementById('liki-tooltip');
    if (tip) tip.style.opacity = '0';
  }

  // ==========================================================
  // 🎨 UTILIDADES DE COLOR
  // ==========================================================
  _shade(hex, percent) {
    const n = parseInt(hex.replace('#', ''), 16);
    const r = Math.max(0, Math.min(255, (n >> 16) + percent));
    const g = Math.max(0, Math.min(255, ((n >> 8) & 0xff) + percent));
    const b = Math.max(0, Math.min(255, (n & 0xff) + percent));
    return `rgb(${r},${g},${b})`;
  }

  _alpha(hex, a) {
    const n = parseInt(hex.replace('#', ''), 16);
    return `rgba(${n >> 16},${(n >> 8) & 0xff},${n & 0xff},${a})`;
  }

  // ==========================================================
  // 💾 EXPORTACIÓN
  // ==========================================================
  download(name = 'chart', type = 'png') {
    this.cv.download(name, type);
    return this;
  }

  toDataURL(type = 'image/png') {
    return this.cv.toDataURL(type);
  }

  destroy() {
    this.cv.stopAnimation();
    this._hideTooltip();
    this.cv.off('mousemove');
    this.cv.off('mouseleave');
    this._bound = false;
    return this;
  }
}