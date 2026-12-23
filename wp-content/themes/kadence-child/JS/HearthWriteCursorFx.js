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
      cosStyleEl.textContent = "html, body, body * { cursor: url('" + safe + "') 4 4, auto !important; }";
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
    if (cosUrl) return true;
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
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.ceil(width * dpr));
    canvas.height = Math.max(1, Math.ceil(height * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }

  function mount() {
    if (ctx) return true;
    canvas = document.createElement('canvas');
    ctx = canvas.getContext('2d');
    if (!ctx) return false;
    canvas.className = 'hw-cursor-fx-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;z-index:99990';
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
    const interval = 1000 / 60;
    if (lastFrame !== undefined && now - lastFrame < interval - 0.5) {
      frame = window.requestAnimationFrame(tick);
      return;
    }
    lastFrame = lastFrame === undefined ? now : Math.max(lastFrame + interval, now - interval);
    ctx.clearRect(0, 0, width, height);
    let alive = 0;
    for (const p of particles) {
      if (++p.life >= p.maxLife) continue;
      p.vx *= 0.89;
      p.vy = p.vy * 0.89 + 0.28;
      p.x += p.vx;
      p.y += p.vy;
      p.trail.push([p.x, p.y]);
      if (p.trail.length > 5) p.trail.shift();

      const t = 1 - p.life / p.maxLife;
      const alpha = p.alpha * t * t;
      ctx.save();
      ctx.strokeStyle = p.color;
      ctx.globalAlpha = alpha * 0.65;
      ctx.lineWidth = Math.max(0.7, p.r * 0.8 * t);
      ctx.lineCap = 'round';
      ctx.beginPath();
      ctx.moveTo(...p.trail[0]);
      for (let i = 1; i < p.trail.length; i++) ctx.lineTo(...p.trail[i]);
      ctx.stroke();
      ctx.restore();

      const rad = Math.max(0.6, p.r * (0.45 + 0.55 * t));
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
    particles.length = alive;
    frame = alive ? window.requestAnimationFrame(tick) : undefined;
    if (!alive) lastFrame = undefined;
  }

  function emit(x, y, kind, heading = 0, velocity = 0, lineHeight = 0) {
    if (!mount()) return;
    const move = kind === 'move';
    const key = kind === 'key';
    const sentence = kind === 'sentence';
    const count = move ? (velocity > 0.65 ? 2 : 1) : key ? 3 : sentence ? 26 : 8;
    const spread = kind === 'click' ? 2 : sentence ? 1.25 : key ? 0.7 : 0.85;
    const speedScale = move ? Math.min(0.65, 0.2 + velocity * 0.3) : key ? 0.55 : sentence ? 1.1 : 0.72;
    for (let i = 0; i < count; i++) {
      const startY = y + Math.random() * (lineHeight * 0.75);
      const angle = heading + (Math.random() - 0.5) * Math.PI * spread - 0.2;
      const speed = (2.4 + Math.pow(Math.random(), 0.7) * 7.8) * speedScale;
      particles.push({
        x, y: startY,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 1.3,
        r: (move ? 0.7 : key ? 0.9 : sentence ? 1.5 : 1.1) + Math.pow(Math.random(), 1.7) * (sentence ? 3.4 : move ? 1 : key ? 1.4 : 2.1),
        color: activeColors()[Math.floor(Math.random() * activeColors().length)],
        alpha: (0.75 + Math.random() * 0.25) * (move ? 0.50 : key ? 0.82 : 1),
        life: 0,
        maxLife: Math.floor((sentence ? 30 : key ? 14 : 18) + Math.random() * 14),
        trail: [[x, startY]],
      });
    }
    if (particles.length > 240) particles.splice(0, particles.length - 240);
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

  function fieldCaret(field) {
    const end = field.selectionEnd;
    if (end === null) return null;
    const rect = field.getBoundingClientRect();
    const style = window.getComputedStyle(field);
    const singleLine = field instanceof HTMLInputElement;
    const mirror = document.createElement('div');
    const metrics = [
      'font', 'line-height', 'letter-spacing', 'word-spacing', 'tab-size', 'text-transform',
      'text-indent', 'text-align', 'direction', 'padding', 'border-width',
      'overflow-wrap', 'word-break',
    ];
    mirror.style.cssText = 'position:fixed;top:0;left:-9999px;visibility:hidden;overflow:hidden;box-sizing:border-box;border-style:solid';
    for (const prop of metrics) mirror.style.setProperty(prop, style.getPropertyValue(prop));
    mirror.style.width = field.clientWidth + parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth) + 'px';
    mirror.style.whiteSpace = singleLine || field.wrap === 'off' ? 'pre' : 'pre-wrap';
    mirror.textContent = field.value.slice(0, end);
    const marker = document.createElement('span');
    marker.textContent = '\u200b';
    mirror.appendChild(marker);
    if (end < field.value.length) {
      mirror.appendChild(document.createTextNode(field.value.slice(end)));
    }
    document.body.appendChild(mirror);
    const caret = marker.getBoundingClientRect();
    const box = mirror.getBoundingClientRect();
    mirror.remove();
    const h = caret.height || parseFloat(style.lineHeight) || parseFloat(style.fontSize) || 16;
    return {
      x: rect.left + caret.left - box.left - field.scrollLeft,
      y: singleLine ? rect.top + (rect.height - h) / 2 : rect.top + caret.top - box.top - field.scrollTop,
      height: h,
    };
  }

  function editorCaret(editor) {
    const selection = window.getSelection();
    if (!selection || !selection.rangeCount || !editor.contains(selection.focusNode)) return null;
    const range = selection.getRangeAt(0).cloneRange();
    range.setStart(selection.focusNode, selection.focusOffset);
    range.collapse(true);
    let caret = range.getBoundingClientRect();
    if (!caret.height) {
      const rects = range.getClientRects();
      if (rects.length && rects[0].height) caret = rects[0];
    }
    if (caret.height) return { x: caret.left, y: caret.top, height: caret.height };

    // Collapsed ranges at line/word end often report 0x0 in Chrome/ProseMirror; measure the preceding char.
    const node = selection.focusNode;
    if (node && node.nodeType === Node.TEXT_NODE && selection.focusOffset > 0) {
      try {
        const prev = document.createRange();
        prev.setStart(node, selection.focusOffset - 1);
        prev.setEnd(node, selection.focusOffset);
        const pr = prev.getBoundingClientRect();
        if (pr.height) return { x: pr.right, y: pr.top, height: pr.height };
      } catch {}
    }

    const block = node instanceof Element && node !== editor
      ? node
      : (node && node.parentElement && editor.contains(node.parentElement) ? node.parentElement : editor);
    const rect = block.getBoundingClientRect();
    const style = window.getComputedStyle(block);
    return {
      x: rect.left + parseFloat(style.borderLeftWidth) + parseFloat(style.paddingLeft),
      y: rect.top + parseFloat(style.borderTopWidth) + parseFloat(style.paddingTop),
      height: parseFloat(style.lineHeight) || parseFloat(style.fontSize) || 18,
    };
  }

  function lastTypedChar(e, target) {
    if (typeof e.data === 'string' && e.data.length > 0) return e.data;
    if (target instanceof HTMLTextAreaElement || target instanceof HTMLInputElement) {
      const pos = target.selectionEnd || 0;
      return pos > 0 ? target.value.slice(pos - 1, pos) : '';
    }
    const sel = window.getSelection();
    if (sel && sel.focusNode && sel.focusNode.nodeType === Node.TEXT_NODE && sel.focusOffset > 0) {
      return (sel.focusNode.textContent || '').slice(sel.focusOffset - 1, sel.focusOffset);
    }
    return '';
  }

  function input(e) {
    const target = e.target;
    if (e.isComposing || !(target instanceof HTMLElement) || target.closest(ownFx)) return;
    if (e.inputType && /^delete/.test(e.inputType)) return;
    const ch = lastTypedChar(e, target);
    const sentence = /[.!?]$/.test(ch);
    const word = !sentence && (/[\s\u00a0]$/.test(ch) || e.inputType === 'insertParagraph' || e.inputType === 'insertLineBreak');
    const kind = sentence ? 'sentence' : word ? 'word' : 'key';
    if (kind === 'key' && !ch && e.inputType && !/^insert/.test(e.inputType)) return;

    let caret;
    if (target instanceof HTMLTextAreaElement ||
        (target instanceof HTMLInputElement && /^(text|search|tel|url|email)$/.test(target.type))) {
      caret = fieldCaret(target);
    } else if (target.isContentEditable) {
      caret = editorCaret(target.closest('.ProseMirror') || target);
    }
    if (caret && caret.height > 0 && caret.x >= 0 && caret.x <= window.innerWidth &&
        caret.y + caret.height >= 0 && caret.y <= window.innerHeight) {
      emit(caret.x, caret.y, kind, 0, 0, caret.height);
    }
  }

  function sync() {
    applyCustomCursorCss();
    const on = !motion.matches && pageMatches();
    const method = on ? 'addEventListener' : 'removeEventListener';
    window[method]('pointermove', pointerMove, { passive: true });
    window[method]('pointerdown', pointerDown, { passive: true });
    window[method]('input', input, true);
    window[method]('resize', resize);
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
