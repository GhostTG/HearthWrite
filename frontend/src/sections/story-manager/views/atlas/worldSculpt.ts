import { noise2D } from "./engine";
import type { CapitalSite, WorldSimulation } from "./worldSimTypes";
import { parseSculptOps, type SculptBrush, type SculptOp } from "./sculptParse";

export { parseSculptOps, type SculptBrush, type SculptOp };

export type BuilderToolMode = "asset" | "path" | "area" | "room";

export interface BuilderToolDef {
  id: SculptBrush;
  label: string;
  mode: BuilderToolMode;
  category: string;
  defaultRadius: number;
  rotatable?: boolean;
}

export const BUILDER_TOOLS_BY_PRESET: Record<string, ReadonlyArray<BuilderToolDef>> = {
  world: [
    { id: "raise", label: "Raise Land", mode: "area", category: "Terrain", defaultRadius: 0.055 },
    { id: "lower", label: "Lower Sea", mode: "area", category: "Terrain", defaultRadius: 0.055 },
    { id: "smooth", label: "Smooth", mode: "area", category: "Terrain", defaultRadius: 0.055 },
    { id: "biome", label: "Paint Biome", mode: "area", category: "Terrain", defaultRadius: 0.055 },
    { id: "water", label: "River / Lake", mode: "path", category: "Paths", defaultRadius: 0.014 },
    { id: "world_road", label: "Trade Road", mode: "path", category: "Paths", defaultRadius: 0.010 },
    { id: "stamp", label: "Map Stamp", mode: "asset", category: "Assets", defaultRadius: 0.048, rotatable: false },
  ],
  city: [
    { id: "city_road", label: "Cobble Road", mode: "path", category: "Paths", defaultRadius: 0.022 },
    { id: "city_dirt_road", label: "Dirt Path", mode: "path", category: "Paths", defaultRadius: 0.016 },
    { id: "city_wall", label: "City Wall", mode: "path", category: "Paths", defaultRadius: 0.018 },
    { id: "city_canal", label: "Canal / River", mode: "path", category: "Paths", defaultRadius: 0.030 },
    { id: "city_park", label: "Park / Green", mode: "area", category: "Areas", defaultRadius: 0.048 },
    { id: "city_plaza", label: "Paved Plaza", mode: "room", category: "Areas", defaultRadius: 0.055 },
    { id: "city_house", label: "House", mode: "asset", category: "Buildings", defaultRadius: 0.046, rotatable: true },
    { id: "city_manor", label: "Manor / Hall", mode: "asset", category: "Buildings", defaultRadius: 0.068, rotatable: true },
    { id: "city_tower", label: "Watchtower", mode: "asset", category: "Buildings", defaultRadius: 0.042, rotatable: false },
    { id: "city_keep", label: "Keep / Citadel", mode: "asset", category: "Buildings", defaultRadius: 0.080, rotatable: true },
    { id: "city_gate", label: "Gatehouse", mode: "asset", category: "Buildings", defaultRadius: 0.054, rotatable: true },
    { id: "city_mill", label: "Mill / Spire", mode: "asset", category: "Buildings", defaultRadius: 0.048, rotatable: true },
    { id: "city_fountain", label: "Fountain / Plaza", mode: "asset", category: "Landmarks", defaultRadius: 0.052, rotatable: false },
    { id: "city_monument", label: "Arch / Monument", mode: "asset", category: "Landmarks", defaultRadius: 0.050, rotatable: true },
    { id: "city_lighthouse", label: "Lighthouse / Tower", mode: "asset", category: "Landmarks", defaultRadius: 0.046, rotatable: false },
    { id: "city_fort", label: "Battery / Turret", mode: "asset", category: "Landmarks", defaultRadius: 0.048, rotatable: true },
    { id: "city_bridge", label: "Stone Bridge", mode: "asset", category: "Infrastructure", defaultRadius: 0.058, rotatable: true },
    { id: "city_market", label: "Market Stall", mode: "asset", category: "Infrastructure", defaultRadius: 0.044, rotatable: true },
    { id: "city_dock", label: "Dock / Pier", mode: "asset", category: "Infrastructure", defaultRadius: 0.062, rotatable: true },
    { id: "city_depot", label: "Depot / Stables", mode: "asset", category: "Infrastructure", defaultRadius: 0.054, rotatable: true },
    { id: "city_tree", label: "Tree / Grove", mode: "asset", category: "Nature", defaultRadius: 0.036, rotatable: false },
    { id: "city_garden", label: "Garden / Pool", mode: "asset", category: "Nature", defaultRadius: 0.048, rotatable: false },
  ],
  floorplan: [
    { id: "fp_room", label: "Room", mode: "room", category: "Structure", defaultRadius: 0.065 },
    { id: "fp_corridor", label: "Corridor", mode: "path", category: "Structure", defaultRadius: 0.032 },
    { id: "fp_wall", label: "Wall", mode: "path", category: "Structure", defaultRadius: 0.010 },
    { id: "fp_door", label: "Doorway", mode: "asset", category: "Architecture", defaultRadius: 0.034, rotatable: true },
    { id: "fp_stairs", label: "Stairs", mode: "asset", category: "Architecture", defaultRadius: 0.048, rotatable: true },
    { id: "fp_spiral", label: "Spiral Stair", mode: "asset", category: "Architecture", defaultRadius: 0.040, rotatable: false },
    { id: "fp_pillar", label: "Pillar", mode: "asset", category: "Architecture", defaultRadius: 0.024, rotatable: false },
    { id: "fp_table", label: "Table", mode: "asset", category: "Furnishings", defaultRadius: 0.040, rotatable: true },
    { id: "fp_bed", label: "Bed", mode: "asset", category: "Furnishings", defaultRadius: 0.042, rotatable: true },
    { id: "fp_hearth", label: "Hearth", mode: "asset", category: "Furnishings", defaultRadius: 0.042, rotatable: true },
    { id: "fp_rug", label: "Rug / Carpet", mode: "asset", category: "Furnishings", defaultRadius: 0.064, rotatable: true },
    { id: "fp_chest", label: "Chest / Crate", mode: "asset", category: "Furnishings", defaultRadius: 0.028, rotatable: true },
    { id: "fp_throne", label: "Throne / Dais", mode: "asset", category: "Furnishings", defaultRadius: 0.048, rotatable: true },
    { id: "fp_alchemy", label: "Workbench / Desk", mode: "asset", category: "Furnishings", defaultRadius: 0.040, rotatable: true },
    { id: "fp_bookshelf", label: "Bookshelf / Rack", mode: "asset", category: "Furnishings", defaultRadius: 0.038, rotatable: true },
    { id: "fp_weapons", label: "Weapon Rack", mode: "asset", category: "Decor", defaultRadius: 0.034, rotatable: true },
    { id: "fp_harp", label: "Stage / Lounge", mode: "asset", category: "Decor", defaultRadius: 0.042, rotatable: true },
  ],
  dungeon: [
    { id: "cave_carve", label: "Carve Tunnel", mode: "path", category: "Caverns", defaultRadius: 0.036 },
    { id: "cave_chamber", label: "Cavern Room", mode: "area", category: "Caverns", defaultRadius: 0.068 },
    { id: "cave_pool", label: "Water Pool", mode: "area", category: "Hazards", defaultRadius: 0.048 },
    { id: "cave_lava", label: "Lava / Chasm", mode: "path", category: "Hazards", defaultRadius: 0.028 },
    { id: "cave_crystal", label: "Crystal / Rock", mode: "asset", category: "Props", defaultRadius: 0.032, rotatable: true },
    { id: "cave_torch", label: "Torch / Brazier", mode: "asset", category: "Props", defaultRadius: 0.030, rotatable: false },
    { id: "cave_bridge", label: "Plank Bridge", mode: "asset", category: "Props", defaultRadius: 0.056, rotatable: true },
    { id: "cave_rope_bridge", label: "Rope Bridge", mode: "asset", category: "Props", defaultRadius: 0.058, rotatable: true },
    { id: "cave_pillar", label: "Stalagmite", mode: "asset", category: "Props", defaultRadius: 0.030, rotatable: false },
    { id: "cave_door", label: "Portcullis", mode: "asset", category: "Props", defaultRadius: 0.040, rotatable: true },
    { id: "cave_tree", label: "Trees & Groves", mode: "asset", category: "Nature", defaultRadius: 0.040, rotatable: false },
    { id: "cave_mushroom", label: "Fairy Ring", mode: "asset", category: "Nature", defaultRadius: 0.036, rotatable: false },
    { id: "cave_waterfall", label: "Waterfall / Pool", mode: "asset", category: "Nature", defaultRadius: 0.048, rotatable: true },
    { id: "cave_geyser", label: "Geyser Vent", mode: "asset", category: "Nature", defaultRadius: 0.036, rotatable: false },
    { id: "cave_camp", label: "Camp / Tent", mode: "asset", category: "Landmarks", defaultRadius: 0.042, rotatable: true },
    { id: "cave_cairn", label: "Cairn / Waystone", mode: "asset", category: "Landmarks", defaultRadius: 0.036, rotatable: false },
    { id: "cave_ruins", label: "Ancient Ruins", mode: "asset", category: "Landmarks", defaultRadius: 0.046, rotatable: true },
  ],
  orbital: [
    { id: "orb_lane", label: "Jump Lane", mode: "path", category: "Routes", defaultRadius: 0.012 },
    { id: "orb_nebula", label: "Nebula Cloud", mode: "area", category: "Clouds", defaultRadius: 0.085 },
    { id: "orb_belt", label: "Asteroid Belt", mode: "path", category: "Routes", defaultRadius: 0.022 },
    { id: "orb_star", label: "Star / Sun", mode: "asset", category: "Bodies", defaultRadius: 0.052, rotatable: false },
    { id: "orb_pulsar", label: "Pulsar / Binary", mode: "asset", category: "Bodies", defaultRadius: 0.046, rotatable: true },
    { id: "orb_planet", label: "Planet", mode: "asset", category: "Bodies", defaultRadius: 0.038, rotatable: false },
    { id: "orb_ringed", label: "Ringed Giant", mode: "asset", category: "Bodies", defaultRadius: 0.050, rotatable: true },
    { id: "orb_moon", label: "Moon", mode: "asset", category: "Bodies", defaultRadius: 0.022, rotatable: false },
    { id: "orb_blackhole", label: "Black Hole", mode: "asset", category: "Deep Space", defaultRadius: 0.048, rotatable: false },
    { id: "orb_wormhole", label: "Wormhole", mode: "asset", category: "Deep Space", defaultRadius: 0.042, rotatable: false },
    { id: "orb_comet", label: "Comet", mode: "asset", category: "Deep Space", defaultRadius: 0.036, rotatable: true },
    { id: "orb_station", label: "Station", mode: "asset", category: "Infrastructure", defaultRadius: 0.034, rotatable: true },
    { id: "orb_warpgate", label: "Warp Gate", mode: "asset", category: "Infrastructure", defaultRadius: 0.040, rotatable: true },
    { id: "orb_shipyard", label: "Orbital Shipyard", mode: "asset", category: "Infrastructure", defaultRadius: 0.044, rotatable: true },
  ],
  planet: [
    { id: "orb_lane", label: "Orbital Corridor", mode: "path", category: "Routes", defaultRadius: 0.012 },
    { id: "orb_nebula", label: "Atmospheric Storm", mode: "area", category: "Clouds", defaultRadius: 0.072 },
    { id: "orb_belt", label: "Debris / Ring Arc", mode: "path", category: "Routes", defaultRadius: 0.018 },
    { id: "orb_station", label: "Orbital Station", mode: "asset", category: "Infrastructure", defaultRadius: 0.032, rotatable: true },
    { id: "orb_warpgate", label: "Jump Beacon", mode: "asset", category: "Infrastructure", defaultRadius: 0.036, rotatable: true },
    { id: "orb_shipyard", label: "Drydock Ring", mode: "asset", category: "Infrastructure", defaultRadius: 0.040, rotatable: true },
    { id: "orb_moon", label: "Moon", mode: "asset", category: "Satellites", defaultRadius: 0.028, rotatable: false },
    { id: "orb_comet", label: "Comet / Probe", mode: "asset", category: "Satellites", defaultRadius: 0.030, rotatable: true },
  ],
};

