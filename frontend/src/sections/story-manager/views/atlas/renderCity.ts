import { H, layer, W, type Scene } from "./engine";
import { drawMapVignette } from "./atlas2dCraft";
import { applyLightingPass2D, type PointLight2D } from "./atlasLighting2d";
import { applyWebGL2LightingPass, type WebGL2PointLight } from "./atlasWebGL2Lighting";
import { drawLevel4Atmosphere, getLevel4Pattern } from "./atlasLevel4Compositor";
import { lightingMoodOf, worldSettingOf, type WorldSetting } from "./mapModel";
import type { CityStyle } from "./presets";
import { l4BroadleafTree, l4ContactShadow, l4GlowBloom, l4PineTree } from "./tier3Assets/level4Primitives";
import { createTier3Rng, drawAtlasDegreeFrame } from "./tier3Cartography";
import { renderBuilderOps2D } from "./atlasBuilderOps";
import {
  createPixelAtlasPattern,
  createPixelGroundPattern,
  drawBuildingTransitionDecals,
  drawPixelAtlasSprite,
  drawPixelBridge,
  drawPixelRoadPolyline,
  drawPixelTiledSegment,
  quantizeCompassDir,
  settingToPixelGenre,
  type PixelAtlasCompassDir,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import { renderPixelCityMap } from "./pixelTileMapGenerator";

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

type PolyRoad = { pts: Array<[number, number]>; width: number; isDirt?: boolean };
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

const COMPASS_TO_RAD: Record<PixelAtlasCompassDir, number> = {
  s: 0,
  se: Math.PI * 0.25,
  e: Math.PI * 0.5,
  ne: Math.PI * 0.75,
  n: Math.PI,
  nw: Math.PI * 1.25,
  w: Math.PI * 1.5,
  sw: Math.PI * 1.75,
};

function buildingFacingToCompass(facing?: BuildingFacing): PixelAtlasCompassDir {
  if (facing === "north") return "n";
  if (facing === "east") return "e";
  if (facing === "west") return "w";
  return "s";
}
type BridgeSpan = { cx: number; cy: number; span: number; width: number; angle: number };
type PierAnchor = { bx: number; by: number; dirX: number; dirY: number; len: number };
type WallSeg = { x1: number; y1: number; x2: number; y2: number };
type CropField = { x: number; y: number; w: number; h: number; seed: number };

function clamp(v: number, lo: number, hi: number): number {
  return v < lo ? lo : v > hi ? hi : v;
}

function lerp(a: number, b: number, t: number): number {
  return a + (b - a) * t;
}

function smoothstep(t: number): number {
  return t * t * (3 - 2 * t);
}

function sstep(e0: number, e1: number, x: number): number {
  const t = clamp((x - e0) / (e1 - e0), 0, 1);
  return t * t * (3 - 2 * t);
}

function hash2(ix: number, iy: number, seed = 1337): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(seed, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

function noise2(x: number, y: number, seed = 1337): number {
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

function fbm(x: number, y: number, seed = 1337): number {
  return (
    0.55 * noise2(x, y, seed) +
    0.30 * noise2(x * 2.02, y * 2.02, seed + 73) +
    0.15 * noise2(x * 4.05, y * 4.05, seed + 149)
  );
}

function distToSegment(px: number, py: number, ax: number, ay: number, bx: number, by: number): number {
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
function nearestRoadFacingInfo(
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

function distToPolyline(px: number, py: number, pts: ReadonlyArray<readonly [number, number]>): number {
  let best = 9999;
  for (let i = 1; i < pts.length; i++) {
    const d = distToSegment(px, py, pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1]);
    if (d < best) best = d;
  }
  return best;
}

function pointInPolygon(px: number, py: number, poly: ReadonlyArray<readonly [number, number]>): boolean {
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

function distToPolygonEdge(px: number, py: number, poly: ReadonlyArray<readonly [number, number]>): number {
  let best = 9999;
  for (let i = 0; i < poly.length; i++) {
    const a = poly[i];
    const b = poly[(i + 1) % poly.length];
    const d = distToSegment(px, py, a[0], a[1], b[0], b[1]);
    if (d < best) best = d;
  }
  return best;
}

function isBlockedByUserOps(px: number, py: number, padPx: number, ops?: Scene["sculptOps"]): boolean {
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
        ["#6a7e94", "#3d4d60"],
        ["#5c7288", "#344456"],
        ["#7c8a96", "#4b5866"],
        ["#527a88", "#2d4c58"],
      ],
      civicRoof: ["#62b4c8", "#357488", "#74dce8"],
      wallFace: "#4a5868",
      wallTop: "#8a98a8",
      wallCrest: "#b2c2d2",
      facadeLight: "#7c8c9c",
      facadeDark: "#4c5a68",
      windowGlow: "#7ae8ff",
      windowDark: "#1c2c3a",
      roadCurb: "#2a3846",
      isSciFi: true,
    };
  }
  if (setting === "contemporary") {
    return {
      meadowBase: [72, 98, 52],
      waterShallow: [48, 98, 114],
      waterDeep: [24, 58, 76],
      roofPalettes: [
        ["#8a8e94", "#585c62"],
        ["#9e7c64", "#6b4f3d"],
        ["#6c7e90", "#445262"],
        ["#a69c8c", "#746b5e"],
      ],
      civicRoof: ["#7896a8", "#4c6678", "#92b8cc"],
      wallFace: "#666b72",
      wallTop: "#9ea4ac",
      wallCrest: "#c2c8d0",
      facadeLight: "#c8c4bc",
      facadeDark: "#8c8880",
      windowGlow: "#ffe296",
      windowDark: "#242c34",
      roadCurb: "#3c4248",
      isSciFi: false,
    };
  }
  if (setting === "post_apoc") {
    return {
      meadowBase: [92, 88, 58],
      waterShallow: [58, 86, 82],
      waterDeep: [32, 52, 54],
      roofPalettes: [
        ["#966446", "#5e3b28"],
        ["#8a785c", "#584a36"],
        ["#72746c", "#484a44"],
        ["#a07852", "#684a30"],
      ],
      civicRoof: ["#7a8668", "#4e5842", "#8e9c78"],
      wallFace: "#5c4a3a",
      wallTop: "#8e7862",
      wallCrest: "#b0987e",
      facadeLight: "#a4947e",
      facadeDark: "#6a5c4c",
      windowGlow: "#ffbe68",
      windowDark: "#221a14",
      roadCurb: "#483a2c",
      isSciFi: false,
    };
  }
  // Seed-varied Fantasy / Historical architectural roof palettes (Mediterranean terracotta, Northern slate, Merchant guild mix)
  const paletteRoll = Math.floor(rng() * 3);
  const roofPalettes: ReadonlyArray<readonly [string, string]> =
    paletteRoll === 0
      ? [
          ["#c47c48", "#884726"],
          ["#c9a664", "#8e6c36"],
          ["#8494a6", "#465466"],
          ["#b45c3c", "#74301c"],
          ["#8c9e78", "#506444"],
        ]
      : paletteRoll === 1
        ? [
            ["#c86c44", "#863820"],
            ["#d49258", "#945a2e"],
            ["#b65436", "#742c1a"],
            ["#c8a868", "#8c6e38"],
          ]
        : [
            ["#7a8ca0", "#425064"],
            ["#8e9ea8", "#546470"],
            ["#9a8268", "#624e3a"],
            ["#7c9278", "#465c44"],
            ["#b47048", "#784226"],
          ];
  return {
    meadowBase: paletteRoll === 1 ? [82, 98, 50] : [70, 94, 48],
    waterShallow: [46, 98, 116],
    waterDeep: [22, 58, 78],
    roofPalettes,
    civicRoof: paletteRoll === 1 ? ["#c47c54", "#84462a", "#d89c72"] : ["#6ea698", "#3e7066", "#7cc2b4"],
    wallFace: "#686258",
    wallTop: "#aca496",
    wallCrest: "#cfc8ba",
    facadeLight: "#d8ccb4",
    facadeDark: "#9a8e7a",
    windowGlow: "#ffd97d",
    windowDark: "#241b14",
    roadCurb: "#4e4438",
    isSciFi: false,
  };
}

function makeOffscreen(w: number, h: number): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const c = document.createElement("canvas");
  c.width = w;
  c.height = h;
  return c;
}

/**
 * Unified pixel-level meadow + optional hillside terrace elevation + caustic water + stone quay embankment pass.
 */
function renderCityTerrainPass(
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

function drawCropField(ctx: CanvasRenderingContext2D, f: CropField): void {
  ctx.save();
  // Tilled rich brown soil bed
  ctx.fillStyle = "#5c442c";
  ctx.fillRect(f.x, f.y, f.w, f.h);
  // Furrow rows + leafy crop heads (matching approved RimWorld compound garden!)
  const rowStep = 10;
  for (let ry = f.y + 6; ry < f.y + f.h - 4; ry += rowStep) {
    ctx.fillStyle = "#483420";
    ctx.fillRect(f.x + 4, ry - 2, f.w - 8, 4);
    for (let rx = f.x + 8; rx < f.x + f.w - 6; rx += 10) {
      const alt = ((Math.round(rx) + Math.round(ry) + f.seed) % 3) === 0;
      ctx.fillStyle = alt ? "#c6ba66" : "#628c42";
      ctx.beginPath();
      ctx.arc(rx, ry, 3.1, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = alt ? "#e6dc92" : "#84b058";
      ctx.beginPath();
      ctx.arc(rx - 0.8, ry - 0.8, 1.5, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  // Wooden rail fence perimeter
  ctx.strokeStyle = "#4c321c";
  ctx.lineWidth = 2.0;
  ctx.strokeRect(f.x, f.y, f.w, f.h);
  ctx.fillStyle = "#362212";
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

export function drawRimWorldBuilding(
  ctx: CanvasRenderingContext2D,
  lot: BuildingLot,
  theme: CityTheme,
  rng: () => number,
  isNightOrDusk: boolean,
): void {
  const { x, y, w, h, kind } = lot;
  const facing: BuildingFacing = lot.facing ?? "south";
  const orient: "h" | "v" = kind === "house" ? (facing === "east" || facing === "west" ? "v" : "h") : lot.orient;
  const facadeH = Math.max(9, Math.min(15, Math.round(h * 0.24)));
  const roofH = h - facadeH;

  ctx.save();
  ctx.fillStyle = "rgba(8, 10, 8, 0.38)";
  ctx.fillRect(x + 4, y + 6, w, h);

  // North-facing entrance stoop & porch awning (peeking out toward street on the North side)
  if (kind === "house" && facing === "north") {
    const px = x + w * 0.5;
    // Stone entry doorstep on North side
    ctx.fillStyle = theme.wallTop;
    ctx.fillRect(px - 7, y - 5, 14, 6);
    ctx.strokeStyle = "#1c1612";
    ctx.lineWidth = 0.9;
    ctx.strokeRect(px - 7, y - 5, 14, 6);
    // Warm entry lantern glow spilling north toward the street
    if (isNightOrDusk) {
      const lg = ctx.createRadialGradient(px, y - 3, 1, px, y - 3, 13);
      lg.addColorStop(0, "rgba(255, 214, 128, 0.42)");
      lg.addColorStop(1, "rgba(255, 214, 128, 0)");
      ctx.fillStyle = lg;
      ctx.beginPath();
      ctx.arc(px, y - 3, 13, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  // East or West street-facing entrance awning + stone stoop (consistent 3/4 side eaves, zero rotation)
  if (kind === "house" && (facing === "east" || facing === "west")) {
    const py = y + Math.round(roofH * 0.58);
    const sideX = facing === "east" ? x + w : x - 6;
    ctx.fillStyle = theme.wallTop;
    ctx.fillRect(sideX, py - 6, 6, 12);
    ctx.strokeStyle = "#1c1612";
    ctx.lineWidth = 0.9;
    ctx.strokeRect(sideX, py - 6, 6, 12);
    // Timber porch awning overhang
    ctx.fillStyle = theme.isSciFi ? "#3b5668" : "#6c4832";
    ctx.fillRect(facing === "east" ? x + w - 1 : x - 4, py - 5, 5, 10);
    ctx.strokeRect(facing === "east" ? x + w - 1 : x - 4, py - 5, 5, 10);
    if (isNightOrDusk) {
      const lx = facing === "east" ? x + w + 4 : x - 4;
      const lg = ctx.createRadialGradient(lx, py, 1, lx, py, 13);
      lg.addColorStop(0, "rgba(255, 214, 128, 0.42)");
      lg.addColorStop(1, "rgba(255, 214, 128, 0)");
      ctx.fillStyle = lg;
      ctx.beginPath();
      ctx.arc(lx, py, 13, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  // 3/4 South wall elevation (front facade if facing south, rear wall if facing north, gable side wall if east/west)
  const isSouthFront = kind !== "house" || facing === "south";
  const fg = ctx.createLinearGradient(0, y + roofH, 0, y + h);
  fg.addColorStop(0, kind === "keep" ? theme.wallTop : isSouthFront ? theme.facadeLight : theme.facadeDark);
  fg.addColorStop(1, kind === "keep" ? theme.wallFace : theme.facadeDark);
  ctx.fillStyle = fg;
  ctx.fillRect(x, y + roofH, w, facadeH);
  ctx.fillStyle = "rgba(28, 22, 18, 0.42)";
  ctx.fillRect(x, y + h - 3, w, 3);

  // Subtle timber framing posts on rear/side walls so they read as architectural back/gable faces
  if (!isSouthFront && !theme.isSciFi) {
    ctx.fillStyle = "rgba(42, 30, 20, 0.35)";
    ctx.fillRect(x + 2, y + roofH, 2.2, facadeH);
    ctx.fillRect(x + w - 4.2, y + roofH, 2.2, facadeH);
    if (facing === "east" || facing === "west") {
      ctx.fillRect(x + Math.round(w * 0.5) - 1, y + roofH, 2, facadeH);
    }
  }

  const winCount = isSouthFront
    ? Math.max(2, Math.min(5, Math.floor((w - 10) / 14)))
    : Math.max(1, Math.min(2, Math.floor((w - 14) / 22)));
  const doorIdx = isSouthFront ? Math.floor(winCount / 2) : -1;
  const stepX = w / (winCount + 1);
  for (let i = 0; i < winCount; i++) {
    const wx = x + stepX * (i + 1);
    if (i === doorIdx && w >= 36) {
      // Stone front doorstep for South-facing main entrance
      ctx.fillStyle = theme.wallTop;
      ctx.fillRect(wx - 5.5, y + h - 1, 11, 3.5);
      ctx.fillStyle = theme.isSciFi ? "#1a2632" : "#3a2518";
      ctx.fillRect(wx - 4, y + h - facadeH * 0.78, 8, facadeH * 0.78);
      ctx.strokeStyle = "#18120e";
      ctx.lineWidth = 1;
      ctx.strokeRect(wx - 4, y + h - facadeH * 0.78, 8, facadeH * 0.78);
    } else {
      const lit = isNightOrDusk ? rng() < (isSouthFront ? 0.74 : 0.42) : rng() < 0.24;
      ctx.fillStyle = lit ? theme.windowGlow : theme.windowDark;
      const winW = isSouthFront ? 6.4 : 4.8;
      const winH = isSouthFront ? Math.max(4.5, facadeH - 5.5) : Math.max(3.6, facadeH - 6.8);
      ctx.fillRect(wx - winW * 0.5, y + roofH + 2.5, winW, winH);
      ctx.strokeStyle = "#221a14";
      ctx.lineWidth = 0.9;
      ctx.strokeRect(wx - winW * 0.5, y + roofH + 2.5, winW, winH);
    }
  }

  // Small rear-yard accent (woodpile/barrel) on North-facing houses' back wall
  if (kind === "house" && facing === "north" && !theme.isSciFi && w >= 42) {
    ctx.fillStyle = "#5c3f28";
    ctx.fillRect(x + 4, y + h - 4.5, 7, 4.5);
    ctx.strokeStyle = "#1c140e";
    ctx.lineWidth = 0.75;
    ctx.strokeRect(x + 4, y + h - 4.5, 7, 4.5);
  }

  if (kind === "keep") {
    // Fortified stone donjon roof with crenellated parapet & corner turrets!
    ctx.fillStyle = theme.wallTop;
    ctx.fillRect(x, y, w, roofH);
    ctx.fillStyle = "#8a8274";
    ctx.fillRect(x + 7, y + 7, Math.max(8, w - 14), Math.max(8, roofH - 14));
    ctx.strokeStyle = "#201a14";
    ctx.lineWidth = 1.2;
    ctx.strokeRect(x + 7, y + 7, Math.max(8, w - 14), Math.max(8, roofH - 14));
    // Merlons
    ctx.fillStyle = theme.wallCrest;
    for (let mx = x + 4; mx < x + w - 8; mx += 11) {
      ctx.fillRect(mx, y - 1, 6, 4);
      ctx.fillRect(mx, y + roofH - 3, 6, 4);
    }
    for (const [tx, ty] of [[x, y], [x + w, y], [x, y + roofH], [x + w, y + roofH]]) {
      ctx.fillStyle = theme.wallCrest;
      ctx.beginPath();
      ctx.arc(tx, ty, 7, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
    }
  } else if (kind === "civic") {
    const [rLight, rMid, rDome] = theme.civicRoof;
    const rg = ctx.createLinearGradient(0, y, 0, y + roofH);
    rg.addColorStop(0, rLight);
    rg.addColorStop(0.5, rMid);
    rg.addColorStop(1, "#2a4e48");
    ctx.fillStyle = rg;
    ctx.fillRect(x - 1, y, w + 2, roofH);

    ctx.strokeStyle = "rgba(18, 28, 26, 0.25)";
    ctx.lineWidth = 1;
    for (let ry = y + 7; ry < y + roofH; ry += 7) {
      ctx.beginPath();
      ctx.moveTo(x, ry);
      ctx.lineTo(x + w, ry);
      ctx.stroke();
    }

    const dcx = x + w * 0.5;
    const dcy = y + roofH * 0.5;
    const dr = Math.min(w * 0.22, roofH * 0.44, 22);
    l4ContactShadow(ctx, dcx + 3, dcy + 4, dr, dr * 0.85, 0.35);
    const dg = ctx.createRadialGradient(dcx - dr * 0.32, dcy - dr * 0.32, dr * 0.1, dcx, dcy, dr);
    dg.addColorStop(0, "#d0f2ec");
    dg.addColorStop(0.52, rDome);
    dg.addColorStop(1, "#264e48");
    ctx.fillStyle = dg;
    ctx.beginPath();
    ctx.arc(dcx, dcy, dr, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = "#162624";
    ctx.lineWidth = 1.4;
    ctx.stroke();
  } else {
    const [sunSlope, shadeSlope] = theme.roofPalettes[Math.floor(rng() * theme.roofPalettes.length)];
    if (orient === "h") {
      const midY = y + Math.round(roofH * 0.48);
      const gTop = ctx.createLinearGradient(0, y, 0, midY);
      gTop.addColorStop(0, sunSlope);
      gTop.addColorStop(1, shadeSlope);
      ctx.fillStyle = gTop;
      ctx.fillRect(x - 1, y, w + 2, midY - y);
      ctx.fillStyle = shadeSlope;
      ctx.fillRect(x - 1, midY, w + 2, y + roofH - midY);
      ctx.strokeStyle = "rgba(16, 12, 8, 0.18)";
      ctx.lineWidth = 0.9;
      for (let ry = y + 6; ry < y + roofH; ry += 6) {
        ctx.beginPath();
        ctx.moveTo(x, ry);
        ctx.lineTo(x + w, ry);
        ctx.stroke();
      }
      ctx.strokeStyle = "rgba(255, 240, 214, 0.42)";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(x, midY);
      ctx.lineTo(x + w, midY);
      ctx.stroke();
    } else {
      const midX = x + Math.round(w * 0.5);
      ctx.fillStyle = sunSlope;
      ctx.fillRect(x - 1, y, midX - x + 1, roofH);
      ctx.fillStyle = shadeSlope;
      ctx.fillRect(midX, y, x + w - midX + 1, roofH);
      ctx.strokeStyle = "rgba(16, 12, 8, 0.18)";
      ctx.lineWidth = 0.9;
      for (let rx = x + 6; rx < x + w; rx += 6) {
        ctx.beginPath();
        ctx.moveTo(rx, y);
        ctx.lineTo(rx, y + roofH);
        ctx.stroke();
      }
      ctx.strokeStyle = "rgba(255, 240, 214, 0.42)";
      ctx.lineWidth = 1.3;
      ctx.beginPath();
      ctx.moveTo(midX, y);
      ctx.lineTo(midX, y + roofH);
      ctx.stroke();
    }

    if (!theme.isSciFi && w >= 38 && roofH >= 22 && rng() < 0.74) {
      const chX = x + Math.round(w * (0.22 + rng() * 0.56));
      const chY = y + Math.round(roofH * 0.25);
      ctx.fillStyle = "#5c544c";
      ctx.strokeStyle = "#181410";
      ctx.lineWidth = 1;
      ctx.fillRect(chX, chY, 6.5, 6.5);
      ctx.strokeRect(chX, chY, 6.5, 6.5);
      ctx.fillStyle = "#1a1614";
      ctx.fillRect(chX + 1.8, chY + 1.8, 2.8, 2.8);
    }
  }

  ctx.strokeStyle = "#1c1612";
  ctx.lineWidth = 1.35;
  ctx.strokeRect(x, y, w, h);
  ctx.beginPath();
  ctx.moveTo(x, y + roofH);
  ctx.lineTo(x + w, y + roofH);
  ctx.stroke();
  ctx.restore();
}

export function drawCurtainWallSegment(
  ctx: CanvasRenderingContext2D,
  seg: WallSeg,
  theme: CityTheme,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  if (drawPixelTiledSegment(ctx, pixelGenre, "37-stonewall-h", seg.x1, seg.y1, seg.x2, seg.y2, 24)) {
    return;
  }
  const { x1, y1, x2, y2 } = seg;
  const dx = x2 - x1;
  const dy = y2 - y1;
  const len = Math.hypot(dx, dy);
  if (len < 6) return;
  const ang = Math.atan2(dy, dx);

  ctx.save();
  ctx.translate(x1, y1);
  ctx.rotate(ang);
  ctx.fillStyle = "rgba(8, 10, 8, 0.38)";
  ctx.fillRect(0, -4, len, 18);
  ctx.fillStyle = theme.wallFace;
  ctx.fillRect(0, 1, len, 9);
  ctx.fillStyle = theme.wallTop;
  ctx.fillRect(0, -6, len, 8);
  ctx.fillStyle = theme.wallCrest;
  ctx.strokeStyle = "#221d18";
  ctx.lineWidth = 0.85;
  for (let mx = 4; mx < len - 8; mx += 12) {
    ctx.fillRect(mx, -7, 7, 4);
    ctx.strokeRect(mx, -7, 7, 4);
  }
  ctx.strokeStyle = "#1e1914";
  ctx.lineWidth = 1.35;
  ctx.strokeRect(0, -6, len, 16);
  ctx.restore();
}

export function drawCrenellatedTower(ctx: CanvasRenderingContext2D, x: number, y: number, r: number, theme: CityTheme): void {
  ctx.save();
  l4ContactShadow(ctx, x + 3, y + 5, r + 2, r + 1, 0.42);
  ctx.fillStyle = theme.wallFace;
  ctx.beginPath();
  ctx.arc(x, y + 3, r, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = "#1e1914";
  ctx.lineWidth = 1.4;
  ctx.stroke();

  ctx.fillStyle = theme.wallTop;
  ctx.beginPath();
  ctx.arc(x, y, r, 0, Math.PI * 2);
  ctx.fill();
  ctx.stroke();

  ctx.fillStyle = "#8a8276";
  ctx.beginPath();
  ctx.arc(x, y, r * 0.62, 0, Math.PI * 2);
  ctx.fill();

  ctx.fillStyle = theme.wallCrest;
  for (let i = 0; i < 8; i++) {
    const a = (i / 8) * Math.PI * 2;
    ctx.beginPath();
    ctx.arc(x + Math.cos(a) * (r * 0.84), y + Math.sin(a) * (r * 0.84), 2.4, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = "#221d18";
    ctx.lineWidth = 0.75;
    ctx.stroke();
  }
  ctx.restore();
}

export function drawQuayAnchoredPier(
  ctx: CanvasRenderingContext2D,
  pier: PierAnchor,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  const cx = pier.bx + pier.dirX * pier.len * 0.5;
  const cy = pier.by + pier.dirY * pier.len * 0.5;
  const pierAng = Math.atan2(pier.dirY, pier.dirX) - Math.PI * 0.5;
  if (drawPixelAtlasSprite(ctx, pixelGenre === "fantasy" ? "fantasy" : pixelGenre, "f31-pier", cx, cy, Math.max(36, pier.len * 1.15), pierAng)
    || drawPixelAtlasSprite(ctx, "fantasy", "f31-pier", cx, cy, Math.max(36, pier.len * 1.15), pierAng)) {
    return;
  }
  const { bx, by, dirX, dirY, len } = pier;
  const ang = Math.atan2(dirY, dirX);
  const w = 12;

  ctx.save();
  ctx.translate(bx, by);
  ctx.rotate(ang);
  const startX = -8;
  const totalLen = len + 8;

  ctx.fillStyle = "rgba(8, 16, 24, 0.42)";
  ctx.fillRect(startX + 4, -w * 0.5 + 4, totalLen, w);
  ctx.fillStyle = "#9c7448";
  ctx.strokeStyle = "#281c12";
  ctx.lineWidth = 1.25;
  ctx.fillRect(startX, -w * 0.5, totalLen, w);
  ctx.strokeRect(startX, -w * 0.5, totalLen, w);

  ctx.strokeStyle = "rgba(38, 24, 14, 0.55)";
  ctx.lineWidth = 0.95;
  for (let px = startX + 5; px < startX + totalLen; px += 5) {
    ctx.beginPath();
    ctx.moveTo(px, -w * 0.5);
    ctx.lineTo(px, w * 0.5);
    ctx.stroke();
  }

  ctx.fillStyle = "#4c3420";
  for (const px of [startX + 3, len - 2]) {
    for (const py of [-w * 0.5, w * 0.5]) {
      ctx.beginPath();
      ctx.arc(px, py, 2.0, 0, Math.PI * 2);
      ctx.fill();
      ctx.stroke();
    }
  }

  // Moored wooden skiff resting alongside the pier tip
  ctx.save();
  ctx.translate(len - 3, w * 0.5 + 7.5);
  ctx.rotate(Math.PI * 0.46);
  ctx.fillStyle = "rgba(6, 14, 22, 0.36)";
  ctx.beginPath();
  ctx.ellipse(2, 3, 12, 4.4, 0, 0, Math.PI * 2);
  ctx.fill();
  ctx.fillStyle = "#8a5228";
  ctx.strokeStyle = "#24140a";
  ctx.lineWidth = 1.1;
  ctx.beginPath();
  ctx.moveTo(-12, 0);
  ctx.quadraticCurveTo(0, -6, 12, 0);
  ctx.quadraticCurveTo(0, 6, -12, 0);
  ctx.closePath();
  ctx.fill();
  ctx.stroke();
  ctx.fillStyle = "#b47c48";
  ctx.fillRect(-4.5, -2.2, 2.2, 4.4);
  ctx.fillRect(2.5, -2.2, 2.2, 4.4);
  ctx.restore();
  ctx.restore();
}

export function drawSeamlessCobbleBridge(
  ctx: CanvasRenderingContext2D,
  bridge: BridgeSpan,
  cobblePat: CanvasPattern | null,
  theme: CityTheme,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  if (drawPixelBridge(ctx, pixelGenre, bridge.cx, bridge.cy, bridge.span, bridge.width, bridge.angle)) {
    return;
  }
  const { cx, cy, span, width, angle } = bridge;
  const halfS = span * 0.5;
  const halfW = width * 0.5;

  ctx.save();
  ctx.translate(cx, cy);
  ctx.rotate(angle);
  ctx.fillStyle = "rgba(6, 14, 22, 0.46)";
  ctx.fillRect(-halfS + 4, -halfW + 6, span - 8, width + 6);

  ctx.save();
  ctx.beginPath();
  ctx.rect(-halfS, -halfW, span, width);
  ctx.clip();
  ctx.rotate(-angle);
  ctx.translate(-cx, -cy);
  ctx.fillStyle = cobblePat ?? "#aba294";
  ctx.fillRect(cx - span, cy - span, span * 2, span * 2);
  ctx.restore();

  ctx.fillStyle = theme.wallTop;
  ctx.strokeStyle = "#221c16";
  ctx.lineWidth = 1.25;
  ctx.fillRect(-halfS, -halfW - 4.5, span, 5);
  ctx.strokeRect(-halfS, -halfW - 4.5, span, 5);
  ctx.fillRect(-halfS, halfW - 0.5, span, 5);
  ctx.strokeRect(-halfS, halfW - 0.5, span, 5);
  ctx.fillStyle = theme.wallFace;
  ctx.beginPath();
  ctx.moveTo(-halfS, halfW + 4.5);
  ctx.lineTo(halfS, halfW + 4.5);
  ctx.lineTo(halfS, halfW + 12);
  ctx.quadraticCurveTo(0, halfW + 4.5, -halfS, halfW + 12);
  ctx.closePath();
  ctx.fill();
  ctx.stroke();

  for (const bx of [-halfS + 3, halfS - 3]) {
    for (const by of [-halfW - 2, halfW + 2]) {
      ctx.fillStyle = theme.wallCrest;
      ctx.fillRect(bx - 3, by - 3, 6, 6);
      ctx.strokeRect(bx - 3, by - 3, 6, 6);
      ctx.fillStyle = theme.windowGlow;
      ctx.beginPath();
      ctx.arc(bx, by, 1.8, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  ctx.restore();
}

export function drawMarketPlazaFeatures(
  ctx: CanvasRenderingContext2D,
  px: number,
  py: number,
  plazaR: number,
  theme: CityTheme,
  withStalls = true,
  pixelGenre: PixelAtlasGenre = "fantasy",
): void {
  const focalSlug: Record<PixelAtlasGenre, string> = {
    fantasy: "f22-fountain",
    scifi: "12-shield-gen",
    contemporary: "15-bench",
    historical: "15-newsstand",
    postApoc: "13-barrel-fire",
    interiors: "17-stone-hearth",
    dungeon: "d46-rune-circle-arcane",
    cavern: "c46-campfire-lit",
  };
  const stallSlug: Record<PixelAtlasGenre, string> = {
    fantasy: "f23-market-stall",
    scifi: "18-cargo-pod",
    contemporary: "15-bench",
    historical: "15-newsstand",
    postApoc: "10-tent",
    interiors: "14-table-chairs",
    dungeon: "d34-brazier-lit",
    cavern: "c48-lantern-post",
  };
  const ringSlug = plazaR >= 34 ? "dec-plaza-ring-lg" : "dec-plaza-ring-sm";
  drawPixelAtlasSprite(ctx, pixelGenre, ringSlug, px, py, Math.max(44, plazaR * 1.9), 0);
  const focalDrawn = drawPixelAtlasSprite(ctx, pixelGenre, focalSlug[pixelGenre], px, py, Math.max(24, Math.min(44, plazaR * 0.92)));
  if (focalDrawn) {
    if (withStalls) {
      const off = plazaR * 0.62;
      const dirs = [[-1, -1], [1, -1], [-1, 1], [1, 1]];
      const sSz = Math.max(22, Math.min(34, plazaR * 0.66));
      for (const [dx, dy] of dirs) {
        drawPixelAtlasSprite(ctx, pixelGenre, stallSlug[pixelGenre], px + dx * off, py + dy * off, sSz);
      }
    }
    return;
  }

  ctx.save();
  const r = Math.min(18, plazaR * 0.42);
  l4ContactShadow(ctx, px + 3, py + 5, r + 3, r + 1, 0.36);

  const traceOct = (rad: number, oy = 0) => {
    ctx.beginPath();
    for (let i = 0; i < 8; i++) {
      const a = (i / 8) * Math.PI * 2 + Math.PI / 8;
      const vx = px + Math.cos(a) * rad;
      const vy = py + oy + Math.sin(a) * rad;
      if (i === 0) ctx.moveTo(vx, vy);
      else ctx.lineTo(vx, vy);
    }
    ctx.closePath();
  };

  ctx.fillStyle = theme.wallFace;
  traceOct(r, 3.2);
  ctx.fill();
  ctx.strokeStyle = "#221c16";
  ctx.lineWidth = 1.3;
  ctx.stroke();

  ctx.fillStyle = theme.wallCrest;
  traceOct(r, 0);
  ctx.fill();
  ctx.stroke();

  const wg = ctx.createRadialGradient(px - 3, py - 3, 2, px, py, r * 0.72);
  wg.addColorStop(0, "#9be8f2");
  wg.addColorStop(0.65, "#4faec2");
  wg.addColorStop(1, "#2a768a");
  ctx.fillStyle = wg;
  traceOct(r * 0.72, 0);
  ctx.fill();
  ctx.strokeStyle = "#285868";
  ctx.lineWidth = 0.9;
  ctx.stroke();

  ctx.fillStyle = theme.wallTop;
  ctx.beginPath();
  ctx.arc(px, py, r * 0.24, 0, Math.PI * 2);
  ctx.fill();
  ctx.strokeStyle = "#221c16";
  ctx.stroke();
  ctx.fillStyle = "#dcf8ff";
  ctx.beginPath();
  ctx.arc(px, py - 1, r * 0.13, 0, Math.PI * 2);
  ctx.fill();

  if (withStalls) {
    const stallColors = [
      ["#d4683c", "#f4ece0"],
      ["#4c88b8", "#f4ece0"],
      ["#5a9858", "#f4ece0"],
      ["#d4a63c", "#f4ece0"],
    ];
    const off = plazaR * 0.64;
    const dirs = [[-1, -1], [1, -1], [-1, 1], [1, 1]];
    dirs.forEach(([dx, dy], idx) => {
      const sx = px + dx * off;
      const sy = py + dy * off;
      const sw = 18;
      const sh = 11;
      ctx.fillStyle = "rgba(10, 12, 10, 0.34)";
      ctx.fillRect(sx - sw * 0.5 + 2, sy - sh * 0.5 + 3, sw, sh);
      const [c1, c2] = stallColors[idx];
      for (let st = 0; st < 5; st++) {
        ctx.fillStyle = st % 2 === 0 ? c1 : c2;
        ctx.fillRect(sx - sw * 0.5 + st * (sw / 5), sy - sh * 0.5, sw / 5 + 0.5, sh);
      }
      ctx.strokeStyle = "#241c14";
      ctx.lineWidth = 1.0;
      ctx.strokeRect(sx - sw * 0.5, sy - sh * 0.5, sw, sh);
    });
  }
  ctx.restore();
}

export function renderCity(scene: Scene): void {
  layer(scene, "terrain", () => {
    renderCityInner(scene);
  });
}

function renderCityInner(scene: Scene): void {
  const { ctx, seed, style, preview } = scene;
  const cityStyle = (style || "river_port") as CityStyle;
  const setting = worldSettingOf(scene.setting);
  const mood = lightingMoodOf(scene.lighting || "golden");
  const rng = createTier3Rng(`city-l4-v2:${seed}:${cityStyle}:${setting}`);
  // Warm up RNG so similar seeds diverge immediately
  for (let i = 0; i < 6; i++) rng();
  const seedNum = Math.floor(rng() * 10000);
  const theme = themeForSetting(setting, rng);
  const isNightOrDusk = mood === "night" || mood === "dusk";
  const pixelGenre: PixelAtlasGenre = settingToPixelGenre(scene.setting);

  // Use the grid-native v2 pixel-art urban generator whenever the genre atlas is loaded!
  if (renderPixelCityMap(ctx, pixelGenre, cityStyle, seed)) {
    if (scene.sculptOps?.length) {
      renderBuilderOps2D(ctx, "city", scene.sculptOps, null, {
        sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
      });
    }
    if (!preview) {
      // Keep pixel-art maps flat and even on day/golden (avoid radial dome/hill illusion);
      // apply only a subtle uniform atmospheric tint for dusk/night moods.
      if (mood === "dusk" || mood === "night") {
        ctx.save();
        ctx.fillStyle = mood === "night" ? "rgba(12, 18, 36, 0.34)" : "rgba(42, 24, 38, 0.18)";
        ctx.fillRect(0, 0, W, H);
        ctx.restore();
      }
      drawAtlasDegreeFrame(ctx, W, H);
    }
    return;
  }

  // Seed-varied macro center & flip so regenerating the SAME style yields genuinely different layouts!
  const hubX = Math.round(W * (0.42 + rng() * 0.16));
  const hubY = Math.round(H * (0.42 + rng() * 0.16));
  const phase = rng() * Math.PI * 2;

  // =========================================================================
  // 1. MORPHOLOGY-SPECIFIC WATER & TOPOGRAPHY FUNCTIONS
  // =========================================================================
  let waterDistFn: (wx: number, wy: number) => number = () => 999;
  let hillCenter: { x: number; y: number } | null = null;

  // Shared morphology parameters
  const roads: PolyRoad[] = [];
  const bridges: BridgeSpan[] = [];
  const piers: PierAnchor[] = [];
  const wallSegs: WallSeg[] = [];
  const towers: Array<{ x: number; y: number; r: number }> = [];
  const plazas: Array<{ x: number; y: number; r: number; stalls: boolean }> = [];
  const cropFields: CropField[] = [];
  const lots: BuildingLot[] = [];
  const wallPoly: Array<[number, number]> = [];
  const terraceRings: Array<{ cx: number; cy: number; rx: number; ry: number }> = [];
  const lampPoints: Array<[number, number]> = [];

  if (cityStyle === "river_port") {
    // 3 distinct river orientations per seed: East bank, West bank, or sweeping Horizontal/Diagonal river!
    const riverMode = Math.floor(rng() * 3);
    const rHalfW = 34 + Math.round(rng() * 10);
    if (riverMode < 2) {
      const onLeft = riverMode === 1;
      const baseX = onLeft ? W * (0.22 + rng() * 0.10) : W * (0.66 + rng() * 0.12);
      const slope = (rng() - 0.5) * 0.24;
      const rX = (y: number) => baseX + (y - H * 0.5) * slope + Math.sin(y * 0.0085 + phase) * 20;
      waterDistFn = (wx, wy) => Math.abs(wx - rX(wy)) - rHalfW;

      const uLeft = onLeft ? Math.round(baseX + rHalfW + 58) : 78 + Math.round(rng() * 24);
      const uRight = onLeft ? W - 78 - Math.round(rng() * 24) : Math.round(baseX - rHalfW - 42);
      const aveY = Math.round(H * (0.42 + rng() * 0.18));
      const aveX = Math.round(uLeft + (uRight - uLeft) * (0.42 + rng() * 0.18));

      roads.push(
        { pts: [[0, aveY], [W, aveY]], width: 26 },
        { pts: [[aveX, 0], [aveX, H]], width: 24 },
      );
      // Quay promenade along riverbank
      const bankSide = onLeft ? 1 : -1;
      const quayPts: Array<[number, number]> = [];
      for (let y = 0; y <= H; y += 24) quayPts.push([rX(y) + bankSide * (rHalfW + 17), y]);
      roads.push({ pts: quayPts, width: 18 });

      plazas.push({ x: aveX, y: aveY, r: 42, stalls: true });
      bridges.push({ cx: rX(aveY), cy: aveY, span: rHalfW * 2 + 24, width: 26, angle: 0 });
      // Optional second bridge on larger seeds
      if (rng() < 0.55) {
        const b2Y = aveY > H * 0.5 ? aveY - 175 : aveY + 175;
        if (b2Y > 64 && b2Y < H - 64) {
          roads.push({ pts: [[uLeft, b2Y], [W - 30, b2Y]], width: 16 });
          bridges.push({ cx: rX(b2Y), cy: b2Y, span: rHalfW * 2 + 22, width: 18, angle: 0 });
        }
      }
      for (const py of [aveY - 105, aveY + 110]) {
        if (py > 48 && py < H - 48) {
          piers.push({ bx: rX(py) + bankSide * (rHalfW + 3), by: py, dirX: -bankSide, dirY: 0, len: 24 });
        }
      }

      // L-shaped curtain wall anchored to river quay
      const wallTopY = 82 + Math.round(rng() * 24);
      const wallOuterX = onLeft ? uRight : uLeft;
      const wallQuayX = Math.round(rX(wallTopY) + bankSide * (rHalfW + 14));
      const xMin = Math.min(wallOuterX, wallQuayX);
      const xMax = Math.max(wallOuterX, wallQuayX);
      wallSegs.push(
        { x1: xMin, y1: wallTopY, x2: aveX - 24, y2: wallTopY },
        { x1: aveX + 24, y1: wallTopY, x2: xMax, y2: wallTopY },
        { x1: wallOuterX, y1: wallTopY, x2: wallOuterX, y2: aveY - 24 },
        { x1: wallOuterX, y1: aveY + 24, x2: wallOuterX, y2: H - 14 },
      );
      towers.push(
        { x: wallOuterX, y: wallTopY, r: 15 },
        { x: wallQuayX, y: wallTopY, r: 15 },
        { x: aveX - 24, y: wallTopY, r: 13 },
        { x: aveX + 24, y: wallTopY, r: 13 },
        { x: wallOuterX, y: aveY - 24, r: 13 },
        { x: wallOuterX, y: aveY + 24, r: 13 },
      );
      lampPoints.push([aveX, wallTopY], [wallOuterX, aveY], [rX(aveY), aveY]);
    } else {
      // Sweeping Horizontal / Diagonal S-Curve River splitting North & South City Banks!
      const baseY = H * (0.44 + rng() * 0.14);
      const slope = (rng() - 0.5) * 0.22;
      const rY = (x: number) => baseY + (x - W * 0.5) * slope + Math.sin(x * 0.007 + phase) * 26;
      waterDistFn = (wx, wy) => Math.abs(wy - rY(wx)) - rHalfW;

      const b1X = Math.round(W * (0.32 + rng() * 0.10));
      const b2X = Math.round(W * (0.64 + rng() * 0.10));
      roads.push(
        { pts: [[b1X, 0], [b1X, H]], width: 24 },
        { pts: [[b2X, 0], [b2X, H]], width: 20 },
      );
      const qN: Array<[number, number]> = [];
      const qS: Array<[number, number]> = [];
      for (let x = 0; x <= W; x += 24) {
        qN.push([x, rY(x) - rHalfW - 16]);
        qS.push([x, rY(x) + rHalfW + 16]);
      }
      roads.push({ pts: qN, width: 16 }, { pts: qS, width: 16 });
      bridges.push(
        { cx: b1X, cy: rY(b1X), span: rHalfW * 2 + 24, width: 24, angle: Math.PI * 0.5 },
        { cx: b2X, cy: rY(b2X), span: rHalfW * 2 + 22, width: 20, angle: Math.PI * 0.5 },
      );
      plazas.push({ x: b1X, y: Math.max(96, rY(b1X) - rHalfW - 92), r: 38, stalls: true });
      for (const px of [W * 0.16, W * 0.49, W * 0.84]) {
        piers.push({ bx: px, by: rY(px) - rHalfW - 3, dirX: 0, dirY: 1, len: 22 });
      }
      lampPoints.push([b1X, rY(b1X)], [b2X, rY(b2X)]);
    }
  } else if (cityStyle === "walled_radial") {
    // TRUE ORGANIC MEDIEVAL WALLED RING CITY (6–8 sided polygonal curtain wall + radial spokes!)
    const sides = 6 + Math.floor(rng() * 3);
    const rx = 250 + rng() * 55;
    const ry = 195 + rng() * 36;
    const rotOff = rng() * Math.PI * 2;
    for (let i = 0; i < sides; i++) {
      const a = rotOff + (i / sides) * Math.PI * 2;
      const radMod = 0.88 + rng() * 0.22;
      wallPoly.push([
        Math.round(clamp(hubX + Math.cos(a) * rx * radMod, 58, W - 58)),
        Math.round(clamp(hubY + Math.sin(a) * ry * radMod, 48, H - 48)),
      ]);
    }
    plazas.push({ x: hubX, y: hubY, r: 44, stalls: true });
    // Inner concentric ring road (62% radius)
    const ringPts: Array<[number, number]> = [];
    for (let i = 0; i <= 24; i++) {
      const a = (i / 24) * Math.PI * 2;
      ringPts.push([hubX + Math.cos(a) * rx * 0.56, hubY + Math.sin(a) * ry * 0.56]);
    }
    roads.push({ pts: ringPts, width: 16 });

    // Pick 3–4 gate walls & run radial spoke avenues from central plaza straight through gatehouses to map edge!
    const gateCount = 3 + (rng() < 0.5 ? 1 : 0);
    const gateIndices = new Set<number>();
    for (let g = 0; g < gateCount; g++) {
      gateIndices.add(Math.floor((g * sides) / gateCount));
    }
    for (let i = 0; i < sides; i++) {
      const a = wallPoly[i];
      const b = wallPoly[(i + 1) % sides];
      towers.push({ x: a[0], y: a[1], r: 14 });
      if (gateIndices.has(i)) {
        const gx = (a[0] + b[0]) * 0.5;
        const gy = (a[1] + b[1]) * 0.5;
        const dx = b[0] - a[0];
        const dy = b[1] - a[1];
        const len = Math.hypot(dx, dy) || 1;
        const ux = dx / len;
        const uy = dy / len;
        wallSegs.push(
          { x1: a[0], y1: a[1], x2: gx - ux * 20, y2: gy - uy * 20 },
          { x1: gx + ux * 20, y1: gy + uy * 20, x2: b[0], y2: b[1] },
        );
        towers.push({ x: gx - ux * 20, y: gy - uy * 20, r: 12 }, { x: gx + ux * 20, y: gy + uy * 20, r: 12 });
        const outDirX = gx - hubX;
        const outDirY = gy - hubY;
        const outLen = Math.hypot(outDirX, outDirY) || 1;
        roads.push({
          pts: [
            [hubX, hubY],
            [gx, gy],
            [gx + (outDirX / outLen) * 520, gy + (outDirY / outLen) * 520],
          ],
          width: 22,
        });
        lampPoints.push([gx, gy]);
      } else {
        wallSegs.push({ x1: a[0], y1: a[1], x2: b[0], y2: b[1] });
      }
    }
  } else if (cityStyle === "coastal_bay") {
    // 4 distinct coastal orientations per seed: South bay, North bay, East harbor, West harbor!
    const coastSide = Math.floor(rng() * 4);
    const coastPos = coastSide < 2 ? H * (0.64 + rng() * 0.12) : W * (0.66 + rng() * 0.10);
    const curveAmp = 22 + rng() * 16;

    if (coastSide === 0) {
      // South Harbor Bay
      const cY = (x: number) => coastPos + Math.sin(x * 0.0065 + phase) * curveAmp;
      waterDistFn = (wx, wy) => cY(wx) - wy;
      const qPts: Array<[number, number]> = [];
      for (let x = 0; x <= W; x += 24) qPts.push([x, cY(x) - 17]);
      roads.push({ pts: qPts, width: 18 });
      const avX = Math.round(W * (0.36 + rng() * 0.28));
      const avY = Math.round(coastPos * 0.48);
      roads.push({ pts: [[avX, 0], [avX, cY(avX) - 16]], width: 24 }, { pts: [[0, avY], [W, avY]], width: 22 });
      plazas.push({ x: avX, y: avY, r: 40, stalls: true });
      for (const f of [0.20, 0.42, 0.64, 0.82]) {
        const px = W * f;
        piers.push({ bx: px, by: cY(px) - 3, dirX: 0, dirY: 1, len: 28 + Math.round(rng() * 10) });
      }
      // Harbor seawall bastion + north wall
      const wTop = 76;
      const wL = 74;
      const wR = W - 74;
      wallSegs.push(
        { x1: wL, y1: wTop, x2: avX - 24, y2: wTop },
        { x1: avX + 24, y1: wTop, x2: wR, y2: wTop },
        { x1: wL, y1: wTop, x2: wL, y2: avY - 22 },
        { x1: wL, y1: avY + 22, x2: wL, y2: cY(wL) - 14 },
      );
      towers.push(
        { x: wL, y: wTop, r: 14 }, { x: wR, y: wTop, r: 14 },
        { x: wL, y: cY(wL) - 14, r: 15 },
        { x: avX - 24, y: wTop, r: 12 }, { x: avX + 24, y: wTop, r: 12 },
      );
    } else if (coastSide === 1) {
      // North Harbor Bay
      const topCoast = H * (0.24 + rng() * 0.12);
      const cY = (x: number) => topCoast + Math.sin(x * 0.0065 + phase) * curveAmp;
      waterDistFn = (wx, wy) => wy - cY(wx);
      const qPts: Array<[number, number]> = [];
      for (let x = 0; x <= W; x += 24) qPts.push([x, cY(x) + 17]);
      roads.push({ pts: qPts, width: 18 });
      const avX = Math.round(W * (0.36 + rng() * 0.28));
      const avY = Math.round(topCoast + (H - topCoast) * 0.52);
      roads.push({ pts: [[avX, cY(avX) + 16], [avX, H]], width: 24 }, { pts: [[0, avY], [W, avY]], width: 22 });
      plazas.push({ x: avX, y: avY, r: 40, stalls: true });
      for (const f of [0.22, 0.46, 0.72]) {
        const px = W * f;
        piers.push({ bx: px, by: cY(px) + 3, dirX: 0, dirY: -1, len: 28 + Math.round(rng() * 10) });
      }
    } else {
      // East or West Curved Ocean Cove!
      const isEast = coastSide === 2;
      const cxEdge = isEast ? W * (0.68 + rng() * 0.08) : W * (0.24 + rng() * 0.08);
      const cX = (y: number) => cxEdge + Math.sin(y * 0.008 + phase) * curveAmp;
      waterDistFn = (wx, wy) => (isEast ? cX(wy) - wx : wx - cX(wy));
      const dir = isEast ? 1 : -1;
      const qPts: Array<[number, number]> = [];
      for (let y = 0; y <= H; y += 24) qPts.push([cX(y) - dir * 17, y]);
      roads.push({ pts: qPts, width: 18 });
      const avX = Math.round(isEast ? cxEdge * 0.52 : cxEdge + (W - cxEdge) * 0.48);
      const avY = Math.round(H * (0.40 + rng() * 0.20));
      roads.push(
        { pts: [[isEast ? 0 : cX(avY) + 16, avY], [isEast ? cX(avY) - 16 : W, avY]], width: 24 },
        { pts: [[avX, 0], [avX, H]], width: 22 },
      );
      plazas.push({ x: avX, y: avY, r: 40, stalls: true });
      for (const f of [0.22, 0.50, 0.78]) {
        const py = H * f;
        piers.push({ bx: cX(py) - dir * 3, by: py, dirX: dir, dirY: 0, len: 28 + Math.round(rng() * 10) });
      }
    }
  } else if (cityStyle === "crossroads") {
    // OPEN RURAL VILLAGE — Winding country roads, fenced crop fields, small brook, NO city walls!
    const hasBrook = rng() < 0.72;
    const brookX = W * (rng() < 0.5 ? 0.20 + rng() * 0.10 : 0.72 + rng() * 0.10);
    const bX = (y: number) => brookX + Math.sin(y * 0.011 + phase) * 28;
    if (hasBrook) {
      waterDistFn = (wx, wy) => Math.abs(wx - bX(wy)) - 18;
    }

    // Winding diagonal country roads meeting at the village green
    const r1: Array<[number, number]> = [];
    const r2: Array<[number, number]> = [];
    const yStart1 = H * (0.25 + rng() * 0.50);
    const yEnd1 = H * (0.25 + rng() * 0.50);
    const xStart2 = W * (0.25 + rng() * 0.50);
    const xEnd2 = W * (0.25 + rng() * 0.50);
    for (let i = 0; i <= 16; i++) {
      const t = i / 16;
      r1.push([t * W, lerp(yStart1, yEnd1, t) + Math.sin(t * Math.PI) * (hubY - lerp(yStart1, yEnd1, t))]);
      r2.push([lerp(xStart2, xEnd2, t) + Math.sin(t * Math.PI) * (hubX - lerp(xStart2, xEnd2, t)), t * H]);
    }
    roads.push({ pts: r1, width: 20, isDirt: true }, { pts: r2, width: 18, isDirt: true });
    plazas.push({ x: hubX, y: hubY, r: 30, stalls: false });

    if (hasBrook) {
      // Find crossing of road 1 over brook
      for (const [rx, ry] of r1) {
        if (Math.abs(rx - bX(ry)) < 18) {
          bridges.push({ cx: bX(ry), cy: ry, span: 54, width: 20, angle: 0 });
          break;
        }
      }
    }

    // 4–6 fenced farmland crop fields around the village outskirts!
    for (let f = 0; f < 16 && cropFields.length < 5; f++) {
      const fw = 84 + Math.round(rng() * 58);
      const fh = 64 + Math.round(rng() * 44);
      const fx = Math.round(36 + rng() * (W - fw - 72));
      const fy = Math.round(36 + rng() * (H - fh - 72));
      const fcx = fx + fw * 0.5;
      const fcy = fy + fh * 0.5;
      if (Math.hypot(fcx - hubX, fcy - hubY) < 115) continue;
      if (waterDistFn(fcx, fcy) < Math.max(fw, fh) * 0.6 + 18) continue;
      if (roads.some((rd) => distToPolyline(fcx, fcy, rd.pts) < Math.max(fw, fh) * 0.55 + 14)) continue;
      if (cropFields.some((o) => Math.abs(fcx - (o.x + o.w * 0.5)) < (fw + o.w) * 0.55 && Math.abs(fcy - (o.y + o.h * 0.5)) < (fh + o.h) * 0.55)) continue;
      cropFields.push({ x: fx, y: fy, w: fw, h: fh, seed: f * 17 });
    }
  } else if (cityStyle === "canal_city") {
    // INTERLOCKING VENICE / AMSTERDAM MULTI-CANAL ISLANDS (2–3 crossing canals + 4–6 arched bridges!)
    const c1X = Math.round(W * (0.28 + rng() * 0.10));
    const c2X = Math.round(W * (0.64 + rng() * 0.10));
    const cY = Math.round(H * (0.44 + rng() * 0.16));
    const cW = 22;
    const x1Curve = (y: number) => c1X + Math.sin(y * 0.008 + phase) * 14;
    const x2Curve = (y: number) => c2X + Math.cos(y * 0.007 + phase) * 14;
    const yCurve = (x: number) => cY + Math.sin(x * 0.007 + phase) * 16;

    waterDistFn = (wx, wy) =>
      Math.min(Math.abs(wx - x1Curve(wy)) - cW, Math.abs(wx - x2Curve(wy)) - cW, Math.abs(wy - yCurve(wx)) - cW);

    // Cobble promenades flanking both sides of the canals + crossing streets with 5 arched bridges!
    const roadTopY = Math.round(cY * 0.48);
    const roadBotY = Math.round(cY + (H - cY) * 0.52);
    const midX = Math.round((c1X + c2X) * 0.5);
    roads.push(
      { pts: [[0, roadTopY], [W, roadTopY]], width: 20 },
      { pts: [[0, roadBotY], [W, roadBotY]], width: 20 },
      { pts: [[midX, 0], [midX, H]], width: 22 },
    );
    plazas.push({ x: midX, y: roadTopY, r: 36, stalls: true });

    // 5 arched cobble canal bridges cleanly connecting all 6 canal islands!
    bridges.push(
      { cx: x1Curve(roadTopY), cy: roadTopY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: x2Curve(roadTopY), cy: roadTopY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: x1Curve(roadBotY), cy: roadBotY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: x2Curve(roadBotY), cy: roadBotY, span: cW * 2 + 22, width: 20, angle: 0 },
      { cx: midX, cy: yCurve(midX), span: cW * 2 + 22, width: 22, angle: Math.PI * 0.5 },
    );
    // Moored canal boats & small timber landings
    piers.push(
      { bx: x1Curve(cY - 85) + cW + 3, by: cY - 85, dirX: -1, dirY: 0, len: 14 },
      { bx: x2Curve(cY + 85) - cW - 3, by: cY + 85, dirX: 1, dirY: 0, len: 14 },
    );
    for (const br of bridges) lampPoints.push([br.cx, br.cy]);
  } else if (cityStyle === "planned_grid") {
    // ROMAN / COLONIAL MULTI-BLOCK ORTHOGONAL BOULEVARD GRID + CENTRAL CIVIC PARK SQUARE!
    const vCount = 3 + (rng() < 0.5 ? 1 : 0);
    const hCount = 2 + (rng() < 0.5 ? 1 : 0);
    const vXs: number[] = [];
    const hYs: number[] = [];
    const padX = 74;
    const padY = 62;
    for (let i = 0; i < vCount; i++) vXs.push(Math.round(padX + ((W - padX * 2) * (i + 0.5)) / vCount));
    for (let j = 0; j < hCount; j++) hYs.push(Math.round(padY + ((H - padY * 2) * (j + 0.5)) / hCount));

    const mainVx = vXs[Math.floor(vCount / 2)];
    const mainHy = hYs[Math.floor(hCount / 2)];
    for (const vx of vXs) roads.push({ pts: [[vx, 0], [vx, H]], width: vx === mainVx ? 26 : 18 });
    for (const hy of hYs) roads.push({ pts: [[0, hy], [W, hy]], width: hy === mainHy ? 26 : 18 });
    plazas.push({ x: mainVx, y: mainHy, r: 46, stalls: true });
    lampPoints.push([mainVx, mainHy]);
  } else if (cityStyle === "hillside") {
    // STEPPED HILLSIDE TERRACE CITADEL — Wide concentric stone retaining terraces + switchback approach!
    hillCenter = { x: hubX, y: hubY };
    const ringDefs = [
      { rx: 145, ry: 108 },
      { rx: 275, ry: 204 },
    ];
    for (const rd of ringDefs) {
      terraceRings.push({ cx: hubX, cy: hubY, rx: rd.rx, ry: rd.ry });
      const pts: Array<[number, number]> = [];
      for (let i = 0; i <= 28; i++) {
        const a = (i / 28) * Math.PI * 2;
        pts.push([hubX + Math.cos(a) * (rd.rx - 14), hubY + Math.sin(a) * (rd.ry - 12)]);
      }
      roads.push({ pts, width: 15 });
    }
    const a1 = rng() * Math.PI;
    const a2 = a1 + Math.PI;
    roads.push(
      { pts: [[hubX, hubY], [hubX + Math.cos(a1) * 760, hubY + Math.sin(a1) * 620]], width: 18 },
      { pts: [[hubX, hubY], [hubX + Math.cos(a2) * 760, hubY + Math.sin(a2) * 620]], width: 18 },
    );
    lots.push({ x: hubX - 48, y: hubY - 36, w: 96, h: 72, kind: "keep", orient: "h" });
    lampPoints.push([hubX, hubY]);
  } else if (cityStyle === "fortress") {
    // STAR-BASTION FORTRESS CITADEL — Caustic Defensive Moat + Star Curtain Wall + Causeways + Central Keep!
    const points = 5 + Math.floor(rng() * 3); // 5, 6, or 7-point star fort!
    const outerRx = 250 + rng() * 32;
    const outerRy = 188 + rng() * 24;
    const moatW = 30;
    const rot = rng() * Math.PI * 2;
    for (let i = 0; i < points; i++) {
      const a = rot + (i / points) * Math.PI * 2;
      wallPoly.push([hubX + Math.cos(a) * outerRx, hubY + Math.sin(a) * outerRy]);
    }
    // Caustic moat ring strictly outside the polygonal fortress curtain wall!
    waterDistFn = (wx, wy) => {
      const inside = pointInPolygon(wx, wy, wallPoly);
      const edgeD = distToPolygonEdge(wx, wy, wallPoly);
      if (inside) return Math.max(12, edgeD + 12);
      // Moat sits between 10px and 10+moatW outside the wall
      const moatCenter = 10 + moatW * 0.5;
      return Math.abs(edgeD - moatCenter) - moatW * 0.5;
    };

    // Draw curtain wall + heavy bastion towers + 2 fortified drawbridge causeways!
    const gateA = 0;
    const gateB = Math.floor(points / 2);
    for (let i = 0; i < points; i++) {
      const a = wallPoly[i];
      const b = wallPoly[(i + 1) % points];
      towers.push({ x: a[0], y: a[1], r: 17 });
      if (i === gateA || i === gateB) {
        const gx = (a[0] + b[0]) * 0.5;
        const gy = (a[1] + b[1]) * 0.5;
        const dx = b[0] - a[0];
        const dy = b[1] - a[1];
        const len = Math.hypot(dx, dy) || 1;
        const ux = dx / len;
        const uy = dy / len;
        wallSegs.push(
          { x1: a[0], y1: a[1], x2: gx - ux * 22, y2: gy - uy * 22 },
          { x1: gx + ux * 22, y1: gy + uy * 22, x2: b[0], y2: b[1] },
        );
        towers.push({ x: gx - ux * 22, y: gy - uy * 22, r: 14 }, { x: gx + ux * 22, y: gy + uy * 22, r: 14 });
        const nx = gx - hubX;
        const ny = gy - hubY;
        const nl = Math.hypot(nx, ny) || 1;
        const bx = gx + (nx / nl) * (10 + moatW * 0.5);
        const by = gy + (ny / nl) * (10 + moatW * 0.5);
        bridges.push({ cx: bx, cy: by, span: moatW + 26, width: 22, angle: Math.atan2(ny, nx) });
        roads.push({ pts: [[hubX, hubY], [gx, gy], [gx + (nx / nl) * 480, gy + (ny / nl) * 480]], width: 20 });
        lampPoints.push([gx, gy]);
      } else {
        wallSegs.push({ x1: a[0], y1: a[1], x2: b[0], y2: b[1] });
      }
    }
    // Inner fortified central Keep/Donjon in the bailey!
    lots.push({ x: hubX - 56, y: hubY - 42, w: 112, h: 84, kind: "keep", orient: "h" });
    lampPoints.push([hubX, hubY]);
  } else {
    // DENSE METROPOLITAN — Wall-to-wall 4×3 urban blocks, grand boulevards + diagonal avenue & twin plazas!
    const vXs = [150, 360, 590, 800].map((v) => Math.round(v + (rng() - 0.5) * 36));
    const hYs = [145, 315, 470].map((v) => Math.round(v + (rng() - 0.5) * 30));
    for (const vx of vXs) roads.push({ pts: [[vx, 0], [vx, H]], width: vx === vXs[1] || vx === vXs[2] ? 24 : 18 });
    for (const hy of hYs) roads.push({ pts: [[0, hy], [W, hy]], width: hy === hYs[1] ? 26 : 18 });
    // Sweeping diagonal metropolitan boulevard
    const diagFlip = rng() < 0.5;
    roads.push({
      pts: diagFlip ? [[0, 60], [W, H - 60]] : [[0, H - 60], [W, 60]],
      width: 22,
    });
    plazas.push(
      { x: vXs[1], y: hYs[1], r: 42, stalls: true },
      { x: vXs[2], y: hYs[0], r: 32, stalls: false },
    );
    lampPoints.push([vXs[1], hYs[1]], [vXs[2], hYs[0]]);
  }

  // =========================================================================
  // 2. RENDER CRISP V2 PIXEL-ART GROUND + PIXEL WATER + STONE QUAY PASS
  // =========================================================================
  const rw = preview ? W >> 1 : W;
  const rh = preview ? H >> 1 : H;
  const terrainC = makeOffscreen(rw, rh);
  const normalC = !preview ? makeOffscreen(W, H) : null;
  const tCtx = terrainC?.getContext("2d") ?? null;
  const nCtx = normalC?.getContext("2d") ?? null;

  const groundPat = createPixelGroundPattern(ctx, pixelGenre, 64);
  const waterPat = createPixelAtlasPattern(ctx, pixelGenre, "11-water-deep", 40);

  if (groundPat && waterPat && tCtx && terrainC) {
    // 1) Crisp v2 pixel-art grass/ground across entire map
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    ctx.fillStyle = groundPat;
    ctx.fillRect(0, 0, W, H);

    // 2) Build crisp 2px-quantized water + stone quay mask
    const maskImg = tCtx.createImageData(rw, rh);
    const md = maskImg.data;
    const quayImg = tCtx.createImageData(rw, rh);
    const qd = quayImg.data;
    for (let py = 0; py < rh; py++) {
      const wy = (Math.floor(((py / rh) * H) / 2) * 2) + 1;
      for (let px = 0; px < rw; px++) {
        const wx = (Math.floor(((px / rw) * W) / 2) * 2) + 1;
        const wDist = waterDistFn(wx, wy);
        const idx = (py * rw + px) * 4;
        if (wDist < 0) {
          md[idx] = 255; md[idx + 1] = 255; md[idx + 2] = 255; md[idx + 3] = 255;
        } else if (wDist < 9) {
          const blk = (Math.floor(wx / 12) + Math.floor(wy / 12)) & 1;
          const rim = wDist < 2.2 ? -34 : wDist > 6.5 ? 18 : 0;
          const base = (blk ? 116 : 106) + rim;
          qd[idx] = clamp(base + 4, 24, 220);
          qd[idx + 1] = clamp(base, 24, 220);
          qd[idx + 2] = clamp(base - 8, 20, 210);
          qd[idx + 3] = 255;
        }
      }
    }
    // Draw stone quay edges first
    tCtx.putImageData(quayImg, 0, 0);
    ctx.drawImage(terrainC, 0, 0, W, H);

    // Composite tiled v2 pixel water strictly inside water mask
    tCtx.clearRect(0, 0, rw, rh);
    tCtx.putImageData(maskImg, 0, 0);
    tCtx.globalCompositeOperation = "source-in";
    tCtx.imageSmoothingEnabled = false;
    tCtx.scale(rw / W, rh / H);
    tCtx.fillStyle = waterPat;
    tCtx.fillRect(0, 0, W, H);
    tCtx.setTransform(1, 0, 0, 1, 0, 0);
    tCtx.globalCompositeOperation = "source-over";
    ctx.drawImage(terrainC, 0, 0, W, H);
    ctx.restore();
  } else if (tCtx && terrainC) {
    renderCityTerrainPass(tCtx, preview ? null : nCtx, rw, rh, theme, seedNum, waterDistFn, hillCenter);
    ctx.drawImage(terrainC, 0, 0, W, H);
  } else {
    ctx.fillStyle = "#486030";
    ctx.fillRect(0, 0, W, H);
  }

  // Draw hillside stepped stone terrace retaining walls on terrain before roads!
  if (terraceRings.length > 0) {
    ctx.save();
    for (let i = terraceRings.length - 1; i >= 0; i--) {
      const tr = terraceRings[i];
      ctx.strokeStyle = "rgba(10, 12, 10, 0.35)";
      ctx.lineWidth = 10;
      ctx.beginPath();
      ctx.ellipse(tr.cx, tr.cy + 4, tr.rx, tr.ry, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = theme.wallFace;
      ctx.lineWidth = 7;
      ctx.beginPath();
      ctx.ellipse(tr.cx, tr.cy + 2, tr.rx, tr.ry, 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = theme.wallTop;
      ctx.lineWidth = 4;
      ctx.beginPath();
      ctx.ellipse(tr.cx, tr.cy, tr.rx, tr.ry, 0, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.restore();
  }

  // Draw rural crop fields before roads
  for (const cf of cropFields) drawCropField(ctx, cf);

  // =========================================================================
  // 3. CRISP V2 PIXEL-ART ROADS & MARKET PLAZAS
  // =========================================================================
  const cobblePat = createPixelAtlasPattern(ctx, pixelGenre, "30-road-x", 36) ?? getLevel4Pattern(ctx, "voronoi_cobble");
  const drawRoadStrokes = (isDirtFilter: boolean) => {
    const subset = roads.filter((r) => Boolean(r.isDirt) === isDirtFilter);
    if (subset.length === 0 && isDirtFilter) return;
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    if (!isDirtFilter) {
      let allPixel = true;
      for (const rd of subset) {
        if (rd.pts.length < 2) continue;
        if (!drawPixelRoadPolyline(ctx, pixelGenre, rd.pts, rd.width)) {
          allPixel = false;
          break;
        }
      }
      if (allPixel) {
        for (const pl of plazas) {
          ctx.fillStyle = theme.roadCurb;
          ctx.beginPath();
          ctx.arc(pl.x, pl.y, pl.r + 3, 0, Math.PI * 2);
          ctx.fill();
          ctx.fillStyle = cobblePat ?? "#aba294";
          ctx.beginPath();
          ctx.arc(pl.x, pl.y, pl.r, 0, Math.PI * 2);
          ctx.fill();
        }
        ctx.restore();
        return;
      }
    }
    // Dirt paths or fallback while atlas loads
    for (const rd of subset) {
      if (rd.pts.length < 2) continue;
      ctx.strokeStyle = isDirtFilter ? "#5b482e" : theme.roadCurb;
      ctx.lineWidth = rd.width + 4;
      ctx.beginPath();
      ctx.moveTo(rd.pts[0][0], rd.pts[0][1]);
      for (let i = 1; i < rd.pts.length; i++) ctx.lineTo(rd.pts[i][0], rd.pts[i][1]);
      ctx.stroke();
    }
    for (const rd of subset) {
      if (rd.pts.length < 2) continue;
      ctx.strokeStyle = isDirtFilter ? "#9e825a" : (cobblePat ?? "#aba294");
      ctx.lineWidth = rd.width;
      ctx.beginPath();
      ctx.moveTo(rd.pts[0][0], rd.pts[0][1]);
      for (let i = 1; i < rd.pts.length; i++) ctx.lineTo(rd.pts[i][0], rd.pts[i][1]);
      ctx.stroke();
    }
    ctx.restore();
  };
  drawRoadStrokes(true);
  drawRoadStrokes(false);

  // Restore clean water channel over any road crossing so seamless bridges sit cleanly above water!
  if (terrainC) {
    // Mask water pixels back cleanly by sampling terrainC only where wDist < 2? Faster: draw bridges directly on top,
    // and for bridges we re-draw water underneath each bridge's span!
    for (const br of bridges) {
      ctx.save();
      ctx.translate(br.cx, br.cy);
      ctx.rotate(br.angle);
      ctx.beginPath();
      ctx.rect(-br.span * 0.42, -br.width * 0.9, br.span * 0.84, br.width * 1.8);
      ctx.clip();
      ctx.rotate(-br.angle);
      ctx.translate(-br.cx, -br.cy);
      ctx.drawImage(terrainC, 0, 0, W, H);
      ctx.restore();
    }
  }

  // =========================================================================
  // 4. QUAY-ANCHORED PIERS + V2 PIXEL-ART BRIDGES
  // =========================================================================
  for (const pier of piers) drawQuayAnchoredPier(ctx, pier, pixelGenre);
  for (const br of bridges) drawSeamlessCobbleBridge(ctx, br, cobblePat, theme, pixelGenre);

  // =========================================================================
  // 5. MORPHOLOGY-AWARE DENSE URBAN BUILDING PLACEMENT (ZERO COLLISIONS!)
  // =========================================================================
  const lotCollides = (lx: number, ly: number, lw: number, lh: number): boolean => {
    const cx = lx + lw * 0.5;
    const cy = ly + lh * 0.5;
    const rad = Math.hypot(lw, lh) * 0.5;
    // Check 5 points of lot against water/quays
    for (const [px, py] of [[cx, cy], [lx, ly], [lx + lw, ly], [lx, ly + lh], [lx + lw, ly + lh]]) {
      if (waterDistFn(px, py) < 16) return true;
    }
    for (const pl of plazas) {
      const rx = clamp(pl.x, lx, lx + lw);
      const ry = clamp(pl.y, ly, ly + lh);
      if (Math.hypot(pl.x - rx, pl.y - ry) < pl.r + 6) return true;
    }
    for (const rd of roads) {
      const clear = rd.width * 0.5 + 4;
      for (const [px, py] of [[cx, cy], [lx + 4, ly + 4], [lx + lw - 4, ly + 4], [lx + 4, ly + lh - 4], [lx + lw - 4, ly + lh - 4]]) {
        if (distToPolyline(px, py, rd.pts) < clear) return true;
      }
    }
    for (const seg of wallSegs) {
      if (distToSegment(cx, cy, seg.x1, seg.y1, seg.x2, seg.y2) < Math.max(lw, lh) * 0.5 + 12) return true;
    }
    for (const tw of towers) {
      if (Math.hypot(cx - tw.x, cy - tw.y) < tw.r + rad + 6) return true;
    }
    for (const cf of cropFields) {
      if (lx + lw > cf.x - 6 && lx < cf.x + cf.w + 6 && ly + lh > cf.y - 6 && ly < cf.y + cf.h + 6) return true;
    }
    for (const o of lots) {
      if (lx + lw > o.x - 6 && lx < o.x + o.w + 6 && ly + lh > o.y - 6 && ly < o.y + o.h + 6) return true;
    }
    if (isBlockedByUserOps(cx, cy, rad, scene.sculptOps)) return true;
    return false;
  };

  // Place 1–2 Hero Civic Dome Halls near the central plaza (except fortress/hillside which have central keeps!)
  if (cityStyle !== "fortress" && cityStyle !== "hillside" && cityStyle !== "crossroads") {
    const heroAnchor = plazas[0] ?? { x: hubX, y: hubY, r: 40 };
    for (let attempt = 0; attempt < 48; attempt++) {
      const ang = (attempt / 48) * Math.PI * 2 + phase;
      const dist = heroAnchor.r + 48 + (attempt % 4) * 18;
      const cw = 92 + Math.round(rng() * 26);
      const ch = 60 + Math.round(rng() * 14);
      const lx = Math.round(heroAnchor.x + Math.cos(ang) * dist - cw * 0.5);
      const ly = Math.round(heroAnchor.y + Math.sin(ang) * dist - ch * 0.5);
      if (lx < 28 || lx + cw > W - 28 || ly < 28 || ly + ch > H - 28) continue;
      if (wallPoly.length > 2 && !pointInPolygon(lx + cw * 0.5, ly + ch * 0.5, wallPoly)) continue;
      if (!lotCollides(lx, ly, cw, ch)) {
        const civicFacing = nearestRoadFacingInfo(lx + cw * 0.5, ly + ch * 0.5, roads, plazas);
        lots.push({
          x: lx,
          y: ly,
          w: cw,
          h: ch,
          kind: "civic",
          orient: "h",
          facing: civicFacing.facing,
          compassDir: civicFacing.compassDir,
        });
        break;
      }
    }
  }

  // Fine candidate packing grid so radial wedges, diagonal blocks & hillside terraces pack richly!
  const targetDensity =
    cityStyle === "metropolitan"
      ? 72
      : cityStyle === "planned_grid" || cityStyle === "canal_city" || cityStyle === "walled_radial"
        ? 54
        : cityStyle === "crossroads"
          ? 16
          : cityStyle === "fortress"
            ? 24
            : 44;

  const stepX = cityStyle === "crossroads" ? 54 : 26;
  const stepY = cityStyle === "crossroads" ? 48 : 24;
  const candidates: Array<[number, number]> = [];
  for (let gy = 26; gy < H - 48; gy += stepY) {
    for (let gx = 26; gx < W - 56; gx += stepX) {
      candidates.push([gx + Math.round((rng() - 0.5) * 10), gy + Math.round((rng() - 0.5) * 10)]);
    }
  }
  // Prioritize lots closer to roads & plazas so urban fabric clusters organically around streets!
  candidates.sort((a, b) => {
    const da = Math.min(...roads.map((r) => distToPolyline(a[0] + 24, a[1] + 20, r.pts)));
    const db = Math.min(...roads.map((r) => distToPolyline(b[0] + 24, b[1] + 20, r.pts)));
    return da - db;
  });

  for (const [gx, gy] of candidates) {
    if (lots.length >= targetDensity) break;
    const isTight = cityStyle === "walled_radial" || cityStyle === "hillside" || cityStyle === "metropolitan";
    const lw = isTight ? 38 + Math.round(rng() * 26) : 46 + Math.round(rng() * 26);
    const lh = isTight ? 34 + Math.round(rng() * 18) : 40 + Math.round(rng() * 18);
    if (gx < 22 || gx + lw > W - 22 || gy < 22 || gy + lh > H - 22) continue;

    const mcx = gx + lw * 0.5;
    const mcy = gy + lh * 0.5;
    // Morphology spatial envelope rules:
    if (cityStyle === "walled_radial" || cityStyle === "fortress") {
      const inside = pointInPolygon(mcx, mcy, wallPoly);
      if (!inside) {
        // Only allow sparse suburban cottages right along outgoing roads in walled_radial (none outside fortress moat!)
        if (cityStyle === "fortress") continue;
        const nearRoad = roads.some((r) => distToPolyline(mcx, mcy, r.pts) < 52);
        if (!nearRoad || rng() > 0.35) continue;
      }
    } else if (cityStyle === "crossroads") {
      const nearRoad = roads.some((r) => distToPolyline(mcx, mcy, r.pts) < 62);
      if (!nearRoad) continue;
    } else if (cityStyle === "hillside") {
      if (Math.hypot((mcx - hubX) / 340, (mcy - hubY) / 250) > 1.0) continue;
    }

    if (!lotCollides(gx, gy, lw, lh)) {
      const { facing, compassDir } = nearestRoadFacingInfo(mcx, mcy, roads, plazas);
      lots.push({
        x: gx,
        y: gy,
        w: lw,
        h: lh,
        kind: "house",
        orient: facing === "east" || facing === "west" ? "v" : "h",
        facing,
        compassDir,
      });
    }
  }

  // Y-sorted 3/4 painter's order for buildings — uses v2 genre pixel sprite atlases!
  const cityBuildingPools: Record<PixelAtlasGenre, Record<"house" | "civic" | "keep", readonly string[]>> = {
    fantasy: {
      house: [
        "f02-cottage", "f06-bakery", "f01-tavern", "f03-blacksmith", "f10-barn",
        "f43-clockmaker-shop", "f45-brewery-malthouse", "f46-butcher-shop", "f47-tailor-weaver",
        "f48-jeweler-vault", "f61-nordic-longhouse", "f62-apothecary-house", "f63-tavern-inn-lwing",
      ],
      civic: [
        "f07-chapel", "f40-guildhall", "f44-scriptorium-library", "f54-grand-cathedral",
        "f60-noble-manor", "f58-covered-market", "f74-town-belltower", "f05-windmill", "f08-watermill",
      ],
      keep:  ["f09-keep", "f57-gatehouse-keep", "f53-lighthouse-keep", "f56-wizard-observatory", "f33-wizard-tower"],
    },
    scifi: {
      house: [
        "05-hab-dome", "06-biodome", "08-outpost", "s29-colony-barrack", "s89-synth-market",
        "s90-cyber-noodle-bar", "s91-capsule-hotel", "s81-exobiology-lab", "s100-stasis-vault", "s101-biodome-alpha",
      ],
      civic: [
        "s80-quantum-core", "s82-terraforming-tower", "s85-mecha-hangar", "s92-magistrate-spire",
        "s93-security-precinct", "s94-holo-cinema", "09-mech-bay", "07-comms-tower", "10-landing-pad",
      ],
      keep:  ["s23-cyber-arcology", "s83-orbital-elevator", "s92-magistrate-spire", "s95-gravity-anchor", "08-outpost"],
    },
    contemporary: {
      house: [
        "05-suburban", "07-cafe", "08-gas-station", "10-warehouse",
        "m70-colonial-house", "m71-craftsman-bungalow", "m72-brick-duplex", "m75-corner-bodega",
        "m83-pharmacy", "m84-coffee-roastery", "m85-pizzeria", "m86-laundromat", "m87-bookstore", "m93-drive-thru-burger",
      ],
      civic: [
        "06-apartment", "09-office", "m20-glass-skyscraper", "m80-modern-library", "m81-city-hall",
        "m82-bank-branch", "m88-hotel-tower", "m89-condo-midrise", "m90-tech-campus", "m94-strip-mall",
      ],
      keep:  ["m20-glass-skyscraper", "m88-hotel-tower", "m81-city-hall", "09-office", "06-apartment"],
    },
    historical: {
      house: [
        "06-townhouse", "h25-brick-tenement", "h75-tea-salon", "h76-millinery-boutique", "h77-watchmaker",
        "h78-printworks-press", "h79-cobblestone-rowhouse", "h80-brownstone", "h84-telegraph-office",
      ],
      civic: [
        "08-station", "h70-grand-train-depot", "h71-clockwork-factory", "h72-victorian-post-office",
        "h73-police-precinct", "h74-firehouse", "h85-natural-history-museum", "h86-university-hall", "h91-customs-house",
      ],
      keep:  ["05-clocktower", "h20-gothic-cathedral", "h86-university-hall", "h70-grand-train-depot", "08-station"],
    },
    postApoc: {
      house: [
        "10-tent", "09-container", "05-bunker", "07-gas-ruin",
        "p31-shipping-shanty", "p77-rusted-diner", "p78-salvage-yard", "p79-gunsmith-shack", "p80-scavenger-hut", "p109-lean-to-shelter",
      ],
      civic: [
        "p74-scrap-townhall", "p75-water-baron-tower", "p76-barter-dome", "p81-radio-bunker",
        "p82-ruined-hospital", "p83-collapsed-mall", "p85-bombed-church", "p86-derelict-factory",
      ],
      keep:  ["p21-scrap-citadel", "p75-water-baron-tower", "p93-barbed-gatehouse", "08-overpass", "06-watchtower", "05-bunker"],
    },
    interiors: {
      house: ["14-table-chairs"],
      civic: ["17-stone-hearth"],
      keep:  ["17-stone-hearth"],
    },
    dungeon: {
      house: ["d58-crates-barrels", "d42-sarcophagus-closed", "d68-necromancer-desk", "d77-oak-coffin-closed"],
      civic: ["d59-statue-gargoyle", "d64-demon-statue", "d65-knight-statue", "d73-lava-forge", "d34-brazier-lit"],
      keep:  ["d124-boss-portal-altar", "d45-boss-altar-arcane", "d61-bone-throne", "d99-ritual-pentagram-dais"],
    },
    cavern: {
      house: ["c47-explorer-tent-tan", "c81-miner-camp", "c50-mining-crates", "c101-miner-workbench"],
      civic: ["c53-cave-shrine", "c104-dwarf-forge-shrine", "c106-cave-altar-crystal", "c75-mine-headframe", "c38-ore-gold"],
      keep:  ["c112-subterranean-lighthouse", "c75-mine-headframe", "c34-mine-timber"],
    },
  };
  const towerSlugByGenre: Record<PixelAtlasGenre, string> = {
    fantasy: "f04-watchtower",
    scifi: "07-comms-tower",
    contemporary: "09-office",
    historical: "05-clocktower",
    postApoc: "06-watchtower",
    interiors: "17-stone-hearth",
    dungeon: "d31-pillar-intact",
    cavern: "c40-cave-column",
  };

  lots.sort((a, b) => a.y + a.h - (b.y + b.h));
  // Pass 1: Ground & doorstep transition decals strictly underneath all buildings
  for (const lot of lots) {
    const sz = Math.max(lot.w, lot.h) * (lot.kind === "keep" ? 1.15 : 1.05);
    const dir = lot.compassDir ?? buildingFacingToCompass(lot.facing);
    drawBuildingTransitionDecals(ctx, pixelGenre, lot.x + lot.w * 0.5, lot.y + lot.h * 0.5, sz, dir);
  }
  // Pass 2: Y-sorted 3/4 buildings with true 8-way directional sprite selection
  for (let i = 0; i < lots.length; i++) {
    const lot = lots[i];
    const pool = cityBuildingPools[pixelGenre][lot.kind];
    const slug = pool[Math.abs(Math.floor(lot.x * 7 + lot.y * 13 + i)) % pool.length];
    const sz = Math.max(lot.w, lot.h) * (lot.kind === "keep" ? 1.15 : 1.05);
    const dir = lot.compassDir ?? buildingFacingToCompass(lot.facing);
    if (!drawPixelAtlasSprite(ctx, pixelGenre, slug, lot.x + lot.w * 0.5, lot.y + lot.h * 0.5, sz, COMPASS_TO_RAD[dir])) {
      drawRimWorldBuilding(ctx, lot, theme, rng, isNightOrDusk);
    }
  }

  // =========================================================================
  // 6. MARKET PLAZAS, FORTIFIED CURTAIN WALLS & CRENELLATED BASTION TOWERS
  // =========================================================================
  for (const pl of plazas) {
    drawMarketPlazaFeatures(ctx, pl.x, pl.y, pl.r, theme, pl.stalls, pixelGenre);
    lampPoints.push([pl.x - pl.r * 0.65, pl.y - pl.r * 0.65], [pl.x + pl.r * 0.65, pl.y + pl.r * 0.65]);
  }
  for (const seg of wallSegs) drawCurtainWallSegment(ctx, seg, theme, pixelGenre);
  for (const tw of towers) {
    if (!drawPixelAtlasSprite(ctx, pixelGenre, towerSlugByGenre[pixelGenre], tw.x, tw.y, tw.r * 2.6)) {
      drawCrenellatedTower(ctx, tw.x, tw.y, tw.r, theme);
    }
  }

  // =========================================================================
  // 7. LUSH GREENBELT & PARK TREES (STRICT ZERO-COLLISION PLACEMENT)
  // =========================================================================
  const treeCandidates: Array<{ x: number; y: number; r: number; kind: "oak" | "autumn" | "pine" }> = [];
  const treeCollides = (tx: number, ty: number, tr: number): boolean => {
    if (waterDistFn(tx, ty) < tr + 14) return true;
    for (const pl of plazas) {
      if (Math.hypot(tx - pl.x, ty - pl.y) < pl.r + tr + 10) return true;
    }
    for (const rd of roads) {
      if (distToPolyline(tx, ty, rd.pts) < rd.width * 0.5 + tr + 6) return true;
    }
    for (const lot of lots) {
      if (tx + tr > lot.x - 5 && tx - tr < lot.x + lot.w + 5 && ty + tr > lot.y - 5 && ty - tr < lot.y + lot.h + 5) return true;
    }
    for (const cf of cropFields) {
      if (tx + tr > cf.x - 4 && tx - tr < cf.x + cf.w + 4 && ty + tr > cf.y - 4 && ty - tr < cf.y + cf.h + 4) return true;
    }
    for (const seg of wallSegs) {
      if (distToSegment(tx, ty, seg.x1, seg.y1, seg.x2, seg.y2) < tr + 12) return true;
    }
    for (const existing of treeCandidates) {
      if (Math.hypot(tx - existing.x, ty - existing.y) < (tr + existing.r) * 0.85) return true;
    }
    if (isBlockedByUserOps(tx, ty, tr, scene.sculptOps)) return true;
    return false;
  };

  const treeAttempts = cityStyle === "crossroads" ? 220 : cityStyle === "metropolitan" ? 90 : 165;
  for (let i = 0; i < treeAttempts; i++) {
    const tx = 22 + rng() * (W - 44);
    const ty = 22 + rng() * (H - 44);
    const tr = 17 + rng() * 14;
    if (!treeCollides(tx, ty, tr)) {
      const roll = rng();
      const kind = cityStyle === "hillside" ? (roll < 0.65 ? "pine" : "oak") : roll < 0.46 ? "oak" : roll < 0.78 ? "autumn" : "pine";
      treeCandidates.push({ x: tx, y: ty, r: tr, kind });
    }
  }
  treeCandidates.sort((a, b) => a.y - b.y);
  for (const tr of treeCandidates) {
    const tSlug =
      tr.kind === "pine"
        ? "41-pine-tree"
        : tr.kind === "autumn" && pixelGenre === "fantasy"
          ? "f17-autumn-oak"
          : "40-oak-tree";
    if (!drawPixelAtlasSprite(ctx, pixelGenre, tSlug, tr.x, tr.y, tr.r * 2.2)) {
      if (tr.kind === "pine") l4PineTree(ctx, tr.x, tr.y, tr.r, false, rng);
      else l4BroadleafTree(ctx, tr.x, tr.y, tr.r, tr.kind, rng, true);
    }
  }

  // Bake author-placed custom city ops BEFORE WebGL2 lighting, atmosphere & vignette
  // so placed houses, roads, walls & trees receive the EXACT same lighting and color grade!
  if (scene.sculptOps?.length) {
    renderBuilderOps2D(ctx, "city", scene.sculptOps, null, {
      sceneCtx: { setting: scene.setting, lighting: scene.lighting, seed: scene.seed },
    });
  }

  // =========================================================================
  // 8. WEBGL2 NORMAL-MAPPED LIGHTING + WARM LANTERNS + DEGREE FRAME
  // =========================================================================
  if (!preview) {
    const lights: PointLight2D[] = [];
    const glLights: WebGL2PointLight[] = [];
    for (const [lx, ly] of lampPoints.slice(0, 10)) {
      lights.push({ x: lx, y: ly, radius: 92, color: theme.isSciFi ? [116, 232, 255] : [255, 198, 112], intensity: 0.85 });
      glLights.push({
        x: lx,
        y: ly,
        z: 38,
        radius: 118,
        color: theme.isSciFi ? [0.32, 0.88, 1.0] : [1.0, 0.72, 0.34],
        intensity: isNightOrDusk ? 1.05 : 0.38,
      });
      l4GlowBloom(ctx, lx, ly, 24, "rgba(255, 224, 146, 0.48)", "rgba(255, 162, 68, 0.18)", "rgba(255, 120, 32, 0)");
    }

    const usedWebGL2 = applyWebGL2LightingPass(ctx, W, H, {
      mood,
      lights: glLights,
      normalCanvas: normalC,
      shadowFloor: 0.42,
    });
    if (!usedWebGL2 && mood !== "day") {
      applyLightingPass2D(ctx, W, H, mood, lights);
    }
    if (isNightOrDusk) {
      drawLevel4Atmosphere(ctx, W, H, mood, lights, seed, theme.isSciFi ? "cyan" : "warm");
    }
    drawAtlasDegreeFrame(ctx, W, H);
    drawMapVignette(ctx, W, H, 0.14);
  }
}
