import { AP } from "../../../../tokens/palettes/atlasPixelColors";
/* ============================================================================
   HearthWrite Tier 3 Published Hardcover 2D Cartography Engine
   Pure procedural HTML5 Canvas 2D ink-and-watercolor primitives:
   - Variable-weight dip-pen strokes & drafting lines
   - Engraved diagonal cross-hatched cast shadows
   - Multi-material roof & surface textures (clay, slate, wood-shake, thatch,
     corrugated, solar, glass vault, concrete grid)
   - Unified 3-pass merged spline road & plaza network (zero intersection seams)
   - Engraved copperplate wave-crest water hatching, canal currents, shoals
   - Cold-press watercolor paper tooth & hachure elevation ridges
   - Published atlas frame, 8-point engraved compass, and scale bar
============================================================================ */

import { getLevel4Pattern } from "./atlasLevel4Compositor";

export type Tier3Category =
  | "nature"
  | "fantasy"
  | "historical"
  | "scifi"
  | "contemporary"
  | "post_apoc"
  | "interiors";

export type Tier3AssetDomain =
  | "building"
  | "civic"
  | "fortification"
  | "maritime"
  | "vegetation"
  | "terrain"
  | "infrastructure"
  | "prop"
  | "vehicle"
  | "interior";

export type Tier3AssetDrawFn = (
  ctx: CanvasRenderingContext2D,
  size: number,
  rng: () => number,
) => void;

export type Tier3AssetSpec = {
  readonly id: string;
  readonly name: string;
  readonly category: Tier3Category;
  readonly domain: Tier3AssetDomain;
  /** Suggested physical footprint in meters [width, depth] */
  readonly footprintM: readonly [number, number];
  /** Draws centered at (0, 0) within roughly [-size/2, +size/2] */
  readonly draw: Tier3AssetDrawFn;
};

/* ----------------------------------------------------------------------------
   Deterministic PRNG & 2D Noise (zero Math.random flicker across frames)
---------------------------------------------------------------------------- */

export function createTier3Rng(seedInput: number | string): () => number {
  let s = 1;
  if (typeof seedInput === "number") {
    s = Math.abs(Math.floor(seedInput)) % 2147483647 || 4219;
  } else {
    let h = 2166136261;
    for (let i = 0; i < seedInput.length; i++) {
      h ^= seedInput.charCodeAt(i);
      h = Math.imul(h, 16777619);
    }
    s = (h >>> 0) % 2147483647 || 4219;
  }
  return () => {
    s = (s * 16807) % 2147483647;
    return (s - 1) / 2147483646;
  };
}

export function jitter(rng: () => number, amp: number): number {
  return (rng() - 0.5) * 2 * amp;
}

export function hash2(ix: number, iy: number): number {
  const n = Math.sin(ix * 127.1 + iy * 311.7) * 43758.5453123;
  return n - Math.floor(n);
}

export function noise2(x: number, y: number): number {
  const ix = Math.floor(x);
  const iy = Math.floor(y);
  const fx = x - ix;
  const fy = y - iy;
  const ux = fx * fx * (3 - 2 * fx);
  const uy = fy * fy * (3 - 2 * fy);
  const a = hash2(ix, iy);
  const b = hash2(ix + 1, iy);
  const c = hash2(ix, iy + 1);
  const d = hash2(ix + 1, iy + 1);
  return a + (b - a) * ux + (c - a) * uy + (a - b - c + d) * ux * uy;
}

export function fbm2(x: number, y: number): number {
  return (
    0.55 * noise2(x, y) +
    0.3 * noise2(x * 2.03, y * 2.03) +
    0.15 * noise2(x * 4.11, y * 4.11)
  );
}

/* ----------------------------------------------------------------------------
   Dip-Pen Variable-Weight Strokes & Geometric Paths
---------------------------------------------------------------------------- */