export const SCULPT_BRUSHES: ReadonlyArray<readonly [SculptBrush, string]> =
  BUILDER_TOOLS_BY_PRESET.world.map((t) => [t.id, t.label] as const);

export const BUILDER_BRUSHES_BY_PRESET: Record<string, ReadonlyArray<readonly [SculptBrush, string]>> =
  Object.fromEntries(
    Object.entries(BUILDER_TOOLS_BY_PRESET).map(([k, list]) => [k, list.map((t) => [t.id, t.label] as const)]),
  );

export function getBuilderToolDef(preset: string, brushId: SculptBrush): BuilderToolDef {
  const list = BUILDER_TOOLS_BY_PRESET[preset] ?? BUILDER_TOOLS_BY_PRESET.world;
  const direct = list.find((t) => t.id === brushId);
  if (direct) return direct;
  for (const tools of Object.values(BUILDER_TOOLS_BY_PRESET)) {
    const cross = tools.find((t) => t.id === brushId);
    if (cross) return cross;
  }
  return list[0];
}

let _opSeq = 1;
export function nextOpId(prefix = "op"): string {
  _opSeq += 1;
  return `${prefix}_${Date.now().toString(36)}_${_opSeq.toString(36)}`;
}

export const MAX_SCULPT_HISTORY = 50;

