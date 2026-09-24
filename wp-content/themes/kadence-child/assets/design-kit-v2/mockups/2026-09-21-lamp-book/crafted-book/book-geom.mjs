/** Shared still-life book for furniture studies. */
export const W = 340;
export const H = 260;

function project(x, y, z) {
  const persp = 0.72 + 0.32 * z;
  const px = 108 + x * 86 * persp;
  const py = 152 + z * 72 - y * 82 * persp;
  return [px, py];
}

function pageY(s, kind) {
  if (kind === "cover") return 0.008 + 0.018 * s * (1 - s) * 4;
  if (kind === "stack") return 0.012 + 0.04 * Math.sin(Math.PI * s);
  return 0.012 + 0.032 * Math.sin(Math.PI * s) * (1 - 0.2 * s);
}

function pagePoint(side, s, t, kind) {
  const extra = kind === "cover" ? 0.07 : 0;
  const open = kind === "cover" ? 0.86 : 0.8;
  const x = side * (0.034 + extra * 0.15 + s * open);
  const y = pageY(Math.min(1, Math.max(0, s)), kind);
  const z = t * 1.02 - extra * 0.03;
  const cornerLift =
    kind === "leaf" && s > 0.78 && t > 0.72 ? (s - 0.78) * (t - 0.72) * 0.35 : 0;
  return project(x, y + cornerLift, z);
}

function edge(side, kind, sFrom, tFrom, sTo, tTo, n = 10) {
  const pts = [];
  for (let i = 0; i <= n; i++) {
    const u = i / n;
    pts.push(
      pagePoint(side, sFrom + (sTo - sFrom) * u, tFrom + (tTo - tFrom) * u, kind)
    );
  }
  return pts;
}

function toPath(pts, closed) {
  if (pts.length < 2) return "";
  let d = `M ${fmt(pts[0][0])} ${fmt(pts[0][1])}`;
  for (let i = 1; i < pts.length; i++) {
    d += ` L ${fmt(pts[i][0])} ${fmt(pts[i][1])}`;
  }
  if (closed) d += " Z";
  return d;
}

function fmt(n) {
  return n.toFixed(2);
}

function outline(side, kind) {
  const gutter = edge(side, kind, 0.02, 0, 0.02, 1, 12);
  const tail = edge(side, kind, 0.02, 1, 1, 1, 10);
  const outer = edge(side, kind, 1, 1, 1, 0, 12);
  const head = edge(side, kind, 1, 0, 0.02, 0, 10);
  return toPath([...gutter, ...tail.slice(1), ...outer.slice(1), ...head.slice(1)], true);
}

function textLine(side, t, s0, s1) {
  return toPath(edge(side, "leaf", s0, t, s1, t, 8), false);
}

function foreEdgeStack(side) {
  const paths = [];
  for (let k = 1; k <= 5; k++) {
    const pts = edge(side, "stack", 1, 0.06, 1, 0.97, 10).map(([x, y]) => [
      x + side * (0.55 + k * 0.42),
      y + 0.2 + k * 0.38,
    ]);
    paths.push(toPath(pts, false));
  }
  return paths;
}

function spinePath() {
  const left = edge(-1, "leaf", 0.0, 0, 0.0, 1, 14).map(([x, y]) => [x - 2.4, y]);
  const right = edge(1, "leaf", 0.0, 1, 0.0, 0, 14).map(([x, y]) => [x + 2.4, y]);
  return toPath([...left, ...right], true);
}

function gutterShade() {
  const left = edge(-1, "leaf", 0.12, 0.04, 0.12, 0.96, 12);
  const right = edge(1, "leaf", 0.12, 0.96, 0.12, 0.04, 12);
  return toPath([...left, ...right], true);
}

