import { mix, random, type Point, type RGB } from "./engine";
import type { LightingMood } from "./mapModel";

/* ============================================================================
   HearthWrite Dungeondraft / Inkarnate 2D Lighting & Illustrated Craft Engine
   - Multi-pass ambient mood lighting (Day, Golden Hour, Dusk, Torchlit Night)
   - Additive warm sconce / torch / campfire + cyan / magenta crystal blooms
   - Illustrated top-down stamps: layered tree canopies, shingled roofs,
     striped market awnings, drifting chimney smoke, crystal clusters, stone walls
============================================================================ */

export type PointLight2D = {
  x: number;
  y: number;
  radius: number;
  color: RGB;
  intensity: number;
};

function rgba(c: RGB, a: number): string {
  return `rgba(${Math.round(c[0])}, ${Math.round(c[1])}, ${Math.round(c[2])}, ${a.toFixed(3)})`;
}

/**
 * Dungeondraft-style multi-pass lighting:
 * 1) Multiply ambient shadow/mood wash (darkens unlit corners in dusk/night)
 * 2) Screen/lighter additive pools for warm sconces, torches, hearths, and crystals
 */
export function applyLightingPass2D(
  ctx: CanvasRenderingContext2D,
  w: number,
  h: number,
  mood: LightingMood,
  lights: PointLight2D[],
) {
  ctx.save();

  // 1. Ambient atmospheric tint (multiply)
  if (mood === "golden") {
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "rgba(255, 224, 184, 0.24)";
    ctx.fillRect(0, 0, w, h);
  } else if (mood === "dusk") {
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "rgba(86, 102, 148, 0.44)";
    ctx.fillRect(0, 0, w, h);
  } else if (mood === "night") {
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "rgba(38, 48, 76, 0.62)";
    ctx.fillRect(0, 0, w, h);
  }

  // 2. Additive localized light blooms (torches, sconces, windows, crystals)
  const boost = mood === "night" ? 1.0 : mood === "dusk" ? 0.78 : mood === "golden" ? 0.45 : 0.26;
  ctx.globalCompositeOperation = "screen";
  for (const lt of lights) {
    const strength = Math.min(1, lt.intensity * boost);
    if (strength <= 0.03) continue;
    const g = ctx.createRadialGradient(lt.x, lt.y, lt.radius * 0.05, lt.x, lt.y, lt.radius);
    g.addColorStop(0, rgba(mix(lt.color, [255, 252, 240], 0.45), strength * 0.85));
    g.addColorStop(0.32, rgba(lt.color, strength * 0.48));
    g.addColorStop(0.7, rgba(lt.color, strength * 0.14));
    g.addColorStop(1, rgba(lt.color, 0));
    ctx.fillStyle = g;
    ctx.beginPath();
    ctx.arc(lt.x, lt.y, lt.radius, 0, Math.PI * 2);
    ctx.fill();
  }

  ctx.restore();
}

