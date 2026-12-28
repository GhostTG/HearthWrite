(function () {
  'use strict';

  const root = document.documentElement;
  const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const DEFAULT_COLORS = ['#e87747', '#c17052', '#b85c3a', '#f0a27a', '#d45d31'];
  const STYLE_PALETTES = {
    cozy:      ['#faf0e4', '#f0c27b', '#d9824c', '#e8a86b'],
    pastel:    ['#ffffff', '#ff7aa2', '#76c8f5', '#c89bff'],
    pixel:     ['#f7f3ff', '#5be7ff', '#ffd166', '#ff6b9d'],
    celestial: ['#eef4ff', '#ebd089', '#8cb8f5', '#c4d9ff'],
    botanical: ['#edf6ee', '#cfa666', '#7ed195', '#a8d9b5'],
    neon:      ['#f0f9ff', '#00f0ff', '#ff4ecd', '#9d4edd'],
    gothic:    ['#f3ece8', '#e8bc72', '#c23b50', '#9a8ca8'],
    phoenix:   ['#fff2c6', '#f2a447', '#e86a33', '#c84b26'],
  };

  let cosUrl = (window.hwCursorCosmetic && window.hwCursorCosmetic.url) || '';
  let cosStyle = (window.hwCursorCosmetic && window.hwCursorCosmetic.style) || '';
  let cosStyleEl = null;

  function activeColors() {
    return (cosStyle && STYLE_PALETTES[cosStyle]) || DEFAULT_COLORS;
  }

  function applyCustomCursorCss() {
    if (cosUrl) {
      if (!cosStyleEl) {
        cosStyleEl = document.createElement('style');
        cosStyleEl.id = 'hw-global-cosmetic-cursor';
        document.head.appendChild(cosStyleEl);
      }
      const safe = String(cosUrl).replace(/'/g, '');
      cosStyleEl.textContent = "html, body { cursor: url('" + safe + "') 4 4, auto; }";
    } else if (cosStyleEl) {
      cosStyleEl.textContent = '';
    }
  }

  const activities = '[data-hw-island="solo-studio"], [data-hw-island="craft-studies"], .hw-ss';
  const studio = activities + ', body.hw-author-dashboard-page, body.hw-story-manager-page, [data-hw-island="story-manager"], .hw-author-dashboard, .hw-sm-desk';
  const ownFx = '[data-hw-sprint-own-fx="1"]';
  const interactive = 'a[href], button, input, textarea, select, label, summary, [role="button"], [role="link"], [tabindex], [contenteditable]:not([contenteditable="false"]), .ProseMirror';

  // Pre-allocated pool of tiny GPU-composited teardrop spark nodes (zero full-viewport <canvas> texture uploads).
  const POOL_SIZE = 36;
  const pool = [];
  const active = [];
  let container = null;
  let frame = undefined;
  let lastFrame = undefined;
  let pointer = undefined;

  function pageMatches() {
    switch (root.getAttribute('data-hw-cursor-fx') || 'activities') {
      case 'everywhere': return true;
      case 'studio': return location.pathname.indexOf('/studio') !== -1 || !!document.querySelector(studio);
      case 'activities': return !!document.querySelector(activities);
      default: return false;
    }
  }

  function ensurePool() {
    if (container) return true;
    if (!document.body) return false;
    container = document.createElement('div');
    container.className = 'hw-cursor-fx-layer';
    container.setAttribute('aria-hidden', 'true');
    container.style.cssText = 'position:fixed;top:0;left:0;width:0;height:0;overflow:visible;pointer-events:none;z-index:99990;contain:layout style';
    const frag = document.createDocumentFragment();
    for (let i = 0; i < POOL_SIZE; i++) {
      const el = document.createElement('span');
      el.style.cssText = 'position:fixed;top:0;left:0;width:10px;height:5px;border-radius:80% 20% 80% 20% / 50% 50% 50% 50%;pointer-events:none;opacity:0;will-change:transform,opacity;transform:translate3d(-9999px,-9999px,0)';
      frag.appendChild(el);
      pool.push({ el: el, inUse: false, x: 0, y: 0, vx: 0, vy: 0, r: 1, alpha: 1, life: 0, maxLife: 18 });
    }
    container.appendChild(frag);
    document.body.appendChild(container);
    return true;
  }

  function reset() {
    if (frame !== undefined) window.cancelAnimationFrame(frame);
    frame = lastFrame = pointer = undefined;
    for (let i = 0; i < active.length; i++) {
      const p = active[i];
      p.inUse = false;
      p.el.style.opacity = '0';
      p.el.style.transform = 'translate3d(-9999px,-9999px,0)';
    }
    active.length = 0;
  }

  function acquire() {
    for (let i = 0; i < pool.length; i++) {
      if (!pool[i].inUse) {
        pool[i].inUse = true;
        return pool[i];
      }
    }
    // Recycle oldest active particle smoothly.
    if (active.length > 0) {
      const oldest = active.shift();
      oldest.inUse = true;
      return oldest;
    }
    return null;
  }

  function tick(now) {
    const dt = lastFrame === undefined ? 1 : Math.min(2.2, (now - lastFrame) / 16.667);
    lastFrame = now;
    let alive = 0;
    for (let i = 0; i < active.length; i++) {
      const p = active[i];
      p.life += dt;
      if (p.life >= p.maxLife) {
        p.inUse = false;
        p.el.style.opacity = '0';
        p.el.style.transform = 'translate3d(-9999px,-9999px,0)';
        continue;
      }
      const drag = Math.pow(0.89, dt);
      p.vx *= drag;
      p.vy = p.vy * drag + 0.26 * dt;
      p.x += p.vx * dt;
      p.y += p.vy * dt;

      const t = 1 - p.life / p.maxLife;
      const alpha = p.alpha * t * t;
      const scale = p.r * (0.45 + 0.65 * t);
      const angle = Math.atan2(p.vy, p.vx);

      p.el.style.opacity = alpha.toFixed(3);
      p.el.style.transform = 'translate3d(' + p.x.toFixed(1) + 'px,' + p.y.toFixed(1) + 'px,0) rotate(' + angle.toFixed(2) + 'rad) scale(' + scale.toFixed(2) + ')';
      active[alive++] = p;
    }
    active.length = alive;
    if (alive > 0) {
      frame = window.requestAnimationFrame(tick);
    } else {
      frame = undefined;
      lastFrame = undefined;
    }
  }

  function emit(x, y, kind, heading, velocity, lineHeight) {
    if (!ensurePool()) return;
    heading = heading || 0;
    velocity = velocity || 0;
    lineHeight = lineHeight || 0;
    const move = kind === 'move';
    const key = kind === 'key';
    const sentence = kind === 'sentence';
    const count = move ? (velocity > 0.7 ? 2 : 1) : key ? 3 : sentence ? 16 : 7;
    const spread = kind === 'click' ? 2 : sentence ? 1.25 : key ? 0.7 : 0.85;
    const speedScale = move ? Math.min(0.65, 0.22 + velocity * 0.3) : key ? 0.55 : sentence ? 1.1 : 0.75;
    const palette = activeColors();
    for (let i = 0; i < count; i++) {
      const p = acquire();
      if (!p) break;
      const startY = y + Math.random() * (lineHeight * 0.75);
      const angle = heading + (Math.random() - 0.5) * Math.PI * spread - 0.2;
      const speed = (2.4 + Math.pow(Math.random(), 0.7) * 7.2) * speedScale;
      const color = palette[Math.floor(Math.random() * palette.length)];
      p.x = x;
      p.y = startY;
      p.vx = Math.cos(angle) * speed;
      p.vy = Math.sin(angle) * speed - 1.2;
      p.r = (move ? 0.55 : key ? 0.65 : sentence ? 1.05 : 0.8) + Math.random() * (sentence ? 0.8 : 0.55);
      p.alpha = (0.78 + Math.random() * 0.22) * (move ? 0.65 : key ? 0.85 : 1);
      p.life = 0;
      p.maxLife = (sentence ? 28 : key ? 14 : 18) + Math.random() * 10;
      p.el.style.background = color;
      active.push(p);
    }
    if (frame === undefined && active.length > 0) {
      lastFrame = undefined;
      frame = window.requestAnimationFrame(tick);
    }
  }

  function pointerMove(e) {
    if (e.pointerType === 'touch' || !(e.target instanceof Element) ||
        e.target.closest(ownFx) || (!cosUrl && !e.target.closest(interactive))) {
      pointer = undefined;
      return;
    }
    const x = e.clientX, y = e.clientY, time = e.timeStamp;
    const previous = pointer;
    if (previous) {
      if (time - previous.time < 24) return;
      const dx = x - previous.x, dy = y - previous.y;
      const distance = Math.hypot(dx, dy);
      if (distance < 18) return;
      emit(x, y, 'move', Math.atan2(-dy, -dx), distance / Math.max(1, time - previous.time), 0);
    }
    pointer = { x: x, y: y, time: time };
  }

  function pointerDown(e) {
    if (e.button !== 0 || !(e.target instanceof Element) || e.target.closest(ownFx)) return;
    emit(e.clientX, e.clientY, 'click', 0, 0, 0);
  }

  function sync() {
    applyCustomCursorCss();
    const on = !motion.matches && pageMatches();
    const method = on ? 'addEventListener' : 'removeEventListener';
    window[method]('pointermove', pointerMove, { passive: true });
    window[method]('pointerdown', pointerDown, { passive: true });
    if (!on) reset();
  }

  window.addEventListener('hw:cursor-cosmetic-change', function (ev) {
    const d = (ev && ev.detail) || {};
    cosUrl = d.url || '';
    cosStyle = d.style || '';
    sync();
  });
  window.addEventListener('hw:cursor-fx-change', sync);
  motion.addEventListener('change', sync);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sync, { once: true });
  else sync();
})();