export function inkPath(
  ctx: CanvasRenderingContext2D,
  pts: ReadonlyArray<readonly [number, number]>,
  rng: () => number,
  close = false,
  wobble = 1.0,
  segLen = 14,
): void {
  if (pts.length < 2) return;
  ctx.beginPath();
  for (let i = 0; i < pts.length; i++) {
    const a = pts[i];
    const b = pts[(i + 1) % pts.length];
    if (i === 0) ctx.moveTo(a[0], a[1]);
    if (!close && i === pts.length - 1) break;
    const dx = b[0] - a[0];
    const dy = b[1] - a[1];
    const dist = Math.hypot(dx, dy) || 1;
    const steps = Math.max(1, Math.round(dist / segLen));
    const nx = -dy / dist;
    const ny = dx / dist;
    for (let s = 1; s <= steps; s++) {
      const t = s / steps;
      const w = s === steps ? 0 : Math.sin(t * Math.PI) * jitter(rng, wobble);
      ctx.lineTo(a[0] + dx * t + nx * w, a[1] + dy * t + ny * w);
    }
  }
  if (close) ctx.closePath();
}

export function dipPenRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  rng: () => number,
  baseW = 1.6,
  col = AP.c468,
  wobble = 0.55,
): void {
  const corners: ReadonlyArray<readonly [number, number]> = [
    [x, y],
    [x + w, y],
    [x + w, y + h],
    [x, y + h],
  ];
  ctx.save();
  ctx.strokeStyle = col;
  ctx.lineCap = "round";
  for (let i = 0; i < 4; i++) {
    const a = corners[i];
    const b = corners[(i + 1) % 4];
    ctx.lineWidth = i === 1 || i === 2 ? baseW * 1.24 : baseW * 0.86;
    inkPath(ctx, [a, b], rng, false, wobble, 16);
    ctx.stroke();
  }
  ctx.restore();
}

export function drawRegularPolyPath(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  sides: number,
  angleOffset = 0,
): void {
  ctx.beginPath();
  for (let i = 0; i < sides; i++) {
    const a = (i / sides) * Math.PI * 2 + angleOffset;
    const px = cx + Math.cos(a) * r;
    const py = cy + Math.sin(a) * r;
    if (i === 0) ctx.moveTo(px, py);
    else ctx.lineTo(px, py);
  }
  ctx.closePath();
}

/* ----------------------------------------------------------------------------
   Engraved Diagonal Cross-Hatched Cast Shadows
---------------------------------------------------------------------------- */

export function engravedShadowRect(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  rw: number,
  rh: number,
  dx = 6,
  dy = 7,
  tint = "rgba(24, 18, 12, 0.34)",
): void {
  ctx.save();
  ctx.beginPath();
  ctx.moveTo(rx + rw, ry);
  ctx.lineTo(rx + rw + dx, ry + dy);
  ctx.lineTo(rx + rw + dx, ry + rh + dy);
  ctx.lineTo(rx + dx, ry + rh + dy);
  ctx.lineTo(rx, ry + rh);
  ctx.closePath();
  ctx.fillStyle = tint;
  ctx.fill();
  ctx.clip();
  ctx.strokeStyle = "rgba(22, 16, 12, 0.32)";
  ctx.lineWidth = 0.75;
  const minX = rx - 6;
  const maxX = rx + rw + dx + 6;
  const minY = ry - 6;
  const maxY = ry + rh + dy + 6;
  const span = maxY - minY;
  for (let s = minX - span; s < maxX + span; s += 4.6) {
    ctx.beginPath();
    ctx.moveTo(s, minY);
    ctx.lineTo(s + span, maxY);
    ctx.stroke();
  }
  ctx.restore();
}