export function bookDefs() {
  return `
    <linearGradient id="left-paper" gradientUnits="objectBoundingBox" x1="0" y1="0" x2="1" y2="0.08">
      <stop offset="0%" stop-color="#ddd3c4"/>
      <stop offset="22%" stop-color="#f4eee4"/>
      <stop offset="100%" stop-color="#fcfaf7"/>
    </linearGradient>
    <linearGradient id="right-paper" gradientUnits="objectBoundingBox" x1="0" y1="0" x2="1" y2="0.12">
      <stop offset="0%" stop-color="#e8ddd0"/>
      <stop offset="28%" stop-color="#fffdf8"/>
      <stop offset="100%" stop-color="#f6e2c4"/>
    </linearGradient>
    <linearGradient id="cloth-l" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="#3a2a20"/>
      <stop offset="60%" stop-color="#211b16"/>
      <stop offset="100%" stop-color="#1c1612"/>
    </linearGradient>
    <linearGradient id="cloth-r" x1="1" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#3a2a20"/>
      <stop offset="55%" stop-color="#211b16"/>
      <stop offset="100%" stop-color="#2a1810"/>
    </linearGradient>
    <linearGradient id="spine-cyl" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="#1c1612"/>
      <stop offset="48%" stop-color="#8f4027"/>
      <stop offset="100%" stop-color="#1c1612"/>
    </linearGradient>
    <linearGradient id="gutter-shade" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="#8f4027" stop-opacity="0.28"/>
      <stop offset="50%" stop-color="#211b16" stop-opacity="0.22"/>
      <stop offset="100%" stop-color="#8f4027" stop-opacity="0.2"/>
    </linearGradient>
    <linearGradient id="wood-top" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#c45a22"/>
      <stop offset="55%" stop-color="#b85c3a"/>
      <stop offset="100%" stop-color="#8f4027"/>
    </linearGradient>
    <linearGradient id="wood-lip" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#8f4027"/>
      <stop offset="100%" stop-color="#211b16"/>
    </linearGradient>
    <radialGradient id="glow" cx="50%" cy="30%" r="70%">
      <stop offset="0%" stop-color="#fcfaf7" stop-opacity="0.7"/>
      <stop offset="45%" stop-color="#f6e2c4" stop-opacity="0.28"/>
      <stop offset="100%" stop-color="#c45a22" stop-opacity="0"/>
    </radialGradient>
    <filter id="paper-grain" x="-4%" y="-4%" width="108%" height="108%">
      <feTurbulence type="fractalNoise" baseFrequency="0.85" numOctaves="2" seed="4" result="n"/>
      <feColorMatrix in="n" type="matrix" values="0 0 0 0 0.96  0 0 0 0 0.92  0 0 0 0 0.84  0 0 0 0.05 0"/>
      <feBlend in="SourceGraphic" mode="multiply"/>
    </filter>`;
}

export function bookPaint() {
  const leftCover = outline(-1, "cover");
  const rightCover = outline(1, "cover");
  const leftLeaf = outline(-1, "leaf");
  const rightLeaf = outline(1, "leaf");
  const text = [];
  for (let row = 0; row < 11; row++) {
    const t = 0.14 + row * 0.068;
    const odd = row % 3 === 2;
    const s1 = odd ? 0.72 : 0.86;
    const op = 0.13 + (row % 2) * 0.03;
    text.push(
      `<path d="${textLine(-1, t, 0.16, s1)}" fill="none" stroke="rgba(33,27,22,${op})" stroke-width="1.05" stroke-linecap="round"/>`
    );
    text.push(
      `<path d="${textLine(1, t, 0.16, odd ? 0.7 : 0.84)}" fill="none" stroke="rgba(33,27,22,${op * 0.85})" stroke-width="1.05" stroke-linecap="round"/>`
    );
  }
  const top = pagePoint(0, 0.02, 0.06, "leaf");
  const mid = pagePoint(0, 0.02, 0.38, "leaf");
  const ribbon = `M ${fmt(top[0] - 1.5)} ${fmt(top[1])} L ${fmt(top[0] + 1.5)} ${fmt(top[1])} L ${fmt(mid[0] + 1.8)} ${fmt(mid[1])} L ${fmt(mid[0] + 7)} ${fmt(mid[1] + 16)} L ${fmt(mid[0] - 0.5)} ${fmt(mid[1] + 22)} L ${fmt(mid[0] - 1.8)} ${fmt(mid[1])} Z`;
  const l = pagePoint(-1, 0.55, 0.96, "cover");
  const r = pagePoint(1, 0.55, 0.96, "cover");
  const cx = (l[0] + r[0]) / 2;
  const cy = Math.max(l[1], r[1]) + 3;

  return `
  <ellipse cx="${fmt(cx)}" cy="${fmt(cy)}" rx="70" ry="5.5" fill="rgba(33,27,22,0.22)"/>
  <path d="${leftCover}" fill="url(#cloth-l)"/>
  <path d="${rightCover}" fill="url(#cloth-r)"/>
  ${foreEdgeStack(-1)
    .map((d, i) => `<path d="${d}" fill="none" stroke="${i % 2 ? "#f6e2c4" : "#efe8dc"}" stroke-width="0.95" stroke-linecap="round"/>`)
    .join("\n  ")}
  ${foreEdgeStack(1)
    .map((d, i) => `<path d="${d}" fill="none" stroke="${i % 2 ? "#fcfaf7" : "#f6e2c4"}" stroke-width="0.95" stroke-linecap="round"/>`)
    .join("\n  ")}
  <path d="${leftLeaf}" fill="url(#left-paper)" filter="url(#paper-grain)"/>
  <path d="${rightLeaf}" fill="url(#right-paper)" filter="url(#paper-grain)"/>
  <path d="${leftLeaf}" fill="none" stroke="rgba(33,27,22,0.08)" stroke-width="0.6"/>
  <path d="${rightLeaf}" fill="none" stroke="rgba(33,27,22,0.08)" stroke-width="0.6"/>
  <path d="${gutterShade()}" fill="url(#gutter-shade)"/>
  <path d="${spinePath()}" fill="url(#spine-cyl)"/>
  <path d="${ribbon}" fill="#c45a22"/>
  <g class="type">${text.join("\n  ")}</g>`;
}
