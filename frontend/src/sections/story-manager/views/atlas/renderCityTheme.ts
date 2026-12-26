import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W, type Scene } from "./engine";
import type { WorldSetting } from "./mapModel";
import { quantizeCompassDir, type PixelAtlasCompassDir } from "./atlasPixelAtlasLoader";
void quantizeCompassDir;

/* ============================================================================
   HearthWrite Atlas — Unified RimWorld-Tier 3/4 City & Settlement Engine
   9 Genuinely Distinct Architectural Morphologies + High Seed-to-Seed Diversity:
   1. river_port    — Sweeping vertical/diagonal/forked river, bridges, piers & walled port
   2. walled_radial — Polygonal 6–8 sided medieval ring wall, radial spokes & central market
   3. coastal_bay   — South/North/East/West curved harbor bay, seawall bastion & harbor piers
   4. crossroads    — Open rural village, winding country roads, fenced crop fields & woods
   5. canal_city    — Interlocking multi-canal Venice/Amsterdam islands & 4–6 arched bridges
   6. planned_grid  — Multi-block Roman/Colonial boulevard grid & central civic park square
   7. hillside      — Stepped stone retaining terraces & switchbacks climbing to hilltop citadel
   8. fortress      — Caustic defensive moat, star-bastion curtain wall, causeways & inner keep
   9. metropolitan  — Dense wall-to-wall 4×3 urban fabric, grand avenues & diagonal boulevard
============================================================================ */

export type CityTheme = {
  meadowBase: readonly [number, number, number];
  waterShallow: readonly [number, number, number];
  waterDeep: readonly [number, number, number];
  roofPalettes: ReadonlyArray<readonly [string, string]>;
  civicRoof: readonly [string, string, string];
  wallFace: string;
  wallTop: string;
  wallCrest: string;
  facadeLight: string;
  facadeDark: string;
  windowGlow: string;
  windowDark: string;
  roadCurb: string;
  isSciFi: boolean;
};

export type PolyRoad = { pts: Array<[number, number]>; width: number; isDirt?: boolean };
export type BuildingFacing = "south" | "north" | "east" | "west";
export type BuildingLot = {
  x: number;
  y: number;
  w: number;
  h: number;
  kind: "house" | "civic" | "keep";
  orient: "h" | "v";
  facing?: BuildingFacing;
  compassDir?: PixelAtlasCompassDir;
};

export const COMPASS_TO_RAD: Record<PixelAtlasCompassDir, number> = {
  s: 0,
  se: Math.PI * 0.25,
  e: Math.PI * 0.5,
  ne: Math.PI * 0.75,
  n: Math.PI,
  nw: Math.PI * 1.25,
  w: Math.PI * 1.5,
  sw: Math.PI * 1.75,
};

export function buildingFacingToCompass(facing?: BuildingFacing): PixelAtlasCompassDir {
  if (facing === "north") return "n";
  if (facing === "east") return "e";
  if (facing === "west") return "w";
  return "s";
}
export type BridgeSpan = { cx: number; cy: number; span: number; width: number; angle: number };
export type PierAnchor = { bx: number; by: number; dirX: number; dirY: number; len: number };
export type WallSeg = { x1: number; y1: number; x2: number; y2: number };
export type CropField = { x: number; y: number; w: number; h: number; seed: number };

export function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

export function lerp(a: number, b: number, t: number): number {
  return a + (b - a) * t;
}

export function smoothstep(t: number): number {
  return t * t * (3 - 2 * t);
}

export function sstep(e0: number, e1: number, x: number): number {
  const t = clamp((x - e0) / (e1 - e0), 0, 1);
  return t * t * (3 - 2 * t);
}