export interface SculptHistory { past: SculptOp[][]; present: SculptOp[]; future: SculptOp[][]; }

const capHistory = (stack: SculptOp[][]): SculptOp[][] =>
  stack.length > MAX_SCULPT_HISTORY ? stack.slice(stack.length - MAX_SCULPT_HISTORY) : stack;

export function createSculptHistory(initial: SculptOp[] = []): SculptHistory {
  return { past: [], present: initial, future: [] };
}

export function pushSculptSnapshot(history: SculptHistory, next: SculptOp[], priorOverride?: SculptOp[]): SculptHistory {
  return { past: capHistory([...history.past, priorOverride ?? history.present]), present: next, future: [] };
}

export function undoSculptHistory(history: SculptHistory): SculptHistory {
  if (!history.past.length) return history;
  return {
    past: history.past.slice(0, -1),
    present: history.past[history.past.length - 1],
    future: capHistory([...history.future, history.present]),
  };
}

export function redoSculptHistory(history: SculptHistory): SculptHistory {
  if (!history.future.length) return history;
  return {
    past: capHistory([...history.past, history.present]),
    present: history.future[history.future.length - 1],
    future: history.future.slice(0, -1),
  };
}

export function undoLastSculptGroup(ops: SculptOp[]): SculptOp[] {
  if (!ops.length) return ops;
  const last = ops[ops.length - 1];
  if (!last.gid) return ops.slice(0, -1);
  let i = ops.length - 1;
  while (i >= 0 && ops[i].gid === last.gid) i--;
  return ops.slice(0, i + 1);
}

function distToSegment(px: number, py: number, ax: number, ay: number, bx: number, by: number): number {
  const dx = bx - ax;
  const dy = by - ay;
  const len2 = dx * dx + dy * dy;
  if (len2 <= 1e-9) return Math.hypot(px - ax, py - ay);
  const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / len2));
  return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

