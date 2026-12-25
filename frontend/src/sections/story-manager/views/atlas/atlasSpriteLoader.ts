/* ============================================================================
   HearthWrite Curated Illustrated Sprite Loader (Hybrid 2D + 2.5D Standee Pipeline)
   Loads transparent PNG hand-inked top-down sprites & 3/4-angle 2.5D diorama
   standees from /wp-content/themes/kadence-child/app/atlas-sprites/<id>.png
   with non-blocking caching and automatic fallback to procedural stamps.
============================================================================ */

export type TopDownNatureSpriteKey =
  // Core 12 (original nature & terrain)
  | "oak_canopy"
  | "env_pine"
  | "env_palm"
  | "boulder_moss"
  | "env_stalagmite"
  | "env_fallen_log"
  | "env_campfire"
  | "camp_tent"
  | "crystal_cyan"
  | "crystal_magenta"
  | "ruin_pillar"
  | "env_ruin_wall"
  // Trees & canopies (4)
  | "env_birch"
  | "env_willow"
  | "env_dead_tree"
  | "env_cypress"
  // Flora & undergrowth (4)
  | "env_bush_berry"
  | "env_fern_cluster"
  | "env_mushroom_ring"
  | "env_stump_moss"
  // Arid, swamp & cold flora (4)
  | "env_cactus_cluster"
  | "env_snow_pine"
  | "env_mangrove"
  | "env_reeds_cattail"
  // Rocks & cliffs (4)
  | "env_boulder_granite"
  | "env_boulder_sandstone"
  | "env_cliff_outcrop"
  | "env_scree_pile"
  // Water & coastline (4)
  | "env_lilypads"
  | "env_rapids_foam"
  | "env_driftwood"
  | "env_ice_floe"
  // Caverns & hazards (4)
  | "env_crystal_emerald"
  | "env_lava_vent"
  | "env_sinkhole"
  | "env_bone_pile"
  // Camps & exploration (4)
  | "env_pavilion_tent"
  | "env_bedroll_pack"
  | "env_supply_crates"
  | "env_cart_broken"
  // Paths, bridges & crossings (4)
  | "env_wood_bridge"
  | "env_stone_bridge"
  | "env_stepping_stones"
  | "env_wooden_dock"
  // Landmarks & waypoints (4)
  | "env_standing_stones"
  | "env_wayshrine"
  | "env_signpost"
  | "env_well_stone";

export type StandeeSpriteKey =
  // Upright 3/4-angle 2.5D tabletop standees (16)
  | "standee_oak"
  | "standee_pine"
  | "standee_palm"
  | "standee_dead_tree"
  | "standee_boulder"
  | "standee_stalagmite"
  | "standee_crystal_cyan"
  | "standee_crystal_magenta"
  | "standee_ruin_pillar"
  | "standee_ruin_arch"
  | "standee_camp_tent"
  | "standee_campfire"
  | "standee_standing_stone"
  | "standee_wayshrine"
  | "standee_mushroom"
  | "standee_cactus";

export type GenreSpriteKey =
  // City
  | "city_bridge"
  | "city_dock"
  | "city_fountain"
  | "city_market_stall"
  | "city_roof_slate"
  | "city_roof_terracotta"
  | "city_roof_thatch"
  | "city_tower"
  | "city_wagon"
  // Architectural / floorplan
  | "arch_banquet_table"
  | "arch_bed"
  | "arch_bookshelf"
  | "arch_crates"
  | "arch_desk"
  | "arch_hearth"
  | "arch_rug"
  | "arch_stairs"
  | "arch_throne"
  // Sci-Fi
  | "scifi_cargo"
  | "scifi_console"
  | "scifi_cryopod"
  | "scifi_hab_dome"
  | "scifi_holotable"
  | "scifi_reactor"
  | "scifi_shuttle";

export type SpriteKey = TopDownNatureSpriteKey | StandeeSpriteKey | GenreSpriteKey;

type SpriteEntry = {
  status: "loading" | "ready" | "missing";
  img: HTMLImageElement;
};

const SPRITE_CACHE = new Map<SpriteKey, SpriteEntry>();
const LISTENERS = new Set<() => void>();

export function spriteBaseUrl(): string {
  const win = typeof window !== "undefined" ? (window as unknown as Record<string, unknown>) : null;
  if (typeof win?.HW_THEME_URL === "string" && win.HW_THEME_URL.trim() !== "") {
    return `${win.HW_THEME_URL.replace(/\/$/, "")}/app/atlas-sprites`;
  }
  try {
    const resolved = new URL("../atlas-sprites", import.meta.url).href.replace(/\/$/, "");
    if (/^https?:\/\//i.test(resolved) && resolved.includes("/app/atlas-sprites")) {
      return resolved;
    }
  } catch {
    // Non-browser / unit-test fallback
  }
  return "/wp-content/themes/kadence-child/app/atlas-sprites";
}