export function engravedShadowCircle(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  dx = 6,
  dy = 7,
  tint = "rgba(24, 18, 12, 0.34)",
): void {
  ctx.save();
  ctx.beginPath();
  ctx.ellipse(cx + dx * 0.85, cy + dy * 0.85, r + 2, r + 1.5, 0, 0, Math.PI * 2);
  ctx.fillStyle = tint;
  ctx.fill();
  ctx.clip();
  ctx.strokeStyle = "rgba(22, 16, 12, 0.30)";
  ctx.lineWidth = 0.75;
  for (let s = -r * 2.5; s < r * 2.5; s += 4.6) {
    ctx.beginPath();
    ctx.moveTo(cx + s, cy - r * 1.6);
    ctx.lineTo(cx + s + r * 3.2, cy + r * 2.0);
    ctx.stroke();
  }
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Material & Roof Textures (Pure Procedural Canvas 2D)
---------------------------------------------------------------------------- */

export function textureClayTiles(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  rw: number,
  rh: number,
): void {
  ctx.save();
  ctx.beginPath();
  ctx.rect(rx + 1.5, ry + 1.5, Math.max(0, rw - 3), Math.max(0, rh - 3));
  ctx.clip();
  ctx.strokeStyle = "rgba(48, 22, 12, 0.32)";
  ctx.lineWidth = 0.75;
  const stepY = Math.max(4.5, Math.min(6.5, rh * 0.14));
  const stepX = stepY * 1.3;
  let row = 0;
  for (let y = ry + stepY; y < ry + rh + stepY; y += stepY) {
    const off = row++ % 2 === 0 ? 0 : stepX * 0.5;
    for (let x = rx + off; x < rx + rw + stepX; x += stepX) {
      ctx.beginPath();
      ctx.arc(x, y, stepX * 0.48, 0.12, Math.PI - 0.12);
      ctx.stroke();
    }
  }
  ctx.restore();
}

export function textureDiamondSlate(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  rw: number,
  rh: number,
): void {
  ctx.save();
  ctx.beginPath();
  ctx.rect(rx + 1.5, ry + 1.5, Math.max(0, rw - 3), Math.max(0, rh - 3));
  ctx.clip();
  ctx.strokeStyle = "rgba(22, 32, 42, 0.30)";
  ctx.lineWidth = 0.72;
  const step = Math.max(6, Math.min(9.5, Math.min(rw, rh) * 0.2));
  for (let d = -rh; d < rw + rh; d += step) {
    ctx.beginPath();
    ctx.moveTo(rx + d, ry);
    ctx.lineTo(rx + d + rh, ry + rh);
    ctx.stroke();
    ctx.beginPath();
    ctx.moveTo(rx + d + rh, ry);
    ctx.lineTo(rx + d, ry + rh);
    ctx.stroke();
  }
  ctx.restore();
}

export function textureWoodShake(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  rw: number,
  rh: number,
  rng: () => number,
): void {
  ctx.save();
  ctx.beginPath();
  ctx.rect(rx + 1.5, ry + 1.5, Math.max(0, rw - 3), Math.max(0, rh - 3));
  ctx.clip();
  ctx.strokeStyle = "rgba(38, 24, 14, 0.34)";
  ctx.lineWidth = 0.78;
  const stepY = Math.max(4.5, Math.min(6, rh * 0.14));
  let row = 0;
  for (let y = ry + stepY; y < ry + rh; y += stepY) {
    ctx.beginPath();
    ctx.moveTo(rx, y);
    ctx.lineTo(rx + rw, y + jitter(rng, 0.5));
    ctx.stroke();
    const startX = rx + 6 + (row++ % 2) * 7;
    for (let x = startX; x < rx + rw - 4; x += 14) {
      ctx.beginPath();
      ctx.moveTo(x, y - stepY);
      ctx.lineTo(x, y);
      ctx.stroke();
    }
  }
  ctx.restore();
}

export function textureCorrugated(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  rw: number,
  rh: number,
  vertical = true,
  stroke = "rgba(26, 36, 44, 0.32)",
): void {
  ctx.save();
  ctx.beginPath();
  ctx.rect(rx + 1.5, ry + 1.5, Math.max(0, rw - 3), Math.max(0, rh - 3));
  ctx.clip();
  ctx.strokeStyle = stroke;
  ctx.lineWidth = 0.8;
  if (vertical) {
    const step = Math.max(4.5, Math.min(7, rw * 0.1));
    for (let x = rx + step; x < rx + rw; x += step) {
      ctx.beginPath();
      ctx.moveTo(x, ry);
      ctx.lineTo(x, ry + rh);
      ctx.stroke();
    }
  } else {
    const step = Math.max(4.5, Math.min(7, rh * 0.1));
    for (let y = ry + step; y < ry + rh; y += step) {
      ctx.beginPath();
      ctx.moveTo(rx, y);
      ctx.lineTo(rx + rw, y);
      ctx.stroke();
    }
  }
  ctx.restore();
}

export function textureSolarGrid(
  ctx: CanvasRenderingContext2D,
  rx: number,
  ry: number,
  rw: number,
  rh: number,
): void {
  ctx.save();
  ctx.beginPath();
  ctx.rect(rx + 1.5, ry + 1.5, Math.max(0, rw - 3), Math.max(0, rh - 3));
  ctx.clip();
  ctx.strokeStyle = "rgba(138, 212, 232, 0.55)";
  ctx.lineWidth = 0.75;
  const stepX = Math.max(6, rw / 6);
  const stepY = Math.max(6, rh / 5);
  for (let x = rx + stepX; x < rx + rw; x += stepX) {
    ctx.beginPath();
    ctx.moveTo(x, ry);
    ctx.lineTo(x, ry + rh);
    ctx.stroke();
  }
  for (let y = ry + stepY; y < ry + rh; y += stepY) {
    ctx.beginPath();
    ctx.moveTo(rx, y);
    ctx.lineTo(rx + rw, y);
    ctx.stroke();
  }
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Unified 3-Pass Merged Road & Plaza Network (Zero Intersection Clipping!)
---------------------------------------------------------------------------- */

export type RoadSegment = {
  readonly pts: ReadonlyArray<readonly [number, number]>;
  readonly width: number;
};

export type PlazaZone = {
  readonly x: number;
  readonly y: number;
  readonly rx: number;
  readonly ry: number;
  readonly shape?: "ellipse" | "hex" | "rect";
};

function tracePolyline(
  ctx: CanvasRenderingContext2D,
  pts: ReadonlyArray<readonly [number, number]>,
): void {
  if (pts.length < 2) return;
  ctx.beginPath();
  ctx.moveTo(pts[0][0], pts[0][1]);
  for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i][0], pts[i][1]);
  ctx.stroke();
}

