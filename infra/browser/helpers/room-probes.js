// @ts-check
/**
 * Room matrix probes (P0-14): axe, contrast over the glow, focus, perf, reduced motion.
 *
 * These throw. Storybook's default a11y mode stays `test: 'todo'`. Room stories
 * opt into `test: 'error'` when a title segment is exactly `Room` or the story
 * carries the `room` tag (P0-15, `frontend/.storybook/preview.tsx`). `assertPassing`
 * raises on any miss, and the self-check exits 1 if a low-contrast sample is treated as a pass.
 *
 * Contrast reads computed colours in one evaluate and ratios them here. Named glow
 * points only — never a raster sweep.
 *
 * Gating scope (Tre, 2026-10-12): when `html[data-hw-room="1"]`, contrast, focus,
 * axe, reduced motion and reduced transparency measure Room surfaces only.
 * A surface is `[data-hw-room-root]`, `.hw-room-root`, `[data-hw-room-owned]`
 * or `.hw-room-owned`, plus descendants. The page stamp (`html[data-hw-room]`,
 * `body.hw-room`) is not a surface, and `[data-hw-room-time]` on the legacy lamp
 * is not one either. Flag-on pages with no surface pass those probes. Thresholds
 * on a surface are unchanged, including the "no text sample" failure. Fixture
 * pages with no `data-hw-room` still scan the whole document. DOM count and the
 * filtered-element budget stay page-wide and always fail the run.
 *
 * LCP (≤ 2500 ms) and CLS (≤ 0.05) are advisory on local XAMPP: the values are
 * recorded and warned, and they do not fail the run. Advisory is the default when
 * the page host is localhost, 127.0.0.1, or ::1. `ROOM_PERF_MODE=advisory` forces
 * that, and `ROOM_PERF_MODE=enforced` forces a failure, including on localhost.
 * Any other host (staging or production) enforces both budgets.
 */
const fs = require('fs');
const path = require('path');

const TEXT_SAMPLE = 'h1,h2,h3,h4,p,a,button,label,li';
const SAMPLE_CAP = 40;
const ROOM_SURFACE_SELECTORS = [
  '[data-hw-room-root]',
  '.hw-room-root',
  '[data-hw-room-owned]',
  '.hw-room-owned',
];
const ROOM_SURFACE_SELECTOR = ROOM_SURFACE_SELECTORS.join(', ');
const FOCUS_SELECTOR = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
const CLS_MAX = 0.05;
const NON_TEXT_MIN = 3;
const FAINT_ALPHA = { light: 0.66, dark: 0.55 };

function budgetsPath() {
  return path.resolve(__dirname, '..', '..', '..', 'design', 'assets', 'pipeline', 'py', 'budgets.json');
}

function loadBudgets() {
  const page = JSON.parse(fs.readFileSync(budgetsPath(), 'utf8'));
  const limits = page.page || {};
  const contrast = page.contrast || {};
  return {
    lcpMs: Number(limits.lcp_ms),
    domNodes: Number(limits.dom_nodes),
    filteredElements: Number(limits.svg_filter_elements),
    text: Number(contrast.text),
    largeText: Number(contrast.large_text),
  };
}

function round2(value) {
  if (value == null || Number.isNaN(value)) return null;
  return Math.round(value * 100) / 100;
}

function linChannel(channel) {
  const v = channel / 255;
  return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
}

function luminance(rgb) {
  return 0.2126 * linChannel(rgb[0]) + 0.7152 * linChannel(rgb[1]) + 0.0722 * linChannel(rgb[2]);
}

function contrastRatio(a, b) {
  const hi = Math.max(luminance(a), luminance(b));
  const lo = Math.min(luminance(a), luminance(b));
  return (hi + 0.05) / (lo + 0.05);
}

function composite(fg, bg) {
  const alpha = fg.length > 3 ? fg[3] : 1;
  return [
    fg[0] * alpha + bg[0] * (1 - alpha),
    fg[1] * alpha + bg[1] * (1 - alpha),
    fg[2] * alpha + bg[2] * (1 - alpha),
  ];
}

function parseColor(input) {
  if (!input) return null;
  const value = String(input).trim().toLowerCase();
  if (value === 'transparent') return [0, 0, 0, 0];
  const match = value.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)(?:\s*,\s*([\d.]+))?\s*\)/);
  if (!match) return null;
  return [Number(match[1]), Number(match[2]), Number(match[3]), match[4] == null ? 1 : Number(match[4])];
}

function splitCommas(body) {
  const parts = [];
  let depth = 0;
  let start = 0;
  for (let i = 0; i < body.length; i += 1) {
    const ch = body[i];
    if (ch === '(') depth += 1;
    else if (ch === ')') depth -= 1;
    else if (ch === ',' && depth === 0) {
      parts.push(body.slice(start, i).trim());
      start = i + 1;
    }
  }
  const tail = body.slice(start).trim();
  if (tail) parts.push(tail);
  return parts;
}

function parseStops(rest) {
  const stops = [];
  for (const part of splitCommas(rest)) {
    const rgba = part.match(/rgba\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*\)/);
    const pct = part.match(/([\d.]+)%\s*$/);
    const offset = pct ? Number(pct[1]) / 100 : null;
    if (/transparent/.test(part)) stops.push({ offset, color: [0, 0, 0, 0] });
    else if (rgba) stops.push({ offset, color: [Number(rgba[1]), Number(rgba[2]), Number(rgba[3]), Number(rgba[4])] });
  }
  if (stops[0] && stops[0].offset == null) stops[0].offset = 0;
  if (stops.length && stops[stops.length - 1].offset == null) stops[stops.length - 1].offset = 1;
  for (let i = 0; i < stops.length; i += 1) {
    if (stops[i].offset != null) continue;
    let prev = i - 1;
    while (prev >= 0 && stops[prev].offset == null) prev -= 1;
    let next = i + 1;
    while (next < stops.length && stops[next].offset == null) next += 1;
    const left = prev >= 0 ? stops[prev].offset : 0;
    const right = next < stops.length ? stops[next].offset : 1;
    const gap = next - prev;
    stops[i].offset = left + ((right - left) * (i - prev)) / gap;
  }
  return stops;
}

