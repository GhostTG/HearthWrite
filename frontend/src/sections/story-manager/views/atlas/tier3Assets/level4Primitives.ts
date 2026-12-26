import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
/* ============================================================================
   HearthWrite Atlas — Level 4 Procedural Craft Primitives
   100% pure Canvas 2D procedural rendering helpers (zero external assets):
   - 3/4 perspective buildings, boxes, cylinders, domes, bridges & fountains
   - Solid-core golden-angle phyllotaxis broadleaf & tiered evergreen trees
   - 4-tone material shading (wood planks, ashlar stone, brushed metal, water)
   - Grounded contact shadows, directional cast shadows, and emissive bloom
============================================================================ */

const GOLDEN_ANGLE = 2.39996323;

export function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

export function l4ContactShadow(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  rx: number,
  ry: number,
  alpha = 0.44,
): void {
  if (rx <= 0.5 || ry <= 0.5) return;
  ctx.save();
  const g = ctx.createRadialGradient(cx, cy, Math.max(0.5, rx * 0.14), cx, cy, rx);
  g.addColorStop(0, `rgba(10, 7, 5, ${alpha})`);
  g.addColorStop(0.68, `rgba(10, 7, 5, ${alpha * 0.42})`);
  g.addColorStop(1, "rgba(10, 7, 5, 0)");
  ctx.fillStyle = g;
  ctx.beginPath();
  ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

export function l4CastShadowRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  dx = 8,
  dy = 10,
  alpha = 0.40,
): void {
  ctx.save();
  ctx.fillStyle = `rgba(10, 8, 9, ${alpha})`;
  ctx.beginPath();
  ctx.moveTo(x + w, y);
  ctx.lineTo(x + w + dx, y + dy);
  ctx.lineTo(x + w + dx, y + h + dy);
  ctx.lineTo(x + dx, y + h + dy);
  ctx.lineTo(x, y + h);
  ctx.closePath();
  ctx.fill();
  ctx.restore();
}