export function hash2(ix: number, iy: number, seed = 1337): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(seed, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

export function noise2(x: number, y: number, seed = 1337): number {
  const ix = Math.floor(x);
  const iy = Math.floor(y);
  const fx = smoothstep(x - ix);
  const fy = smoothstep(y - iy);
  return lerp(
    lerp(hash2(ix, iy, seed), hash2(ix + 1, iy, seed), fx),
    lerp(hash2(ix, iy + 1, seed), hash2(ix + 1, iy + 1, seed), fx),
    fy,
  );
}

export function fbm(x: number, y: number, seed = 1337): number {
  return (
    0.55 * noise2(x, y, seed) +
    0.30 * noise2(x * 2.02, y * 2.02, seed + 73) +
    0.15 * noise2(x * 4.05, y * 4.05, seed + 149)
  );
}

export function distToSegment(px: number, py: number, ax: number, ay: number, bx: number, by: number): number {
  const dx = bx - ax;
  const dy = by - ay;
  const len2 = dx * dx + dy * dy;
  const t = len2 > 1e-4 ? clamp(((px - ax) * dx + (py - ay) * dy) / len2, 0, 1) : 0;
  return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

/**
 * Determine both the cardinal facing (`north` | `south` | `east` | `west`) and true 8-way
 * compass heading (`s`..`sw`) from a lot center toward the nearest street/plaza so buildings
 * on orthogonal or diagonal boulevards open directly toward the road with matching decals.
 */
export function nearestRoadFacingInfo(
  cx: number,
  cy: number,
  roads: PolyRoad[],
  plazas: Array<{ x: number; y: number; r: number }>,
): { facing: BuildingFacing; compassDir: PixelAtlasCompassDir } {
  let bestDist = Infinity;
  let bestDx = 0;
  let bestDy = 1;

  for (const rd of roads) {
    const pts = rd.pts;
    for (let i = 1; i < pts.length; i++) {
      const ax = pts[i - 1][0];
      const ay = pts[i - 1][1];
      const bx = pts[i][0];
      const by = pts[i][1];
      const sdx = bx - ax;
      const sdy = by - ay;
      const len2 = sdx * sdx + sdy * sdy;
      const t = len2 > 1e-4 ? clamp(((cx - ax) * sdx + (cy - ay) * sdy) / len2, 0, 1) : 0;
      const nx = ax + t * sdx;
      const ny = ay + t * sdy;
      const d = Math.hypot(nx - cx, ny - cy);
      if (d < bestDist) {
        bestDist = d;
        bestDx = nx - cx;
        bestDy = ny - cy;
      }
    }
  }
  for (const pl of plazas) {
    const d = Math.max(0, Math.hypot(pl.x - cx, pl.y - cy) - pl.r);
    if (d < bestDist) {
      bestDist = d;
      bestDx = pl.x - cx;
      bestDy = pl.y - cy;
    }
  }

  const facing: BuildingFacing =
    Math.abs(bestDy) >= Math.abs(bestDx)
      ? (bestDy >= 0 ? "south" : "north")
      : (bestDx >= 0 ? "east" : "west");
  const compassDir = quantizeCompassDir(Math.atan2(bestDx, bestDy));
  return { facing, compassDir };
}

export function distToPolyline(px: number, py: number, pts: ReadonlyArray<readonly [number, number]>): number {
  let best = 9999;
  for (let i = 1; i < pts.length; i++) {
    const d = distToSegment(px, py, pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1]);
    if (d < best) best = d;
  }
  return best;
}

export function pointInPolygon(px: number, py: number, poly: ReadonlyArray<readonly [number, number]>): boolean {
  let inside = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const xi = poly[i][0];
    const yi = poly[i][1];
    const xj = poly[j][0];
    const yj = poly[j][1];
    const intersect = yi > py !== yj > py && px < ((xj - xi) * (py - yi)) / (yj - yi || 1e-6) + xi;
    if (intersect) inside = !inside;
  }
  return inside;
}

export function distToPolygonEdge(px: number, py: number, poly: ReadonlyArray<readonly [number, number]>): number {
  let best = 9999;
  for (let i = 0; i < poly.length; i++) {
    const a = poly[i];
    const b = poly[(i + 1) % poly.length];
    const d = distToSegment(px, py, a[0], a[1], b[0], b[1]);
    if (d < best) best = d;
  }
  return best;
}