function parseGlow(glow) {
  const layers = [];
  const source = String(glow || '');
  const marker = /radial-gradient\(/g;
  let match = marker.exec(source);
  while (match) {
    let i = match.index + match[0].length;
    let depth = 1;
    const start = i;
    while (i < source.length && depth) {
      if (source[i] === '(') depth += 1;
      else if (source[i] === ')') depth -= 1;
      i += 1;
    }
    const body = source.slice(start, i - 1);
    const at = body.match(/at\s+([\d.]+)%\s+([\d.]+)%/);
    const size = body.match(/([\d.]+)%\s+([\d.]+)%/);
    const atIdx = body.indexOf('at ');
    const comma = atIdx >= 0 ? body.indexOf(',', atIdx) : -1;
    const stops = comma >= 0 ? parseStops(body.slice(comma + 1)) : [];
    if (at && size && stops.length) {
      layers.push({
        cx: Number(at[1]) / 100,
        cy: Number(at[2]) / 100,
        rx: Number(size[1]) / 100,
        ry: Number(size[2]) / 100,
        stops,
      });
    }
    match = marker.exec(source);
  }
  return layers;
}

function colorAt(stops, t) {
  if (!stops.length) return [0, 0, 0, 0];
  if (t <= stops[0].offset) return stops[0].color.slice();
  for (let i = 1; i < stops.length; i += 1) {
    if (t > stops[i].offset) continue;
    const left = stops[i - 1];
    const right = stops[i];
    const span = (right.offset - left.offset) || 1;
    const u = (t - left.offset) / span;
    return [0, 1, 2, 3].map((channel) => left.color[channel] + (right.color[channel] - left.color[channel]) * u);
  }
  return stops[stops.length - 1].color.slice();
}

function glowColor(layers, x, y, pageBg) {
  let color = pageBg.slice(0, 3);
  for (let i = layers.length - 1; i >= 0; i -= 1) {
    const layer = layers[i];
    const dx = (x - layer.cx) / (layer.rx || 1);
    const dy = (y - layer.cy) / (layer.ry || 1);
    const t = Math.hypot(dx, dy);
    const stop = t > 1 ? [0, 0, 0, 0] : colorAt(layer.stops, t);
    color = composite(stop, color);
  }
  return color;
}

function namedPoints(layers) {
  const points = [{ id: 'flat', x: 0.5, y: 0.92 }];
  layers.forEach((layer, index) => {
    points.push({ id: `glow-${index}`, x: layer.cx, y: layer.cy });
  });
  return points;
}

function cardIsOpaque(backgrounds) {
  return backgrounds.some((layer) => {
    const parsed = parseColor(layer);
    return !!(parsed && parsed[3] >= 0.99);
  });
}

function elementSurface(backgrounds, base) {
  let color = base.slice(0, 3);
  for (let i = backgrounds.length - 1; i >= 0; i -= 1) {
    const parsed = parseColor(backgrounds[i]);
    if (!parsed) continue;
    color = composite(parsed, color);
  }
  return color;
}

function isLargeText(fontSize, fontWeight) {
  const size = Number(fontSize) || 0;
  const weight = Number(fontWeight) || 400;
  return size >= 24 || (size >= 18.66 && weight >= 700);
}

function judgeText(sample, layers, pageBg, scheme, limits) {
  let minRatio = null;
  let minWhere = '';
  let minTarget = limits.text;
  let bodyContrast = null;
  const faintFloor = scheme === 'light' ? FAINT_ALPHA.light : FAINT_ALPHA.dark;
  const failures = [];
  for (const node of sample.texts || []) {
    const text = parseColor(node.color);
    if (!text) continue;
    const alpha = Math.min(1, (text[3] == null ? 1 : text[3]) * (Number(node.opacity) || 1));
    const rgba = [text[0], text[1], text[2], alpha];
    const cardLayers = node.backgrounds || [];
    const opaqueCard = cardIsOpaque(cardLayers);
    const rect = node.rect || { x: 0, y: 0, w: 0, h: 0 };
    const view = sample.viewport || { w: 1, h: 1 };
    const points = [];
    if (!opaqueCard && layers.length) {
      points.push({
        id: 'center',
        x: (rect.x + rect.w / 2) / (view.w || 1),
        y: (rect.y + rect.h / 2) / (view.h || 1),
      });
      for (const named of namedPoints(layers)) {
        const px = named.x * view.w;
        const py = named.y * view.h;
        if (px >= rect.x && px <= rect.x + rect.w && py >= rect.y && py <= rect.y + rect.h) points.push(named);
      }
    }
    const backgrounds = points.length
      ? points.map((point) => ({ id: point.id, color: elementSurface(cardLayers, glowColor(layers, point.x, point.y, pageBg)) }))
      : [{ id: 'surface', color: elementSurface(cardLayers, pageBg) }];
    const target = isLargeText(node.fontSize, node.fontWeight) ? limits.largeText : limits.text;
    for (const bg of backgrounds) {
      const ratio = contrastRatio(composite(rgba, bg.color), bg.color);
      if (minRatio == null || ratio < minRatio) {
        minRatio = ratio;
        minWhere = `${node.where} @ ${bg.id}`;
        minTarget = target;
      }
      if (node.tag === 'p' && (bodyContrast == null || ratio < bodyContrast)) bodyContrast = ratio;
      if (ratio + 1e-9 < target) {
        failures.push(`text contrast ${round2(ratio)} < ${target} at ${node.where} @ ${bg.id}`);
      }
    }
    if (alpha + 1e-9 < faintFloor && alpha < 0.999) {
      failures.push(`faint text alpha ${round2(alpha)} < ${faintFloor} at ${node.where}`);
    }
  }
  if ((!sample.texts || !sample.texts.length) && sample.scopeMode !== 'empty') {
    failures.push('text contrast: no text sample');
  }
  return { minTextContrast: round2(minRatio), minTextWhere: minWhere, minTextTarget: minTarget, bodyContrast: round2(bodyContrast), failures };
}

function judgeFocus(focus, limits) {
  if (focus && focus.mode === 'skipped') {
    return { minFocusContrast: null, focusMode: 'skipped', failures: [] };
  }
  if (!focus || focus.mode === 'none') {
    return { minFocusContrast: null, focusMode: 'none', failures: ['focus ring missing'] };
  }
  if (focus.mode === 'ua') {
    return { minFocusContrast: null, focusMode: 'ua', failures: [] };
  }
  const ring = parseColor(focus.color);
  const bg = parseColor(focus.background);
  if (!ring || !bg) {
    return { minFocusContrast: null, focusMode: focus.mode, failures: [] };
  }
  const ratio = contrastRatio(composite(ring, bg), bg);
  const failures = ratio + 1e-9 < NON_TEXT_MIN
    ? [`focus contrast ${round2(ratio)} < ${NON_TEXT_MIN}`]
    : [];
  return { minFocusContrast: round2(ratio), minNonTextContrast: round2(ratio), focusMode: focus.mode, failures, limits };
}

/**
 * LCP and CLS are advisory on local XAMPP and enforced on any other host.
 * `ROOM_PERF_MODE=advisory|enforced` overrides the host. DOM and filter budgets always fail the run.
 * @param {string} [pageUrl]
 * @param {string} [override]
 */
function resolvePerfMode(pageUrl, override) {
  const forced = String(override || process.env.ROOM_PERF_MODE || '').trim().toLowerCase();
  if (forced === 'advisory' || forced === 'enforced') return forced;
  let host = '';
  try {
    host = new URL(String(pageUrl || '')).hostname.toLowerCase();
  } catch (err) {
    host = '';
  }
  if (host === 'localhost' || host === '127.0.0.1' || host === '::1' || host === '[::1]') return 'advisory';
  return 'enforced';
}

function judgePerformance(metrics, limits) {
  const failures = [];
  const warnings = [];
  const advisory = metrics.perfMode === 'advisory';
  const timing = advisory ? warnings : failures;
  if (metrics.lcpMs != null && metrics.lcpMs > limits.lcpMs) {
    timing.push(`LCP ${Math.round(metrics.lcpMs)} ms > ${limits.lcpMs} ms`);
  }
  if (metrics.cls != null && metrics.cls > CLS_MAX) {
    timing.push(`CLS ${round2(metrics.cls)} > ${CLS_MAX}`);
  }
  if (metrics.domNodes > limits.domNodes) {
    failures.push(`DOM nodes ${metrics.domNodes} > ${limits.domNodes}`);
  }
  if (metrics.filteredElements > limits.filteredElements) {
    failures.push(`filtered elements ${metrics.filteredElements} > ${limits.filteredElements}`);
  }
  return { failures, warnings };
}

function judgeMotion(metrics) {
  const failures = [];
  if (metrics.runningAnimations > 0) {
    failures.push(`reduced motion: ${metrics.runningAnimations} running animation(s)`);
  }
  if (metrics.reducedTransparencyBlurs > 0) {
    failures.push(`reduced transparency: ${metrics.reducedTransparencyBlurs} blur(s) still applied`);
  }
  return failures;
}

function judgeAxe(axe) {
  const failures = [];
  const serious = axe.serious || 0;
  const critical = axe.critical || 0;
  if (serious > 0 || critical > 0) {
    const rules = (axe.rules || []).map((rule) => rule.id).join(', ');
    failures.push(`axe serious ${serious}, critical ${critical}${rules ? ` (${rules})` : ''}`);
  }
  return failures;
}

/**
 * @param {Record<string, any>} metrics
 * @param {{text: number, largeText: number, lcpMs: number, domNodes: number, filteredElements: number}} limits
 */
function buildResult(metrics, limits) {
  const pageBg = parseColor(metrics.pageBg) || [255, 255, 255, 1];
  const layers = parseGlow(metrics.glow || '');
  const text = judgeText(metrics, layers, pageBg.slice(0, 3), metrics.scheme === 'light' ? 'light' : 'dark', limits);
  const focus = judgeFocus(metrics.focus, limits);
  const perf = judgePerformance(metrics, limits);
  const failures = [
    ...text.failures,
    ...focus.failures,
    ...judgeAxe(metrics.axe || {}),
    ...judgeMotion(metrics),
    ...perf.failures,
  ];
  return {
    minTextContrast: text.minTextContrast,
    minTextWhere: text.minTextWhere,
    minTextTarget: text.minTextTarget,
    bodyContrast: text.bodyContrast,
    minNonTextContrast: focus.minNonTextContrast == null ? null : focus.minNonTextContrast,
    minFocusContrast: focus.minFocusContrast,
    focusMode: focus.focusMode,
    axeSerious: (metrics.axe && metrics.axe.serious) || 0,
    axeCritical: (metrics.axe && metrics.axe.critical) || 0,
    axeRules: (metrics.axe && metrics.axe.rules) || [],
    lcpMs: metrics.lcpMs == null ? null : Math.round(metrics.lcpMs),
    cls: round2(metrics.cls || 0),
    domNodes: metrics.domNodes || 0,
    filteredElements: metrics.filteredElements || 0,
    runningAnimations: metrics.runningAnimations || 0,
    reducedTransparencyBlurs: metrics.reducedTransparencyBlurs || 0,
    probeScope: metrics.scopeMode || 'document',
    perfMode: metrics.perfMode === 'advisory' ? 'advisory' : 'enforced',
    perfWarnings: perf.warnings,
    failures,
  };
}

function assertPassing(result) {
  if (!result || !Array.isArray(result.failures)) {
    throw new Error('Room probe failed: missing failure list. Probes must be able to fail, not report-only.');
  }
  if (result.failures.length) {
    throw new Error(`Room probe failed:\n- ${result.failures.join('\n- ')}`);
  }
}

function publicSummary(result) {
  return {
    minTextContrast: result.minTextContrast,
    minTextWhere: result.minTextWhere,
    minTextTarget: result.minTextTarget,
    bodyContrast: result.bodyContrast,
    minNonTextContrast: result.minNonTextContrast,
    minFocusContrast: result.minFocusContrast,
    focusMode: result.focusMode,
    axeSerious: result.axeSerious,
    axeCritical: result.axeCritical,
    axeRules: result.axeRules,
    lcpMs: result.lcpMs,
    cls: result.cls,
    domNodes: result.domNodes,
    filteredElements: result.filteredElements,
    runningAnimations: result.runningAnimations,
    reducedTransparencyBlurs: result.reducedTransparencyBlurs,
    probeScope: result.probeScope || 'document',
    perfMode: result.perfMode || 'enforced',
    perfWarnings: result.perfWarnings || [],
    failures: result.failures,
  };
}

async function readSample(page) {
  return page.evaluate(({ textSelector, surfaceSelector, focusSelector, sampleCap }) => {
    function resolveRoomScope() {
      const roomOn = document.documentElement.getAttribute('data-hw-room') === '1';
      if (!roomOn) return { mode: 'document', roots: [] };
      const matched = Array.from(document.querySelectorAll(surfaceSelector));
      const roots = matched.filter((el) => !matched.some((other) => other !== el && other.contains(el)));
      if (!roots.length) return { mode: 'empty', roots: [] };
      return { mode: 'room', roots };
    }

    const scope = resolveRoomScope();
    const root = document.documentElement;
    const style = getComputedStyle(root);
    const tint = style.getPropertyValue('--hw-pg-tint-rgb').trim();
    let glow = style.getPropertyValue('--hw-pg-glow').trim();
    if (tint) glow = glow.replace(/var\(\s*--hw-pg-tint-rgb\s*\)/g, tint);
    const resolve = (value) => {
      if (!value) return '';
      const probe = document.createElement('span');
      probe.style.color = value;
      (document.body || root).appendChild(probe);
      const resolved = getComputedStyle(probe).color;
      probe.remove();
      return resolved && resolved.indexOf('rgb') === 0 ? resolved : '';
    };
    const tokenBg = resolve(style.getPropertyValue('--hw-pg-bg').trim());
    const pageBg = tokenBg || getComputedStyle(document.body).backgroundColor;
    const texts = [];
    /** @type {Element[]} */
    let nodes = [];
    if (scope.mode === 'document') {
      nodes = Array.from(document.querySelectorAll(textSelector));
    } else if (scope.mode === 'room') {
      const seen = new Set();
      for (const surface of scope.roots) {
        const list = [];
        if (surface.matches(textSelector)) list.push(surface);
        surface.querySelectorAll(textSelector).forEach((el) => list.push(el));
        for (const el of list) {
          if (seen.has(el)) continue;
          seen.add(el);
          nodes.push(el);
        }
      }
    }
    for (const el of nodes) {
      const raw = (el.innerText || '').replace(/\s+/g, ' ').trim();
      if (!raw) continue;
      const rect = el.getBoundingClientRect();
      if (rect.width < 2 || rect.height < 2) continue;
      const cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden') continue;
      let opacity = 1;
      let node = el;
      const backgrounds = [];
      while (node && node !== document.body && node !== document.documentElement) {
        const layer = getComputedStyle(node);
        opacity *= Number(layer.opacity || 1);
        backgrounds.push(layer.backgroundColor);
        node = node.parentElement;
      }
      while (node) {
        opacity *= Number(getComputedStyle(node).opacity || 1);
        node = node.parentElement;
      }
      const id = el.id ? `#${el.id}` : '';
      texts.push({
        tag: el.tagName.toLowerCase(),
        where: `${el.tagName.toLowerCase()}${id}: ${raw.slice(0, 42)}`,
        color: cs.color,
        opacity,
        fontSize: parseFloat(cs.fontSize) || 16,
        fontWeight: parseInt(cs.fontWeight, 10) || 400,
        backgrounds,
        rect: { x: rect.x, y: rect.y, w: rect.width, h: rect.height },
      });
      if (texts.length >= sampleCap) break;
    }
    let focusable = null;
    if (scope.mode === 'document') {
      focusable = document.querySelector(focusSelector);
    } else if (scope.mode === 'room') {
      for (const surface of scope.roots) {
        if (surface.matches(focusSelector)) {
          focusable = surface;
          break;
        }
        const found = surface.querySelector(focusSelector);
        if (found) {
          focusable = found;
          break;
        }
      }
    }
    let focus = { mode: 'none', color: '', background: '' };
    if (scope.mode === 'empty' || (scope.mode === 'room' && !(focusable instanceof HTMLElement))) {
      focus = { mode: 'skipped', color: '', background: '' };
    } else if (focusable instanceof HTMLElement) {
      try {
        focusable.focus({ focusVisible: true });
      } catch (err) {
        focusable.focus();
      }
      const cs = getComputedStyle(focusable);
      const width = parseFloat(cs.outlineWidth) || 0;
      if (cs.outlineStyle === 'auto') {
        focus = { mode: 'ua', color: '', background: '' };
      } else if (cs.outlineStyle !== 'none' && width >= 1) {
        let bg = 'rgba(0, 0, 0, 0)';
        let parent = focusable.parentElement;
        while (parent && (bg === 'rgba(0, 0, 0, 0)' || bg === 'transparent')) {
          bg = getComputedStyle(parent).backgroundColor;
          parent = parent.parentElement;
        }
        focus = { mode: 'solid', color: cs.outlineColor, background: bg || getComputedStyle(document.body).backgroundColor };
      } else if (cs.boxShadow && cs.boxShadow !== 'none') {
        focus = { mode: 'shadow-unparsed', color: '', background: '' };
      }
    }
    let filteredElements = 0;
    for (const el of document.body ? document.body.querySelectorAll('*') : []) {
      const cs = getComputedStyle(el);
      const filter = cs.filter || 'none';
      const backdrop = cs.backdropFilter || 'none';
      if (filter !== 'none' || backdrop !== 'none') filteredElements += 1;
    }
    return {
      glow,
      pageBg,
      texts,
      focus,
      viewport: { w: window.innerWidth, h: window.innerHeight },
      domNodes: document.getElementsByTagName('*').length,
      filteredElements,
      scopeMode: scope.mode,
      scopeCount: scope.roots.length,
    };
  }, {
    textSelector: TEXT_SAMPLE,
    surfaceSelector: ROOM_SURFACE_SELECTOR,
    focusSelector: FOCUS_SELECTOR,
    sampleCap: SAMPLE_CAP,
  });
}

async function readPerf(page) {
  return page.evaluate(() => new Promise((resolve) => {
    const out = { lcpMs: null, cls: 0 };
    try {
      new PerformanceObserver((list) => {
        const entries = list.getEntries();
        const last = entries[entries.length - 1];
        if (last) out.lcpMs = last.startTime;
      }).observe({ type: 'largest-contentful-paint', buffered: true });
    } catch (err) {
      out.lcpMs = null;
    }
    try {
      new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) {
          if (!entry.hadRecentInput) out.cls += entry.value;
        }
      }).observe({ type: 'layout-shift', buffered: true });
    } catch (err) {
      out.cls = 0;
    }
    setTimeout(() => resolve(out), 100);
  }));
}

