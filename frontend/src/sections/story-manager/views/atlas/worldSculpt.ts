import { noise2D } from "./engine";
import type { WorldSimulation } from "./worldSimTypes";

import type { StampKind } from "./worldStamps";

export type SculptBrush =
  | "raise" | "lower" | "smooth" | "water" | "biome" | "stamp" | "blank"
  | "city_house" | "city_tower" | "city_road" | "city_park"
  | "fp_room" | "fp_table" | "fp_bed" | "fp_hearth"
  | "cave_carve" | "cave_crystal" | "cave_pool"
  | "orb_planet" | "orb_ringed" | "orb_moon";

export interface SculptOp {
  /** Brush tool kind */
  k: SculptBrush;
  /** Normalized [0..1] X coordinate */
  x: number;
  /** Normalized [0..1] Y coordinate */
  y: number;
  /** Normalized brush radius [0.015..0.14] */
  r: number;
  /** Strength multiplier [0.1..1] */
  s: number;
  /** Optional biome ID (0..10) when k === 'biome' or k === 'raise' (-1 = auto-match) */
  b?: number;
  /** Optional stamp kind when k === 'stamp' */
  st?: StampKind;
}

export const SCULPT_BRUSHES: ReadonlyArray<readonly [SculptBrush, string]> = [
  ["raise", "Raise Land"],
  ["lower", "Lower Sea"],
  ["smooth", "Smooth"],
  ["water", "Lake / River"],
  ["biome", "Paint Biome"],
  ["stamp", "Stamp"],
];

export const BUILDER_BRUSHES_BY_PRESET: Record<string, ReadonlyArray<readonly [SculptBrush, string]>> = {
  world: SCULPT_BRUSHES,
  city: [
    ["city_house", "Place House"],
    ["city_tower", "Place Tower"],
    ["city_road", "Paint Road"],
    ["city_park", "Place Park"],
  ],
  floorplan: [
    ["fp_room", "Add Room"],
    ["fp_table", "Place Table"],
    ["fp_bed", "Place Bed"],
    ["fp_hearth", "Place Hearth"],
  ],
  dungeon: [
    ["cave_carve", "Carve Tunnel"],
    ["cave_crystal", "Place Crystal"],
    ["cave_pool", "Water Pool"],
  ],
  orbital: [
    ["orb_planet", "Add Planet"],
    ["orb_ringed", "Ringed Giant"],
    ["orb_moon", "Add Moon"],
  ],
};

export function hasBlankOp(ops?: SculptOp[]): boolean {
  return Boolean(ops?.some((o) => o.k === "blank"));
}

export const SCULPT_BIOMES: ReadonlyArray<readonly [number, string]> = [
  [6, "Plains"],
  [4, "Forest"],
  [5, "Rainforest"],
  [3, "Taiga"],
  [9, "Desert"],
  [8, "Badlands"],
  [7, "Savanna"],
  [10, "Marsh"],
  [2, "Tundra"],
  [0, "Glacier"],
  [1, "Alpine"],
];

const SCULPT_NOISE = noise2D("hearthwrite-sculpt-fractal-v2");
const SCULPT_DETAIL = noise2D("hearthwrite-sculpt-detail-v2");

/**
 * Samples the terrain biome at normalized (x, y). If the exact point is ocean,
 * searches outward in a small spiral for the nearest existing land biome.
 */
export function sampleBiomeAt(sim: WorldSimulation, x: number, y: number): number {
  const { cols, rows, heights, biome } = sim;
  const cx = Math.max(0, Math.min(cols - 1, Math.round(x * (cols - 1))));
  const cy = Math.max(0, Math.min(rows - 1, Math.round(y * (rows - 1))));
  const centerIdx = cy * cols + cx;
  if (heights[centerIdx] >= 0) return biome[centerIdx];

  // Spiral outward up to ~18% of map width to find nearest land biome
  const maxR = Math.round(cols * 0.18);
  for (let r = 2; r <= maxR; r += 2) {
    const steps = Math.max(8, r * 3);
    for (let s = 0; s < steps; s++) {
      const a = (s / steps) * Math.PI * 2;
      const nx = Math.round(cx + Math.cos(a) * r);
      const ny = Math.round(cy + Math.sin(a) * r);
      if (nx < 0 || nx >= cols || ny < 0 || ny >= rows) continue;
      const k = ny * cols + nx;
      if (heights[k] >= 0) return biome[k];
    }
  }
  return 6; // Fallback to Plains in open deep ocean
}