export function isBlockedByUserOps(px: number, py: number, padPx: number, ops?: Scene["sculptOps"]): boolean {
  if (!ops?.length) return false;
  for (const op of ops) {
    if (op.k === "blank") continue;
    if (op.pts && op.pts.length >= 2) {
      const thresh = Math.max(10, op.r * W * 0.55) + padPx;
      for (let i = 1; i < op.pts.length; i++) {
        if (distToSegment(px, py, op.pts[i - 1][0] * W, op.pts[i - 1][1] * H, op.pts[i][0] * W, op.pts[i][1] * H) <= thresh) {
          return true;
        }
      }
      continue;
    }
    if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
      if (Math.abs(px - op.x * W) <= op.w * W * 0.5 + padPx && Math.abs(py - op.y * H) <= op.h * H * 0.5 + padPx) {
        return true;
      }
      continue;
    }
    const rad = Math.max(12, op.r * W * (op.k === "clear_zone" ? 0.85 : 0.6)) + padPx;
    if (Math.hypot(px - op.x * W, py - op.y * H) <= rad) return true;
  }
  return false;
}

export function themeForSetting(setting: WorldSetting, rng: () => number): CityTheme {
  if (setting === "scifi") {
    return {
      meadowBase: [56, 78, 66],
      waterShallow: [44, 108, 128],
      waterDeep: [20, 56, 78],
      roofPalettes: [
        [AP.c211, AP.c212],
        [AP.c213, AP.c214],
        [AP.c215, AP.c216],
        [AP.c217, AP.c218],
      ],
      civicRoof: [AP.c219, AP.c220, AP.c221],
      wallFace: AP.c222,
      wallTop: AP.c223,
      wallCrest: AP.c224,
      facadeLight: AP.c225,
      facadeDark: AP.c226,
      windowGlow: AP.c227,
      windowDark: AP.c228,
      roadCurb: AP.c229,
      isSciFi: true,
    };
  }
  if (setting === "contemporary") {
    return {
      meadowBase: [72, 98, 52],
      waterShallow: [48, 98, 114],
      waterDeep: [24, 58, 76],
      roofPalettes: [
        [AP.c230, AP.c231],
        [AP.c232, AP.c233],
        [AP.c234, AP.c235],
        [AP.c236, AP.c237],
      ],
      civicRoof: [AP.c238, AP.c239, AP.c240],
      wallFace: AP.c241,
      wallTop: AP.c242,
      wallCrest: AP.c243,
      facadeLight: AP.c244,
      facadeDark: AP.c245,
      windowGlow: AP.c246,
      windowDark: AP.c247,
      roadCurb: AP.c248,
      isSciFi: false,
    };
  }
  if (setting === "post_apoc") {
    return {
      meadowBase: [92, 88, 58],
      waterShallow: [58, 86, 82],
      waterDeep: [32, 52, 54],
      roofPalettes: [
        [AP.c249, AP.c250],
        [AP.c251, AP.c252],
        [AP.c253, AP.c254],
        [AP.c255, AP.c256],
      ],
      civicRoof: [AP.c257, AP.c258, AP.c259],
      wallFace: AP.c260,
      wallTop: AP.c261,
      wallCrest: AP.c262,
      facadeLight: AP.c263,
      facadeDark: AP.c264,
      windowGlow: AP.c265,
      windowDark: AP.c266,
      roadCurb: AP.c267,
      isSciFi: false,
    };
  }
  // Seed-varied Fantasy / Historical architectural roof palettes (Mediterranean terracotta, Northern slate, Merchant guild mix)
  const paletteRoll = Math.floor(rng() * 3);
  const roofPalettes: ReadonlyArray<readonly [string, string]> =
    paletteRoll === 0
      ? [
          [AP.c268, AP.c269],
          [AP.c270, AP.c271],
          [AP.c272, AP.c273],
          [AP.c274, AP.c275],
          [AP.c276, AP.c277],
        ]
      : paletteRoll === 1
        ? [
            [AP.c278, AP.c279],
            [AP.c280, AP.c281],
            [AP.c282, AP.c283],
            [AP.c284, AP.c285],
          ]
        : [
            [AP.c286, AP.c287],
            [AP.c288, AP.c289],
            [AP.c290, AP.c291],
            [AP.c292, AP.c293],
            [AP.c294, AP.c295],
          ];
  return {
    meadowBase: paletteRoll === 1 ? [82, 98, 50] : [70, 94, 48],
    waterShallow: [46, 98, 116],
    waterDeep: [22, 58, 78],
    roofPalettes,
    civicRoof: paletteRoll === 1 ? [AP.c296, AP.c297, AP.c298] : [AP.c299, AP.c300, AP.c301],
    wallFace: AP.c302,
    wallTop: AP.c303,
    wallCrest: AP.c304,
    facadeLight: AP.c305,
    facadeDark: AP.c306,
    windowGlow: AP.c307,
    windowDark: AP.c308,
    roadCurb: AP.c309,
    isSciFi: false,
  };
}

