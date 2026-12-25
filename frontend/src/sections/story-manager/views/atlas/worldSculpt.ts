import { noise2D } from "./engine";
import type { WorldSimulation } from "./worldSimTypes";

import type { StampKind } from "./worldStamps";

export type SculptBrush =
  | "raise" | "lower" | "smooth" | "water" | "biome" | "stamp" | "world_road" | "blank" | "clear_zone"
  // City
  | "city_house" | "city_manor" | "city_tower" | "city_keep" | "city_gate"
  | "city_bridge" | "city_tree" | "city_market" | "city_dock"
  | "city_mill" | "city_fountain" | "city_monument" | "city_lighthouse" | "city_fort" | "city_depot" | "city_garden"
  | "city_road" | "city_dirt_road" | "city_wall" | "city_canal" | "city_park" | "city_plaza"
  // Floorplan
  | "fp_room" | "fp_corridor" | "fp_wall"
  | "fp_door" | "fp_stairs" | "fp_spiral" | "fp_table" | "fp_bed" | "fp_hearth" | "fp_pillar" | "fp_rug" | "fp_chest"
  | "fp_throne" | "fp_alchemy" | "fp_bookshelf" | "fp_weapons" | "fp_harp"
  // Dungeon / Cave / Wilds
  | "cave_carve" | "cave_chamber" | "cave_pool" | "cave_lava"
  | "cave_crystal" | "cave_torch" | "cave_bridge" | "cave_pillar" | "cave_door"
  | "cave_tree" | "cave_mushroom" | "cave_waterfall" | "cave_geyser" | "cave_camp" | "cave_cairn" | "cave_ruins" | "cave_rope_bridge"
  // Orbital / Solar System
  | "orb_star" | "orb_planet" | "orb_ringed" | "orb_moon" | "orb_station"
  | "orb_blackhole" | "orb_wormhole" | "orb_comet" | "orb_pulsar" | "orb_warpgate" | "orb_shipyard"
  | "orb_lane" | "orb_nebula" | "orb_belt";

export type BuilderToolMode = "asset" | "path" | "area" | "room";

export interface BuilderToolDef {
  id: SculptBrush;
  label: string;
  mode: BuilderToolMode;
  category: string;
  defaultRadius: number;
  rotatable?: boolean;
}