export function resamplePath(pts: Array<[number, number]>, minStep = 0.008): Array<[number, number]> {
  if (pts.length <= 2) return pts.slice();
  const out: Array<[number, number]> = [pts[0]];
  for (let i = 1; i < pts.length; i++) {
    const prev = out[out.length - 1];
    if (Math.hypot(pts[i][0] - prev[0], pts[i][1] - prev[1]) >= minStep) out.push(pts[i]);
  }
  const last = pts[pts.length - 1];
  if (Math.hypot(last[0] - out[out.length - 1][0], last[1] - out[out.length - 1][1]) > 1e-4) out.push(last);
  return out;
}

const HIT_UNDERLAY_KINDS = new Set<SculptBrush>([
  "city_park", "city_plaza", "fp_room", "fp_rug",
  "cave_chamber", "cave_pool", "orb_nebula",
  "raise", "lower", "smooth", "biome",
]);

const HIT_RECT_ASPECT: Partial<Record<SculptBrush, [number, number]>> = {
  city_house: [0.78, 0.56], city_manor: [1.10, 0.72], city_keep: [0.96, 0.84],
  city_gate: [0.84, 0.42], city_bridge: [0.96, 0.42], city_market: [0.72, 0.44],
  city_dock: [1.10, 0.34], fp_stairs: [0.75, 0.95], fp_bed: [0.64, 0.88],
  fp_hearth: [0.70, 0.46], fp_chest: [0.52, 0.36], fp_door: [0.72, 0.55],
  cave_bridge: [0.96, 0.38], cave_door: [0.72, 0.35],
};

/**
 * Precision priority-tiered hit-test (Foreground Assets → Paths/Walls → Underlays/Rooms).
 * Uses exact rotated bounding boxes in aspect-corrected space and picks the closest match,
 * scaling tolerance inversely with zoom so zoomed-in selection is razor-sharp.
 */
export function hitTestSculptOp(ops: SculptOp[], nx: number, ny: number, zoomScale = 1): number {
  const pad = 0.0045 / Math.max(1, zoomScale);
  const aspectY = 600 / 960; // H / W (0.625)

  // Tier 1: Foreground 1-click assets (exact rotated box or exact radius, pick closest center)
  let bestAssetIdx = -1;
  let bestAssetDist = Infinity;
  for (let i = ops.length - 1; i >= 0; i--) {
    const op = ops[i];
    if (op.k === "blank" || op.k === "clear_zone" || HIT_UNDERLAY_KINDS.has(op.k)) continue;
    if (op.pts && op.pts.length >= 2) continue;
    if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) continue;

    // Convert delta to uniform X-normalized units so circles & rotated boxes match visual pixels
    const dx = nx - op.x;
    const dy = (ny - op.y) * aspectY;
    const rectAspect = HIT_RECT_ASPECT[op.k];
    const baseR = Math.max(0.012, op.r);

    if (rectAspect) {
      const rotRad = -(((op.rot || 0) * Math.PI) / 180);
      const cos = Math.cos(rotRad);
      const sin = Math.sin(rotRad);
      const lx = dx * cos - dy * sin;
      const ly = dx * sin + dy * cos;
      if (Math.abs(lx) <= baseR * rectAspect[0] * 0.5 + pad && Math.abs(ly) <= baseR * rectAspect[1] * 0.5 + pad) {
        const dist = Math.hypot(dx, dy);
        if (dist < bestAssetDist) { bestAssetDist = dist; bestAssetIdx = i; }
      }
    } else {
      const rad = Math.max(0.012, baseR * 0.42) + pad;
      const dist = Math.hypot(dx, dy);
      if (dist <= rad && dist < bestAssetDist) { bestAssetDist = dist; bestAssetIdx = i; }
    }
  }
  if (bestAssetIdx >= 0) return bestAssetIdx;

  // Tier 2: Continuous spline paths & walls (exact half-width, pick closest segment)
  let bestPathIdx = -1;
  let bestPathDist = Infinity;
  for (let i = ops.length - 1; i >= 0; i--) {
    const op = ops[i];
    if (!op.pts || op.pts.length < 2) continue;
    const thresh = Math.max(0.008, op.r * 0.46) + pad;
    for (let j = 1; j < op.pts.length; j++) {
      const d = distToSegment(nx, ny * aspectY, op.pts[j - 1][0], op.pts[j - 1][1] * aspectY, op.pts[j][0], op.pts[j][1] * aspectY);
      if (d <= thresh && d < bestPathDist) { bestPathDist = d; bestPathIdx = i; }
    }
  }
  if (bestPathIdx >= 0) return bestPathIdx;

  // Tier 3: Underlays / rooms / plazas / areas (topmost containing hit)
  for (let i = ops.length - 1; i >= 0; i--) {
    const op = ops[i];
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
      if (Math.abs(nx - op.x) <= op.w * 0.5 + pad && Math.abs(ny - op.y) <= op.h * 0.5 + pad) return i;
      continue;
    }
    if (HIT_UNDERLAY_KINDS.has(op.k) && Math.hypot(nx - op.x, (ny - op.y) * aspectY) <= Math.max(0.018, op.r * 0.65) + pad) {
      return i;
    }
  }
  return -1;
}

export function hasBlankOp(ops?: SculptOp[]): boolean {
  return Boolean(ops?.some((o) => o.k === "blank"));
}

export const SCULPT_BIOMES: ReadonlyArray<readonly [number, string]> = [
  [6, "Plains"], [4, "Forest"], [5, "Rainforest"], [3, "Taiga"],
  [9, "Desert"], [8, "Badlands"], [7, "Savanna"], [10, "Marsh"],
  [2, "Tundra"], [0, "Glacier"], [1, "Alpine"],
];