export function makeOffscreen(w: number, h: number): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const c = document.createElement("canvas");
  c.width = w;
  c.height = h;
  return c;
}

/**
 * Unified pixel-level meadow + optional hillside terrace elevation + caustic water + stone quay embankment pass.
 */
export function renderCityTerrainPass(
  aCtx: CanvasRenderingContext2D,
  nCtx: CanvasRenderingContext2D | null,
  rw: number,
  rh: number,
  theme: CityTheme,
  seedNum: number,
  waterDistFn: (wx: number, wy: number) => number,
  hillCenter?: { x: number; y: number } | null,
): void {
  const imgA = aCtx.createImageData(rw, rh);
  const imgN = nCtx ? nCtx.createImageData(rw, rh) : null;
  const dA = imgA.data;
  const dN = imgN ? imgN.data : null;

  for (let py = 0; py < rh; py++) {
    const wy = (py / rh) * H;
    for (let px = 0; px < rw; px++) {
      const wx = (px / rw) * W;
      const idx = (py * rw + px) * 4;
      const wDist = waterDistFn(wx, wy);

      let r: number;
      let g: number;
      let b: number;
      let nx: number;
      let ny: number;
      let nz = 1.0;

      if (wDist < 0) {
        const depth = clamp(-wDist / 42, 0, 1);
        const c1 = fbm(wx * 0.048, wy * 0.068, seedNum + 601);
        const c2 = fbm(wx * 0.066 + 6, wy * 0.044 - 4, seedNum + 619);
        const caustic = Math.pow(clamp(1 - Math.abs(c1 - c2) * 3.6, 0, 1), 3.0);
        const foam = wDist > -6 ? sstep(-6, 0, wDist) * 0.45 : 0;

        r = lerp(theme.waterShallow[0], theme.waterDeep[0], depth) + caustic * 46 + foam * 96;
        g = lerp(theme.waterShallow[1], theme.waterDeep[1], depth) + caustic * 84 + foam * 102;
        b = lerp(theme.waterShallow[2], theme.waterDeep[2], depth) + caustic * 92 + foam * 96;
        nx = (c1 - 0.5) * 0.42;
        ny = (c2 - 0.5) * 0.42;
        nz = 0.90;
      } else if (wDist < 10) {
        // Crisp 3/4 stone quay masonry embankment wall right along water edge
        const block = Math.floor((wx + wy) / 14);
        const bv = (hash2(block, Math.floor(wDist / 5), seedNum + 811) - 0.5) * 18;
        const topLip = wDist > 6.5 ? 18 : wDist < 2.5 ? -26 : 0;
        r = 126 + bv + topLip;
        g = 118 + bv + topLip;
        b = 104 + bv + topLip;
        nx = 0;
        ny = 0.55;
        nz = 0.82;
      } else {
        const hillH = fbm(wx * 0.0085, wy * 0.0085, seedNum + 419);
        const hillHx = fbm((wx + 5) * 0.0085, wy * 0.0085, seedNum + 419);
        const hillHy = fbm(wx * 0.0085, (wy + 5) * 0.0085, seedNum + 419);
        const clump = fbm(wx * 0.068, wy * 0.068, seedNum + 563);
        const warm = fbm(wx * 0.015, wy * 0.015, seedNum + 541);
        const blades = noise2(wx * 0.38, wy * 0.16, seedNum + 521);
        const sunPatch = sstep(0.38, 0.68, warm);

        let elevLift = 0;
        if (hillCenter) {
          const hd = Math.hypot((wx - hillCenter.x) / 280, (wy - hillCenter.y) / 210);
          elevLift = clamp(1 - hd, 0, 1) * 28;
        }

        r = theme.meadowBase[0] + elevLift * 0.9 + (sunPatch - 0.5) * 24 + (clump - 0.5) * 22 + (blades - 0.5) * 18 + (hillH - 0.5) * 14;
        g = theme.meadowBase[1] + elevLift * 0.75 + (sunPatch - 0.5) * 20 + (clump - 0.5) * 26 + (blades - 0.5) * 20 + (hillH - 0.5) * 14;
        b = theme.meadowBase[2] + elevLift * 0.5 - (sunPatch - 0.5) * 10 + (clump - 0.5) * 12 + (blades - 0.5) * 10;
        nx = (hillH - hillHx) * 4.0 + (blades - 0.5) * 0.32;
        ny = (hillH - hillHy) * 4.0 + (clump - 0.5) * 0.3;
      }

      dA[idx] = clamp(r, 8, 248);
      dA[idx + 1] = clamp(g, 10, 248);
      dA[idx + 2] = clamp(b, 10, 248);
      dA[idx + 3] = 255;

      if (dN) {
        const len = Math.hypot(nx, ny, nz) || 1;
        dN[idx] = Math.round(((nx / len) * 0.5 + 0.5) * 255);
        dN[idx + 1] = Math.round(((ny / len) * 0.5 + 0.5) * 255);
        dN[idx + 2] = Math.round(((nz / len) * 0.5 + 0.5) * 255);
        dN[idx + 3] = 255;
      }
    }
  }
  aCtx.putImageData(imgA, 0, 0);
  if (nCtx && imgN) nCtx.putImageData(imgN, 0, 0);
}

