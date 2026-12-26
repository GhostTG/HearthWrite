import { AP } from "../../../../../tokens/palettes/atlasPixelColors";
import { l4ContactShadow, l4GlowBloom } from "./level4Primitives";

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
  ctx.fillStyle = AP.c1606;
  ctx.beginPath();
  ctx.moveTo(x0 + 3, ey); ctx.lineTo(x0 + w - 3, ey);
  ctx.lineTo(x0 + w - 3, ey + elevH);
  ctx.lineTo(x0 + w * 0.82, ey + elevH);
  ctx.quadraticCurveTo(0, ey + 1, x0 + w * 0.18, ey + elevH);
  ctx.lineTo(x0 + 3, ey + elevH);
  ctx.closePath();
  ctx.fill(); ctx.strokeStyle = AP.c1607; ctx.lineWidth = 1.2; ctx.stroke();

  // Cobble roadway deck
  const deckG = ctx.createLinearGradient(x0, 0, x0 + w, 0);
  deckG.addColorStop(0, AP.c1608);
  deckG.addColorStop(0.5, AP.c1609);
  deckG.addColorStop(1, AP.c1608);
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
      ctx.strokeStyle = AP.c1610; ctx.lineWidth = 1.0;
      ctx.strokeRect(x0 + i * bw, py, bw, parH);
    }
  });

  // 4 corner bollards + optional warm lanterns
  const bs = Math.max(4.5, parH * 1.15);
  [[x0 + bs * 0.4, y0 + parH * 0.5], [x0 + w - bs * 0.4, y0 + parH * 0.5],
   [x0 + bs * 0.4, y0 + h - parH * 0.5], [x0 + w - bs * 0.4, y0 + h - parH * 0.5]].forEach(([bx, by]) => {
    ctx.fillStyle = AP.c721; ctx.strokeStyle = AP.c318; ctx.lineWidth = 1.1;
    ctx.fillRect(bx - bs * 0.5, by - bs * 0.5, bs, bs);
    ctx.strokeRect(bx - bs * 0.5, by - bs * 0.5, bs, bs);
    if (hasLanterns) {
      ctx.fillStyle = AP.c1611;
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
  ctx.fillStyle = AP.c1612;
  ctx.fillRect(x0, y0 + h * 0.14, w, h * 0.12);
  ctx.fillRect(x0, y0 + h * 0.74, w, h * 0.12);
  // Individual weathered oak planks
  const count = Math.max(6, Math.round(w / 9));
  const pw = w / count;
  for (let i = 0; i < count; i++) {
    const shade = 112 + (rng ? (rng() - 0.5) * 26 : (i % 3 - 1) * 10);
    ctx.fillStyle = `rgb(${shade}, ${shade * 0.72}, ${shade * 0.48})`;
    ctx.fillRect(x0 + i * pw + 0.6, y0 + h * 0.08, pw - 1.4, h * 0.84);
    ctx.strokeStyle = AP.c022; ctx.lineWidth = 1.0;
    ctx.strokeRect(x0 + i * pw + 0.6, y0 + h * 0.08, pw - 1.4, h * 0.84);
  }
  // Guard rails & posts
  const railH = Math.max(3, h * 0.11);
  [y0, y0 + h - railH].forEach((ry) => {
    ctx.fillStyle = AP.c1613; ctx.strokeStyle = AP.c016; ctx.lineWidth = 1.1;
    ctx.fillRect(x0, ry, w, railH); ctx.strokeRect(x0, ry, w, railH);
    for (let i = 0; i <= 3; i++) {
      const px = x0 + (i / 3) * (w - railH * 1.2);
      ctx.fillStyle = AP.c1614;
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
  ctx.fillStyle = AP.c955; ctx.strokeStyle = AP.c326; ctx.lineWidth = 1.3;
  oct(cx, cy + r * 0.12, r, r * 0.88); ctx.fill(); ctx.stroke();
  ctx.fillStyle = AP.c1615;
  oct(cx, cy + r * 0.14, r * 0.85, r * 0.74); ctx.fill(); ctx.stroke();
  ctx.fillStyle = AP.c1616;
  oct(cx, cy - r * 0.04, r * 0.85, r * 0.74); ctx.fill(); ctx.stroke();
  const wg = ctx.createRadialGradient(cx - r * 0.12, cy - r * 0.16, r * 0.08, cx, cy - r * 0.04, r * 0.65);
  wg.addColorStop(0, AP.c1617); wg.addColorStop(0.6, AP.c1618); wg.addColorStop(1, AP.c1619);
  ctx.fillStyle = wg;
  oct(cx, cy - r * 0.04, r * 0.64, r * 0.55); ctx.fill();
  ctx.fillStyle = AP.c1620; ctx.strokeStyle = AP.c1621; ctx.lineWidth = 1.1;
  ctx.beginPath(); ctx.ellipse(cx, cy - r * 0.22, r * 0.26, r * 0.19, 0, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
  ctx.fillStyle = AP.c1622;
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
  base = AP.c1623,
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
  light = AP.c1624,
  dark = AP.c1625,
  accent?: string,
): void {
  ctx.save();
  const g = ctx.createLinearGradient(x, y, x + w, y + h);
  g.addColorStop(0, light); g.addColorStop(1, dark);
  ctx.fillStyle = g;
  ctx.beginPath(); ctx.roundRect(x, y, w, h, Math.min(4, Math.min(w, h) * 0.12)); ctx.fill();
  ctx.strokeStyle = AP.c1626; ctx.lineWidth = 1.2; ctx.stroke();
  if (accent) {
    ctx.fillStyle = accent;
    ctx.fillRect(x + w * 0.14, y + h * 0.24, w * 0.72, Math.max(2, h * 0.14));
  }
  ctx.restore();
}