const SCULPT_NOISE = noise2D("hearthwrite-sculpt-fractal-v2");
const SCULPT_DETAIL = noise2D("hearthwrite-sculpt-detail-v2");

function spiralSearchLand(
  cols: number,
  rows: number,
  heights: Float32Array,
  x: number,
  y: number,
  maxRatio: number,
  accept: (k: number) => boolean,
): number {
  const cx = Math.max(0, Math.min(cols - 1, Math.round(x * (cols - 1))));
  const cy = Math.max(0, Math.min(rows - 1, Math.round(y * (rows - 1))));
  const cIdx = cy * cols + cx;
  if (heights[cIdx] >= 0 && accept(cIdx)) return cIdx;

  const maxR = Math.round(cols * maxRatio);
  for (let r = 2; r <= maxR; r += 2) {
    const steps = Math.max(8, r * 3);
    for (let s = 0; s < steps; s++) {
      const a = (s / steps) * Math.PI * 2;
      const nx = Math.round(cx + Math.cos(a) * r);
      const ny = Math.round(cy + Math.sin(a) * r);
      if (nx < 0 || nx >= cols || ny < 0 || ny >= rows) continue;
      const k = ny * cols + nx;
      if (heights[k] >= 0 && accept(k)) return k;
    }
  }
  return -1;
}

/**
 * Samples the terrain biome at normalized (x, y). If the exact point is ocean,
 * searches outward in a small spiral for the nearest existing land biome.
 */
export function sampleBiomeAt(sim: WorldSimulation, x: number, y: number): number {
  const k = spiralSearchLand(sim.cols, sim.rows, sim.heights, x, y, 0.18, () => true);
  return k >= 0 ? sim.biome[k] : 6;
}

export function serializeSculptOps(ops: SculptOp[]): string {
  const compact = ops.map((op) => {
    const base: SculptOp = {
      k: op.k,
      x: Math.round(op.x * 1000) / 1000,
      y: Math.round(op.y * 1000) / 1000,
      r: Math.round(op.r * 1000) / 1000,
      s: Math.round((op.s ?? 0.65) * 100) / 100,
    };
    if (typeof op.id === "string" && op.id) base.id = op.id;
    if (typeof op.gid === "string" && op.gid) base.gid = op.gid;
    if (typeof op.rot === "number" && op.rot !== 0) base.rot = Math.round(op.rot);
    if (typeof op.w === "number" && op.w > 0) base.w = Math.round(op.w * 1000) / 1000;
    if (typeof op.h === "number" && op.h > 0) base.h = Math.round(op.h * 1000) / 1000;
    if (Array.isArray(op.pts) && op.pts.length >= 2) {
      base.pts = op.pts.map(([px, py]) => [Math.round(px * 1000) / 1000, Math.round(py * 1000) / 1000]);
    }
    if (typeof op.b === "number") base.b = op.b;
    if (typeof op.st === "string") base.st = op.st;
    if (typeof op.a === "string" && op.a) base.a = op.a;
    return base;
  });
  return compact.length ? JSON.stringify(compact) : "";
}

export interface SculptDirtyRect {
  minX: number;
  maxX: number;
  minY: number;
  maxY: number;
  full: boolean;
}

interface SculptBuffers {
  heights: Float32Array;
  ridges: Float32Array;
  biome: Uint8Array;
  realms: Uint8Array;
  lakeMask: Float32Array;
  riparian: Float32Array;
  seaDist: Float32Array;
}

export interface SculptScratchPool extends SculptBuffers {
  cols: number;
  rows: number;
  appliedBase: WorldSimulation | null;
  appliedOps: SculptOp[];
  sim: WorldSimulation | null;
}

let pooledSmoothH = new Float32Array(0);
let pooledSmoothR = new Float32Array(0);

function ensureSmoothBuffers(len: number): { bufH: Float32Array; bufR: Float32Array } {
  if (pooledSmoothH.length < len) {
    pooledSmoothH = new Float32Array(len);
    pooledSmoothR = new Float32Array(len);
  }
  return { bufH: pooledSmoothH, bufR: pooledSmoothR };
}

function sampleRealmAt(
  cols: number,
  rows: number,
  heights: Float32Array,
  realms: Uint8Array,
  capitals: CapitalSite[] | undefined,
  x: number,
  y: number,
): number {
  const k = spiralSearchLand(cols, rows, heights, x, y, 0.28, (idx) => realms[idx] > 0);
  if (k >= 0) return realms[k];
  if (capitals?.length) {
    let bestId = capitals[0].realmId || 1;
    let bestD = Infinity;
    const aspect = cols / Math.max(1, rows);
    for (const cap of capitals) {
      const d = Math.hypot((cap.x - x) * aspect, cap.y - y);
      if (d < bestD) { bestD = d; bestId = cap.realmId || 1; }
    }
    return bestId;
  }
  return 1;
}

function resolveLandRealm(cols: number, realms: Uint8Array, k: number, fallback: number): number {
  return realms[k - 1] || realms[k + 1] || realms[k - cols] || realms[k + cols] || fallback;
}