export function drawCropField(ctx: CanvasRenderingContext2D, f: CropField): void {
  ctx.save();
  // Tilled rich brown soil bed
  ctx.fillStyle = AP.c310;
  ctx.fillRect(f.x, f.y, f.w, f.h);
  // Furrow rows + leafy crop heads (matching approved RimWorld compound garden!)
  const rowStep = 10;
  for (let ry = f.y + 6; ry < f.y + f.h - 4; ry += rowStep) {
    ctx.fillStyle = AP.c311;
    ctx.fillRect(f.x + 4, ry - 2, f.w - 8, 4);
    for (let rx = f.x + 8; rx < f.x + f.w - 6; rx += 10) {
      const alt = ((Math.round(rx) + Math.round(ry) + f.seed) % 3) === 0;
      ctx.fillStyle = alt ? AP.c312 : AP.c313;
      ctx.beginPath();
      ctx.arc(rx, ry, 3.1, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = alt ? AP.c314 : AP.c315;
      ctx.beginPath();
      ctx.arc(rx - 0.8, ry - 0.8, 1.5, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  // Wooden rail fence perimeter
  ctx.strokeStyle = AP.c316;
  ctx.lineWidth = 2.0;
  ctx.strokeRect(f.x, f.y, f.w, f.h);
  ctx.fillStyle = AP.c317;
  for (let px = f.x; px <= f.x + f.w; px += 18) {
    ctx.fillRect(px - 1.5, f.y - 1.5, 3, 3);
    ctx.fillRect(px - 1.5, f.y + f.h - 1.5, 3, 3);
  }
  for (let py = f.y; py <= f.y + f.h; py += 18) {
    ctx.fillRect(f.x - 1.5, py - 1.5, 3, 3);
    ctx.fillRect(f.x + f.w - 1.5, py - 1.5, 3, 3);
  }
  ctx.restore();
}

export { themeForSetting as getCityTheme };

