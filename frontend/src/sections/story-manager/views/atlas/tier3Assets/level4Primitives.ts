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
  outline = "#180f0a",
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
  bandColor = "#2a2e36",
  outline = "#160d08",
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
  terracotta: { lit: "#b65c3e", dark: "#7b3622", ridge: "#d5805d" },
  slate:      { lit: "#5a6878", dark: "#36414f", ridge: "#7d8fa3" },
  ochre:      { lit: "#ad7c45", dark: "#704d27", ridge: "#cca064" },
  thatch:     { lit: "#bfa062", dark: "#846a38", ridge: "#d8bd80" },
  copper:     { lit: "#5b9a84", dark: "#376858", ridge: "#82baa4" },
  moss:       { lit: "#5c7456", dark: "#384b35", ridge: "#7a9473" },
  rust:       { lit: "#8f5138", dark: "#572e1f", ridge: "#b06e50" },
  steel:      { lit: "#6f7d8c", dark: "#444f5c", ridge: "#95a4b4" },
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
  const facade = opts.facadeColor ?? "#bba68c";
  const rng = opts.rng;
  const fy = y + h;

  ctx.save();
  l4CastShadowRect(ctx, x, y, w, h + wallH, Math.max(5, wallH * 0.6), Math.max(6, wallH * 0.65), 0.42);

  // South 3/4 vertical facade
  ctx.fillStyle = facade;
  ctx.fillRect(x, fy, w, wallH);
  if (opts.timberFrame !== false) {
    ctx.fillStyle = "#41291b";
    ctx.fillRect(x, fy, w, Math.max(2, wallH * 0.14));
    ctx.fillRect(x, fy + wallH - Math.max(2.5, wallH * 0.18), w, Math.max(2.5, wallH * 0.18));
    const posts = Math.max(3, Math.round(w / 22));
    for (let i = 0; i <= posts; i++) {
      const px = x + (i / posts) * (w - 2.5);
      ctx.fillRect(px, fy, 2.5, wallH);
    }
  }
  ctx.strokeStyle = "#18100b";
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
    ctx.fillStyle = isLit ? "#ffc368" : "#25201e";
    ctx.fillRect(wx, wy, winW, winH);
    ctx.strokeStyle = "#22150d";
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
  ctx.strokeStyle = "#18100b";
  ctx.lineWidth = 1.4;
  ctx.strokeRect(rx, ry, rw, rh);

  if (opts.chimney) {
    const cs = Math.max(4.5, Math.min(9, w * 0.14));
    const chx = rx + rw * 0.72, chy = ry + rh * 0.24;
    ctx.fillStyle = "#5c534c";
    ctx.fillRect(chx, chy, cs, cs);
    ctx.strokeRect(chx, chy, cs, cs);
    ctx.fillStyle = "#1a1514";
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
  outline = "#18120e",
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
  oak:    ["#192d15", "#243f1d", "#335726", "#487033", "#638c42", "#82a854"],
  autumn: ["#481c12", "#682918", "#8e3d1e", "#b65828", "#d47c38", "#e8a24e"],
  birch:  ["#263b1c", "#385426", "#527030", "#74903e", "#98b050", "#b8ca68"],
  willow: ["#1d3222", "#2b4932", "#3e6444", "#568058", "#749d70", "#95ba8c"],
  cherry: ["#4a1e2e", "#6e2c42", "#9a425e", "#c46280", "#e28aa4", "#f5b6c8"],
  olive:  ["#242e1e", "#36452c", "#4d603e", "#677c54", "#84986e", "#a2b48a"],
  dead:   ["#2a221c", "#3c3128", "#4f4135", "#635344", "#776554", "#8a7764"],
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
    ctx.fillStyle = "#48301e";
    ctx.strokeStyle = "#180f08";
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
  ctx.fillStyle = snowy ? "#1b2c32" : "#0e1e13";
  ctx.beginPath();
  ctx.arc(cx, cy, r * 0.78, 0, Math.PI * 2);
  ctx.fill();

  const tiers = snowy
    ? [
        { rad: r * 1.00, boughs: 10, dark: "#22343d", mid: "#4a6570", hi: "#d2e4ee" },
        { rad: r * 0.78, boughs: 9,  dark: "#293f49", mid: "#63808c", hi: "#e2f0f7" },
        { rad: r * 0.56, boughs: 8,  dark: "#324c58", mid: "#85a4b0", hi: "#eff8fc" },
        { rad: r * 0.34, boughs: 6,  dark: "#42606e", mid: "#b0cad4", hi: "#ffffff" },
      ]
    : [
        { rad: r * 1.00, boughs: 11, dark: "#112418", mid: "#1c3a25", hi: "#2a5234" },
        { rad: r * 0.78, boughs: 10, dark: "#152c1d", mid: "#244a2f", hi: "#36663f" },
        { rad: r * 0.56, boughs: 9,  dark: "#1b3824", mid: "#2d5b38", hi: "#447c4c" },
        { rad: r * 0.34, boughs: 7,  dark: "#24472e", mid: "#3a7045", hi: "#59945d" },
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
  ctx.fillStyle = snowy ? "#ffffff" : "#68a268";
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

    ctx.strokeStyle = "#191512";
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
      ? { hi: "#e0a2ff", lo: "#7c3cc0", glow: "rgba(185, 110, 255, 0.65)" }
      : hue === "amber"
        ? { hi: "#ffe08a", lo: "#c47420", glow: "rgba(255, 180, 70, 0.65)" }
        : { hi: "#8cf8ff", lo: "#2296b4", glow: "rgba(70, 232, 255, 0.65)" };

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
    ctx.strokeStyle = "#0e1d26"; ctx.lineWidth = 1.1;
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

export function l4StoneBridge34(
  ctx: CanvasRenderingContext2D,
  w: number,
  h: number,
  hasLanterns = true,
  rng?: () => number,
): void {
  const x0 = -w * 0.5, y0 = -h * 0.5;
  ctx.save();
  // Arch shadow beneath south side
  ctx.fillStyle = "rgba(8, 12, 16, 0.45)";
  ctx.fillRect(x0 + w * 0.08, y0 + h * 0.85, w * 0.84, h * 0.32);

  // 3/4 south arch elevation
  const elevH = h * 0.28;
  const ey = y0 + h - 2;
  ctx.fillStyle = "#5c544b";
  ctx.beginPath();
  ctx.moveTo(x0 + 3, ey); ctx.lineTo(x0 + w - 3, ey);
  ctx.lineTo(x0 + w - 3, ey + elevH);
  ctx.lineTo(x0 + w * 0.82, ey + elevH);
  ctx.quadraticCurveTo(0, ey + 1, x0 + w * 0.18, ey + elevH);
  ctx.lineTo(x0 + 3, ey + elevH);
  ctx.closePath();
  ctx.fill(); ctx.strokeStyle = "#1b1612"; ctx.lineWidth = 1.2; ctx.stroke();

  // Cobble roadway deck
  const deckG = ctx.createLinearGradient(x0, 0, x0 + w, 0);
  deckG.addColorStop(0, "#9a8f7e");
  deckG.addColorStop(0.5, "#b9ae9c");
  deckG.addColorStop(1, "#9a8f7e");
  ctx.fillStyle = deckG;
  ctx.fillRect(x0, y0 + h * 0.14, w, h * 0.72);
  // Organic cobble lines
  ctx.strokeStyle = "rgba(38, 30, 24, 0.34)";
  ctx.lineWidth = 0.9;
  const cols = Math.max(6, Math.round(w / 10));
  for (let i = 1; i < cols; i++) {
    const px = x0 + (i / cols) * w;
    ctx.beginPath(); ctx.moveTo(px, y0 + h * 0.16); ctx.lineTo(px, y0 + h * 0.84); ctx.stroke();
  }

  // Dressed stone parapets
  const parH = Math.max(4, h * 0.15);
  [y0, y0 + h - parH].forEach((py) => {
    const blocks = 7;
    const bw = w / blocks;
    for (let i = 0; i < blocks; i++) {
      const jit = rng ? (rng() - 0.5) * 16 : 0;
      ctx.fillStyle = `rgb(${144 + jit}, ${135 + jit}, ${120 + jit})`;
      ctx.fillRect(x0 + i * bw, py, bw, parH);
      ctx.strokeStyle = "#1e1813"; ctx.lineWidth = 1.0;
      ctx.strokeRect(x0 + i * bw, py, bw, parH);
    }
  });

  // 4 corner bollards + optional warm lanterns
  const bs = Math.max(4.5, parH * 1.15);
  [[x0 + bs * 0.4, y0 + parH * 0.5], [x0 + w - bs * 0.4, y0 + parH * 0.5],
   [x0 + bs * 0.4, y0 + h - parH * 0.5], [x0 + w - bs * 0.4, y0 + h - parH * 0.5]].forEach(([bx, by]) => {
    ctx.fillStyle = "#cfc3af"; ctx.strokeStyle = "#1c1612"; ctx.lineWidth = 1.1;
    ctx.fillRect(bx - bs * 0.5, by - bs * 0.5, bs, bs);
    ctx.strokeRect(bx - bs * 0.5, by - bs * 0.5, bs, bs);
    if (hasLanterns) {
      ctx.fillStyle = "#ffdf92";
      ctx.beginPath(); ctx.arc(bx, by, bs * 0.28, 0, Math.PI * 2); ctx.fill();
      l4GlowBloom(ctx, bx, by, bs * 2.2, "rgba(255,224,140,0.72)", "rgba(255,140,40,0.28)");
    }
  });
  ctx.restore();
}

export function l4TimberBridge34(
  ctx: CanvasRenderingContext2D,
  w: number,
  h: number,
  rng?: () => number,
): void {
  const x0 = -w * 0.5, y0 = -h * 0.5;
  ctx.save();
  ctx.fillStyle = "rgba(8, 12, 16, 0.44)";
  ctx.fillRect(x0 + 3, y0 + 4, w, h);
  // Stringers
  ctx.fillStyle = "#3c2314";
  ctx.fillRect(x0, y0 + h * 0.14, w, h * 0.12);
  ctx.fillRect(x0, y0 + h * 0.74, w, h * 0.12);
  // Individual weathered oak planks
  const count = Math.max(6, Math.round(w / 9));
  const pw = w / count;
  for (let i = 0; i < count; i++) {
    const shade = 112 + (rng ? (rng() - 0.5) * 26 : (i % 3 - 1) * 10);
    ctx.fillStyle = `rgb(${shade}, ${shade * 0.72}, ${shade * 0.48})`;
    ctx.fillRect(x0 + i * pw + 0.6, y0 + h * 0.08, pw - 1.4, h * 0.84);
    ctx.strokeStyle = "#1c110a"; ctx.lineWidth = 1.0;
    ctx.strokeRect(x0 + i * pw + 0.6, y0 + h * 0.08, pw - 1.4, h * 0.84);
  }
  // Guard rails & posts
  const railH = Math.max(3, h * 0.11);
  [y0, y0 + h - railH].forEach((ry) => {
    ctx.fillStyle = "#6e4528"; ctx.strokeStyle = "#180e08"; ctx.lineWidth = 1.1;
    ctx.fillRect(x0, ry, w, railH); ctx.strokeRect(x0, ry, w, railH);
    for (let i = 0; i <= 3; i++) {
      const px = x0 + (i / 3) * (w - railH * 1.2);
      ctx.fillStyle = "#8c5934";
      ctx.fillRect(px, ry - 1, railH * 1.2, railH + 2);
      ctx.strokeRect(px, ry - 1, railH * 1.2, railH + 2);
    }
  });
  ctx.restore();
}

export function l4OctagonFountain34(
  ctx: CanvasRenderingContext2D,
  cx: number,
  cy: number,
  r: number,
): void {
  const oct = (x: number, y: number, rx: number, ry: number) => {
    ctx.beginPath();
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + Math.PI / 8;
      const px = x + Math.cos(a) * rx, py = y + Math.sin(a) * ry;
      if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
    }
    ctx.closePath();
  };
  ctx.save();
  l4ContactShadow(ctx, cx + r * 0.18, cy + r * 0.24, r * 1.12, r * 0.92, 0.44);
  ctx.fillStyle = "#9e9280"; ctx.strokeStyle = "#201a14"; ctx.lineWidth = 1.3;
  oct(cx, cy + r * 0.12, r, r * 0.88); ctx.fill(); ctx.stroke();
  ctx.fillStyle = "#7c7264";
  oct(cx, cy + r * 0.14, r * 0.85, r * 0.74); ctx.fill(); ctx.stroke();
  ctx.fillStyle = "#c8bca8";
  oct(cx, cy - r * 0.04, r * 0.85, r * 0.74); ctx.fill(); ctx.stroke();
  const wg = ctx.createRadialGradient(cx - r * 0.12, cy - r * 0.16, r * 0.08, cx, cy - r * 0.04, r * 0.65);
  wg.addColorStop(0, "#7ed6e4"); wg.addColorStop(0.6, "#347d94"); wg.addColorStop(1, "#1a4a5e");
  ctx.fillStyle = wg;
  oct(cx, cy - r * 0.04, r * 0.64, r * 0.55); ctx.fill();
  ctx.fillStyle = "#d4c9b6"; ctx.strokeStyle = "#1e1814"; ctx.lineWidth = 1.1;
  ctx.beginPath(); ctx.ellipse(cx, cy - r * 0.22, r * 0.26, r * 0.19, 0, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
  ctx.fillStyle = "#eefcff";
  ctx.beginPath(); ctx.arc(cx, cy - r * 0.28, r * 0.09, 0, Math.PI * 2); ctx.fill();
  ctx.restore();
}

/* ----------------------------------------------------------------------------
   Material Helpers (Wood Planks, Brushed Metal Panels, Water Pools)
---------------------------------------------------------------------------- */

export function l4WoodPlanks(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  vertical: boolean,
  base = "#8a5632",
  plankCount = 5,
): void {
  ctx.save();
  ctx.fillStyle = base;
  ctx.fillRect(x, y, w, h);
  ctx.strokeStyle = "rgba(24, 12, 6, 0.36)";
  ctx.lineWidth = 0.9;
  for (let i = 1; i < plankCount; i++) {
    ctx.beginPath();
    if (vertical) {
      const px = x + (i / plankCount) * w;
      ctx.moveTo(px, y); ctx.lineTo(px, y + h);
    } else {
      const py = y + (i / plankCount) * h;
      ctx.moveTo(x, py); ctx.lineTo(x + w, py);
    }
    ctx.stroke();
  }
  ctx.restore();
}

export function l4MetalPanel(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  light = "#526278",
  dark = "#2d3748",
  accent?: string,
): void {
  ctx.save();
  const g = ctx.createLinearGradient(x, y, x + w, y + h);
  g.addColorStop(0, light); g.addColorStop(1, dark);
  ctx.fillStyle = g;
  ctx.beginPath(); ctx.roundRect(x, y, w, h, Math.min(4, Math.min(w, h) * 0.12)); ctx.fill();
  ctx.strokeStyle = "#101622"; ctx.lineWidth = 1.2; ctx.stroke();
  if (accent) {
    ctx.fillStyle = accent;
    ctx.fillRect(x + w * 0.14, y + h * 0.24, w * 0.72, Math.max(2, h * 0.14));
  }
  ctx.restore();
}
