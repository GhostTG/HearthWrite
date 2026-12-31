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
    sakura:    ['#fff3f8', '#ffd6e8', '#ff9ec2', '#f2c252'],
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

  // Compact 1x GPU-composited sliding canvas (max 576x576 vs 3072x1728 2x full-viewport = ~16x fewer pixels uploaded per frame).
  const MAX_CANVAS = 576;
  const EDGE_MARGIN = 44;
  const MAX_PARTICLES = 160;
  const particles = [];

  let canvas, ctx, cw = 0, ch = 0, vw = 0, vh = 0;
  let ox = -9999, oy = -9999, parked = true;
  let dirtyX = 0, dirtyY = 0, dirtyW = 0, dirtyH = 0, hasDirty = false;
  let frame, lastFrame, pointer;
  let lastTarget = null, lastTargetAllowed = false;

  function pageMatches() {
    switch (root.getAttribute('data-hw-cursor-fx') || 'activities') {
      case 'everywhere': return true;
      case 'studio': return location.pathname.indexOf('/studio') !== -1 || !!document.querySelector(studio);
      case 'activities': return !!document.querySelector(activities);
      default: return false;
    }
  }

  function resize() {
    vw = window.innerWidth || document.documentElement.clientWidth || 1024;
    vh = window.innerHeight || document.documentElement.clientHeight || 768;
    if (!canvas || !ctx) return;
    const nw = Math.max(64, Math.min(vw, MAX_CANVAS));
    const nh = Math.max(64, Math.min(vh, MAX_CANVAS));
    if (nw !== cw || nh !== ch) {
      cw = nw;
      ch = nh;
      canvas.width = cw;
      canvas.height = ch;
      canvas.style.width = cw + 'px';
      canvas.style.height = ch + 'px';
      hasDirty = false;
    }
  }

  function positionBox(cx, cy) {
    const maxOx = Math.max(0, vw - cw);
    const maxOy = Math.max(0, vh - ch);
    const nx = Math.max(0, Math.min(maxOx, Math.round(cx - cw * 0.5)));
    const ny = Math.max(0, Math.min(maxOy, Math.round(cy - ch * 0.5)));
    if (parked || nx !== ox || ny !== oy) {
      ox = nx;
      oy = ny;
      parked = false;
      canvas.style.transform = 'translate3d(' + ox + 'px,' + oy + 'px,0)';
    }
  }

  function parkBox() {
    if (!canvas || parked) return;
    if (hasDirty) {
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(dirtyX, dirtyY, dirtyW, dirtyH);
      hasDirty = false;
    }
    parked = true;
    ox = -9999;
    oy = -9999;
    canvas.style.transform = 'translate3d(-9999px,-9999px,0)';
  }

  function mount(cx, cy) {
    if (!ctx) {
      if (!document.body) return false;
      canvas = document.createElement('canvas');
      ctx = canvas.getContext('2d');
      if (!ctx) return false;
      canvas.className = 'hw-cursor-fx-canvas';
      canvas.setAttribute('aria-hidden', 'true');
      canvas.style.cssText = 'position:fixed;top:0;left:0;pointer-events:none;z-index:99990;will-change:transform;transform:translate3d(-9999px,-9999px,0);contain:strict';
      document.body.appendChild(canvas);
      parked = true;
      resize();
    }
    if (parked) {
      positionBox(cx, cy);
    }
    return true;
  }

  function reset() {
    if (frame !== undefined) window.cancelAnimationFrame(frame);
    frame = lastFrame = pointer = undefined;
    lastTarget = null;
    lastTargetAllowed = false;
    particles.length = 0;
    hasDirty = false;
    parked = true;
    if (canvas) canvas.remove();
    canvas = ctx = undefined;
    cw = ch = 0;
  }

  function tick(now) {
    // Smooth delta-time scaled to 60Hz baseline — avoids 60Hz vsync frame-skipping judder.
    const dt = lastFrame === undefined ? 1 : Math.min(2, Math.max(0.25, (now - lastFrame) / 16.6667));
    lastFrame = now;

    ctx.setTransform(1, 0, 0, 1, 0, 0);
    if (hasDirty) {
      ctx.clearRect(dirtyX, dirtyY, dirtyW, dirtyH);
      hasDirty = false;
    }

    const drag = dt === 1 ? 0.89 : Math.pow(0.89, dt);
    const grav = 0.28 * dt;
    let alive = 0;
    let minX = 1e9, minY = 1e9, maxX = -1e9, maxY = -1e9;
    let newestX = 0, newestY = 0;

    for (let i = 0; i < particles.length; i++) {
      const p = particles[i];
      p.life += dt;
      if (p.life >= p.maxLife) continue;
      p.vx *= drag;
      p.vy = p.vy * drag + grav;
      p.x += p.vx * dt;
      p.y += p.vy * dt;

      const tx = p.tx;
      const ty = p.ty;
      if (tx.length >= 5) {
        tx.shift();
        ty.shift();
      }
      tx.push(p.x);
      ty.push(p.y);

      if (p.x < minX) minX = p.x;
      if (p.y < minY) minY = p.y;
      if (p.x > maxX) maxX = p.x;
      if (p.y > maxY) maxY = p.y;
      newestX = p.x;
      newestY = p.y;
      particles[alive++] = p;
    }
    particles.length = alive;

    if (alive === 0) {
      frame = undefined;
      lastFrame = undefined;
      parkBox();
      return;
    }

    // Hysteresis repositioning: keep the compact canvas stationary until the active cursor head
    // approaches the border, avoiding redundant style.transform writes every frame during sweeps.
    const headMargin = Math.min(110, Math.floor(Math.min(cw, ch) * 0.25));
    const headOut =
      newestX < ox + headMargin ||
      newestX > ox + cw - headMargin ||
      newestY < oy + headMargin ||
      newestY > oy + ch - headMargin;
    const spanX = maxX - minX;
    const spanY = maxY - minY;
    const cloudFits = spanX <= cw - EDGE_MARGIN * 2 && spanY <= ch - EDGE_MARGIN * 2;
    const cloudOut =
      cloudFits &&
      (minX < ox + EDGE_MARGIN ||
        maxX > ox + cw - EDGE_MARGIN ||
        minY < oy + EDGE_MARGIN ||
        maxY > oy + ch - EDGE_MARGIN);

    if (parked || headOut || cloudOut) {
      const focusX = cloudFits ? (minX + maxX) * 0.5 : newestX;
      const focusY = cloudFits ? (minY + maxY) * 0.5 : newestY;
      positionBox(focusX, focusY);
    }

    ctx.lineCap = 'round';
    let lMinX = 1e9, lMinY = 1e9, lMaxX = -1e9, lMaxY = -1e9;

    for (let i = 0; i < alive; i++) {
      const p = particles[i];
      const lx = p.x - ox;
      const ly = p.y - oy;
      if (lx < -32 || lx > cw + 32 || ly < -32 || ly > ch + 32) continue;

      const t = 1 - p.life / p.maxLife;
      const alpha = p.alpha * t * t;
      const rad = Math.max(0.6, p.r * (0.45 + 0.55 * t));
      const pad = rad * 2.4 + 4;
      const tx = p.tx;
      const ty = p.ty;
      const tLen = tx.length;

      // Tapered ink/ember droplet trail
      if (tLen > 1) {
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.strokeStyle = p.color;
        ctx.globalAlpha = alpha * 0.65;
        ctx.lineWidth = Math.max(0.7, p.r * 0.8 * t);
        ctx.beginPath();
        const x0 = tx[0] - ox;
        const y0 = ty[0] - oy;
        ctx.moveTo(x0, y0);
        if (x0 - pad < lMinX) lMinX = x0 - pad;
        if (y0 - pad < lMinY) lMinY = y0 - pad;
        if (x0 + pad > lMaxX) lMaxX = x0 + pad;
        if (y0 + pad > lMaxY) lMaxY = y0 + pad;
        for (let j = 1; j < tLen; j++) {
          const jx = tx[j] - ox;
          const jy = ty[j] - oy;
          ctx.lineTo(jx, jy);
          if (jx - pad < lMinX) lMinX = jx - pad;
          if (jy - pad < lMinY) lMinY = jy - pad;
          if (jx + pad > lMaxX) lMaxX = jx + pad;
          if (jy + pad > lMaxY) lMaxY = jy + pad;
        }
        ctx.stroke();
      } else {
        if (lx - pad < lMinX) lMinX = lx - pad;
        if (ly - pad < lMinY) lMinY = ly - pad;
        if (lx + pad > lMaxX) lMaxX = lx + pad;
        if (ly + pad > lMaxY) lMaxY = ly + pad;
      }

      // Teardrop droplet head aligned to velocity vector (no ctx.save/restore)
      const angle = Math.atan2(p.vy, p.vx);
      const c = Math.cos(angle);
      const s = Math.sin(angle);
      ctx.setTransform(c, s, -s, c, lx, ly);
      ctx.globalAlpha = alpha;
      ctx.fillStyle = p.color;
      ctx.beginPath();
      ctx.moveTo(rad * 1.6, 0);
      ctx.quadraticCurveTo(0, -rad * 0.9, -rad * 1.3, 0);
      ctx.quadraticCurveTo(0, rad * 0.9, rad * 1.6, 0);
      ctx.closePath();
      ctx.fill();
    }

    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.globalAlpha = 1;

    if (lMinX < lMaxX && lMinY < lMaxY) {
      dirtyX = Math.max(0, Math.floor(lMinX));
      dirtyY = Math.max(0, Math.floor(lMinY));
      dirtyW = Math.min(cw - dirtyX, Math.ceil(lMaxX - dirtyX));
      dirtyH = Math.min(ch - dirtyY, Math.ceil(lMaxY - dirtyY));
      hasDirty = dirtyW > 0 && dirtyH > 0;
    }

    frame = window.requestAnimationFrame(tick);
  }

  function emit(x, y, kind, heading, velocity, lineHeight) {
    if (!mount(x, y)) return;
    heading = heading || 0;
    velocity = velocity || 0;
    lineHeight = lineHeight || 0;
    const move = kind === 'move';
    const key = kind === 'key';
    const sentence = kind === 'sentence';
    const count = move ? (velocity > 0.65 ? 2 : 1) : key ? 3 : sentence ? 26 : 8;
    const spread = kind === 'click' ? 2 : sentence ? 1.25 : key ? 0.7 : 0.85;
    const speedScale = move ? Math.min(0.65, 0.2 + velocity * 0.3) : key ? 0.55 : sentence ? 1.1 : 0.72;
    const palette = activeColors();
    const pLen = palette.length;
    for (let i = 0; i < count; i++) {
      const startY = y + Math.random() * (lineHeight * 0.75);
      const angle = heading + (Math.random() - 0.5) * Math.PI * spread - 0.2;
      const speed = (2.4 + Math.pow(Math.random(), 0.7) * 7.8) * speedScale;
      particles.push({
        x: x,
        y: startY,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 1.3,
        r: (move ? 0.7 : key ? 0.9 : sentence ? 1.5 : 1.1) + Math.pow(Math.random(), 1.7) * (sentence ? 3.4 : move ? 1 : key ? 1.4 : 2.1),
        color: palette[Math.floor(Math.random() * pLen)],
        alpha: (0.75 + Math.random() * 0.25) * (move ? 0.50 : key ? 0.82 : 1),
        life: 0,
        maxLife: Math.floor((sentence ? 30 : key ? 14 : 18) + Math.random() * 14),
        tx: [x],
        ty: [startY],
      });
    }
    if (particles.length > MAX_PARTICLES) {
      particles.splice(0, particles.length - MAX_PARTICLES);
    }
    if (frame === undefined) {
      lastFrame = undefined;
      frame = window.requestAnimationFrame(tick);
    }
  }

  function targetAllowed(target) {
    if (!(target instanceof Element)) return false;
    if (target === lastTarget) return lastTargetAllowed;
    lastTarget = target;
    lastTargetAllowed = !target.closest(ownFx) && (!!cosUrl || !!target.closest(interactive));
    return lastTargetAllowed;
  }

  function pointerMove(e) {
    if (e.pointerType === 'touch' || !targetAllowed(e.target)) {
      pointer = undefined;
      return;
    }
    const x = e.clientX;
    const y = e.clientY;
    const time = e.timeStamp;
    const previous = pointer;
    if (previous) {
      const dx = x - previous.x;
      const dy = y - previous.y;
      const distance = Math.hypot(dx, dy);
      if (distance < 14) return;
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
    lastTarget = null;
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