export interface SculptOp {
  /** Optional unique ID for selection/move/rotate/delete */
  id?: string;
  /** Optional stroke group ID so one continuous brush drag = one Undo step */
  gid?: string;
  /** Brush tool kind */
  k: SculptBrush;
  /** Normalized [0..1] X coordinate */
  x: number;
  /** Normalized [0..1] Y coordinate */
  y: number;
  /** Normalized brush/asset radius or stroke width [0.008..0.18] */
  r: number;
  /** Strength multiplier [0.1..1] */
  s: number;
  /** Rotation in degrees [0..360] for rotatable assets */
  rot?: number;
  /** Normalized width/height for drag-to-size rooms or plazas */
  w?: number;
  h?: number;
  /** Continuous polyline vertices [x, y][] for path strokes (roads, walls, rivers, tunnels, lanes) */
  pts?: Array<[number, number]>;
  /** Optional biome ID (0..10) when k === 'biome' or k === 'raise' (-1 = auto-match) */
  b?: number;
  /** Optional stamp kind when k === 'stamp' */
  st?: StampKind;
  /** Optional Tier 3 procedural asset ID (e.g. 'fan_thatched_cottage', 'nat_oak_tree') */
  a?: string;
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
    // Paths
    { id: "city_road", label: "Cobble Road", mode: "path", category: "Paths", defaultRadius: 0.022 },
    { id: "city_dirt_road", label: "Dirt Path", mode: "path", category: "Paths", defaultRadius: 0.016 },
    { id: "city_wall", label: "City Wall", mode: "path", category: "Paths", defaultRadius: 0.018 },
    { id: "city_canal", label: "Canal / River", mode: "path", category: "Paths", defaultRadius: 0.030 },
    // Areas
    { id: "city_park", label: "Park / Green", mode: "area", category: "Areas", defaultRadius: 0.048 },
    { id: "city_plaza", label: "Paved Plaza", mode: "room", category: "Areas", defaultRadius: 0.055 },
    // Buildings
    { id: "city_house", label: "House", mode: "asset", category: "Buildings", defaultRadius: 0.046, rotatable: true },
    { id: "city_manor", label: "Manor / Hall", mode: "asset", category: "Buildings", defaultRadius: 0.068, rotatable: true },
    { id: "city_tower", label: "Watchtower", mode: "asset", category: "Buildings", defaultRadius: 0.042, rotatable: false },
    { id: "city_keep", label: "Keep / Citadel", mode: "asset", category: "Buildings", defaultRadius: 0.080, rotatable: true },
    { id: "city_gate", label: "Gatehouse", mode: "asset", category: "Buildings", defaultRadius: 0.054, rotatable: true },
    { id: "city_mill", label: "Mill / Spire", mode: "asset", category: "Buildings", defaultRadius: 0.048, rotatable: true },
    // Landmarks
    { id: "city_fountain", label: "Fountain / Plaza", mode: "asset", category: "Landmarks", defaultRadius: 0.052, rotatable: false },
    { id: "city_monument", label: "Arch / Monument", mode: "asset", category: "Landmarks", defaultRadius: 0.050, rotatable: true },
    { id: "city_lighthouse", label: "Lighthouse / Tower", mode: "asset", category: "Landmarks", defaultRadius: 0.046, rotatable: false },
    { id: "city_fort", label: "Battery / Turret", mode: "asset", category: "Landmarks", defaultRadius: 0.048, rotatable: true },
    // Infrastructure & Nature
    { id: "city_bridge", label: "Stone Bridge", mode: "asset", category: "Infrastructure", defaultRadius: 0.058, rotatable: true },
    { id: "city_market", label: "Market Stall", mode: "asset", category: "Infrastructure", defaultRadius: 0.044, rotatable: true },
    { id: "city_dock", label: "Dock / Pier", mode: "asset", category: "Infrastructure", defaultRadius: 0.062, rotatable: true },
    { id: "city_depot", label: "Depot / Stables", mode: "asset", category: "Infrastructure", defaultRadius: 0.054, rotatable: true },
    { id: "city_tree", label: "Tree / Grove", mode: "asset", category: "Nature", defaultRadius: 0.036, rotatable: false },
    { id: "city_garden", label: "Garden / Pool", mode: "asset", category: "Nature", defaultRadius: 0.048, rotatable: false },
  ],
  floorplan: [
    // Structure
    { id: "fp_room", label: "Room", mode: "room", category: "Structure", defaultRadius: 0.065 },
    { id: "fp_corridor", label: "Corridor", mode: "path", category: "Structure", defaultRadius: 0.032 },
    { id: "fp_wall", label: "Wall", mode: "path", category: "Structure", defaultRadius: 0.010 },
    { id: "fp_door", label: "Doorway", mode: "asset", category: "Architecture", defaultRadius: 0.034, rotatable: true },
    { id: "fp_stairs", label: "Stairs", mode: "asset", category: "Architecture", defaultRadius: 0.048, rotatable: true },
    { id: "fp_spiral", label: "Spiral Stair", mode: "asset", category: "Architecture", defaultRadius: 0.040, rotatable: false },
    { id: "fp_pillar", label: "Pillar", mode: "asset", category: "Architecture", defaultRadius: 0.024, rotatable: false },
    // Furnishings
    { id: "fp_table", label: "Table", mode: "asset", category: "Furnishings", defaultRadius: 0.040, rotatable: true },
    { id: "fp_bed", label: "Bed", mode: "asset", category: "Furnishings", defaultRadius: 0.042, rotatable: true },
    { id: "fp_hearth", label: "Hearth", mode: "asset", category: "Furnishings", defaultRadius: 0.042, rotatable: true },
    { id: "fp_rug", label: "Rug / Carpet", mode: "asset", category: "Furnishings", defaultRadius: 0.064, rotatable: true },
    { id: "fp_chest", label: "Chest / Crate", mode: "asset", category: "Furnishings", defaultRadius: 0.028, rotatable: true },
    { id: "fp_throne", label: "Throne / Dais", mode: "asset", category: "Furnishings", defaultRadius: 0.048, rotatable: true },
    { id: "fp_alchemy", label: "Workbench / Desk", mode: "asset", category: "Furnishings", defaultRadius: 0.040, rotatable: true },
    { id: "fp_bookshelf", label: "Bookshelf / Rack", mode: "asset", category: "Furnishings", defaultRadius: 0.038, rotatable: true },
    // Decor
    { id: "fp_weapons", label: "Weapon Rack", mode: "asset", category: "Decor", defaultRadius: 0.034, rotatable: true },
    { id: "fp_harp", label: "Stage / Lounge", mode: "asset", category: "Decor", defaultRadius: 0.042, rotatable: true },
  ],
  dungeon: [
    // Caverns & Hazards
    { id: "cave_carve", label: "Carve Tunnel", mode: "path", category: "Caverns", defaultRadius: 0.036 },
    { id: "cave_chamber", label: "Cavern Room", mode: "area", category: "Caverns", defaultRadius: 0.068 },
    { id: "cave_pool", label: "Water Pool", mode: "area", category: "Hazards", defaultRadius: 0.048 },
    { id: "cave_lava", label: "Lava / Chasm", mode: "path", category: "Hazards", defaultRadius: 0.028 },
    // Props
    { id: "cave_crystal", label: "Crystal / Rock", mode: "asset", category: "Props", defaultRadius: 0.032, rotatable: true },
    { id: "cave_torch", label: "Torch / Brazier", mode: "asset", category: "Props", defaultRadius: 0.030, rotatable: false },
    { id: "cave_bridge", label: "Plank Bridge", mode: "asset", category: "Props", defaultRadius: 0.056, rotatable: true },
    { id: "cave_rope_bridge", label: "Rope Bridge", mode: "asset", category: "Props", defaultRadius: 0.058, rotatable: true },
    { id: "cave_pillar", label: "Stalagmite", mode: "asset", category: "Props", defaultRadius: 0.030, rotatable: false },
    { id: "cave_door", label: "Portcullis", mode: "asset", category: "Props", defaultRadius: 0.040, rotatable: true },
    // Nature
    { id: "cave_tree", label: "Trees & Groves", mode: "asset", category: "Nature", defaultRadius: 0.040, rotatable: false },
    { id: "cave_mushroom", label: "Fairy Ring", mode: "asset", category: "Nature", defaultRadius: 0.036, rotatable: false },
    { id: "cave_waterfall", label: "Waterfall / Pool", mode: "asset", category: "Nature", defaultRadius: 0.048, rotatable: true },
    { id: "cave_geyser", label: "Geyser Vent", mode: "asset", category: "Nature", defaultRadius: 0.036, rotatable: false },
    // Landmarks
    { id: "cave_camp", label: "Camp / Tent", mode: "asset", category: "Landmarks", defaultRadius: 0.042, rotatable: true },
    { id: "cave_cairn", label: "Cairn / Waystone", mode: "asset", category: "Landmarks", defaultRadius: 0.036, rotatable: false },
    { id: "cave_ruins", label: "Ancient Ruins", mode: "asset", category: "Landmarks", defaultRadius: 0.046, rotatable: true },
  ],
  orbital: [
    // Paths & Clouds
    { id: "orb_lane", label: "Jump Lane", mode: "path", category: "Routes", defaultRadius: 0.012 },
    { id: "orb_nebula", label: "Nebula Cloud", mode: "area", category: "Clouds", defaultRadius: 0.085 },
    { id: "orb_belt", label: "Asteroid Belt", mode: "path", category: "Routes", defaultRadius: 0.022 },
    // Celestial Bodies
    { id: "orb_star", label: "Star / Sun", mode: "asset", category: "Bodies", defaultRadius: 0.052, rotatable: false },
    { id: "orb_pulsar", label: "Pulsar / Binary", mode: "asset", category: "Bodies", defaultRadius: 0.046, rotatable: true },
    { id: "orb_planet", label: "Planet", mode: "asset", category: "Bodies", defaultRadius: 0.038, rotatable: false },
    { id: "orb_ringed", label: "Ringed Giant", mode: "asset", category: "Bodies", defaultRadius: 0.050, rotatable: true },
    { id: "orb_moon", label: "Moon", mode: "asset", category: "Bodies", defaultRadius: 0.022, rotatable: false },
    // Deep Space
    { id: "orb_blackhole", label: "Black Hole", mode: "asset", category: "Deep Space", defaultRadius: 0.048, rotatable: false },
    { id: "orb_wormhole", label: "Wormhole", mode: "asset", category: "Deep Space", defaultRadius: 0.042, rotatable: false },
    { id: "orb_comet", label: "Comet", mode: "asset", category: "Deep Space", defaultRadius: 0.036, rotatable: true },
    // Infrastructure
    { id: "orb_station", label: "Station", mode: "asset", category: "Infrastructure", defaultRadius: 0.034, rotatable: true },
    { id: "orb_warpgate", label: "Warp Gate", mode: "asset", category: "Infrastructure", defaultRadius: 0.040, rotatable: true },
    { id: "orb_shipyard", label: "Orbital Shipyard", mode: "asset", category: "Infrastructure", defaultRadius: 0.044, rotatable: true },
  ],
  planet: [
    // Orbital Routes & Hazards
    { id: "orb_lane", label: "Orbital Corridor", mode: "path", category: "Routes", defaultRadius: 0.012 },
    { id: "orb_nebula", label: "Atmospheric Storm", mode: "area", category: "Clouds", defaultRadius: 0.072 },
    { id: "orb_belt", label: "Debris / Ring Arc", mode: "path", category: "Routes", defaultRadius: 0.018 },
    // Satellites & Infrastructure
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

/** Stroke-level Undo: removes all trailing ops sharing the same gid, or the last single op. */
export function undoLastSculptGroup(ops: SculptOp[]): SculptOp[] {
  if (!ops.length) return ops;
  const last = ops[ops.length - 1];
  if (last.gid) {
    let i = ops.length - 1;
    while (i >= 0 && ops[i].gid === last.gid) i--;
    return ops.slice(0, i + 1);
  }
  return ops.slice(0, -1);
}

/** Distance from point (px, py) to segment (ax, ay)-(bx, by). */
function distToSegment(px: number, py: number, ax: number, ay: number, bx: number, by: number): number {
  const dx = bx - ax;
  const dy = by - ay;
  const len2 = dx * dx + dy * dy;
  if (len2 <= 1e-9) return Math.hypot(px - ax, py - ay);
  const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / len2));
  return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