/** Layered Dungeondraft-style top-down broadleaf tree canopy with cast shadow & sunlit leaves. */
export function drawIllustratedTree(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  radius: number,
  baseColor: RGB,
  highlightColor: RGB,
  seed: string,
) {
  const rand = random(seed);
  ctx.save();

  // Soft directional cast shadow (SE)
  ctx.fillStyle = "rgba(10, 12, 10, 0.42)";
  ctx.beginPath();
  ctx.ellipse(x + radius * 0.28, y + radius * 0.34, radius * 1.05, radius * 0.92, 0.2, 0, Math.PI * 2);
  ctx.fill();

  // Deep shadow crown rim
  const darkCol = mix(baseColor, [12, 20, 14], 0.55);
  ctx.fillStyle = rgba(darkCol, 0.96);
  ctx.beginPath();
  ctx.arc(x, y, radius * 0.98, 0, Math.PI * 2);
  ctx.fill();

  // Outer scalloped leaf clusters
  const lobes = 6 + Math.floor(rand() * 3);
  for (let i = 0; i < lobes; i++) {
    const a = (i / lobes) * Math.PI * 2 + rand() * 0.35;
    const lx = x + Math.cos(a) * radius * 0.52;
    const ly = y + Math.sin(a) * radius * 0.52;
    const lr = radius * (0.44 + rand() * 0.18);
    // Sunlit on NW side, shaded on SE side
    const sunDot = Math.max(0, -Math.cos(a) * 0.7 - Math.sin(a) * 0.7);
    const col = mix(baseColor, highlightColor, sunDot * 0.65 + rand() * 0.12);
    ctx.fillStyle = rgba(col, 0.95);
    ctx.beginPath();
    ctx.arc(lx, ly, lr, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = "rgba(14, 22, 14, 0.45)";
    ctx.lineWidth = 0.8;
    ctx.stroke();
  }

  // Sunlit crown highlight cluster (NW)
  ctx.fillStyle = rgba(mix(highlightColor, [224, 240, 168], 0.28), 0.88);
  ctx.beginPath();
  ctx.arc(x - radius * 0.24, y - radius * 0.24, radius * 0.42, 0, Math.PI * 2);
  ctx.fill();

  ctx.restore();
}

/** Bioluminescent faceted crystal cluster (matching the Dungeondraft crystal cavern reference). */
export function drawCrystalCluster(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  radius: number,
  rot: number,
  colorRgb: RGB,
) {
  ctx.save();
  ctx.translate(x, y);
  ctx.rotate(rot);

  // Outer glow halo
  const g = ctx.createRadialGradient(0, 0, radius * 0.1, 0, 0, radius * 1.9);
  g.addColorStop(0, rgba(mix(colorRgb, [255, 255, 255], 0.5), 0.55));
  g.addColorStop(0.5, rgba(colorRgb, 0.22));
  g.addColorStop(1, rgba(colorRgb, 0));
  ctx.fillStyle = g;
  ctx.beginPath();
  ctx.arc(0, 0, radius * 1.9, 0, Math.PI * 2);
  ctx.fill();

  // 4-5 radiating faceted crystal shards
  const shards = 5;
  for (let i = 0; i < shards; i++) {
    const a = (i / shards) * Math.PI * 2 + 0.3;
    const len = radius * (i === 0 ? 1.15 : 0.68 + (i % 3) * 0.16);
    const w = radius * 0.26;
    ctx.save();
    ctx.rotate(a);

    // Dark side facet
    ctx.fillStyle = rgba(mix(colorRgb, [24, 16, 44], 0.42), 0.94);
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(len * 0.65, w);
    ctx.lineTo(len, 0);
    ctx.closePath();
    ctx.fill();

    // Bright lit facet
    ctx.fillStyle = rgba(mix(colorRgb, [255, 255, 255], 0.48), 0.96);
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(len * 0.65, -w);
    ctx.lineTo(len, 0);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = "rgba(255, 255, 255, 0.45)";
    ctx.lineWidth = 0.7;
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(len, 0);
    ctx.stroke();

    ctx.restore();
  }

  ctx.restore();
}

/** Soft drifting chimney smoke puff (matching Inkarnate town square reference). */
export function drawChimneySmoke(ctx: CanvasRenderingContext2D, x: number, y: number, seed: number) {
  ctx.save();
  for (let i = 0; i < 4; i++) {
    const t = i / 3;
    const px = x + t * 14 + Math.sin(seed + i * 1.7) * 3;
    const py = y - t * 16;
    const r = 3.5 + t * 8.5;
    const g = ctx.createRadialGradient(px, py, 0.5, px, py, r);
    g.addColorStop(0, `rgba(228, 224, 218, ${(0.28 * (1 - t * 0.65)).toFixed(3)})`);
    g.addColorStop(1, "rgba(228, 224, 218, 0)");
    ctx.fillStyle = g;
    ctx.beginPath();
    ctx.arc(px, py, r, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

/** Striped Inkarnate-style market stall awning with cast shadow. */
export function drawMarketAwning(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  angle: number,
  stripeColor: RGB,
) {
  ctx.save();
  ctx.translate(x, y);
  ctx.rotate(angle);

  // Cast shadow
  ctx.fillStyle = "rgba(14, 10, 8, 0.45)";
  ctx.fillRect(-w * 0.5 + 2.2, -h * 0.5 + 2.4, w, h);

  // Cream canvas base
  ctx.fillStyle = "rgb(232 222 204)";
  ctx.fillRect(-w * 0.5, -h * 0.5, w, h);

  // Alternating colored fabric stripes
  const stripes = Math.max(3, Math.floor(w / 3.4));
  const sw = w / stripes;
  ctx.fillStyle = rgba(stripeColor, 0.92);
  for (let i = 0; i < stripes; i += 2) {
    ctx.fillRect(-w * 0.5 + i * sw, -h * 0.5, sw, h);
  }

  // Center tent ridge highlight + dark ink outline
  ctx.strokeStyle = "rgba(255, 250, 240, 0.4)";
  ctx.lineWidth = 0.8;
  ctx.beginPath();
  ctx.moveTo(-w * 0.5, 0);
  ctx.lineTo(w * 0.5, 0);
  ctx.stroke();

  ctx.strokeStyle = "rgba(24, 18, 14, 0.82)";
  ctx.lineWidth = 0.75;
  ctx.strokeRect(-w * 0.5, -h * 0.5, w, h);

  ctx.restore();
}

/**
 * Inkarnate-style gabled/shingled roof polygon with directional shadow,
 * sunlit vs. shaded roof slopes, shingle courses, ridge beam, and optional chimney.
 */
export function drawShingledRoof(
  ctx: CanvasRenderingContext2D,
  poly: Point[],
  baseColor: RGB,
  texture: "shingle" | "slate" | "panel" | "corrugated" | "tile",
  hasChimney = false,
  chimneySeed = 0,
) {
  if (poly.length < 3) return;

  // 1. Soft directional drop shadow (SE)
  ctx.save();
  ctx.beginPath();
  ctx.moveTo(poly[0][0] + 2.8, poly[0][1] + 3.2);
  for (let i = 1; i < poly.length; i++) ctx.lineTo(poly[i][0] + 2.8, poly[i][1] + 3.2);
  ctx.closePath();
  ctx.fillStyle = "rgba(12, 9, 7, 0.52)";
  ctx.fill();
  ctx.restore();

  // 2. Clipped roof body with sunlit/shaded gradient + shingle/panel courses
  ctx.save();
  ctx.beginPath();
  ctx.moveTo(poly[0][0], poly[0][1]);
  for (let i = 1; i < poly.length; i++) ctx.lineTo(poly[i][0], poly[i][1]);
  ctx.closePath();

  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
  for (const [px, py] of poly) {
    if (px < minX) minX = px;
    if (py < minY) minY = py;
    if (px > maxX) maxX = px;
    if (py > maxY) maxY = py;
  }

  const lit = mix(baseColor, [246, 236, 218], 0.22);
  const shade = mix(baseColor, [22, 18, 16], 0.32);
  const grad = ctx.createLinearGradient(minX, minY, maxX, maxY);
  grad.addColorStop(0, rgba(lit, 0.98));
  grad.addColorStop(0.52, rgba(baseColor, 0.98));
  grad.addColorStop(1, rgba(shade, 0.98));
  ctx.fillStyle = grad;
  ctx.fill();

  ctx.clip();
  // Shingle / slate / panel course lines
  const step = texture === "panel" ? 6.5 : 3.2;
  ctx.strokeStyle = texture === "panel" ? "rgba(14, 22, 30, 0.42)" : "rgba(22, 16, 12, 0.26)";
  ctx.lineWidth = texture === "panel" ? 0.8 : 0.55;
  for (let y = minY; y <= maxY; y += step) {
    ctx.beginPath();
    ctx.moveTo(minX, y);
    ctx.lineTo(maxX, y);
    ctx.stroke();
  }
  if (texture === "panel" || texture === "tile") {
    for (let x = minX; x <= maxX; x += step * 1.4) {
      ctx.beginPath();
      ctx.moveTo(x, minY);
      ctx.lineTo(x, maxY);
      ctx.stroke();
    }
  }
  ctx.restore();

  // 3. Crisp dark ink eaves outline
  ctx.save();
  ctx.beginPath();
  ctx.moveTo(poly[0][0], poly[0][1]);
  for (let i = 1; i < poly.length; i++) ctx.lineTo(poly[i][0], poly[i][1]);
  ctx.closePath();
  ctx.strokeStyle = "rgba(20, 15, 12, 0.86)";
  ctx.lineWidth = 0.85;
  ctx.stroke();

  // 4. Roof ridge line (for pitched roofs) or rooftop parapet rim (for sci-fi/modern panels)
  if (poly.length >= 4 && texture !== "panel") {
    const m0: Point = [(poly[0][0] + poly[1][0]) * 0.5, (poly[0][1] + poly[1][1]) * 0.5];
    const opp = Math.floor(poly.length / 2);
    const m1: Point = [
      (poly[opp][0] + poly[(opp + 1) % poly.length][0]) * 0.5,
      (poly[opp][1] + poly[(opp + 1) % poly.length][1]) * 0.5,
    ];
    ctx.strokeStyle = "rgba(24, 18, 14, 0.6)";
    ctx.lineWidth = 1.6;
    ctx.beginPath();
    ctx.moveTo(m0[0], m0[1]);
    ctx.lineTo(m1[0], m1[1]);
    ctx.stroke();
    ctx.strokeStyle = "rgba(252, 244, 230, 0.38)";
    ctx.lineWidth = 0.75;
    ctx.beginPath();
    ctx.moveTo(m0[0], m0[1]);
    ctx.lineTo(m1[0], m1[1]);
    ctx.stroke();

    if (hasChimney) {
      const chx = m0[0] + (m1[0] - m0[0]) * 0.35;
      const chy = m0[1] + (m1[1] - m0[1]) * 0.35;
      ctx.fillStyle = "rgb(82 74 68)";
      ctx.strokeStyle = "rgb(24 18 14)";
      ctx.lineWidth = 0.8;
      ctx.fillRect(chx - 2.2, chy - 2.2, 4.4, 4.4);
      ctx.strokeRect(chx - 2.2, chy - 2.2, 4.4, 4.4);
      drawChimneySmoke(ctx, chx, chy, chimneySeed);
    }
  }
  ctx.restore();
}
