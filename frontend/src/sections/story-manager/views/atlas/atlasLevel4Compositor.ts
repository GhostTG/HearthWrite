import type { LightingMood } from "./mapModel";
import type { PointLight2D } from "./atlasLighting2d";
import { createTier3Rng } from "./tier3Cartography";

/* ============================================================================
   HearthWrite Atlas — Level 4 Surface Patterns & Atmospheric Particles
   Pure procedural Canvas 2D tileable pattern baking (cached once per material)
   + atmospheric particle motes.
============================================================================ */

type PatternKind =
  | "wood_oak"
  | "flagstone"
  | "voronoi_cobble"
  | "cavern_stone";

const patternCache = new Map<PatternKind, CanvasPattern | null>();

function hash2(ix: number, iy: number, seed = 1337): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(seed, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

function smoothstep(t: number): number {
  return t * t * (3 - 2 * t);
}

function tileNoise(x: number, y: number, period: number, seed: number): number {
  const ix = ((Math.floor(x) % period) + period) % period;
  const iy = ((Math.floor(y) % period) + period) % period;
  const ix1 = (ix + 1) % period;
  const iy1 = (iy + 1) % period;
  const fx = smoothstep(x - Math.floor(x));
  const fy = smoothstep(y - Math.floor(y));
  const a = hash2(ix, iy, seed);
  const b = hash2(ix1, iy, seed);
  const c = hash2(ix, iy1, seed);
  const d = hash2(ix1, iy1, seed);
  return a + (b - a) * fx + (c - a) * fy + (a - b - c + d) * fx * fy;
}

function tileFbm(u: number, v: number, basePeriod: number, seed: number): number {
  return (
    0.55 * tileNoise(u * basePeriod, v * basePeriod, basePeriod, seed) +
    0.30 * tileNoise(u * basePeriod * 2, v * basePeriod * 2, basePeriod * 2, seed + 37) +
    0.15 * tileNoise(u * basePeriod * 4, v * basePeriod * 4, basePeriod * 4, seed + 79)
  );
}

/** Tileable 2D Voronoi for seamless organic cobblestones */
function tileVoronoi(
  u: number,
  v: number,
  cells: number,
  jitter: number,
  seed: number,
): { edge: number; id: number; dx: number; dy: number } {
  const gx = u * cells;
  const gy = v * cells;
  const ix = Math.floor(gx);
  const iy = Math.floor(gy);
  let d1 = 99;
  let d2 = 99;
  let id = 0;
  let bdx = 0;
  let bdy = 0;
  for (let oy = -1; oy <= 1; oy++) {
    for (let ox = -1; ox <= 1; ox++) {
      const cx = ix + ox;
      const cy = iy + oy;
      const wcx = ((cx % cells) + cells) % cells;
      const wcy = ((cy % cells) + cells) % cells;
      const px = cx + 0.5 + (hash2(wcx, wcy, seed) - 0.5) * jitter;
      const py = cy + 0.5 + (hash2(wcx, wcy, seed + 53) - 0.5) * jitter;
      const dx = gx - px;
      const dy = gy - py;
      const dist = Math.hypot(dx, dy);
      if (dist < d1) {
        d2 = d1;
        d1 = dist;
        id = hash2(wcx, wcy, seed + 131);
        bdx = dx;
        bdy = dy;
      } else if (dist < d2) {
        d2 = dist;
      }
    }
  }
  return { edge: d2 - d1, id, dx: bdx, dy: bdy };
}

function makeOffscreen(size: number): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const c = document.createElement("canvas");
  c.width = size;
  c.height = size;
  return c;
}