async function emulateQuiet(page) {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  try {
    const session = await page.context().newCDPSession(page);
    await session.send('Emulation.setEmulatedMedia', {
      features: [
        { name: 'prefers-reduced-motion', value: 'reduce' },
        { name: 'prefers-reduced-transparency', value: 'reduce' },
      ],
    });
  } catch (err) {
    // Chromium in this runner has no CDP session. Reduced motion still applied.
  }
}

async function readMotion(page) {
  await emulateQuiet(page);
  return page.evaluate((surfaceSelector) => {
    function resolveRoomScope() {
      const roomOn = document.documentElement.getAttribute('data-hw-room') === '1';
      if (!roomOn) return { mode: 'document', roots: [] };
      const matched = Array.from(document.querySelectorAll(surfaceSelector));
      const roots = matched.filter((el) => !matched.some((other) => other !== el && other.contains(el)));
      if (!roots.length) return { mode: 'empty', roots: [] };
      return { mode: 'room', roots };
    }
    function inRoom(el, scope) {
      if (scope.mode === 'document') return true;
      if (scope.mode === 'empty' || !el || !el.closest) return false;
      return scope.roots.some((root) => root === el || root.contains(el));
    }
    const scope = resolveRoomScope();
    const runningAnimations = document.getAnimations().filter((anim) => {
      if (anim.playState !== 'running') return false;
      const target = anim.effect && anim.effect.target;
      return inRoom(target, scope);
    }).length;
    let reducedTransparencyBlurs = 0;
    const reduceTransparency = window.matchMedia('(prefers-reduced-transparency: reduce)').matches;
    if (reduceTransparency && scope.mode !== 'empty') {
      const nodes = scope.mode === 'document'
        ? Array.from(document.querySelectorAll('*'))
        : scope.roots.flatMap((root) => [root, ...root.querySelectorAll('*')]);
      const seen = new Set();
      for (const el of nodes) {
        if (seen.has(el)) continue;
        seen.add(el);
        const cs = getComputedStyle(el);
        const backdrop = cs.backdropFilter || '';
        const filter = cs.filter || '';
        if (backdrop.includes('blur(') || filter.includes('blur(')) reducedTransparencyBlurs += 1;
      }
    }
    return { runningAnimations, reducedTransparencyBlurs, reduceTransparency, scopeMode: scope.mode };
  }, ROOM_SURFACE_SELECTOR);
}