/** Resample a raw pointer polyline so stored paths stay smooth and compact. */
export function resamplePath(pts: Array<[number, number]>, minStep = 0.008): Array<[number, number]> {
  if (pts.length <= 2) return pts.slice();
  const out: Array<[number, number]> = [pts[0]];
  for (let i = 1; i < pts.length; i++) {
    const prev = out[out.length - 1];
    if (Math.hypot(pts[i][0] - prev[0], pts[i][1] - prev[1]) >= minStep) {
      out.push(pts[i]);
    }
  }
  const last = pts[pts.length - 1];
  if (Math.hypot(last[0] - out[out.length - 1][0], last[1] - out[out.length - 1][1]) > 1e-4) {
    out.push(last);
  }
  return out;
}

const HIT_UNDERLAY_KINDS = new Set<SculptBrush>([
  "city_park", "city_plaza", "fp_room", "fp_rug",
  "cave_chamber", "cave_pool", "orb_nebula",
  "raise", "lower", "smooth", "biome",
]);

const HIT_RECT_ASPECT: Partial<Record<SculptBrush, [number, number]>> = {
  city_house: [0.78, 0.56],
  city_manor: [1.10, 0.72],
  city_keep: [0.96, 0.84],
  city_gate: [0.84, 0.42],
  city_bridge: [0.96, 0.42],
  city_market: [0.72, 0.44],
  city_dock: [1.10, 0.34],
  fp_stairs: [0.75, 0.95],
  fp_bed: [0.64, 0.88],
  fp_hearth: [0.70, 0.46],
  fp_chest: [0.52, 0.36],
  fp_door: [0.72, 0.55],
  cave_bridge: [0.96, 0.38],
  cave_door: [0.72, 0.35],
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
      const hw = baseR * rectAspect[0] * 0.5 + pad;
      const hh = baseR * rectAspect[1] * 0.5 + pad;
      if (Math.abs(lx) <= hw && Math.abs(ly) <= hh) {
        const dist = Math.hypot(dx, dy);
        if (dist < bestAssetDist) {
          bestAssetDist = dist;
          bestAssetIdx = i;
        }
      }
    } else {
      const rad = Math.max(0.012, baseR * 0.42) + pad;
      const dist = Math.hypot(dx, dy);
      if (dist <= rad && dist < bestAssetDist) {
        bestAssetDist = dist;
        bestAssetIdx = i;
      }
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
      if (d <= thresh && d < bestPathDist) {
        bestPathDist = d;
        bestPathIdx = i;
      }
    }
  }
  if (bestPathIdx >= 0) return bestPathIdx;

  // Tier 3: Underlays / rooms / plazas / areas (topmost containing hit)
  for (let i = ops.length - 1; i >= 0; i--) {
    const op = ops[i];
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
      const hw = op.w * 0.5 + pad;
      const hh = op.h * 0.5 + pad;
      if (Math.abs(nx - op.x) <= hw && Math.abs(ny - op.y) <= hh) return i;
      continue;
    }
    if (HIT_UNDERLAY_KINDS.has(op.k)) {
      const dx = nx - op.x;
      const dy = (ny - op.y) * aspectY;
      const rad = Math.max(0.018, op.r * 0.65) + pad;
      if (Math.hypot(dx, dy) <= rad) return i;
    }
  }
  return -1;
}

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
    return parsed
      .filter(
        (op): op is SculptOp =>
          op &&
          typeof op === "object" &&
          typeof op.k === "string" &&
          typeof op.x === "number" &&
          typeof op.y === "number" &&
          typeof op.r === "number",
      )
      .map((op, idx) => ({
        ...op,
        id: typeof op.id === "string" && op.id ? op.id : `legacy_${idx}`,
      }));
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
      // Support both continuous polyline river strokes (pts) and single-point lake dabs
      const waterPts: Array<[number, number]> =
        Array.isArray(op.pts) && op.pts.length >= 2
          ? (() => {
              const expanded: Array<[number, number]> = [];
              for (let p = 1; p < op.pts.length; p++) {
                const [ax, ay] = op.pts[p - 1];
                const [bx, by] = op.pts[p];
                const segDist = Math.hypot(bx - ax, by - ay);
                const steps = Math.max(1, Math.ceil(segDist / Math.max(0.004, op.r * 0.45)));
                for (let st = 0; st <= steps; st++) {
                  const t = st / steps;
                  expanded.push([ax + (bx - ax) * t, ay + (by - ay) * t]);
                }
              }
              return expanded;
            })()
          : [[op.x, op.y]];
      const isFineRiver = op.r <= 0.024 || (Array.isArray(op.pts) && op.pts.length >= 2);
      const wRadX = Math.max(1.2, op.r * cols);
      const wRadY = Math.max(1.2, op.r * rows);
      for (const [wx, wy] of waterPts) {
        const wcx = wx * cols;
        const wcy = wy * rows;
        const wMinX = Math.max(1, Math.floor(wcx - wRadX * 1.3));
        const wMaxX = Math.min(cols - 2, Math.ceil(wcx + wRadX * 1.3));
        const wMinY = Math.max(1, Math.floor(wcy - wRadY * 1.3));
        const wMaxY = Math.min(rows - 2, Math.ceil(wcy + wRadY * 1.3));
        for (let j = wMinY; j <= wMaxY; j++) {
          const ny = j / rows;
          const dy = (j - wcy) / wRadY;
          for (let i = wMinX; i <= wMaxX; i++) {
            const nx = i / cols;
            const dx = (i - wcx) / wRadX;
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
