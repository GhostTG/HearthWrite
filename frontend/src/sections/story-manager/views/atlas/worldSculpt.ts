import type { WorldSimulation } from "./worldSimTypes";

export type SculptBrush = "raise" | "lower" | "smooth" | "water" | "biome";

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
  /** Optional biome ID (0..10) when k === 'biome' */
  b?: number;
}

export const SCULPT_BRUSHES: ReadonlyArray<readonly [SculptBrush, string]> = [
  ["raise", "Raise Land"],
  ["lower", "Lower Sea"],
  ["smooth", "Smooth"],
  ["water", "Lake / River"],
  ["biome", "Paint Biome"],
];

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
  // Compact 3-decimal quantization keeps 150+ strokes well under 12 KB
  const compact = ops.map((op) => {
    const base: SculptOp = {
      k: op.k,
      x: Math.round(op.x * 1000) / 1000,
      y: Math.round(op.y * 1000) / 1000,
      r: Math.round(op.r * 1000) / 1000,
      s: Math.round(op.s * 100) / 100,
    };
    if (typeof op.b === "number") base.b = op.b;
    return base;
  });
  return compact.length ? JSON.stringify(compact) : "";
}

/**
 * Applies non-destructive author sculpting ops onto a cloned copy of the
 * deterministic WorldSimulation typed arrays so cached base simulations
 * remain pure and Undo / Redo / Reset to Seed is instantaneous.
 */
export function applySculptOps(base: WorldSimulation, ops: SculptOp[]): WorldSimulation {
  if (!ops.length) return base;

  const { cols, rows } = base;
  const heights = new Float32Array(base.heights);
  const biome = new Uint8Array(base.biome);
  const lakeMask = new Float32Array(base.lakeMask);
  const riparian = new Float32Array(base.riparian);
  const seaDist = new Float32Array(base.seaDist);

  let touchedCoast = false;

  for (const op of ops) {
    const cx = op.x * cols;
    const cy = op.y * rows;
    const radX = Math.max(2, op.r * cols);
    const radY = Math.max(2, op.r * rows);
    const minX = Math.max(1, Math.floor(cx - radX));
    const maxX = Math.min(cols - 2, Math.ceil(cx + radX));
    const minY = Math.max(1, Math.floor(cy - radY));
    const maxY = Math.min(rows - 2, Math.ceil(cy + radY));
    const strength = Math.max(0.05, Math.min(1, op.s || 0.5));

    if (op.k === "raise" || op.k === "lower") {
      touchedCoast = true;
      const sign = op.k === "raise" ? 1 : -1;
      for (let j = minY; j <= maxY; j++) {
        const dy = (j - cy) / radY;
        const dy2 = dy * dy;
        for (let i = minX; i <= maxX; i++) {
          const dx = (i - cx) / radX;
          const d2 = dx * dx + dy2;
          if (d2 >= 1) continue;
          const falloff = (1 - d2) * (1 - d2);
          const k = j * cols + i;
          const nextH = heights[k] + sign * falloff * 0.24 * strength;
          heights[k] = Math.max(-1, Math.min(1, nextH));
          if (sign > 0 && heights[k] >= 0 && biome[k] === 0) {
            biome[k] = 6; // Freshly raised land defaults to fertile plains
          }
          if (sign > 0) lakeMask[k] = Math.max(0, lakeMask[k] - falloff * 0.6);
        }
      }
    } else if (op.k === "smooth") {
      touchedCoast = true;
      const snap = new Float32Array(heights);
      for (let j = minY; j <= maxY; j++) {
        const dy = (j - cy) / radY;
        for (let i = minX; i <= maxX; i++) {
          const dx = (i - cx) / radX;
          const d2 = dx * dx + dy * dy;
          if (d2 >= 1) continue;
          const falloff = (1 - d2) * 0.65 * strength;
          const k = j * cols + i;
          const avg =
            (snap[k - 1] + snap[k + 1] + snap[k - cols] + snap[k + cols] + snap[k] * 2) / 6;
          heights[k] = snap[k] * (1 - falloff) + avg * falloff;
        }
      }
    } else if (op.k === "water") {
      for (let j = minY; j <= maxY; j++) {
        const dy = (j - cy) / radY;
        for (let i = minX; i <= maxX; i++) {
          const dx = (i - cx) / radX;
          const d2 = dx * dx + dy * dy;
          if (d2 >= 1) continue;
          const k = j * cols + i;
          if (heights[k] < 0) continue;
          const falloff = 1 - d2;
          if (d2 < 0.55) {
            lakeMask[k] = Math.min(1, Math.max(lakeMask[k], (1 - d2 / 0.55) * 0.95));
            heights[k] = Math.max(0.02, heights[k] - falloff * 0.04);
          } else {
            riparian[k] = Math.min(1, Math.max(riparian[k], falloff * 0.8));
          }
        }
      }
    } else if (op.k === "biome" && typeof op.b === "number") {
      const targetBiome = Math.max(0, Math.min(10, op.b));
      for (let j = minY; j <= maxY; j++) {
        const dy = (j - cy) / radY;
        for (let i = minX; i <= maxX; i++) {
          const dx = (i - cx) / radX;
          const d2 = dx * dx + dy * dy;
          if (d2 >= 0.88) continue;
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
    biome,
    lakeMask,
    riparian,
    seaDist,
  };
}