function bakePatternCanvas(kind: PatternKind): HTMLCanvasElement | null {
  const S = 128;
  const c = makeOffscreen(S);
  if (!c) return null;
  const ctx = c.getContext("2d");
  if (!ctx) return null;
  const img = ctx.createImageData(S, S);
  const d = img.data;

  for (let py = 0; py < S; py++) {
    const v = py / S;
    for (let px = 0; px < S; px++) {
      const u = px / S;
      let r = 100;
      let g = 90;
      let b = 80;

      if (kind === "wood_oak") {
        const base = [132, 94, 62];
        const plankW = 16;
        const lane = Math.floor(px / plankW);
        const lu = px % plankW;
        const shift = Math.floor(hash2(lane, 7, 101) * S);
        const lv = (py + shift) % 64;
        const pid = Math.floor(((py + shift) % S) / 64);
        const pVar = (hash2(lane, pid, 109) - 0.5) * 22;
        const grain = (tileFbm(u * 2, v * 0.5, 6, 121) - 0.5) * 24;
        let seam = 0;
        if (lu < 1.2 || lu > plankW - 1.2) seam = -44;
        else if (lu < 2.2) seam = 10;
        else if (lv < 1.2) seam = -38;
        r = base[0] + pVar + grain + seam;
        g = base[1] + pVar * 0.8 + grain * 0.78 + seam * 0.82;
        b = base[2] + pVar * 0.6 + grain * 0.6 + seam * 0.7;
      } else if (kind === "flagstone") {
        const tileW = 32;
        const tileH = 24;
        const warpX = (tileFbm(u, v, 4, 404) - 0.5) * 3.5;
        const warpY = (tileFbm(u + 0.3, v + 0.2, 4, 419) - 0.5) * 3.5;
        const sx = (px + warpX + S) % S;
        const sy = (py + warpY + S) % S;
        const row = Math.floor(sy / tileH);
        const off = (row % 2) * (tileW * 0.5);
        const col = Math.floor(((sx + off) % S) / tileW);
        const lu = ((sx + off) % tileW + tileW) % tileW;
        const lv = sy % tileH;
        const edge = Math.min(lu, tileW - lu, lv, tileH - lv);
        const sv = (hash2(col, row, 431) - 0.5) * 26;
        const min = (tileFbm(u, v, 8, 449) - 0.5) * 22;
        if (edge < 1.8) {
          r = 46;
          g = 44;
          b = 40;
        } else {
          const bev = edge < 4.5 ? (lu < 4.5 || lv < 4.5 ? 12 : -12) : 0;
          r = 108 + sv + min + bev;
          g = 100 + sv + min * 0.9 + bev;
          b = 90 + sv * 0.85 + min * 0.85 + bev;
        }
      } else if (kind === "voronoi_cobble") {
        // Approved seamless organic river-cobbles (zero brick grid!)
        const cv = tileVoronoi(u, v, 11, 0.76, 1031);
        const sv = (cv.id - 0.5) * 30;
        const micro = (tileFbm(u, v, 10, 1051) - 0.5) * 16;
        const moss = tileFbm(u, v, 4, 1069);
        if (cv.edge < 0.095) {
          r = moss > 0.58 ? 48 : 56;
          g = moss > 0.58 ? 58 : 50;
          b = moss > 0.58 ? 38 : 43;
        } else {
          const pil = smoothstep(clamp((cv.edge - 0.095) / 0.24, 0, 1));
          const sun = clamp(-cv.dx * 0.5 - cv.dy * 0.5, -0.35, 0.35) * 28;
          r = 122 + sv + micro + pil * 14 + sun;
          g = 113 + sv + micro * 0.9 + pil * 12 + sun * 0.9;
          b = 101 + sv * 0.85 + micro * 0.8 + pil * 10 + sun * 0.8;
        }
      } else if (kind === "cavern_stone") {
        const rock = tileFbm(u, v, 6, 811);
        const fine = tileFbm(u, v, 14, 829);
        r = 66 + (rock - 0.5) * 32 + (fine - 0.5) * 16;
        g = 62 + (rock - 0.5) * 28 + (fine - 0.5) * 14;
        b = 60 + (rock - 0.5) * 26 + (fine - 0.5) * 14;
      }

      const idx = (py * S + px) * 4;
      d[idx] = clamp(r, 8, 245);
      d[idx + 1] = clamp(g, 10, 245);
      d[idx + 2] = clamp(b, 10, 245);
      d[idx + 3] = 255;
    }
  }
  ctx.putImageData(img, 0, 0);
  return c;
}

export function getLevel4Pattern(
  ctx: CanvasRenderingContext2D,
  kind: PatternKind,
): CanvasPattern | null {
  if (patternCache.has(kind)) return patternCache.get(kind) ?? null;
  const c = bakePatternCanvas(kind);
  const pat = c ? ctx.createPattern(c, "repeat") : null;
  patternCache.set(kind, pat);
  return pat;
}

/**
 * Level 4 Atmospheric Particle & Emissive Bloom Pass (deterministic motes/embers/spores).
 */
export function drawLevel4Atmosphere(
  ctx: CanvasRenderingContext2D,
  w: number,
  h: number,
  mood: LightingMood,
  lights: readonly PointLight2D[],
  seed: string,
  particleTint: "warm" | "cyan" | "spore" = "warm",
): void {
  const rng = createTier3Rng(`l4atmo:${seed}`);
  ctx.save();
  ctx.globalCompositeOperation = "screen";

  // 1. Subtle golden-hour / dusk directional sunbeam wash
  if (mood === "golden") {
    const wash = ctx.createLinearGradient(0, 0, w * 0.65, h * 0.65);
    wash.addColorStop(0, "rgba(255, 206, 138, 0.14)");
    wash.addColorStop(1, "rgba(255, 180, 110, 0)");
    ctx.fillStyle = wash;
    ctx.fillRect(0, 0, w, h);
  }

  // 2. Drifting dust motes / rising embers near active light pools
  const count = Math.min(36, 10 + lights.length * 4);
  for (let i = 0; i < count; i++) {
    const anchor = lights.length > 0 && i < lights.length * 3 ? lights[i % lights.length] : null;
    const px = anchor ? anchor.x + (rng() - 0.5) * anchor.radius * 0.9 : rng() * w;
    const py = anchor ? anchor.y + (rng() - 0.5) * anchor.radius * 0.9 : rng() * h;
    const pr = 0.8 + rng() * 1.4;
    const alpha = 0.16 + rng() * 0.34;
    ctx.fillStyle =
      particleTint === "cyan"
        ? `rgba(145, 240, 255, ${alpha.toFixed(3)})`
        : particleTint === "spore"
          ? `rgba(135, 250, 220, ${alpha.toFixed(3)})`
          : `rgba(255, 222, 165, ${alpha.toFixed(3)})`;
    ctx.beginPath();
    ctx.arc(px, py, pr, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}