export function spriteUrlOf(key: SpriteKey): string {
  return `${spriteBaseUrl()}/${key}.png`;
}

export function onAtlasSpriteReady(cb: () => void): () => void {
  LISTENERS.add(cb);
  return () => LISTENERS.delete(cb);
}

/**
 * All deployed sprites under /wp-content/themes/kadence-child/app/atlas-sprites/.
 * Keeping this manifest exact prevents 404 console noise for ungenerated keys.
 */
export const AVAILABLE_SPRITES = new Set<SpriteKey>([
  // 48 Shared Nature & Terrain (top-down)
  "oak_canopy",
  "env_pine",
  "env_palm",
  "boulder_moss",
  "env_stalagmite",
  "env_fallen_log",
  "env_campfire",
  "camp_tent",
  "crystal_cyan",
  "crystal_magenta",
  "ruin_pillar",
  "env_ruin_wall",
  "env_birch",
  "env_willow",
  "env_dead_tree",
  "env_cypress",
  "env_bush_berry",
  "env_fern_cluster",
  "env_mushroom_ring",
  "env_stump_moss",
  "env_cactus_cluster",
  "env_snow_pine",
  "env_mangrove",
  "env_reeds_cattail",
  "env_boulder_granite",
  "env_boulder_sandstone",
  "env_cliff_outcrop",
  "env_scree_pile",
  "env_lilypads",
  "env_rapids_foam",
  "env_driftwood",
  "env_ice_floe",
  "env_crystal_emerald",
  "env_lava_vent",
  "env_sinkhole",
  "env_bone_pile",
  "env_pavilion_tent",
  "env_bedroll_pack",
  "env_supply_crates",
  "env_cart_broken",
  "env_wood_bridge",
  "env_stone_bridge",
  "env_stepping_stones",
  "env_wooden_dock",
  "env_standing_stones",
  "env_wayshrine",
  "env_signpost",
  "env_well_stone",
  // 16 Upright 3/4-angle 2.5D Standees
  "standee_oak",
  "standee_pine",
  "standee_palm",
  "standee_dead_tree",
  "standee_boulder",
  "standee_stalagmite",
  "standee_crystal_cyan",
  "standee_crystal_magenta",
  "standee_ruin_pillar",
  "standee_ruin_arch",
  "standee_camp_tent",
  "standee_campfire",
  "standee_standing_stone",
  "standee_wayshrine",
  "standee_mushroom",
  "standee_cactus",
  // Existing Genre Sprites (City, Architectural, Sci-Fi)
  "city_bridge",
  "city_dock",
  "city_fountain",
  "city_market_stall",
  "city_roof_slate",
  "city_roof_terracotta",
  "city_roof_thatch",
  "city_tower",
  "city_wagon",
  "arch_banquet_table",
  "arch_bed",
  "arch_bookshelf",
  "arch_crates",
  "arch_desk",
  "arch_hearth",
  "arch_rug",
  "arch_stairs",
  "arch_throne",
  "scifi_cargo",
  "scifi_console",
  "scifi_cryopod",
  "scifi_hab_dome",
  "scifi_holotable",
  "scifi_reactor",
  "scifi_shuttle",
]);

/**
 * Returns the loaded HTMLImageElement if available on disk, or triggers a
 * one-time background load and returns null so the caller draws the crisp
 * procedural fallback immediately without blocking.
 */
export function getIllustratedSprite(key: SpriteKey): HTMLImageElement | null {
  if (typeof Image === "undefined" || !AVAILABLE_SPRITES.has(key)) return null;
  const existing = SPRITE_CACHE.get(key);
  if (existing) {
    return existing.status === "ready" ? existing.img : null;
  }
  const img = new Image();
  img.decoding = "async";
  const entry: SpriteEntry = { status: "loading", img };
  SPRITE_CACHE.set(key, entry);
  img.onload = () => {
    entry.status = "ready";
    for (const cb of LISTENERS) cb();
  };
  img.onerror = () => {
    entry.status = "missing";
  };
  img.src = spriteUrlOf(key);
  return null;
}

/** Draw a curated transparent sprite centered & rotated if loaded; returns true if drawn. */
export function drawSpriteIfReady(
  ctx: CanvasRenderingContext2D,
  key: SpriteKey,
  x: number,
  y: number,
  size: number,
  rot = 0,
): boolean {
  const img = getIllustratedSprite(key);
  if (!img || !img.naturalWidth) return false;
  ctx.save();
  ctx.translate(x, y);
  ctx.rotate(rot);
  ctx.drawImage(img, -size * 0.5, -size * 0.5, size, size);
  ctx.restore();
  return true;
}