function applyOpsToBuffers(base: WorldSimulation, ops: SculptOp[], buf: SculptBuffers): SculptDirtyRect | null {
  if (!ops.length) return null;
  const { cols, rows } = base;
  const { heights, ridges, biome, realms, lakeMask, riparian, seaDist } = buf;
  const count = cols * rows;
  const aspect = cols / Math.max(1, rows);

  let touchedCoast = false;
  let hadBlank = false;
  let dirtyMinX = cols; let dirtyMaxX = -1; let dirtyMinY = rows; let dirtyMaxY = -1;
  let coastMinX = cols; let coastMaxX = -1; let coastMinY = rows; let coastMaxY = -1;

  const markDirty = (x0: number, x1: number, y0: number, y1: number, coast: boolean) => {
    if (x0 < dirtyMinX) dirtyMinX = x0;
    if (x1 > dirtyMaxX) dirtyMaxX = x1;
    if (y0 < dirtyMinY) dirtyMinY = y0;
    if (y1 > dirtyMaxY) dirtyMaxY = y1;
    if (coast) {
      touchedCoast = true;
      if (x0 < coastMinX) coastMinX = x0;
      if (x1 > coastMaxX) coastMaxX = x1;
      if (y0 < coastMinY) coastMinY = y0;
      if (y1 > coastMaxY) coastMaxY = y1;
    }
  };

  for (const op of ops) {
    if (op.k === "blank") {
      heights.fill(-0.35);
      ridges.fill(0);
      realms.fill(0);
      lakeMask.fill(0);
      riparian.fill(0);
      hadBlank = true;
      markDirty(0, cols - 1, 0, rows - 1, true);
      continue;
    }
    const cx = op.x * cols;
    const cy = op.y * rows;
    // Account for cols/rows aspect ratio so brushes carve true circles in physical map space
    const rad = Math.max(2.5, op.r * cols);
    const pad = Math.ceil(rad * 1.32);
    const minX = Math.max(1, Math.floor(cx - pad));
    const maxX = Math.min(cols - 2, Math.ceil(cx + pad));
    const minY = Math.max(1, Math.floor(cy - pad));
    const maxY = Math.min(rows - 2, Math.ceil(cy + pad));
    const strength = Math.max(0.05, Math.min(1, op.s || 0.6));

    if (op.k === "raise" || op.k === "lower") {
      markDirty(minX, maxX, minY, maxY, true);
      const sign = op.k === "raise" ? 1 : -1;
      const targetBiome = sign > 0
        ? (typeof op.b === "number" && op.b >= 0 ? Math.max(0, Math.min(10, op.b)) : sampleBiomeAt({ ...base, heights, biome }, op.x, op.y))
        : -1;
      const targetRealm = sign > 0 ? sampleRealmAt(cols, rows, heights, realms, base.capitals, op.x, op.y) : 0;

      for (let j = minY; j <= maxY; j++) {
        const ny = j / rows;
        const dy = (j - cy) / rad;
        for (let i = minX; i <= maxX; i++) {
          const nx = (i / cols) * aspect;
          const dx = (i - cx) / rad;
          const d = Math.hypot(dx, dy);
          if (d >= 1.32) continue;
          const nEdge = SCULPT_NOISE(nx * 14 + 1.3, ny * 14 + 4.7, 3) * 0.34 + SCULPT_DETAIL(nx * 32 + 7.1, ny * 32 + 2.9, 2) * 0.14;
          const warpedD = Math.max(0, d + nEdge * (0.45 + d * 0.55));
          if (warpedD >= 1) continue;

          const falloff = Math.pow(1 - warpedD * warpedD, 1.8);
          const k = j * cols + i;
          const wasSea = heights[k] < 0;
          const ridgeBoost = 1 + SCULPT_DETAIL(nx * 24 + 3.1, ny * 24 + 8.4, 2) * 0.35;
          heights[k] = Math.max(-1, Math.min(1, heights[k] + sign * falloff * 0.28 * strength * ridgeBoost));

          if (sign > 0 && heights[k] >= 0) {
            if (wasSea || (typeof op.b === "number" && op.b >= 0 && falloff > 0.28)) biome[k] = targetBiome;
            if (realms[k] === 0) realms[k] = resolveLandRealm(cols, realms, k, targetRealm);
            lakeMask[k] = Math.max(0, lakeMask[k] - falloff * 0.75);
          } else if (sign < 0 && heights[k] < 0) {
            realms[k] = 0;
            lakeMask[k] = 0;
          }
        }
      }
    } else if (op.k === "smooth") {
      markDirty(minX, maxX, minY, maxY, true);
      const bw = maxX - minX + 1;
      const bh = maxY - minY + 1;
      const { bufH, bufR } = ensureSmoothBuffers(bw * bh);
      let fallbackRealm = 0;

      for (let pass = 0; pass < 4; pass++) {
        for (let j = minY; j <= maxY; j++) {
          const dy = (j - cy) / rad;
          for (let i = minX; i <= maxX; i++) {
            const dx = (i - cx) / rad;
            const d2 = dx * dx + dy * dy;
            const bi = (j - minY) * bw + (i - minX);
            const k = j * cols + i;
            if (d2 >= 1) { bufH[bi] = heights[k]; bufR[bi] = ridges[k]; continue; }
            const falloff = (1 - d2) * 0.88 * strength;
            const avgH = (heights[k] * 4 + (heights[k - 1] + heights[k + 1] + heights[k - cols] + heights[k + cols]) * 2 +
              heights[k - cols - 1] + heights[k - cols + 1] + heights[k + cols - 1] + heights[k + cols + 1]) / 16;
            const avgR = (ridges[k] * 4 + (ridges[k - 1] + ridges[k + 1] + ridges[k - cols] + ridges[k + cols]) * 2 +
              ridges[k - cols - 1] + ridges[k - cols + 1] + ridges[k + cols - 1] + ridges[k + cols + 1]) / 16;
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
      for (let j = minY; j <= maxY; j++) {
        for (let i = minX; i <= maxX; i++) {
          const k = j * cols + i;
          if (heights[k] < 0) { realms[k] = 0; lakeMask[k] = 0; }
          else if (realms[k] === 0) {
            if (!fallbackRealm) fallbackRealm = sampleRealmAt(cols, rows, heights, realms, base.capitals, op.x, op.y);
            realms[k] = resolveLandRealm(cols, realms, k, fallbackRealm);
          }
        }
      }
    } else if (op.k === "water") {
      const waterPts: Array<[number, number]> = Array.isArray(op.pts) && op.pts.length >= 2
        ? (() => {
            const expanded: Array<[number, number]> = [];
            for (let p = 1; p < op.pts.length; p++) {
              const [ax, ay] = op.pts[p - 1];
              const [bx, by] = op.pts[p];
              const steps = Math.max(1, Math.ceil(Math.hypot(bx - ax, (by - ay) / aspect) / Math.max(0.004, op.r * 0.45)));
              for (let st = 0; st <= steps; st++) {
                const t = st / steps;
                expanded.push([ax + (bx - ax) * t, ay + (by - ay) * t]);
              }
            }
            return expanded;
          })()
        : [[op.x, op.y]];
      const isFineRiver = op.r <= 0.024 || (Array.isArray(op.pts) && op.pts.length >= 2);
      const wRad = Math.max(1.2, op.r * cols);
      for (const [wx, wy] of waterPts) {
        const wcx = wx * cols;
        const wcy = wy * rows;
        const wMinX = Math.max(1, Math.floor(wcx - wRad * 1.3));
        const wMaxX = Math.min(cols - 2, Math.ceil(wcx + wRad * 1.3));
        const wMinY = Math.max(1, Math.floor(wcy - wRad * 1.3));
        const wMaxY = Math.min(rows - 2, Math.ceil(wcy + wRad * 1.3));
        markDirty(wMinX, wMaxX, wMinY, wMaxY, false);
        for (let j = wMinY; j <= wMaxY; j++) {
          const ny = j / rows;
          const dy = (j - wcy) / wRad;
          for (let i = wMinX; i <= wMaxX; i++) {
            const nx = (i / cols) * aspect;
            const d = Math.hypot((i - wcx) / wRad, dy);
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
      }
    } else if (op.k === "biome" && typeof op.b === "number") {
      markDirty(minX, maxX, minY, maxY, false);
      const targetBiome = Math.max(0, Math.min(10, op.b));
      for (let j = minY; j <= maxY; j++) {
        const ny = j / rows;
        const dy = (j - cy) / rad;
        for (let i = minX; i <= maxX; i++) {
          const nx = (i / cols) * aspect;
          const d = Math.hypot((i - cx) / rad, dy);
          if (d >= 1.25) continue;
          if (d + SCULPT_NOISE(nx * 16 + 2.4, ny * 16 + 6.8, 3) * 0.36 >= 0.92) continue;
          const k = j * cols + i;
          if (heights[k] >= 0) biome[k] = targetBiome;
        }
      }
    }
  }

  // Localized Chamfer seaDist update around dirty coastline bounding box
  if (touchedCoast && coastMaxX >= coastMinX && coastMaxY >= coastMinY) {
    const margin = Math.max(24, Math.ceil(cols * 0.13));
    const bx0 = Math.max(1, coastMinX - margin);
    const bx1 = Math.min(cols - 2, coastMaxX + margin);
    const by0 = Math.max(1, coastMinY - margin);
    const by1 = Math.min(rows - 2, coastMaxY + margin);
    const runFull = hadBlank || (bx1 - bx0 + 1) * (by1 - by0 + 1) >= count * 0.65;
    const x0 = runFull ? 1 : bx0;
    const x1 = runFull ? cols - 2 : bx1;
    const y0 = runFull ? 1 : by0;
    const y1 = runFull ? rows - 2 : by1;

    if (runFull) {
      for (let k = 0; k < count; k++) seaDist[k] = heights[k] >= 0 ? 0 : 9999;
    } else {
      for (let j = y0; j <= y1; j++) {
        const rowOff = j * cols;
        for (let i = x0; i <= x1; i++) seaDist[rowOff + i] = heights[rowOff + i] >= 0 ? 0 : 9999;
      }
    }
    for (let j = y0; j <= y1; j++) {
      const rowOff = j * cols;
      for (let i = x0; i <= x1; i++) {
        const k = rowOff + i;
        if (seaDist[k] === 0) continue;
        seaDist[k] = Math.min(seaDist[k], seaDist[k - 1] + 1, seaDist[k - cols] + 1, seaDist[k - cols - 1] + 1.41, seaDist[k - cols + 1] + 1.41);
      }
    }
    for (let j = y1; j >= y0; j--) {
      const rowOff = j * cols;
      for (let i = x1; i >= x0; i--) {
        const k = rowOff + i;
        if (seaDist[k] === 0) continue;
        seaDist[k] = Math.min(seaDist[k], seaDist[k + 1] + 1, seaDist[k + cols] + 1, seaDist[k + cols + 1] + 1.41, seaDist[k + cols - 1] + 1.41);
      }
    }
  }

  return dirtyMaxX < dirtyMinX || dirtyMaxY < dirtyMinY
    ? null
    : { minX: dirtyMinX, maxX: dirtyMaxX, minY: dirtyMinY, maxY: dirtyMaxY, full: hadBlank };
}

/**
 * Applies non-destructive author sculpting ops onto a cloned copy of the
 * deterministic WorldSimulation typed arrays with circular fractal-feathered
 * brush edges, terrain-matched raising, realm sync, and localized Chamfer updates.
 */
export function applySculptOps(base: WorldSimulation, ops: SculptOp[]): WorldSimulation {
  if (!ops.length) return base;
  const buf: SculptBuffers = {
    heights: new Float32Array(base.heights),
    ridges: new Float32Array(base.ridges),
    biome: new Uint8Array(base.biome),
    realms: new Uint8Array(base.realms),
    lakeMask: new Float32Array(base.lakeMask),
    riparian: new Float32Array(base.riparian),
    seaDist: new Float32Array(base.seaDist),
  };
  applyOpsToBuffers(base, ops, buf);
  return { ...base, ...buf };
}

export function createSculptScratchPool(): SculptScratchPool {
  return {
    cols: 0, rows: 0,
    heights: new Float32Array(0), ridges: new Float32Array(0),
    biome: new Uint8Array(0), realms: new Uint8Array(0),
    lakeMask: new Float32Array(0), riparian: new Float32Array(0), seaDist: new Float32Array(0),
    appliedBase: null, appliedOps: [], sim: null,
  };
}

/** Zero-GC incremental sculpt evaluator for the live 60fps 2D canvas renderer. */
export function applySculptOpsPooled(
  base: WorldSimulation,
  ops: SculptOp[],
  pool: SculptScratchPool,
): { sim: WorldSimulation; dirty: SculptDirtyRect | null } {
  if (!ops.length) {
    pool.appliedBase = null; pool.appliedOps = []; pool.sim = null;
    return { sim: base, dirty: null };
  }
  const { cols, rows } = base;
  const count = cols * rows;
  if (pool.cols !== cols || pool.rows !== rows || pool.heights.length !== count) {
    pool.cols = cols; pool.rows = rows;
    pool.heights = new Float32Array(count); pool.ridges = new Float32Array(count);
    pool.biome = new Uint8Array(count); pool.realms = new Uint8Array(count);
    pool.lakeMask = new Float32Array(count); pool.riparian = new Float32Array(count);
    pool.seaDist = new Float32Array(count);
    pool.appliedBase = null; pool.appliedOps = []; pool.sim = null;
  }

  let isPrefix = pool.appliedBase === base && pool.sim !== null && ops.length >= pool.appliedOps.length;
  for (let i = 0; isPrefix && i < pool.appliedOps.length; i++) {
    if (ops[i] !== pool.appliedOps[i]) isPrefix = false;
  }
  if (isPrefix && pool.sim) {
    if (ops.length === pool.appliedOps.length) return { sim: pool.sim, dirty: null };
    const dirty = applyOpsToBuffers(base, ops.slice(pool.appliedOps.length), pool);
    pool.appliedOps = ops.slice();
    return { sim: pool.sim, dirty };
  }

  pool.heights.set(base.heights); pool.ridges.set(base.ridges);
  pool.biome.set(base.biome); pool.realms.set(base.realms);
  pool.lakeMask.set(base.lakeMask); pool.riparian.set(base.riparian);
  pool.seaDist.set(base.seaDist);
  applyOpsToBuffers(base, ops, pool);

  pool.appliedBase = base;
  pool.appliedOps = ops.slice();
  pool.sim = {
    ...base,
    heights: pool.heights, ridges: pool.ridges, biome: pool.biome,
    realms: pool.realms, lakeMask: pool.lakeMask, riparian: pool.riparian, seaDist: pool.seaDist,
  };
  return { sim: pool.sim, dirty: { minX: 0, maxX: cols - 1, minY: 0, maxY: rows - 1, full: true } };
}

/**
 * Snaps a normalized percentage vertex [0..100, 0..100] to the closest natural
 * geographic boundary (coastline, river channel, or alpine ridge) within maxSearchPct.
 */
export function snapVertexToGeography(
  sim: WorldSimulation,
  xPct: number,
  yPct: number,
  maxSearchPct = 1.8,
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
      const isCoast = h >= 0 && (heights[k - 1] < 0 || heights[k + 1] < 0 || heights[k - cols] < 0 || heights[k + cols] < 0);
      if (isCoast || (h >= 0 && riverMask[k] > 0.25) || (h > 0.56 && ridges[k] > 0.54)) {
        bestDist = dist;
        bestX = Math.round(((nx / (cols - 1)) * 100) * 100) / 100;
        bestY = Math.round(((ny / (rows - 1)) * 100) * 100) / 100;
      }
    }
  }
  return [bestX, bestY];
}