export function parseSculptOps(raw: string | undefined): SculptOp[] {
  if (!raw) return [];
  try {
    const parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return parsed.filter(
      (op): op is SculptOp =>
        op &&
        typeof op === "object" &&
        typeof op.k === "string" &&
        typeof op.x === "number" &&
        typeof op.y === "number" &&
        typeof op.r === "number",
    );
  } catch {
    return [];
  }
}

export function serializeSculptOps(ops: SculptOp[]): string {
  const compact = ops.map((op) => {
    const base: SculptOp = {
      k: op.k,
      x: Math.round(op.x * 1000) / 1000,
      y: Math.round(op.y * 1000) / 1000,
      r: Math.round(op.r * 1000) / 1000,
      s: Math.round(op.s * 100) / 100,
    };
    if (typeof op.b === "number") base.b = op.b;
    if (typeof op.st === "string") base.st = op.st;
    return base;
  });
  return compact.length ? JSON.stringify(compact) : "";
}

/**
 * Applies non-destructive author sculpting ops onto a cloned copy of the
 * deterministic WorldSimulation typed arrays with fractal-feathered native
 * brush edges, terrain-matched raising, and true multi-pass smoothing.
 */
export function applySculptOps(base: WorldSimulation, ops: SculptOp[]): WorldSimulation {
  if (!ops.length) return base;

  const { cols, rows } = base;
  const heights = new Float32Array(base.heights);
  const ridges = new Float32Array(base.ridges);
  const biome = new Uint8Array(base.biome);
  const lakeMask = new Float32Array(base.lakeMask);
  const riparian = new Float32Array(base.riparian);
  const seaDist = new Float32Array(base.seaDist);

  let touchedCoast = false;

  for (const op of ops) {
    if (op.k === "blank") {
      heights.fill(-0.35);
      ridges.fill(0);
      lakeMask.fill(0);
      riparian.fill(0);
      touchedCoast = true;
      continue;
    }
    const cx = op.x * cols;
    const cy = op.y * rows;
    const radX = Math.max(2.5, op.r * cols);
    const radY = Math.max(2.5, op.r * rows);
    const padX = Math.ceil(radX * 1.32);
    const padY = Math.ceil(radY * 1.32);
    const minX = Math.max(1, Math.floor(cx - padX));
    const maxX = Math.min(cols - 2, Math.ceil(cx + padX));
    const minY = Math.max(1, Math.floor(cy - padY));
    const maxY = Math.min(rows - 2, Math.ceil(cy + padY));
    const strength = Math.max(0.05, Math.min(1, op.s || 0.6));

    if (op.k === "raise" || op.k === "lower") {
      touchedCoast = true;
      const sign = op.k === "raise" ? 1 : -1;
      // Resolve target biome for Raise Land (explicit picked biome or auto-matched nearest land)
      const targetBiome =
        sign > 0
          ? typeof op.b === "number" && op.b >= 0
            ? Math.max(0, Math.min(10, op.b))
            : sampleBiomeAt({ ...base, heights, biome }, op.x, op.y)
          : -1;

      for (let j = minY; j <= maxY; j++) {
        const ny = j / rows;
        const dy = (j - cy) / radY;
        for (let i = minX; i <= maxX; i++) {
          const nx = i / cols;
          const dx = (i - cx) / radX;
          const d = Math.hypot(dx, dy);
          if (d >= 1.32) continue;

          // Fractal edge warp so sculpted coastlines & hills look 100% native!
          const nEdge =
            SCULPT_NOISE(nx * 14 + 1.3, ny * 14 + 4.7, 3) * 0.34 +
            SCULPT_DETAIL(nx * 32 + 7.1, ny * 32 + 2.9, 2) * 0.14;
          const warpedD = Math.max(0, d + nEdge * (0.45 + d * 0.55));
          if (warpedD >= 1) continue;

          const falloff = Math.pow(1 - warpedD * warpedD, 1.8);
          const k = j * cols + i;
          const wasSea = heights[k] < 0;
          const ridgeBoost = 1 + SCULPT_DETAIL(nx * 24 + 3.1, ny * 24 + 8.4, 2) * 0.35;
          const nextH = heights[k] + sign * falloff * 0.28 * strength * ridgeBoost;
          heights[k] = Math.max(-1, Math.min(1, nextH));

          if (sign > 0 && heights[k] >= 0) {
            if (wasSea || (typeof op.b === "number" && op.b >= 0 && falloff > 0.28)) {
              biome[k] = targetBiome;
            }
            lakeMask[k] = Math.max(0, lakeMask[k] - falloff * 0.75);
          } else if (sign < 0 && heights[k] < 0) {
            lakeMask[k] = 0;
          }
        }
      }
    } else if (op.k === "smooth") {
      touchedCoast = true;
      // 4-pass neighborhood Gaussian blur over the local bounding box so Smooth visibly works!
      const bw = maxX - minX + 1;
      const bh = maxY - minY + 1;
      const bufH = new Float32Array(bw * bh);
      const bufR = new Float32Array(bw * bh);

      for (let pass = 0; pass < 4; pass++) {
        for (let j = minY; j <= maxY; j++) {
          const dy = (j - cy) / radY;
          for (let i = minX; i <= maxX; i++) {
            const dx = (i - cx) / radX;
            const d2 = dx * dx + dy * dy;
            const bi = (j - minY) * bw + (i - minX);
            const k = j * cols + i;
            if (d2 >= 1) {
              bufH[bi] = heights[k];
              bufR[bi] = ridges[k];
              continue;
            }
            const falloff = (1 - d2) * 0.88 * strength;
            // 9-neighbor weighted Gaussian kernel
            const avgH =
              (heights[k] * 4 +
                (heights[k - 1] + heights[k + 1] + heights[k - cols] + heights[k + cols]) * 2 +
                (heights[k - cols - 1] + heights[k - cols + 1] + heights[k + cols - 1] + heights[k + cols + 1])) /
              16;
            const avgR =
              (ridges[k] * 4 +
                (ridges[k - 1] + ridges[k + 1] + ridges[k - cols] + ridges[k + cols]) * 2 +
                (ridges[k - cols - 1] + ridges[k - cols + 1] + ridges[k + cols - 1] + ridges[k + cols + 1])) /
              16;
            bufH[bi] = heights[k] * (1 - falloff) + avgH * falloff;
            bufR[bi] = ridges[k] * (1 - falloff) + avgR * falloff * 0.82;
          }
        }
        for (let j = minY; j <= maxY; j++) {
          for (let i = minX; i <= maxX; i++) {
            const bi = (j - minY) * bw + (i - minX);
            const k = j * cols + i;
            heights[k] = bufH[bi];
            ridges[k] = bufR[bi];
          }
        }
      }
    } else if (op.k === "water") {
      const isFineRiver = op.r <= 0.024;
      const wRadX = Math.max(1.2, op.r * cols);
      const wRadY = Math.max(1.2, op.r * rows);
      const wMinX = Math.max(1, Math.floor(cx - wRadX * 1.3));
      const wMaxX = Math.min(cols - 2, Math.ceil(cx + wRadX * 1.3));
      const wMinY = Math.max(1, Math.floor(cy - wRadY * 1.3));
      const wMaxY = Math.min(rows - 2, Math.ceil(cy + wRadY * 1.3));
      for (let j = wMinY; j <= wMaxY; j++) {
        const ny = j / rows;
        const dy = (j - cy) / wRadY;
        for (let i = wMinX; i <= wMaxX; i++) {
          const nx = i / cols;
          const dx = (i - cx) / wRadX;
          const d = Math.hypot(dx, dy);
          if (d >= 1.25) continue;
          const nEdge = isFineRiver ? 0 : SCULPT_NOISE(nx * 18 + 5.2, ny * 18 + 1.9, 3) * 0.30;
          const wd = Math.max(0, d + nEdge * 0.7);
          if (wd >= 1) continue;
          const k = j * cols + i;
          if (heights[k] < 0) continue;
          const falloff = 1 - wd * wd;
          const waterCutoff = isFineRiver ? 0.88 : 0.72;
          if (wd < waterCutoff) {
            lakeMask[k] = Math.min(1, Math.max(lakeMask[k], (1 - wd / waterCutoff) * 0.98));
            heights[k] = Math.max(0.02, heights[k] - falloff * 0.04);
          } else {
            riparian[k] = Math.min(1, Math.max(riparian[k], falloff * 0.85));
          }
        }
      }
    } else if (op.k === "biome" && typeof op.b === "number") {
      const targetBiome = Math.max(0, Math.min(10, op.b));
      for (let j = minY; j <= maxY; j++) {
        const ny = j / rows;
        const dy = (j - cy) / radY;
        for (let i = minX; i <= maxX; i++) {
          const nx = i / cols;
          const dx = (i - cx) / radX;
          const d = Math.hypot(dx, dy);
          if (d >= 1.25) continue;
          // Feathered organic biome border instead of a sharp painted circle!
          const nEdge = SCULPT_NOISE(nx * 16 + 2.4, ny * 16 + 6.8, 3) * 0.36;
          if (d + nEdge >= 0.92) continue;
          const k = j * cols + i;
          if (heights[k] >= 0) {
            biome[k] = targetBiome;
          }
        }
      }
    }
  }

  // Recompute fast Chamfer seaDist when coastlines moved so bathymetry rings hug sculpted islands!
  if (touchedCoast) {
    const count = cols * rows;
    for (let k = 0; k < count; k++) seaDist[k] = heights[k] >= 0 ? 0 : 9999;
    for (let j = 1; j < rows - 1; j++) {
      for (let i = 1; i < cols - 1; i++) {
        const k = j * cols + i;
        if (seaDist[k] === 0) continue;
        seaDist[k] = Math.min(seaDist[k], seaDist[k - 1] + 1, seaDist[k - cols] + 1, seaDist[k - cols - 1] + 1.41);
      }
    }
    for (let j = rows - 2; j >= 1; j--) {
      for (let i = cols - 2; i >= 1; i--) {
        const k = j * cols + i;
        if (seaDist[k] === 0) continue;
        seaDist[k] = Math.min(seaDist[k], seaDist[k + 1] + 1, seaDist[k + cols] + 1, seaDist[k + cols + 1] + 1.41);
      }
    }
  }

  return {
    ...base,
    heights,
    ridges,
    biome,
    lakeMask,
    riparian,
    seaDist,
  };
}