export function l4GlowBloom(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  core = "rgba(255, 226, 136, 0.92)",
  mid = "rgba(255, 138, 42, 0.44)",
  edge = "rgba(255, 80, 15, 0)",
): void {
  if (r <= 1) return;
  ctx.save();
  ctx.globalCompositeOperation = "screen";
  const g = ctx.createRadialGradient(cx, cy, Math.max(0.5, r * 0.08), cx, cy, r);
  g.addColorStop(0, core);
  g.addColorStop(0.42, mid);
  g.addColorStop(1, edge);
  ctx.fillStyle = g;
  ctx.beginPath();
  ctx.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   3/4 Extruded Box (Sunlit Top + Shaded Front Elevation + Rim Highlight)
---------------------------------------------------------------------------- */

export function l4Box34(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  wallH: number,
  topLight: string,
  topDark: string,
  frontColor: string,
  outline = AP.c717,
  radius = 0,
): void {
  ctx.save();
  l4CastShadowRect(ctx, x, y, w, h + wallH, Math.max(3, wallH * 0.42), Math.max(4, wallH * 0.5), 0.36);

  // Front 3/4 vertical face
  ctx.fillStyle = frontColor;
  ctx.beginPath();
  if (radius > 0) ctx.roundRect(x, y + h - radius, w, wallH + radius, [0, 0, radius, radius]);
  else ctx.rect(x, y + h, w, wallH);
  ctx.fill();
  ctx.strokeStyle = outline;
  ctx.lineWidth = Math.max(1.1, Math.min(1.8, Math.min(w, h) * 0.035));
  ctx.stroke();

  // Top face with directional sun gradient (top-left -> bottom-right)
  const tg = ctx.createLinearGradient(x, y, x + w, y + h);
  tg.addColorStop(0, topLight);
  tg.addColorStop(1, topDark);
  ctx.fillStyle = tg;
  ctx.beginPath();
  if (radius > 0) ctx.roundRect(x, y, w, h, radius);
  else ctx.rect(x, y, w, h);
  ctx.fill();

  // Top-left bevel highlight
  ctx.strokeStyle = "rgba(255, 240, 215, 0.24)";
  ctx.lineWidth = 1.2;
  ctx.beginPath();
  ctx.moveTo(x + 1.5, y + h - 1.5);
  ctx.lineTo(x + 1.5, y + 1.5);
  ctx.lineTo(x + w - 1.5, y + 1.5);
  ctx.stroke();

  // Crisp outer ink outline
  ctx.strokeStyle = outline;
  ctx.lineWidth = Math.max(1.1, Math.min(1.8, Math.min(w, h) * 0.035));
  ctx.beginPath();
  if (radius > 0) ctx.roundRect(x, y, w, h, radius);
  else ctx.rect(x, y, w, h);
  ctx.stroke();
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   3/4 Cylinder (Barrels, Towers, Silos, Tanks, Pillars, Wells)
---------------------------------------------------------------------------- */

export function l4Cylinder34(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  h: number,
  bodyStops: readonly [string, string, string],
  lidOuter: string,
  lidInner: string,
  bands: readonly number[] = [],
  bandColor = AP.c1336,
  outline = AP.c1498,
): void {
  const topY = cy - h * 0.5;
  const botY = cy + h * 0.5;
  const ry = r * 0.42;

  ctx.save();
  l4ContactShadow(ctx, cx + r * 0.14, botY + ry * 0.45, r * 1.25, ry * 1.15, 0.48);

  // Cylindrical shaded wall
  const g = ctx.createLinearGradient(cx - r, 0, cx + r, 0);
  g.addColorStop(0, bodyStops[0]);
  g.addColorStop(0.34, bodyStops[1]);
  g.addColorStop(0.76, bodyStops[2]);
  g.addColorStop(1, bodyStops[0]);
  ctx.fillStyle = g;
  ctx.beginPath();
  ctx.moveTo(cx - r, topY);
  ctx.lineTo(cx - r, botY);
  ctx.ellipse(cx, botY, r, ry, 0, Math.PI, 0, true);
  ctx.lineTo(cx + r, topY);
  ctx.closePath();
  ctx.fill();
  ctx.strokeStyle = outline;
  ctx.lineWidth = Math.max(1.1, r * 0.075);
  ctx.stroke();

  // Optional horizontal bands / iron hoops
  for (const frac of bands) {
    const by = topY + h * frac;
    ctx.strokeStyle = bandColor;
    ctx.lineWidth = Math.max(1.8, r * 0.14);
    ctx.beginPath();
    ctx.ellipse(cx, by, r * 1.01, ry * 0.96, 0, 0.08, Math.PI - 0.08);
    ctx.stroke();
    ctx.strokeStyle = "rgba(220, 230, 245, 0.28)";
    ctx.lineWidth = Math.max(0.8, r * 0.045);
    ctx.beginPath();
    ctx.ellipse(cx, by - 0.8, r * 0.96, ry * 0.9, 0, 0.25, Math.PI - 0.25);
    ctx.stroke();
  }

  // Top rim & recessed lid
  ctx.fillStyle = lidOuter;
  ctx.beginPath();
  ctx.ellipse(cx, topY, r, ry, 0, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = outline;
  ctx.lineWidth = Math.max(1.1, r * 0.075);
  ctx.stroke();

  ctx.fillStyle = lidInner;
  ctx.beginPath();
  ctx.ellipse(cx, topY + 0.6, r * 0.78, ry * 0.74, 0, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   3/4 Pitched Roof Building (Visible South Facade + Shingled Roof + Windows)
---------------------------------------------------------------------------- */

export type L4RoofStyle =
  | "terracotta"
  | "slate"
  | "ochre"
  | "thatch"
  | "copper"
  | "moss"
  | "rust"
  | "steel";

const ROOF_PALETTES: Record<L4RoofStyle, { lit: string; dark: string; ridge: string }> = {
  terracotta: { lit: AP.c1499, dark: AP.c1500, ridge: AP.c1501 },
  slate:      { lit: AP.c1502, dark: AP.c1503, ridge: AP.c1504 },
  ochre:      { lit: AP.c1505, dark: AP.c1506, ridge: AP.c1507 },
  thatch:     { lit: AP.c1508, dark: AP.c1509, ridge: AP.c1510 },
  copper:     { lit: AP.c1511, dark: AP.c1512, ridge: AP.c816 },
  moss:       { lit: AP.c1513, dark: AP.c1514, ridge: AP.c1515 },
  rust:       { lit: AP.c1516, dark: AP.c1517, ridge: AP.c1518 },
  steel:      { lit: AP.c1519, dark: AP.c1520, ridge: AP.c1521 },
};

export function l4PitchedBuilding34(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  wallH: number,
  roofStyle: L4RoofStyle,
  ridgeHoriz: boolean,
  opts: {
    facadeColor?: string;
    timberFrame?: boolean;
    litWindows?: boolean;
    chimney?: boolean;
    rng?: () => number;
  } = {},
): void {
  const pal = ROOF_PALETTES[roofStyle];
  const facade = opts.facadeColor ?? AP.c1522;
  const rng = opts.rng;
  const fy = y + h;

  ctx.save();
  l4CastShadowRect(ctx, x, y, w, h + wallH, Math.max(5, wallH * 0.6), Math.max(6, wallH * 0.65), 0.42);

  // South 3/4 vertical facade
  ctx.fillStyle = facade;
  ctx.fillRect(x, fy, w, wallH);
  if (opts.timberFrame !== false) {
    ctx.fillStyle = AP.c1523;
    ctx.fillRect(x, fy, w, Math.max(2, wallH * 0.14));
    ctx.fillRect(x, fy + wallH - Math.max(2.5, wallH * 0.18), w, Math.max(2.5, wallH * 0.18));
    const posts = Math.max(3, Math.round(w / 22));
    for (let i = 0; i <= posts; i++) {
      const px = x + (i / posts) * (w - 2.5);
      ctx.fillRect(px, fy, 2.5, wallH);
    }
  }
  ctx.strokeStyle = AP.c1524;
  ctx.lineWidth = 1.3;
  ctx.strokeRect(x, fy, w, wallH);

  // Windows on south facade
  const winCount = Math.max(1, Math.min(4, Math.floor(w / 18)));
  const winW = Math.max(3.5, Math.min(8, w * 0.13));
  const winH = Math.max(4, wallH * 0.44);
  for (let i = 1; i <= winCount; i++) {
    const wx = x + (i / (winCount + 1)) * w - winW * 0.5;
    const wy = fy + wallH * 0.25;
    const isLit = opts.litWindows !== false && (!rng || rng() > 0.25);
    ctx.fillStyle = isLit ? AP.c1525 : AP.c1526;
    ctx.fillRect(wx, wy, winW, winH);
    ctx.strokeStyle = AP.c1527;
    ctx.lineWidth = 0.9;
    ctx.strokeRect(wx, wy, winW, winH);
    if (isLit) {
      l4GlowBloom(ctx, wx + winW * 0.5, wy + winH * 0.5, winW * 1.9, "rgba(255,220,130,0.48)", "rgba(255,140,45,0.18)");
    }
  }

  // Overhanging pitched roof
  const ov = Math.max(2, Math.min(4, w * 0.05));
  const rx = x - ov, ry = y - ov, rw = w + ov * 2, rh = h + ov * 2;
  if (ridgeHoriz) {
    const midY = ry + rh * 0.5;
    ctx.fillStyle = pal.lit;
    ctx.fillRect(rx, ry, rw, rh * 0.5);
    ctx.fillStyle = pal.dark;
    ctx.fillRect(rx, midY, rw, rh * 0.5);
    ctx.strokeStyle = "rgba(18, 11, 7, 0.26)";
    ctx.lineWidth = 0.9;
    const step = Math.max(4, rh * 0.14);
    for (let sy = ry + step; sy < ry + rh; sy += step) {
      ctx.beginPath(); ctx.moveTo(rx, sy); ctx.lineTo(rx + rw, sy); ctx.stroke();
    }
    ctx.fillStyle = pal.ridge;
    ctx.fillRect(rx, midY - 1.8, rw, 3.6);
  } else {
    const midX = rx + rw * 0.5;
    ctx.fillStyle = pal.lit;
    ctx.fillRect(rx, ry, rw * 0.5, rh);
    ctx.fillStyle = pal.dark;
    ctx.fillRect(midX, ry, rw * 0.5, rh);
    ctx.strokeStyle = "rgba(18, 11, 7, 0.26)";
    ctx.lineWidth = 0.9;
    const step = Math.max(4, rw * 0.14);
    for (let sx = rx + step; sx < rx + rw; sx += step) {
      ctx.beginPath(); ctx.moveTo(sx, ry); ctx.lineTo(sx, ry + rh); ctx.stroke();
    }
    ctx.fillStyle = pal.ridge;
    ctx.fillRect(midX - 1.8, ry, 3.6, rh);
  }
  ctx.strokeStyle = AP.c1524;
  ctx.lineWidth = 1.4;
  ctx.strokeRect(rx, ry, rw, rh);

  if (opts.chimney) {
    const cs = Math.max(4.5, Math.min(9, w * 0.14));
    const chx = rx + rw * 0.72, chy = ry + rh * 0.24;
    ctx.fillStyle = AP.c1528;
    ctx.fillRect(chx, chy, cs, cs);
    ctx.strokeRect(chx, chy, cs, cs);
    ctx.fillStyle = AP.c1529;
    ctx.fillRect(chx + cs * 0.22, chy + cs * 0.22, cs * 0.56, cs * 0.56);
  }
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   3/4 Dome Structure (Basilicas, Biodomes, Observatories, Reactors)
---------------------------------------------------------------------------- */

export function l4Dome34(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  baseH: number,
  colors: readonly [string, string, string],
  ribs = 8,
  outline = AP.c014,
): void {
  ctx.save();
  l4ContactShadow(ctx, cx + r * 0.16, cy + baseH + r * 0.16, r * 1.15, r * 0.85, 0.44);
  if (baseH > 0) {
    ctx.fillStyle = colors[2];
    ctx.beginPath();
    ctx.ellipse(cx, cy + baseH, r, r * 0.82, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = outline;
    ctx.lineWidth = 1.3;
    ctx.stroke();
  }
  const g = ctx.createRadialGradient(cx - r * 0.3, cy - r * 0.3, r * 0.08, cx, cy, r);
  g.addColorStop(0, colors[0]);
  g.addColorStop(0.58, colors[1]);
  g.addColorStop(1, colors[2]);
  ctx.fillStyle = g;
  ctx.beginPath();
  ctx.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.fill();

  if (ribs > 0) {
    ctx.strokeStyle = "rgba(22, 18, 16, 0.32)";
    ctx.lineWidth = 1.0;
    for (let i = 0; i < ribs; i++) {
      const a = (i / ribs) * Math.PI * 2;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.lineTo(cx + Math.cos(a) * r, cy + Math.sin(a) * r);
      ctx.stroke();
    }
  }
  ctx.strokeStyle = outline;
  ctx.lineWidth = 1.4;
  ctx.beginPath();
  ctx.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.stroke();
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Approved Golden-Angle Phyllotaxis Broadleaf Tree (Zero Gaps, Lush Volume!)
---------------------------------------------------------------------------- */

export type L4TreePalette = "oak" | "autumn" | "birch" | "willow" | "cherry" | "olive" | "dead";

const TREE_PALETTES: Record<L4TreePalette, readonly string[]> = {
  oak:    [AP.c1530, AP.c1531, AP.c1532, AP.c1533, AP.c1534, AP.c1535],
  autumn: [AP.c1536, AP.c1537, AP.c1538, AP.c1539, AP.c1540, AP.c1541],
  birch:  [AP.c1542, AP.c1543, AP.c1544, AP.c1545, AP.c1546, AP.c1547],
  willow: [AP.c1548, AP.c1549, AP.c1550, AP.c1551, AP.c1552, AP.c1553],
  cherry: [AP.c1554, AP.c1555, AP.c1556, AP.c1557, AP.c1558, AP.c1559],
  olive:  [AP.c1560, AP.c1561, AP.c1562, AP.c1563, AP.c1564, AP.c1565],
  dead:   [AP.c1566, AP.c1567, AP.c1568, AP.c1569, AP.c1570, AP.c1571],
};

export function l4BroadleafTree(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  palette: L4TreePalette,
  rng: () => number,
  showTrunk = true,
): void {
  const cols = TREE_PALETTES[palette];
  ctx.save();
  // Grounded dappled shadow
  l4ContactShadow(ctx, cx + r * 0.30, cy + r * 0.34, r * 0.96, r * 0.82, 0.36);

  if (showTrunk) {
    ctx.fillStyle = AP.c1572;
    ctx.strokeStyle = AP.c878;
    ctx.lineWidth = Math.max(1.0, r * 0.04);
    ctx.beginPath();
    ctx.moveTo(cx - r * 0.13, cy + r * 0.38);
    ctx.lineTo(cx + r * 0.13, cy + r * 0.38);
    ctx.lineTo(cx + r * 0.17, cy + r * 0.86);
    ctx.lineTo(cx - r * 0.17, cy + r * 0.86);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();
  }

  // Solid dark under-canopy core (guarantees zero bald gaps!)
  ctx.fillStyle = cols[0];
  ctx.beginPath();
  for (let i = 0; i < 14; i++) {
    const a = (i / 14) * Math.PI * 2;
    const rr = r * (0.85 + Math.sin(a * 3) * 0.05 + (rng() - 0.5) * 0.06);
    const px = cx + Math.cos(a) * rr;
    const py = cy + Math.sin(a) * rr * 0.92;
    if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
  }
  ctx.closePath();
  ctx.fill();

  // Golden-angle phyllotaxis foliage packing
  const count = clamp(Math.round(r * 1.15), 26, 68);
  const seedOff = rng() * 6.28;
  const lobes: Array<{ lx: number; ly: number; sun: number; sz: number }> = [];
  for (let i = 0; i < count; i++) {
    const frac = (i + 0.5) / count;
    const rad = Math.sqrt(frac) * r * 0.83;
    const ang = i * GOLDEN_ANGLE + seedOff + (rng() - 0.5) * 0.22;
    const lx = cx + Math.cos(ang) * rad;
    const ly = cy + Math.sin(ang) * rad * 0.92;
    const nx = (lx - cx) / r;
    const ny = (ly - cy) / r;
    const nz = Math.sqrt(Math.max(0.10, 1 - clamp(nx * nx + ny * ny, 0, 0.92)));
    const sun = -nx * 0.58 - ny * 0.52 + nz * 0.62;
    const sz = (0.19 + (1 - frac) * 0.08 + (rng() - 0.5) * 0.035) * r;
    lobes.push({ lx, ly, sun, sz });
  }
  lobes.sort((a, b) => a.sun - b.sun);

  for (const c of lobes) {
    const ci = clamp(Math.floor((c.sun + 0.28) * 4.2), 0, cols.length - 1);
    ctx.fillStyle = cols[Math.max(0, ci - 1)];
    ctx.beginPath(); ctx.arc(c.lx + r * 0.025, c.ly + r * 0.03, c.sz * 1.05, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = cols[ci];
    ctx.beginPath(); ctx.arc(c.lx, c.ly, c.sz, 0, Math.PI * 2); ctx.fill();
    if (ci >= 4) {
      ctx.fillStyle = "rgba(255, 245, 200, 0.18)";
      ctx.beginPath(); ctx.arc(c.lx - c.sz * 0.25, c.ly - c.sz * 0.25, c.sz * 0.42, 0, Math.PI * 2); ctx.fill();
    }
  }
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Approved Tiered Evergreen Pine / Snow Pine (Solid Core + Feathered Boughs!)
---------------------------------------------------------------------------- */

export function l4PineTree(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  snowy: boolean,
  rng: () => number,
): void {
  ctx.save();
  l4ContactShadow(ctx, cx + r * 0.30, cy + r * 0.34, r * 0.95, r * 0.80, 0.38);

  // Solid evergreen core
  ctx.fillStyle = snowy ? AP.c1573 : AP.c1574;
  ctx.beginPath();
  ctx.arc(cx, cy, r * 0.78, 0, Math.PI * 2);
  ctx.fill();

  const tiers = snowy
    ? [
        { rad: r * 1.00, boughs: 10, dark: AP.c1575, mid: AP.c1576, hi: AP.c1577 },
        { rad: r * 0.78, boughs: 9,  dark: AP.c1578, mid: AP.c1579, hi: AP.c1580 },
        { rad: r * 0.56, boughs: 8,  dark: AP.c1581, mid: AP.c1582, hi: AP.c1583 },
        { rad: r * 0.34, boughs: 6,  dark: AP.c1584, mid: AP.c1585, hi: AP.c688 },
      ]
    : [
        { rad: r * 1.00, boughs: 11, dark: AP.c1586, mid: AP.c1587, hi: AP.c1588 },
        { rad: r * 0.78, boughs: 10, dark: AP.c1589, mid: AP.c1590, hi: AP.c1591 },
        { rad: r * 0.56, boughs: 9,  dark: AP.c1592, mid: AP.c1593, hi: AP.c1594 },
        { rad: r * 0.34, boughs: 7,  dark: AP.c1595, mid: AP.c1596, hi: AP.c1597 },
      ];

  for (let t = 0; t < tiers.length; t++) {
    const tr = tiers[t];
    const ty = cy - t * r * 0.06;
    const baseRot = t * 0.58 + rng() * 0.4;
    for (let i = 0; i < tr.boughs; i++) {
      const ang = baseRot + (i / tr.boughs) * Math.PI * 2 + (rng() - 0.5) * 0.16;
      const len = tr.rad * (0.90 + rng() * 0.16);
      const bx = cx + Math.cos(ang) * len * 0.58;
      const by = ty + Math.sin(ang) * len * 0.58;
      const sun = -Math.cos(ang) * 0.6 - Math.sin(ang) * 0.5;
      const col = sun > 0.22 ? tr.hi : sun > -0.25 ? tr.mid : tr.dark;

      ctx.save();
      ctx.translate(bx, by);
      ctx.rotate(ang);
      ctx.fillStyle = tr.dark;
      ctx.beginPath();
      ctx.ellipse(1.5, 2, len * 0.44, len * 0.24, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = col;
      ctx.beginPath();
      ctx.moveTo(-len * 0.36, 0);
      ctx.quadraticCurveTo(0, -len * 0.26, len * 0.46, 0);
      ctx.quadraticCurveTo(0, len * 0.26, -len * 0.36, 0);
      ctx.closePath();
      ctx.fill();
      ctx.restore();
    }
  }
  ctx.fillStyle = snowy ? AP.c688 : AP.c1598;
  ctx.beginPath();
  ctx.arc(cx - r * 0.04, cy - r * 0.24, r * 0.11, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Faceted 3/4 Rock Cluster & Glowing Crystal Cluster
---------------------------------------------------------------------------- */

export function l4RockCluster(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  colors: readonly [string, string, string],
  rng: () => number,
  mossy = false,
): void {
  ctx.save();
  l4ContactShadow(ctx, cx + r * 0.18, cy + r * 0.22, r * 1.1, r * 0.78, 0.46);
  const count = 3;
  for (let k = 0; k < count; k++) {
    const ox = k === 0 ? 0 : (k === 1 ? -r * 0.42 : r * 0.40);
    const oy = k === 0 ? 0 : (k === 1 ? r * 0.16 : r * 0.18);
    const rr = k === 0 ? r * 0.72 : r * 0.44;
    const pts: Array<[number, number]> = [];
    for (let i = 0; i < 7; i++) {
      const a = (i / 7) * Math.PI * 2 + k * 0.5;
      const d = rr * (0.78 + rng() * 0.28);
      pts.push([cx + ox + Math.cos(a) * d, cy + oy + Math.sin(a) * d * 0.78]);
    }
    // Base shadowed rock
    ctx.fillStyle = colors[2];
    ctx.beginPath();
    pts.forEach(([px, py], i) => (i === 0 ? ctx.moveTo(px, py) : ctx.lineTo(px, py)));
    ctx.closePath();
    ctx.fill();
    // Sunlit upper-left facet
    ctx.fillStyle = colors[0];
    ctx.beginPath();
    ctx.moveTo(cx + ox - rr * 0.15, cy + oy - rr * 0.12);
    ctx.lineTo(pts[4][0], pts[4][1]);
    ctx.lineTo(pts[5][0], pts[5][1]);
    ctx.lineTo(pts[6][0], pts[6][1]);
    ctx.closePath();
    ctx.fill();
    // Mid facet
    ctx.fillStyle = colors[1];
    ctx.beginPath();
    ctx.moveTo(cx + ox - rr * 0.15, cy + oy - rr * 0.12);
    ctx.lineTo(pts[0][0], pts[0][1]);
    ctx.lineTo(pts[1][0], pts[1][1]);
    ctx.lineTo(pts[2][0], pts[2][1]);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = AP.c026;
    ctx.lineWidth = 1.2;
    ctx.beginPath();
    pts.forEach(([px, py], i) => (i === 0 ? ctx.moveTo(px, py) : ctx.lineTo(px, py)));
    ctx.closePath();
    ctx.stroke();

    if (mossy && k < 2) {
      ctx.fillStyle = "rgba(74, 114, 56, 0.72)";
      ctx.beginPath();
      ctx.ellipse(cx + ox - rr * 0.22, cy + oy - rr * 0.22, rr * 0.34, rr * 0.2, -0.3, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  ctx.restore();
}

export function l4CrystalCluster(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
  hue: "cyan" | "violet" | "amber" = "cyan",
): void {
  const pal =
    hue === "violet"
      ? { hi: AP.c1599, lo: AP.c1600, glow: "rgba(185, 110, 255, 0.65)" }
      : hue === "amber"
        ? { hi: AP.c1601, lo: AP.c1602, glow: "rgba(255, 180, 70, 0.65)" }
        : { hi: AP.c1603, lo: AP.c1604, glow: "rgba(70, 232, 255, 0.65)" };

  ctx.save();
  l4ContactShadow(ctx, cx, cy + r * 0.32, r * 0.95, r * 0.45, 0.42);
  l4GlowBloom(ctx, cx, cy - r * 0.15, r * 1.45, pal.glow, "rgba(40, 180, 210, 0.18)");
  const shards = [
    { dx: -0.42, dy: 0.12, w: 0.32, h: 0.86, ang: -0.36 },
    { dx: 0.40, dy: 0.14, w: 0.32, h: 0.80, ang: 0.38 },
    { dx: -0.14, dy: -0.04, w: 0.40, h: 1.15, ang: -0.10 },
    { dx: 0.18, dy: 0.04, w: 0.36, h: 0.95, ang: 0.16 },
  ];
  for (const sh of shards) {
    ctx.save();
    ctx.translate(cx + sh.dx * r, cy + sh.dy * r);
    ctx.rotate(sh.ang);
    const sw = sh.w * r, shH = sh.h * r;
    ctx.fillStyle = pal.hi;
    ctx.beginPath();
    ctx.moveTo(0, -shH); ctx.lineTo(-sw * 0.55, -shH * 0.2); ctx.lineTo(-sw * 0.35, 0); ctx.lineTo(0, 0);
    ctx.closePath(); ctx.fill();
    ctx.fillStyle = pal.lo;
    ctx.beginPath();
    ctx.moveTo(0, -shH); ctx.lineTo(sw * 0.55, -shH * 0.2); ctx.lineTo(sw * 0.35, 0); ctx.lineTo(0, 0);
    ctx.closePath(); ctx.fill();
    ctx.strokeStyle = AP.c1605; ctx.lineWidth = 1.1;
    ctx.beginPath();
    ctx.moveTo(0, -shH); ctx.lineTo(sw * 0.55, -shH * 0.2); ctx.lineTo(sw * 0.35, 0);
    ctx.lineTo(-sw * 0.35, 0); ctx.lineTo(-sw * 0.55, -shH * 0.2);
    ctx.closePath(); ctx.stroke();
    ctx.restore();
  }
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Approved 3/4 Arched Stone Bridge, Timber Plank Bridge & Octagonal Fountain
---------------------------------------------------------------------------- */

export { l4StoneBridge34, l4TimberBridge34, l4OctagonFountain34, l4WoodPlanks, l4MetalPanel } from "./level4Structures";
