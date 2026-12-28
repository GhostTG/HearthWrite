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
  const particles = [];
  let canvas, ctx, width, height, frame, lastFrame, pointer;

  function pageMatches() {
    switch (root.getAttribute('data-hw-cursor-fx') || 'activities') {
      case 'everywhere': return true;
      case 'studio': return location.pathname.indexOf('/studio') !== -1 || !!document.querySelector(studio);
      case 'activities': return !!document.querySelector(activities);
      default: return false;
    }
  }

  function resize() {
    if (!ctx) return;
    width = canvas.clientWidth;
    height = canvas.clientHeight;
    // Cap particle canvas to 1x DPR so laptop integrated GPUs don't clear/paint 4x pixels per frame.
    const dpr = 1;
    canvas.width = Math.max(1, Math.ceil(width * dpr));
    canvas.height = Math.max(1, Math.ceil(height * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }

  function mount() {
    if (ctx) {
      if (canvas.style.display === 'none') canvas.style.display = 'block';
      return true;
    }
    canvas = document.createElement('canvas');
    ctx = canvas.getContext('2d', { alpha: true, desynchronized: true });
    if (!ctx) return false;
    canvas.className = 'hw-cursor-fx-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;z-index:99990;display:block';
    document.body.appendChild(canvas);
    resize();
    return true;
  }

  function reset() {
    if (frame !== undefined) window.cancelAnimationFrame(frame);
    frame = lastFrame = pointer = undefined;
    particles.length = 0;
    if (canvas) canvas.remove();
    canvas = ctx = undefined;
  }

  function tick(now) {
    const interval = 1000 / 45;
    if (lastFrame !== undefined && now - lastFrame < interval - 0.5) {
      frame = window.requestAnimationFrame(tick);
      return;
    }
    lastFrame = now;
    ctx.clearRect(0, 0, width, height);
    let alive = 0;
    for (let idx = 0; idx < particles.length; idx++) {
      const p = particles[idx];
      if (++p.life >= p.maxLife) continue;
      p.vx *= 0.89;
      p.vy = p.vy * 0.89 + 0.24;
      p.x += p.vx;
      p.y += p.vy;

      const t = 1 - p.life / p.maxLife;
      const alpha = p.alpha * t * t;
      const size = Math.max(1.2, p.r * (0.5 + 0.6 * t) * 2);
      ctx.globalAlpha = alpha;
      ctx.fillStyle = p.color;
      ctx.fillRect(p.x - size * 0.5, p.y - size * 0.5, size, size);
      particles[alive++] = p;
    }
    ctx.globalAlpha = 1;
    particles.length = alive;
    if (alive > 0) {
      frame = window.requestAnimationFrame(tick);
    } else {
      frame = undefined;
      lastFrame = undefined;
      if (canvas) canvas.style.display = 'none';
    }
  }

  function emit(x, y, kind, heading = 0, velocity = 0, lineHeight = 0) {
    if (!mount()) return;
    const move = kind === 'move';
    const key = kind === 'key';
    const sentence = kind === 'sentence';
    const count = move ? 1 : key ? 2 : sentence ? 14 : 6;
    const spread = kind === 'click' ? 2 : sentence ? 1.25 : key ? 0.7 : 0.85;
    const speedScale = move ? Math.min(0.6, 0.2 + velocity * 0.28) : key ? 0.55 : sentence ? 1.05 : 0.72;
    const palette = activeColors();
    for (let i = 0; i < count; i++) {
      const startY = y + Math.random() * (lineHeight * 0.75);
      const angle = heading + (Math.random() - 0.5) * Math.PI * spread - 0.2;
      const speed = (2.2 + Math.pow(Math.random(), 0.7) * 6.8) * speedScale;
      particles.push({
        x, y: startY,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 1.1,
        r: (move ? 0.9 : key ? 1.0 : sentence ? 1.5 : 1.2) + Math.random() * (sentence ? 2.2 : 1.1),
        color: palette[Math.floor(Math.random() * palette.length)],
        alpha: (0.75 + Math.random() * 0.25) * (move ? 0.55 : key ? 0.82 : 1),
        life: 0,
        maxLife: Math.floor((sentence ? 24 : key ? 12 : 15) + Math.random() * 10),
      });
    }
    if (particles.length > 48) particles.splice(0, particles.length - 48);
    if (frame === undefined) frame = window.requestAnimationFrame(tick);
  }

  function pointerMove(e) {
    if (e.pointerType === 'touch' || !(e.target instanceof Element) ||
        e.target.closest(ownFx) || (!cosUrl && !e.target.closest(interactive))) {
      pointer = undefined;
      return;
    }
    const { clientX: x, clientY: y, timeStamp: time } = e;
    const previous = pointer;
    if (previous) {
      if (time - previous.time < 36) return;
      const dx = x - previous.x, dy = y - previous.y;
      const distance = Math.hypot(dx, dy);
      if (distance < 28) return;
      emit(x, y, 'move', Math.atan2(-dy, -dx), distance / Math.max(1, time - previous.time));
    }
    pointer = { x, y, time };
  }

  function pointerDown(e) {
    if (e.button !== 0 || !(e.target instanceof Element) || e.target.closest(ownFx)) return;
    emit(e.clientX, e.clientY, 'click');
  }

  function sync() {
    applyCustomCursorCss();
    const on = !motion.matches && pageMatches();
    const method = on ? 'addEventListener' : 'removeEventListener';
    window[method]('pointermove', pointerMove, { passive: true });
    window[method]('pointerdown', pointerDown, { passive: true });
    window[method]('resize', resize, { passive: true });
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
