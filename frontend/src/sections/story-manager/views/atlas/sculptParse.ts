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