function fillPlaza(ctx: CanvasRenderingContext2D, p: PlazaZone, pad: number): void {
  ctx.beginPath();
  if (p.shape === "hex") {
    drawRegularPolyPath(ctx, p.x, p.y, Math.max(p.rx, p.ry) + pad, 6);
  } else if (p.shape === "rect") {
    ctx.rect(p.x - p.rx - pad, p.y - p.ry - pad, (p.rx + pad) * 2, (p.ry + pad) * 2);
  } else {
    ctx.ellipse(p.x, p.y, p.rx + pad, p.ry + pad, 0, 0, Math.PI * 2);
  }
  ctx.fill();
}

export function drawUnifiedRoads(
  ctx: CanvasRenderingContext2D,
  roads: readonly RoadSegment[],
  plazas: readonly PlazaZone[],
  style: {
    shoulder: string;
    curb: string;
    fill: string;
    centerDash?: string;
    stipple?: string;
  },
  rng: () => number,
): void {
  ctx.save();
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  // Pass 1: Soft outer shoulder across ALL roads & plazas
  ctx.strokeStyle = style.shoulder;
  ctx.fillStyle = style.shoulder;
  for (const r of roads) {
    ctx.lineWidth = r.width + 12;
    tracePolyline(ctx, r.pts);
  }
  for (const p of plazas) fillPlaza(ctx, p, 8);

  // Pass 2: Crisp continuous curb border across ALL roads & plazas
  ctx.strokeStyle = style.curb;
  ctx.fillStyle = style.curb;
  for (const r of roads) {
    ctx.lineWidth = r.width + 2.8;
    tracePolyline(ctx, r.pts);
  }
  for (const p of plazas) fillPlaza(ctx, p, 1.8);

  // Pass 3: Unified road interior painted OVER all intersections (zero seam clipping!)
  // For paved/stone road networks & plazas (not pure dirt/sand trails), paint a single
  // continuous organic Voronoi cobblestone field at full opacity so roads & plazas share
  // identical canvas-space stones with zero seams and zero brick grids.
  const normalizedFill = style.fill.trim().toLowerCase();
  const isDirtTrail =
    plazas.length === 0 &&
    !style.centerDash &&
    (normalizedFill === AP.c469 || normalizedFill === AP.c470 || normalizedFill === AP.c471);
  const cobblePat = !isDirtTrail ? getLevel4Pattern(ctx, "voronoi_cobble") : null;
  const interiorStyle: string | CanvasPattern = cobblePat ?? style.fill;
  ctx.strokeStyle = interiorStyle;
  ctx.fillStyle = interiorStyle;
  for (const r of roads) {
    ctx.lineWidth = r.width;
    tracePolyline(ctx, r.pts);
  }
  for (const p of plazas) fillPlaza(ctx, p, 0);

  if (style.centerDash) {
    ctx.save();
    ctx.setLineDash([7, 9]);
    ctx.strokeStyle = style.centerDash;
    ctx.lineWidth = 1.2;
    for (const r of roads) {
      if (r.width >= 10) tracePolyline(ctx, r.pts);
    }
    ctx.restore();
  }

  if (style.stipple) {
    ctx.fillStyle = style.stipple;
    for (const r of roads) {
      for (let i = 0; i < r.pts.length; i += 2) {
        const [px, py] = r.pts[i];
        ctx.fillRect(
          px + jitter(rng, r.width * 0.3),
          py + jitter(rng, r.width * 0.3),
          2.1,
          1.6,
        );
      }
    }
  }
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Engraved Water Wave Hatching, Hachure Ridges, Paper Tooth & Atlas Frame
---------------------------------------------------------------------------- */

export function drawEngravedWaveHatching(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  count: number,
  rng: () => number,
): void {
  ctx.save();
  ctx.lineCap = "round";
  for (let i = 0; i < count; i++) {
    const wx = x + rng() * w;
    const wy = y + rng() * h;
    const lines = 2 + Math.floor(rng() * 3);
    for (let l = 0; l < lines; l++) {
      const len = 10 + rng() * 20 - l * 3;
      const lx = wx + jitter(rng, 7);
      const ly = wy + l * 3.6;
      const hi = rng() > 0.44;
      ctx.strokeStyle = hi ? "rgba(210, 238, 240, 0.22)" : "rgba(14, 34, 46, 0.24)";
      ctx.lineWidth = hi ? 0.85 : 0.95;
      ctx.beginPath();
      ctx.moveTo(lx - len * 0.5, ly);
      ctx.quadraticCurveTo(lx, ly - (hi ? 1.5 : -1.2), lx + len * 0.5, ly);
      ctx.stroke();
    }
  }
  ctx.restore();
}

export function drawHachureRidge(
  ctx: CanvasRenderingContext2D,
  pts: ReadonlyArray<readonly [number, number]>,
  side: 1 | -1,
  len: number,
  rng: () => number,
  stroke = "rgba(68, 56, 42, 0.40)",
): void {
  if (pts.length < 3) return;
  ctx.save();
  ctx.strokeStyle = stroke;
  ctx.lineCap = "round";
  for (let i = 1; i < pts.length - 1; i++) {
    const [x0, y0] = pts[i - 1];
    const [x1, y1] = pts[i];
    const [x2, y2] = pts[i + 1];
    const tx = x2 - x0;
    const ty = y2 - y0;
    const td = Math.hypot(tx, ty) || 1;
    const nx = (-ty / td) * side;
    const ny = (tx / td) * side;
    const hLen = len * (0.6 + 0.5 * Math.sin((i / pts.length) * Math.PI)) + jitter(rng, 3);
    ctx.lineWidth = 1.3;
    ctx.beginPath();
    ctx.moveTo(x1, y1);
    ctx.lineTo(x1 + nx * hLen * 0.45, y1 + ny * hLen * 0.45);
    ctx.stroke();
    ctx.lineWidth = 0.68;
    ctx.beginPath();
    ctx.moveTo(x1 + nx * hLen * 0.42, y1 + ny * hLen * 0.42);
    ctx.lineTo(x1 + nx * hLen, y1 + ny * hLen);
    ctx.stroke();
  }
  ctx.restore();
}

export function drawAtlasDegreeFrame(
  ctx: CanvasRenderingContext2D,
  width: number,
  height: number,
  color = "rgba(236, 222, 198, 0.52)",
  tickFill = "rgba(236, 222, 198, 0.26)",
): void {
  ctx.save();
  const m = 8;
  const bw = 6;
  ctx.strokeStyle = color;
  ctx.lineWidth = 1.2;
  ctx.strokeRect(m, m, width - m * 2, height - m * 2);
  ctx.strokeRect(m + bw, m + bw, width - (m + bw) * 2, height - (m + bw) * 2);
  ctx.fillStyle = tickFill;
  for (let x = m + bw; x < width - m - bw; x += 48) {
    if (Math.floor(x / 48) % 2 === 0) {
      const seg = Math.min(48, width - m - bw - x);
      ctx.fillRect(x, m, seg, bw);
      ctx.fillRect(x, height - m - bw, seg, bw);
    }
  }
  for (let y = m + bw; y < height - m - bw; y += 48) {
    if (Math.floor(y / 48) % 2 === 0) {
      const seg = Math.min(48, height - m - bw - y);
      ctx.fillRect(m, y, bw, seg);
      ctx.fillRect(width - m - bw, y, bw, seg);
    }
  }
  ctx.restore();
}