/**
 * Snaps a normalized percentage vertex [0..100, 0..100] to the closest natural
 * geographic boundary (coastline, river channel, or alpine ridge) within maxSearchPct.
 */
export function snapVertexToGeography(
  sim: WorldSimulation,
  xPct: number,
  yPct: number,
  maxSearchPct = 4.5,
): [number, number] {
  const { cols, rows, heights, riverMask, ridges } = sim;
  const cx = Math.max(1, Math.min(cols - 2, Math.round((xPct / 100) * (cols - 1))));
  const cy = Math.max(1, Math.min(rows - 2, Math.round((yPct / 100) * (rows - 1))));
  const maxR = Math.max(3, Math.round((maxSearchPct / 100) * cols));

  let bestDist = Infinity;
  let bestX = xPct;
  let bestY = yPct;

  for (let dy = -maxR; dy <= maxR; dy++) {
    const ny = cy + dy;
    if (ny < 1 || ny >= rows - 1) continue;
    for (let dx = -maxR; dx <= maxR; dx++) {
      const nx = cx + dx;
      if (nx < 1 || nx >= cols - 1) continue;
      const dist = Math.hypot(dx, dy);
      if (dist > maxR || dist >= bestDist) continue;
      const k = ny * cols + nx;
      const h = heights[k];
      const isCoast =
        h >= 0 &&
        (heights[k - 1] < 0 || heights[k + 1] < 0 || heights[k - cols] < 0 || heights[k + cols] < 0);
      const isRiver = h >= 0 && riverMask[k] > 0.25;
      const isRidge = h > 0.56 && ridges[k] > 0.54;
      if (isCoast || isRiver || isRidge) {
        bestDist = dist;
        bestX = Math.round(((nx / (cols - 1)) * 100) * 100) / 100;
        bestY = Math.round(((ny / (rows - 1)) * 100) * 100) / 100;
      }
    }
  }
  return [bestX, bestY];
}
