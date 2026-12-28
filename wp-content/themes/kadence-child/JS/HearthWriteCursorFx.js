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
  let canvas, ctx, width, height, frame, lastFrame, pointer, prevBounds;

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
    canvas.width = Math.max(1, Math.ceil(width));
    canvas.height = Math.max(1, Math.ceil(height));
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    prevBounds = undefined;
  }

  function mount() {
    if (ctx) {
      if (canvas.style.display === 'none') canvas.style.display = 'block';
      return true;
    }
    canvas = document.createElement('canvas');
    ctx = canvas.getContext('2d');
    if (!ctx) return false;
    canvas.className = 'hw-cursor-fx-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;z-index:99990;transform:translateZ(0);will-change:transform;contain:strict;display:block';
    document.body.appendChild(canvas);
    resize();
    return true;
  }

  function reset() {
    if (frame !== undefined) window.cancelAnimationFrame(frame);
    frame = lastFrame = pointer = prevBounds = undefined;
    particles.length = 0;
    if (canvas) canvas.remove();
    canvas = ctx = undefined;
  }

  function tick(now) {
    const interval = 1000 / 60;
    if (lastFrame !== undefined && now - lastFrame < interval - 0.5) {
      frame = window.requestAnimationFrame(tick);
      return;
    }
    lastFrame = lastFrame === undefined ? now : Math.max(lastFrame + interval, now - interval);
    if (prevBounds) {
      ctx.clearRect(prevBounds.x, prevBounds.y, prevBounds.w, prevBounds.h);
    } else {
      ctx.clearRect(0, 0, width, height);
    }
    let alive = 0;
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    for (let idx = 0; idx < particles.length; idx++) {
      const p = particles[idx];
      if (++p.life >= p.maxLife) continue;
      p.vx *= 0.89;
      p.vy = p.vy * 0.89 + 0.28;
      p.x += p.vx;
      p.y += p.vy;
      p.trail.push([p.x, p.y]);
      if (p.trail.length > 5) p.trail.shift();

      const t = 1 - p.life / p.maxLife;
      const alpha = p.alpha * t * t;
      const rad = Math.max(0.6, p.r * (0.45 + 0.55 * t));
      const pad = rad * 2.5 + 4;
      for (let i = 0; i < p.trail.length; i++) {
        const tx = p.trail[i][0], ty = p.trail[i][1];
        if (tx - pad < minX) minX = tx - pad;
        if (ty - pad < minY) minY = ty - pad;
        if (tx + pad > maxX) maxX = tx + pad;
        if (ty + pad > maxY) maxY = ty + pad;
      }

      ctx.strokeStyle = p.color;
      ctx.globalAlpha = alpha * 0.65;
      ctx.lineWidth = Math.max(0.7, p.r * 0.8 * t);
      ctx.lineCap = 'round';
      ctx.beginPath();
      ctx.moveTo(p.trail[0][0], p.trail[0][1]);
      for (let i = 1; i < p.trail.length; i++) ctx.lineTo(p.trail[i][0], p.trail[i][1]);
      ctx.stroke();

      ctx.save();
      ctx.translate(p.x, p.y);
      ctx.rotate(Math.atan2(p.vy, p.vx));
      ctx.globalAlpha = alpha;
      ctx.fillStyle = p.color;
      ctx.beginPath();
      ctx.moveTo(rad * 1.6, 0);
      ctx.quadraticCurveTo(0, -rad * 0.9, -rad * 1.3, 0);
      ctx.quadraticCurveTo(0, rad * 0.9, rad * 1.6, 0);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
      particles[alive++] = p;
    }
    ctx.globalAlpha = 1;
    particles.length = alive;
    if (alive > 0 && minX < maxX && minY < maxY) {
      const bx = Math.max(0, Math.floor(minX));
      const by = Math.max(0, Math.floor(minY));
      const bw = Math.min(width - bx, Math.ceil(maxX - bx));
      const bh = Math.min(height - by, Math.ceil(maxY - by));
      prevBounds = { x: bx, y: by, w: bw, h: bh };
      frame = window.requestAnimationFrame(tick);
    } else {
      frame = undefined;
      lastFrame = undefined;
      prevBounds = undefined;
      if (canvas) canvas.style.display = 'none';
    }
  }

  function emit(x, y, kind, heading = 0, velocity = 0, lineHeight = 0) {
    if (!mount()) return;
    const move = kind === 'move';
    const key = kind === 'key';
    const sentence = kind === 'sentence';
    const count = move ? (velocity > 0.65 ? 2 : 1) : key ? 3 : sentence ? 26 : 8;
    const spread = kind === 'click' ? 2 : sentence ? 1.25 : key ? 0.7 : 0.85;
    const speedScale = move ? Math.min(0.65, 0.2 + velocity * 0.3) : key ? 0.55 : sentence ? 1.1 : 0.72;
    const palette = activeColors();
    for (let i = 0; i < count; i++) {
      const startY = y + Math.random() * (lineHeight * 0.75);
      const angle = heading + (Math.random() - 0.5) * Math.PI * spread - 0.2;
      const speed = (2.4 + Math.pow(Math.random(), 0.7) * 7.8) * speedScale;
      particles.push({
        x, y: startY,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 1.3,
        r: (move ? 0.7 : key ? 0.9 : sentence ? 1.5 : 1.1) + Math.pow(Math.random(), 1.7) * (sentence ? 3.4 : move ? 1 : key ? 1.4 : 2.1),
        color: palette[Math.floor(Math.random() * palette.length)],
        alpha: (0.75 + Math.random() * 0.25) * (move ? 0.50 : key ? 0.82 : 1),
        life: 0,
        maxLife: Math.floor((sentence ? 30 : key ? 14 : 18) + Math.random() * 14),
        trail: [[x, startY]],
      });
    }
    if (particles.length > 160) particles.splice(0, particles.length - 160);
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
      const dx = x - previous.x, dy = y - previous.y;
      const distance = Math.hypot(dx, dy);
      if (distance < 14) return;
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