async function readAxe(page, scopeMode) {
  if (scopeMode === 'empty') {
    return { serious: 0, critical: 0, rules: [] };
  }
  const imported = require('@axe-core/playwright');
  const AxeBuilder = imported.default || imported.AxeBuilder || imported;
  let builder = new AxeBuilder({ page }).exclude('#wpadminbar');
  if (scopeMode === 'room') builder = builder.include(ROOM_SURFACE_SELECTOR);
  const results = await builder.analyze();
  const rules = [];
  let serious = 0;
  let critical = 0;
  for (const violation of results.violations || []) {
    if (violation.impact !== 'serious' && violation.impact !== 'critical') continue;
    if (violation.impact === 'critical') critical += 1;
    else serious += 1;
    rules.push({ id: violation.id, impact: violation.impact, nodes: (violation.nodes || []).length });
  }
  return { serious, critical, rules };
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {{scheme?: string}} [opts]
 */
async function collect(page, opts) {
  const limits = loadBudgets();
  const sample = await readSample(page);
  const perf = await readPerf(page);
  const axe = await readAxe(page, sample.scopeMode);
  const motion = await readMotion(page);
  const pageUrl = page && typeof page.url === 'function' ? page.url() : '';
  const perfMode = resolvePerfMode(pageUrl, opts && opts.perfMode);
  const result = buildResult({
    ...sample,
    ...perf,
    ...motion,
    axe,
    perfMode,
    scheme: opts && opts.scheme ? opts.scheme : 'light',
  }, limits);
  if (result.perfWarnings.length) {
    console.warn(`Room probe advisory (${result.perfMode}, ${pageUrl || 'no url'}):\n- ${result.perfWarnings.join('\n- ')}`);
  }
  return result;
}

async function attach(testInfo, record) {
  await testInfo.attach('room-run', {
    body: Buffer.from(JSON.stringify(record)),
    contentType: 'application/json',
  });
}

function scopedPage(body, extraCss) {
  return `<!DOCTYPE html><html lang="en" data-hw-room="1"><head><title>Probe scope</title>
    <style>
      body { background: rgb(255, 255, 255); margin: 0; }
      a.legacy, .faint { color: rgb(180, 180, 180); font-size: 16px; }
      [data-hw-room-root] p { color: rgb(0, 0, 0); font-size: 16px; }
      [data-hw-room-root] p.faint, p.faint[data-hw-room-owned] { color: rgb(180, 180, 180); font-size: 16px; }
      .glass { backdrop-filter: blur(8px); background: rgba(255, 255, 255, 0.4); }
      @keyframes hw-probe-spin { to { transform: rotate(1turn); } }
      .spin { width: 24px; height: 24px; background: rgb(0, 0, 0); animation: hw-probe-spin 1s linear infinite; }
      button { color: rgb(255, 255, 255); background: rgb(0, 0, 0); border: 0; }
      button.room-ok:focus, button.room-ok:focus-visible { outline: 3px solid rgb(0, 0, 0); }
      ${extraCss || ''}
    </style></head><body>
    ${body}
    </body></html>`;
}

const LEGACY_CHROME = `
  <a class="legacy" href="/terms/">Terms of Service</a>
  <a class="legacy" href="mailto:support@example.com">support@hearthwrite.com</a>
  <a class="legacy" href="/jobs/">View Job Board</a>
  <a class="legacy" href="/studio/">Write</a>
  <div class="glass"></div>
  <button type="button"></button>
  <div class="spin"></div>`;

const HEALTHY_ROOT = `
  <div data-hw-room-root>
    <p>Readable Room sentence on white.</p>
    <button type="button" class="room-ok">Continue</button>
  </div>`;

const FIXTURES = {
  pass: `<!DOCTYPE html><html lang="en"><head><title>Probe pass</title>
    <style>
      body { background: rgb(255, 255, 255); margin: 0; }
      p { color: rgb(0, 0, 0); font-size: 16px; }
      button { color: rgb(255, 255, 255); background: rgb(0, 0, 0); border: 0; }
      button:focus { outline: 3px solid rgb(0, 0, 0); }
    </style></head><body>
    <p id="hw-probe-pass">Readable sentence on white.</p>
    <button type="button">Continue</button>
    </body></html>`,
  lowContrast: `<!DOCTYPE html><html lang="en"><head><title>Probe low contrast</title>
    <style>
      body { background: rgb(255, 255, 255); margin: 0; }
      p { color: rgb(180, 180, 180); font-size: 16px; }
      button { color: rgb(255, 255, 255); background: rgb(0, 0, 0); border: 0; }
      button:focus { outline: 3px solid rgb(0, 0, 0); }
    </style></head><body>
    <p id="hw-probe-low">Low contrast sentence for the probe.</p>
    <button type="button">Continue</button>
    </body></html>`,
  axeSerious: `<!DOCTYPE html><html lang="en"><head><title>Probe axe</title>
    <style>
      body { background: rgb(255, 255, 255); margin: 0; }
      p { color: rgb(0, 0, 0); font-size: 16px; }
      button { color: rgb(255, 255, 255); background: rgb(0, 0, 0); border: 0; }
      button:focus { outline: 3px solid rgb(0, 0, 0); }
    </style></head><body>
    <p>Readable sentence on white.</p>
    <button type="button"></button>
    </body></html>`,
  motion: `<!DOCTYPE html><html lang="en"><head><title>Probe motion</title>
    <style>
      @keyframes hw-probe-spin { to { transform: rotate(1turn); } }
      body { background: rgb(255, 255, 255); margin: 0; }
      p { color: rgb(0, 0, 0); font-size: 16px; }
      .spin { width: 24px; height: 24px; background: rgb(0, 0, 0); animation: hw-probe-spin 1s linear infinite; }
      button { color: rgb(255, 255, 255); background: rgb(0, 0, 0); border: 0; }
      button:focus { outline: 3px solid rgb(0, 0, 0); }
    </style></head><body>
    <p>Readable sentence on white.</p>
    <button type="button">Continue</button>
    <div class="spin"></div>
    </body></html>`,
  blur: `<!DOCTYPE html><html lang="en"><head><title>Probe blur</title>
    <style>
      body { background: rgb(255, 255, 255); margin: 0; }
      p { color: rgb(0, 0, 0); font-size: 16px; }
      .glass { backdrop-filter: blur(8px); background: rgba(255, 255, 255, 0.4); }
      button { color: rgb(255, 255, 255); background: rgb(0, 0, 0); border: 0; }
      button:focus { outline: 3px solid rgb(0, 0, 0); }
    </style></head><body>
    <div class="glass"><p>Readable sentence on white.</p></div>
    <button type="button">Continue</button>
    </body></html>`,
  legacyOutside: scopedPage(LEGACY_CHROME),
  legacyBesideRoom: scopedPage(LEGACY_CHROME + HEALTHY_ROOT),
  roomLowContrast: scopedPage(`
    <div data-hw-room-root>
      <p class="faint">Low contrast Room sentence.</p>
      <button type="button" class="room-ok">Continue</button>
    </div>`),
  roomAxe: scopedPage(`
    <div data-hw-room-root>
      <p>Readable Room sentence on white.</p>
      <button type="button" class="room-ok"></button>
    </div>`),
  roomBlur: scopedPage(`
    <div data-hw-room-root>
      <div class="glass"><p>Readable Room sentence on white.</p></div>
      <button type="button" class="room-ok">Continue</button>
    </div>`),
  roomMotion: scopedPage(`
    <div data-hw-room-root>
      <p>Readable Room sentence on white.</p>
      <button type="button" class="room-ok">Continue</button>
      <div class="spin"></div>
    </div>`),
  roomFocusMissing: scopedPage(`
    <div data-hw-room-root>
      <p>Readable Room sentence on white.</p>
      <button type="button">Continue</button>
    </div>`, '[data-hw-room-root] button:focus, [data-hw-room-root] button:focus-visible { outline: none; box-shadow: none; }'),
  roomOwnedFaint: scopedPage(`
    <p class="faint" data-hw-room-owned>Owned faint line on white.</p>
    <button type="button" class="room-ok" data-hw-room-owned>Continue</button>`),
  roomNoText: scopedPage('<div data-hw-room-root><span>Decorative only</span></div>'),
};

function selfCheck() {
  const limits = loadBudgets();
  if (limits.lcpMs !== 2500 || limits.domNodes !== 5000 || limits.filteredElements !== 200) {
    throw new Error(`budgets page limits: ${JSON.stringify(limits)}`);
  }
  if (limits.text !== 4.5 || limits.largeText !== 3) throw new Error('budgets contrast');
  const blackOnWhite = contrastRatio([0, 0, 0], [255, 255, 255]);
  if (blackOnWhite < 20.9 || blackOnWhite > 21.1) throw new Error(`black on white ${blackOnWhite}`);
  const gray = contrastRatio([180, 180, 180], [255, 255, 255]);
  if (gray >= 4.5) throw new Error(`gray on white should fail, got ${gray}`);

  const glow = parseGlow('radial-gradient(48% 52% at 24% 30%, rgba(26, 122, 120, 0.27), rgba(26, 122, 120, 0.09) 55%, transparent), radial-gradient(40% 40% at 86% 4%, rgba(26, 122, 120, 0.09), transparent)');
  if (glow.length !== 2) throw new Error(`glow layers ${glow.length}`);
  const pageBg = [255, 255, 255];
  const core = glowColor(glow, 0.24, 0.3, pageBg);
  const flat = glowColor(glow, 0.5, 0.92, pageBg);
  if (Math.abs(flat[0] - 255) > 1 || Math.abs(core[1] - 255) < 1) {
    throw new Error(`glow sample core=${core.join(',')} flat=${flat.join(',')}`);
  }

  const bad = buildResult({
    scheme: 'light',
    pageBg: 'rgb(255, 255, 255)',
    glow: '',
    viewport: { w: 390, h: 844 },
    texts: [{
      tag: 'p',
      where: 'p#hw-probe-low: Low contrast sentence',
      color: 'rgb(180, 180, 180)',
      opacity: 1,
      fontSize: 16,
      fontWeight: 400,
      backgrounds: ['rgb(255, 255, 255)'],
      rect: { x: 0, y: 0, w: 200, h: 24 },
    }],
    focus: { mode: 'ua' },
    axe: { serious: 0, critical: 0, rules: [] },
    lcpMs: 10,
    cls: 0,
    domNodes: 8,
    filteredElements: 0,
    runningAnimations: 0,
    reducedTransparencyBlurs: 0,
  }, limits);
  let threw = false;
  try {
    assertPassing(bad);
  } catch (err) {
    threw = /text contrast/.test(/** @type {Error} */ (err).message) && /Room probe failed/.test(/** @type {Error} */ (err).message);
  }
  if (!threw) throw new Error('low-contrast sample did not fail the probe');

  const good = buildResult({
    scheme: 'light',
    pageBg: 'rgb(255, 255, 255)',
    glow: '',
    viewport: { w: 390, h: 844 },
    texts: [{
      tag: 'p',
      where: 'p#hw-probe-pass: Readable',
      color: 'rgb(0, 0, 0)',
      opacity: 1,
      fontSize: 16,
      fontWeight: 400,
      backgrounds: ['rgb(255, 255, 255)'],
      rect: { x: 0, y: 0, w: 200, h: 24 },
    }],
    focus: { mode: 'solid', color: 'rgb(0, 0, 0)', background: 'rgb(255, 255, 255)' },
    axe: { serious: 0, critical: 0, rules: [] },
    lcpMs: 10,
    cls: 0,
    domNodes: 8,
    filteredElements: 0,
    runningAnimations: 0,
    reducedTransparencyBlurs: 0,
  }, limits);
  assertPassing(good);
  if (good.minTextContrast < 20 || good.minFocusContrast < 20) throw new Error('passing sample ratios');

  const axeBad = buildResult({
    scheme: 'dark',
    pageBg: 'rgb(0, 0, 0)',
    glow: '',
    viewport: { w: 100, h: 100 },
    texts: [{
      tag: 'p',
      where: 'p: Readable',
      color: 'rgb(255, 255, 255)',
      opacity: 1,
      fontSize: 16,
      fontWeight: 400,
      backgrounds: ['rgb(0, 0, 0)'],
      rect: { x: 0, y: 0, w: 10, h: 10 },
    }],
    focus: { mode: 'ua' },
    axe: { serious: 1, critical: 0, rules: [{ id: 'button-name', impact: 'serious', nodes: 1 }] },
    lcpMs: 1,
    cls: 0,
    domNodes: 4,
    filteredElements: 0,
    runningAnimations: 0,
    reducedTransparencyBlurs: 0,
  }, limits);
  let axeThrew = false;
  try {
    assertPassing(axeBad);
  } catch (err) {
    axeThrew = /axe serious 1/.test(/** @type {Error} */ (err).message);
  }
  if (!axeThrew) throw new Error('axe serious did not fail the probe');

  const quiet = {
    scheme: 'light',
    pageBg: 'rgb(255, 255, 255)',
    glow: '',
    viewport: { w: 390, h: 844 },
    texts: [],
    focus: { mode: 'skipped' },
    axe: { serious: 0, critical: 0, rules: [] },
    lcpMs: 10,
    cls: 0,
    domNodes: 8,
    filteredElements: 0,
    runningAnimations: 0,
    reducedTransparencyBlurs: 0,
  };
  const emptyScope = buildResult({ ...quiet, scopeMode: 'empty' }, limits);
  assertPassing(emptyScope);
  if (emptyScope.probeScope !== 'empty') throw new Error(`empty scope recorded ${emptyScope.probeScope}`);

  let roomEmptyThrew = false;
  try {
    assertPassing(buildResult({ ...quiet, scopeMode: 'room' }, limits));
  } catch (err) {
    roomEmptyThrew = /no text sample/.test(/** @type {Error} */ (err).message);
  }
  if (!roomEmptyThrew) throw new Error('room surface with no text sample did not fail');

  const roomBad = buildResult({
    scopeMode: 'room',
    scheme: 'light',
    pageBg: 'rgb(255, 255, 255)',
    glow: '',
    viewport: { w: 390, h: 844 },
    texts: [{
      tag: 'p',
      where: 'p#room: Low contrast sentence',
      color: 'rgb(180, 180, 180)',
      opacity: 1,
      fontSize: 16,
      fontWeight: 400,
      backgrounds: ['rgb(255, 255, 255)'],
      rect: { x: 0, y: 0, w: 200, h: 24 },
    }],
    focus: { mode: 'ua' },
    axe: { serious: 0, critical: 0, rules: [] },
    lcpMs: 10,
    cls: 0,
    domNodes: 8,
    filteredElements: 0,
    runningAnimations: 0,
    reducedTransparencyBlurs: 0,
  }, limits);
  let roomBadThrew = false;
  try {
    assertPassing(roomBad);
  } catch (err) {
    roomBadThrew = /text contrast/.test(/** @type {Error} */ (err).message);
  }
  if (!roomBadThrew) throw new Error('room surface low contrast did not fail');

  let emptyBlurThrew = false;
  try {
    assertPassing(buildResult({ ...quiet, scopeMode: 'empty', reducedTransparencyBlurs: 2 }, limits));
  } catch (err) {
    emptyBlurThrew = /reduced transparency/.test(/** @type {Error} */ (err).message);
  }
  if (!emptyBlurThrew) throw new Error('a handed blur count must still fail the judge');

  const readable = {
    scheme: 'light',
    pageBg: 'rgb(255, 255, 255)',
    glow: '',
    viewport: { w: 390, h: 844 },
    texts: [{
      tag: 'p',
      where: 'p: Readable',
      color: 'rgb(0, 0, 0)',
      opacity: 1,
      fontSize: 16,
      fontWeight: 400,
      backgrounds: ['rgb(255, 255, 255)'],
      rect: { x: 0, y: 0, w: 200, h: 24 },
    }],
    focus: { mode: 'ua' },
    axe: { serious: 0, critical: 0, rules: [] },
    lcpMs: 9000,
    cls: 0.08,
    domNodes: 20,
    filteredElements: 0,
    runningAnimations: 0,
    reducedTransparencyBlurs: 0,
  };
  let enforcedThrew = false;
  try {
    assertPassing(buildResult({ ...readable, perfMode: 'enforced' }, limits));
  } catch (err) {
    const message = /** @type {Error} */ (err).message;
    enforcedThrew = /LCP 9000 ms/.test(message) && /CLS 0.08/.test(message);
  }
  if (!enforcedThrew) throw new Error('enforced mode must fail LCP and CLS');

  const advisory = buildResult({ ...readable, perfMode: 'advisory' }, limits);
  assertPassing(advisory);
  if (advisory.perfMode !== 'advisory') throw new Error('advisory mode not recorded');
  if (!advisory.perfWarnings.some((line) => /LCP 9000 ms/.test(line))) throw new Error('advisory LCP was not recorded');
  if (!advisory.perfWarnings.some((line) => /CLS 0.08/.test(line))) throw new Error('advisory CLS was not recorded');

  let advisoryDomThrew = false;
  try {
    assertPassing(buildResult({ ...readable, perfMode: 'advisory', domNodes: 9000 }, limits));
  } catch (err) {
    advisoryDomThrew = /DOM nodes 9000/.test(/** @type {Error} */ (err).message);
  }
  if (!advisoryDomThrew) throw new Error('advisory mode must still fail the DOM budget');

  const savedPerfMode = process.env.ROOM_PERF_MODE;
  delete process.env.ROOM_PERF_MODE;
  if (resolvePerfMode('http://localhost/WordPressWebsite/') !== 'advisory') throw new Error('localhost must default to advisory');
  if (resolvePerfMode('http://127.0.0.1/WordPressWebsite/') !== 'advisory') throw new Error('127.0.0.1 must default to advisory');
  if (resolvePerfMode('https://hearthwrite.com/') !== 'enforced') throw new Error('live host must default to enforced');
  if (resolvePerfMode('about:blank') !== 'enforced') throw new Error('blank fixtures must default to enforced');
  process.env.ROOM_PERF_MODE = 'enforced';
  if (resolvePerfMode('http://localhost/WordPressWebsite/') !== 'enforced') throw new Error('ROOM_PERF_MODE=enforced must override localhost');
  process.env.ROOM_PERF_MODE = 'advisory';
  if (resolvePerfMode('https://hearthwrite.com/') !== 'advisory') throw new Error('ROOM_PERF_MODE=advisory must override live');
  if (savedPerfMode == null) delete process.env.ROOM_PERF_MODE;
  else process.env.ROOM_PERF_MODE = savedPerfMode;

  console.log('room-probes self-check ok');
}

module.exports = {
  FIXTURES,
  SAMPLE_CAP,
  ROOM_SURFACE_SELECTOR,
  resolvePerfMode,
  loadBudgets,
  contrastRatio,
  parseGlow,
  collect,
  assertPassing,
  publicSummary,
  attach,
  selfCheck,
};

if (require.main === module) {
  selfCheck();
}
