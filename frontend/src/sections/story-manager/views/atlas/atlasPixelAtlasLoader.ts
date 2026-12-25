/* ============================================================================
   HearthWrite v2 Multi-Genre Pixel Sprite Atlas Loader
   Loads tightly-packed 4-channel G-buffer PNG sprite atlases + JSON manifests
   from /wp-content/themes/kadence-child/app/atlas-pixel-atlases/<genre>_atlas.{png,json}
   non-blockingly with true directional/silhouette ground shadows and instant
   fallback to procedural Level 4 stamps while loading or in non-DOM runtimes.
============================================================================ */

export type PixelAtlasGenre =
  | "fantasy"
  | "scifi"
  | "contemporary"
  | "historical"
  | "postApoc"
  | "interiors"
  | "dungeon"
  | "cavern";

export type PixelAtlasShadowKind = "building" | "vehicle" | "silhouette" | "none";

export interface PixelAtlasSpriteRect {
  slug: string;
  category: string;
  shadowKind: PixelAtlasShadowKind;
  x: number;
  y: number;
  w: number;
  h: number;
  anchorX: number;
  anchorY: number;
}

export interface PixelAtlasManifest {
  version: number;
  genre: PixelAtlasGenre;
  title: string;
  atlasImage: string;
  width: number;
  height: number;
  pxPerTile: number;
  count: number;
  sprites: PixelAtlasSpriteRect[];
}

export interface PixelAtlasMapping {
  genre: PixelAtlasGenre;
  slug: string;
}

type LoadedAtlas = {
  status: "loading" | "ready" | "missing";
  img: HTMLImageElement | null;
  bySlug: Map<string, PixelAtlasSpriteRect>;
};

const ATLAS_CACHE = new Map<PixelAtlasGenre, LoadedAtlas>();
const LISTENERS = new Set<() => void>();
let ATLAS_REVISION = 0;

const ALL_GENRES: readonly PixelAtlasGenre[] = [
  "fantasy",
  "scifi",
  "contemporary",
  "historical",
  "postApoc",
  "interiors",
  "dungeon",
  "cavern",
];

/** Slugs present in all 5 exterior genre atlases (shared reskinned core). */
const SHARED_EXTERIOR_SLUGS = new Set([
  "40-oak-tree",
  "41-pine-tree",
  "42-dead-tree",
  "43-rock-mossy",
  "44-bush",
  "46-crate",
]);

/** Maps HearthWrite WorldSetting strings to a PixelAtlasGenre key. */
export function settingToPixelGenre(setting?: string): PixelAtlasGenre {
  if (setting === "scifi") return "scifi";
  if (setting === "contemporary") return "contemporary";
  if (setting === "historical") return "historical";
  if (setting === "post_apoc" || setting === "postApoc") return "postApoc";
  if (setting === "dungeon") return "dungeon";
  if (setting === "cavern" || setting === "cave") return "cavern";
  return "fantasy";
}

/** Monotonic counter incremented whenever any pixel atlas finishes loading. */
export function getPixelAtlasRevision(): number {
  return ATLAS_REVISION;
}

/** Kick off non-blocking background fetches for the v2 pixel sprite atlases. */
export function preloadPixelAtlasGenres(genres: readonly PixelAtlasGenre[] = ALL_GENRES): void {
  for (const g of genres) ensureGenreLoaded(g);
}

/**
 * Maps HearthWrite Tier 3 Asset IDs across all 7 categories (nature, fantasy,
 * scifi, contemporary, historical, post_apoc, interiors) to their v2 pixel
 * sprite atlas entry. Unmapped IDs fall back seamlessly to procedural stamps.
 */
export const TIER3_TO_PIXEL_ATLAS: Readonly<Record<string, PixelAtlasMapping>> = {
  // --- Nature (shared core + fantasy botanicals — 100% coverage!) ---
  nat_oak_tree:       { genre: "fantasy", slug: "40-oak-tree" },
  nat_hollow_oak:     { genre: "fantasy", slug: "40-oak-tree" },
  nat_birch_grove:    { genre: "fantasy", slug: "40-oak-tree" },
  nat_pine_conifer:   { genre: "fantasy", slug: "41-pine-tree" },
  nat_snow_pine:      { genre: "fantasy", slug: "41-pine-tree" },
  nat_cypress_spire:  { genre: "fantasy", slug: "41-pine-tree" },
  nat_palm_fronds:    { genre: "fantasy", slug: "f19-willow-tree" },
  nat_autumn_maple:   { genre: "fantasy", slug: "f17-autumn-oak" },
  nat_cherry_blossom: { genre: "fantasy", slug: "f18-blossom-tree" },
  nat_weeping_willow: { genre: "fantasy", slug: "f19-willow-tree" },
  nat_dead_snag:      { genre: "fantasy", slug: "42-dead-tree" },
  nat_fallen_log:     { genre: "fantasy", slug: "f20-stump" },
  nat_berry_thicket:  { genre: "fantasy", slug: "44-bush" },
  nat_hedgerow_strip: { genre: "fantasy", slug: "44-bush" },
  nat_fern_cluster:   { genre: "fantasy", slug: "44-bush" },
  nat_cactus_cluster: { genre: "fantasy", slug: "44-bush" },
  nat_marsh_reeds:    { genre: "fantasy", slug: "f21-flowers" },
  nat_lilypads:       { genre: "fantasy", slug: "f21-flowers" },
  nat_mushroom_ring:  { genre: "fantasy", slug: "f21-flowers" },
  nat_moss_boulder:   { genre: "fantasy", slug: "43-rock-mossy" },
  nat_sandstone_rock: { genre: "fantasy", slug: "43-rock-mossy" },
  nat_sea_stack:      { genre: "fantasy", slug: "43-rock-mossy" },
  nat_scree_pile:     { genre: "fantasy", slug: "43-rock-mossy" },
  nat_cairn_marker:   { genre: "fantasy", slug: "f28-broken-pillar" },
  nat_crater_pit:     { genre: "fantasy", slug: "43-rock-mossy" },
  nat_geyser_vent:    { genre: "fantasy", slug: "f22-fountain" },
  nat_hot_spring:     { genre: "fantasy", slug: "f22-fountain" },
  nat_waterfall_pool: { genre: "fantasy", slug: "11-water-deep" },
  nat_stepping_ford:  { genre: "fantasy", slug: "f14-bridge-wood" },
  nat_rope_bridge:    { genre: "fantasy", slug: "f14-bridge-wood" },
  nat_ancient_stump:  { genre: "fantasy", slug: "f20-stump" },
  nat_garden_plot:    { genre: "fantasy", slug: "f36-crop-patch" },
  nat_campfire:       { genre: "fantasy", slug: "f37-camp" },
  nat_camp_tent:      { genre: "fantasy", slug: "f37-camp" },
  nat_standing_stones:{ genre: "fantasy", slug: "f35-stone-circle" },
  nat_stone_well:     { genre: "fantasy", slug: "f25-well" },
  nat_wood_bridge:    { genre: "fantasy", slug: "f14-bridge-wood" },
  nat_stone_bridge:   { genre: "fantasy", slug: "f12-bridge-span" },
  nat_ruin_pillars:   { genre: "fantasy", slug: "f28-broken-pillar" },
  nat_crystal_cluster:{ genre: "scifi",   slug: "15-crystals" },

  // --- Fantasy ---
  fan_courtyard_inn:    { genre: "fantasy", slug: "f01-tavern" },
  fan_cross_guildhall:  { genre: "fantasy", slug: "f01-tavern" },
  fan_thatched_cottage: { genre: "fantasy", slug: "f02-cottage" },
  fan_merchant_rowhouses:{ genre: "fantasy", slug: "f06-bakery" },
  fan_apothecary_shop:  { genre: "fantasy", slug: "f06-bakery" },
  fan_smithy_forge:     { genre: "fantasy", slug: "f03-blacksmith" },
  fan_stone_watchtower: { genre: "fantasy", slug: "f04-watchtower" },
  fan_hillside_windmill:{ genre: "fantasy", slug: "f05-windmill" },
  fan_windmill:         { genre: "fantasy", slug: "f05-windmill" },
  fan_copper_chapel:    { genre: "fantasy", slug: "f07-chapel" },
  fan_grand_abbey:      { genre: "fantasy", slug: "f07-chapel" },
  fan_canal_watermill:  { genre: "fantasy", slug: "f08-watermill" },
  fan_stone_keep:       { genre: "fantasy", slug: "f09-keep" },
  fan_noble_manor:      { genre: "fantasy", slug: "f09-keep" },
  fan_timber_warehouse: { genre: "fantasy", slug: "f10-barn" },
  fan_timber_stables:   { genre: "fantasy", slug: "f10-barn" },
  fan_curtain_wall_seg: { genre: "fantasy", slug: "f15-castle-wall" },
  fan_gatehouse_twin:   { genre: "fantasy", slug: "f16-castle-gate" },
  fan_market_stall:     { genre: "fantasy", slug: "f23-market-stall" },
  fan_market_fountain:  { genre: "fantasy", slug: "f22-fountain" },
  fan_fountain_plaza:   { genre: "fantasy", slug: "f22-fountain" },
  fan_covered_wagon:    { genre: "fantasy", slug: "f24-wagon" },
  fan_cargo_crates:     { genre: "fantasy", slug: "46-crate" },
  fan_crossroads_post:  { genre: "fantasy", slug: "f26-signpost" },
  fan_waystone_arch:    { genre: "fantasy", slug: "f27-ruined-arch" },
  fan_arched_bridge:    { genre: "fantasy", slug: "f12-bridge-span" },
  fan_harbor_pier:      { genre: "fantasy", slug: "f31-pier" },
  fan_harbor_skiff:     { genre: "fantasy", slug: "f32-rowboat" },
  fan_wizard_tower:     { genre: "fantasy", slug: "f33-wizard-tower" },
  fan_alchemist_tower:  { genre: "fantasy", slug: "f33-wizard-tower" },
  fan_harbor_lighthouse:{ genre: "historical", slug: "09-lighthouse" },
  fan_harbor_crane:     { genre: "historical", slug: "10-crane" },
  fan_airship_dock:     { genre: "historical", slug: "02-airship" },

  // --- Sci-Fi ---
  sci_shuttle_craft:    { genre: "scifi", slug: "01-starfighter" },
  sci_colony_rover:     { genre: "scifi", slug: "02-rover" },
  sci_trimaran_skimmer: { genre: "scifi", slug: "03-hovercar" },
  sci_hydro_barge:      { genre: "scifi", slug: "04-hauler" },
  sci_hab_complex:      { genre: "scifi", slug: "05-hab-dome" },
  sci_med_center:       { genre: "scifi", slug: "05-hab-dome" },
  sci_geodesic_biodome: { genre: "scifi", slug: "06-biodome" },
  sci_ag_greenhouses:   { genre: "scifi", slug: "06-biodome" },
  sci_orbital_relay:    { genre: "scifi", slug: "07-comms-tower" },
  sci_orbital_uplink:   { genre: "scifi", slug: "07-comms-tower" },
  sci_hex_citadel:      { genre: "scifi", slug: "08-outpost" },
  sci_research_lab:     { genre: "scifi", slug: "08-outpost" },
  sci_mech_bay:         { genre: "scifi", slug: "09-mech-bay" },
  sci_starship_drydock: { genre: "scifi", slug: "09-mech-bay" },
  sci_drone_bay:        { genre: "scifi", slug: "09-mech-bay" },
  sci_starport_pad:     { genre: "scifi", slug: "10-landing-pad" },
  sci_solar_farm:       { genre: "scifi", slug: "11-solar-array" },
  sci_shield_pylon:     { genre: "scifi", slug: "12-shield-gen" },
  sci_fusion_reactor:   { genre: "scifi", slug: "12-shield-gen" },
  sci_sensor_gate:      { genre: "scifi", slug: "13-airlock-gate" },
  sci_barrier_wall:     { genre: "scifi", slug: "13-airlock-gate" },
  sci_beacon_spire:     { genre: "scifi", slug: "16-holo-beacon" },
  sci_holo_monument:    { genre: "scifi", slug: "16-holo-beacon" },
  sci_tidal_beacon:     { genre: "scifi", slug: "16-holo-beacon" },
  sci_cryo_pods:        { genre: "scifi", slug: "17-escape-pod" },
  sci_cargo_pods:       { genre: "scifi", slug: "18-cargo-pod" },
  sci_cargo_depot:      { genre: "scifi", slug: "18-cargo-pod" },

  // --- Contemporary / Modern ---
  con_sedan_car:        { genre: "contemporary", slug: "01-sedan" },
  con_city_bus:         { genre: "contemporary", slug: "03-bus" },
  con_semi_truck:       { genre: "contemporary", slug: "04-truck" },
  con_suburban_house:   { genre: "contemporary", slug: "05-suburban" },
  con_apartment_lwing:  { genre: "contemporary", slug: "06-apartment" },
  con_midrise_block:    { genre: "contemporary", slug: "06-apartment" },
  con_coffee_corner:    { genre: "contemporary", slug: "07-cafe" },
  con_shopping_plaza:   { genre: "contemporary", slug: "07-cafe" },
  con_gas_station:      { genre: "contemporary", slug: "08-gas-station" },
  con_fuel_depot:       { genre: "contemporary", slug: "08-gas-station" },
  con_glass_tower:      { genre: "contemporary", slug: "09-office" },
  con_civic_library:    { genre: "contemporary", slug: "09-office" },
  con_hospital_wing:    { genre: "contemporary", slug: "09-office" },
  con_warehouse_dist:   { genre: "contemporary", slug: "10-warehouse" },
  con_bus_depot:        { genre: "contemporary", slug: "12-bus-stop" },
  con_steel_bridge:     { genre: "contemporary", slug: "21-bridge-v-span" },
  con_pedestrian_bridge:{ genre: "contemporary", slug: "21-bridge-v-span" },
  con_plaza_fountain:   { genre: "historical",   slug: "16-fountain" },

  // --- Historical / Gaslamp ---
  hist_steam_locomotive:{ genre: "historical", slug: "01-locomotive" },
  hist_stagecoach:      { genre: "historical", slug: "03-carriage" },
  hist_brigantine_ship: { genre: "historical", slug: "04-schooner" },
  hist_galleon_ship:    { genre: "historical", slug: "04-schooner" },
  hist_clocktower:      { genre: "historical", slug: "05-clocktower" },
  hist_georgian_terrace:{ genre: "historical", slug: "06-townhouse" },
  hist_customs_house:   { genre: "historical", slug: "06-townhouse" },
  hist_brick_factory:   { genre: "historical", slug: "07-foundry" },
  hist_foundry_stack:   { genre: "historical", slug: "07-foundry" },
  hist_rail_depot:      { genre: "historical", slug: "08-station" },
  hist_lighthouse:      { genre: "historical", slug: "09-lighthouse" },
  hist_stone_wharf:     { genre: "historical", slug: "10-crane" },
  hist_stone_keep_gate: { genre: "historical", slug: "14-gate" },
  hist_triumphal_arch:  { genre: "historical", slug: "14-gate" },
  hist_cannon_battery:  { genre: "historical", slug: "17-cannon" },
  hist_market_cross:    { genre: "historical", slug: "18-milestone" },
  hist_stone_obelisk:   { genre: "historical", slug: "18-milestone" },

  // --- Post-Apocalyptic ---
  pa_wrecked_car:       { genre: "postApoc", slug: "01-wreck" },
  pa_buggy_raider:      { genre: "postApoc", slug: "02-buggy" },
  pa_wrecked_bus:       { genre: "postApoc", slug: "03-bus" },
  pa_convoy_truck:      { genre: "postApoc", slug: "04-tank" },
  pa_vault_hatch:       { genre: "postApoc", slug: "05-bunker" },
  pa_ruined_shell:      { genre: "postApoc", slug: "05-bunker" },
  pa_watch_outpost:     { genre: "postApoc", slug: "06-watchtower" },
  pa_collapsed_tower:   { genre: "postApoc", slug: "08-overpass" },
  pa_shipping_fort:     { genre: "postApoc", slug: "09-container" },
  pa_tarp_market:       { genre: "postApoc", slug: "10-tent" },
  pa_shanty_shack:      { genre: "postApoc", slug: "10-tent" },
  pa_junk_barricade:    { genre: "postApoc", slug: "11-barricade" },
  pa_water_cistern:     { genre: "postApoc", slug: "12-watertower" },
  pa_rain_catcher:      { genre: "postApoc", slug: "12-watertower" },
  pa_bonfire_beacon:    { genre: "postApoc", slug: "13-barrel-fire" },
  pa_bonfire_pit:       { genre: "postApoc", slug: "13-barrel-fire" },
  pa_drum_barrels:      { genre: "postApoc", slug: "13-barrel-fire" },
  pa_radio_mast:        { genre: "postApoc", slug: "14-radio-mast" },
  pa_signal_dish:       { genre: "postApoc", slug: "14-radio-mast" },
  pa_toxic_pool:        { genre: "postApoc", slug: "18-pipe" },

  // --- Interiors & Dungeons ---
  int_bar_counter:      { genre: "interiors", slug: "13-tavern-bar" },
  int_banquet_table:    { genre: "interiors", slug: "14-table-chairs" },
  int_round_table:      { genre: "interiors", slug: "14-table-chairs" },
  int_conference_table: { genre: "interiors", slug: "14-table-chairs" },
  int_bookshelf:        { genre: "interiors", slug: "15-bookshelf" },
  int_writing_desk:     { genre: "interiors", slug: "16-study-desk" },
  int_scribing_desk:    { genre: "interiors", slug: "16-study-desk" },
  int_hearth_fire:      { genre: "interiors", slug: "17-stone-hearth" },
  int_bed_single:       { genre: "interiors", slug: "18-inn-bed" },
  int_bed_canopy:       { genre: "interiors", slug: "18-inn-bed" },
  int_alchemy_bench:    { genre: "interiors", slug: "20-alchemy-bench" },
  int_lab_counter:      { genre: "interiors", slug: "20-alchemy-bench" },
  int_storage_barrels:  { genre: "interiors", slug: "19-treasure-chest" },
  int_fountain_basin:   { genre: "fantasy",   slug: "f22-fountain" },
};

export function pixelAtlasBaseUrl(): string {
  const win = typeof window !== "undefined" ? (window as unknown as Record<string, unknown>) : null;
  const themeUrl =
    typeof win?.HW_THEME_URL === "string"
      ? win.HW_THEME_URL
      : "/WordPressWebsite/wp-content/themes/kadence-child";
  return `${themeUrl.replace(/\/$/, "")}/app/atlas-pixel-atlases`;
}

export function onPixelAtlasReady(cb: () => void): () => void {
  LISTENERS.add(cb);
  return () => {
    LISTENERS.delete(cb);
  };
}

function notifyReady(): void {
  ATLAS_REVISION += 1;
  for (const cb of LISTENERS) cb();
}

function ensureGenreLoaded(genre: PixelAtlasGenre): LoadedAtlas | null {
  if (typeof window === "undefined" || typeof Image === "undefined" || typeof fetch === "undefined") {
    return null;
  }
  const cached = ATLAS_CACHE.get(genre);
  if (cached) return cached;

  const entry: LoadedAtlas = { status: "loading", img: null, bySlug: new Map() };
  ATLAS_CACHE.set(genre, entry);

  const base = pixelAtlasBaseUrl();
  fetch(`${base}/${genre}_atlas.json`)
    .then((res) => (res.ok ? (res.json() as Promise<PixelAtlasManifest>) : Promise.reject(new Error("404"))))
    .then((manifest) => {
      for (const s of manifest.sprites) entry.bySlug.set(s.slug, s);
      const img = new Image();
      img.decoding = "async";
      img.onload = () => {
        entry.img = img;
        entry.status = "ready";
        notifyReady();
      };
      img.onerror = () => {
        entry.status = "missing";
      };
      img.src = `${base}/${manifest.atlasImage}`;
    })
    .catch(() => {
      entry.status = "missing";
    });

  return entry;
}

function drawDirectionalShadow(
  ctx: CanvasRenderingContext2D,
  dx: number,
  dy: number,
  dw: number,
  dh: number,
  shadowKind: PixelAtlasShadowKind,
): void {
  if (shadowKind === "none") return;
  const bottomY = dy + dh;
  ctx.save();
  if (shadowKind === "building") {
    // Soft grounded ambient-occlusion edge + subtle right-side sun cast (no thick pedestal platform!)
    ctx.fillStyle = "rgba(12, 18, 22, 0.20)";
    ctx.fillRect(dx + 3, bottomY - 2, Math.max(4, dw - 5), 3);
    const castX = Math.round(Math.min(10, dw * 0.12));
    const castY = Math.round(Math.min(6, dh * 0.06));
    const wallH = Math.round(dh * 0.42);
    ctx.fillStyle = "rgba(14, 20, 26, 0.14)";
    ctx.beginPath();
    ctx.moveTo(dx + dw - 2, bottomY - wallH);
    ctx.lineTo(dx + dw - 2 + castX, bottomY - wallH + castY);
    ctx.lineTo(dx + dw - 2 + castX, bottomY - 1 + castY);
    ctx.lineTo(dx + dw - 2, bottomY - 1);
    ctx.closePath();
    ctx.fill();
  } else if (shadowKind === "vehicle") {
    ctx.fillStyle = "rgba(10, 14, 18, 0.28)";
    ctx.fillRect(dx + 2, dy + Math.round(dh * 0.14), Math.max(4, dw - 3), Math.max(4, Math.round(dh * 0.80)));
  } else {
    // Grounded directional shadow offset down-right from base
    ctx.fillStyle = "rgba(12, 18, 22, 0.22)";
    ctx.beginPath();
    ctx.ellipse(dx + dw * 0.58, bottomY - 2, Math.max(4, dw * 0.38), Math.max(3, dh * 0.14), 0.1, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

const FALLBACK_POOLS: Record<string, { genre: PixelAtlasGenre; slugs: readonly string[] }> = {
  nat_:  { genre: "fantasy",      slugs: ["40-oak-tree", "41-pine-tree", "43-rock-mossy", "44-bush", "f20-stump"] },
  fan_:  { genre: "fantasy",      slugs: ["f02-cottage", "f01-tavern", "f03-blacksmith", "f06-bakery", "f07-chapel", "f09-keep"] },
  sci_:  { genre: "scifi",        slugs: ["05-hab-dome", "06-biodome", "08-outpost", "09-mech-bay", "07-comms-tower", "11-solar-array"] },
  con_:  { genre: "contemporary", slugs: ["05-suburban", "06-apartment", "07-cafe", "09-office", "10-warehouse", "08-gas-station"] },
  hist_: { genre: "historical",   slugs: ["06-townhouse", "07-foundry", "08-station", "05-clocktower", "09-lighthouse", "15-newsstand"] },
  pa_:   { genre: "postApoc",     slugs: ["05-bunker", "06-watchtower", "07-gas-ruin", "09-container", "10-tent", "12-watertower"] },
  int_:  { genre: "interiors",    slugs: ["14-table-chairs", "15-bookshelf", "16-study-desk", "17-stone-hearth", "18-inn-bed", "19-treasure-chest"] },
};

function hashString(str: string): number {
  let h = 2166136261;
  for (let i = 0; i < str.length; i++) {
    h ^= str.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return h >>> 0;
}

/**
 * Resolves ANY HearthWrite Tier 3 Asset ID to a guaranteed v2 pixel atlas
 * sprite (explicit 1:1 mapping first, deterministic genre pool fallback second)
 * so generated maps never mix old procedural stamps with new pixel sprites.
 */
export function resolvePixelAtlasMapping(assetId: string): PixelAtlasMapping | null {
  const direct = TIER3_TO_PIXEL_ATLAS[assetId];
  if (direct) return direct;
  for (const [prefix, pool] of Object.entries(FALLBACK_POOLS)) {
    if (assetId.startsWith(prefix)) {
      const slug = pool.slugs[hashString(assetId) % pool.slugs.length];
      return { genre: pool.genre, slug };
    }
  }
  return null;
}

/**
 * Draws a specific sprite directly by `(genre, slug)` from the v2 pixel atlas.
 * Used by `renderCity.ts` for buildings, trees, and towers, as well as `drawPixelAtlasAsset`.
 */
export function drawPixelAtlasSprite(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  x: number,
  y: number,
  size: number,
  rotRad = 0,
  flipX = false,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return false;

  const maxDim = Math.max(rect.w, rect.h);
  const scale = maxDim > 0 ? (size * 1.15) / maxDim : 1;
  const dw = Math.max(4, Math.round(rect.w * scale));
  const dh = Math.max(4, Math.round(rect.h * scale));
  const dx = Math.round(-dw * 0.5);
  const dy = Math.round(-dh * 0.5);

  ctx.save();
  ctx.translate(x, y);
  if (rotRad !== 0) ctx.rotate(rotRad);
  ctx.imageSmoothingEnabled = false;
  // Draw cast shadow BEFORE flipX so global sun direction stays 100% consistent!
  drawDirectionalShadow(ctx, dx, dy, dw, dh, rect.shadowKind);
  if (flipX) ctx.scale(-1, 1);
  ctx.drawImage(atlas.img, rect.x, rect.y, rect.w, rect.h, dx, dy, dw, dh);
  ctx.restore();
  return true;
}

/**
 * Attempts to draw a HearthWrite Tier 3 asset from the loaded v2 pixel sprite
 * atlas. Returns `true` if drawn, or `false` if still loading / non-DOM.
 */
export function drawPixelAtlasAsset(
  ctx: CanvasRenderingContext2D,
  assetId: string,
  x: number,
  y: number,
  size: number,
  rotRad = 0,
  preferredGenre?: PixelAtlasGenre,
): boolean {
  const mapping = resolvePixelAtlasMapping(assetId);
  if (!mapping) return false;
  const genre =
    preferredGenre &&
    preferredGenre !== "interiors" &&
    mapping.genre === "fantasy" &&
    SHARED_EXTERIOR_SLUGS.has(mapping.slug)
      ? preferredGenre
      : mapping.genre;
  return drawPixelAtlasSprite(ctx, genre, mapping.slug, x, y, size, rotRad);
}

const TILE_CANVAS_CACHE = new Map<string, HTMLCanvasElement>();

/**
 * Draws a crisp, Moire-free native pixel-art road tile at exact `(x, y, size)`
 * for any 4-bit cardinal mask (`N=1, E=2, S=4, W=8`) so cobblestones, curbs,
 * asphalt lane dashes, and sci-fi deck panels stay razor-sharp at 32px!
 */
export function drawCrispPixelRoadTile(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  mask: number,
  isPlaza = false,
): void {
  const hasN = (mask & 1) !== 0;
  const hasE = (mask & 2) !== 0;
  const hasS = (mask & 4) !== 0;
  const hasW = (mask & 8) !== 0;

  const styles: Record<PixelAtlasGenre, {
    base: string; alt: string; mortar: string; curb: string; curbDark: string; lane?: string;
  }> = {
    fantasy:      { base: "#9b9384", alt: "#8d8577", mortar: "#6c655a", curb: "#b4ac9c", curbDark: "#534d44" },
    historical:   { base: "#8b8882", alt: "#7d7a74", mortar: "#5c5a55", curb: "#a8a49c", curbDark: "#464440" },
    contemporary: { base: "#474c54", alt: "#42474f", mortar: "#393e46", curb: "#9aa0a8", curbDark: "#2d3138", lane: "#d8b44c" },
    scifi:        { base: "#53606c", alt: "#4b5762", mortar: "#36404a", curb: "#7d90a0", curbDark: "#273038", lane: "#62d4e8" },
    postApoc:     { base: "#6c665c", alt: "#615b52", mortar: "#49443d", curb: "#80796d", curbDark: "#38342e" },
    interiors:    { base: "#9b9384", alt: "#8d8577", mortar: "#6c655a", curb: "#b4ac9c", curbDark: "#534d44" },
    dungeon:      { base: "#6a6672", alt: "#5e5a66", mortar: "#3c3944", curb: "#84808c", curbDark: "#2b2832" },
    cavern:       { base: "#3e3a42", alt: "#35313a", mortar: "#25222a", curb: "#544f5a", curbDark: "#1c1921" },
  };
  const st = styles[genre];
  const m = isPlaza ? 0 : 3; // 3px verge inset -> 26px road width everywhere (including junctions!)
  const hLeft = hasW ? 0 : m;
  const hRight = hasE ? size : size - m;
  const vTop = hasN ? 0 : m;
  const vBot = hasS ? size : size - m;

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  // Clip strictly to the exact union of connected road arms (keeping 3x3 corner grass notches intact!)
  ctx.beginPath();
  if (isPlaza) {
    ctx.rect(x, y, size, size);
  } else {
    // Center core (always 26x26) + horizontal arm + vertical arm
    ctx.rect(x + hLeft, y + m, hRight - hLeft, size - m * 2);
    ctx.rect(x + m, y + vTop, size - m * 2, vBot - vTop);
  }
  ctx.clip();

  // 1) Crisp stone/asphalt base fill
  ctx.fillStyle = st.base;
  ctx.fillRect(x, y, size, size);

  // 2) Genre-authentic pixel texture (zero Moire!)
  if (genre === "fantasy" || genre === "historical" || genre === "interiors" || genre === "dungeon") {
    // Staggered 8x6 cobblestone ashlar pattern at crisp 2px pixel scale
    const bw = 8;
    const bh = 6;
    for (let ry = 0; ry < size; ry += bh) {
      const rowIdx = Math.floor(ry / bh);
      const xOff = (rowIdx & 1) * 4;
      for (let rx = -xOff; rx < size; rx += bw) {
        const bx = Math.max(0, rx);
        const ex = Math.min(size, rx + bw);
        const by = ry;
        const ey = Math.min(size, ry + bh);
        if (ex - bx < 2 || ey - by < 2) continue;
        const hash = ((Math.floor((x + rx) / bw) * 37 + Math.floor((y + ry) / bh) * 17) & 3);
        ctx.fillStyle = hash === 0 ? st.alt : st.base;
        ctx.fillRect(x + bx, y + by, ex - bx, ey - by);
        // Subtle 1px mortar joint on right & bottom
        ctx.fillStyle = st.mortar;
        ctx.fillRect(x + bx, y + ey - 1, ex - bx, 1);
        ctx.fillRect(x + ex - 1, y + by, 1, ey - by);
      }
    }
  } else if (genre === "contemporary" || genre === "scifi") {
    // Crisp asphalt / deck seams + dashed centerline on straight runs
    if (!isPlaza && st.lane) {
      ctx.fillStyle = st.lane;
      const horiz = (hasE || hasW) && !(hasN || hasS);
      const vert = (hasN || hasS) && !(hasE || hasW);
      if (horiz) {
        ctx.fillRect(x + 4, y + Math.floor(size * 0.5) - 1, 8, 2);
        ctx.fillRect(x + 20, y + Math.floor(size * 0.5) - 1, 8, 2);
      } else if (vert) {
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 4, 2, 8);
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 20, 2, 8);
      }
    }
  } else {
    // Post-apoc cracked weathered concrete slabs
    ctx.fillStyle = st.alt;
    ctx.fillRect(x + m + 2, y + m + 2, size - m * 2 - 4, Math.floor((size - m * 2) * 0.45));
    ctx.fillStyle = st.mortar;
    ctx.fillRect(x + m + 4, y + Math.floor(size * 0.5), size - m * 2 - 8, 1);
    ctx.fillRect(x + Math.floor(size * 0.5), y + m + 4, 1, size - m * 2 - 8);
  }

  // 3) Crisp 2px curbs along EVERY grass-facing edge (including the 4 inner junction corners!)
  if (!isPlaza) {
    // Top edge of horizontal arms
    if (!hasN) {
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + hLeft, y + m, hRight - hLeft, 1);
      ctx.fillStyle = st.curb;     ctx.fillRect(x + hLeft, y + m + 1, hRight - hLeft, 2);
    } else {
      if (hasW) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x, y + m, m + 1, 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x, y + m + 1, m + 2, 2);
      }
      if (hasE) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + m, m + 1, 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 2, y + m + 1, m + 2, 2);
      }
    }
    // Bottom edge of horizontal arms
    if (!hasS) {
      ctx.fillStyle = st.curb;     ctx.fillRect(x + hLeft, y + size - m - 3, hRight - hLeft, 2);
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + hLeft, y + size - m - 1, hRight - hLeft, 1);
    } else {
      if (hasW) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x, y + size - m - 3, m + 2, 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x, y + size - m - 1, m + 1, 1);
      }
      if (hasE) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 2, y + size - m - 3, m + 2, 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + size - m - 1, m + 1, 1);
      }
    }
    // Left edge of vertical arms
    if (!hasW) {
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + m, y + vTop, 1, vBot - vTop);
      ctx.fillStyle = st.curb;     ctx.fillRect(x + m + 1, y + vTop, 2, vBot - vTop);
    } else {
      if (hasN) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + m, y, 1, m + 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x + m + 1, y, 2, m + 2);
      }
      if (hasS) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + m, y + size - m - 1, 1, m + 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x + m + 1, y + size - m - 2, 2, m + 2);
      }
    }
    // Right edge of vertical arms
    if (!hasE) {
      ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 3, y + vTop, 2, vBot - vTop);
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + vTop, 1, vBot - vTop);
    } else {
      if (hasN) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 3, y, 2, m + 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y, 1, m + 1);
      }
      if (hasS) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 3, y + size - m - 2, 2, m + 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + size - m - 1, 1, m + 1);
      }
    }
  }
  ctx.restore();
}

/**
 * Extracts a single sprite from a loaded v2 pixel atlas into a crisp offscreen
 * tile canvas so callers can create `CanvasPattern` fills for floors, plazas,
 * walls, and water with `imageSmoothingEnabled = false`.
 */
export function getPixelAtlasTileCanvas(
  genre: PixelAtlasGenre,
  slug: string,
  tileSize = 40,
): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return null;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return null;
  const key = `${genre}:${slug}:${tileSize}`;
  const cached = TILE_CANVAS_CACHE.get(key);
  if (cached) return cached;

  const c = document.createElement("canvas");
  c.width = tileSize;
  c.height = tileSize;
  const tctx = c.getContext("2d");
  if (!tctx) return null;
  tctx.imageSmoothingEnabled = false;
  tctx.drawImage(atlas.img, rect.x, rect.y, rect.w, rect.h, 0, 0, tileSize, tileSize);
  TILE_CANVAS_CACHE.set(key, c);
  return c;
}

/**
 * Returns a crisp native pixel-art Sci-Fi metallic starship deck plate pattern
 * or reinforced Bunker concrete floor pattern (zero medieval flagstones in spaceships!).
 */
export function createPixelInteriorTechPattern(
  ctx: CanvasRenderingContext2D,
  variant: "starship" | "bunker",
  tileSize = 32,
): CanvasPattern | null {
  if (typeof document === "undefined") return null;
  const key = `techfloor:${variant}:${tileSize}`;
  let c = TILE_CANVAS_CACHE.get(key);
  if (!c) {
    c = document.createElement("canvas");
    c.width = tileSize;
    c.height = tileSize;
    const g = c.getContext("2d");
    if (!g) return null;
    if (variant === "starship") {
      // Ribbed dark titanium-slate deck plating with subtle cyan seam rivets
      g.fillStyle = "#2f3b47";
      g.fillRect(0, 0, tileSize, tileSize);
      g.fillStyle = "#364452";
      g.fillRect(2, 2, tileSize - 4, tileSize - 4);
      // Deck plate panel border & center rib
      g.fillStyle = "#222b35";
      g.fillRect(0, tileSize - 2, tileSize, 2);
      g.fillRect(tileSize - 2, 0, 2, tileSize);
      g.fillStyle = "#293440";
      g.fillRect(2, Math.floor(tileSize * 0.5), tileSize - 4, 2);
      // Corner bolts & subtle highlight
      g.fillStyle = "#52667a";
      g.fillRect(4, 4, 2, 2);
      g.fillRect(tileSize - 6, 4, 2, 2);
      g.fillRect(4, tileSize - 6, 2, 2);
      g.fillRect(tileSize - 6, tileSize - 6, 2, 2);
    } else {
      // Reinforced subterranean concrete bunker slabs
      g.fillStyle = "#484d52";
      g.fillRect(0, 0, tileSize, tileSize);
      g.fillStyle = "#50555b";
      g.fillRect(1, 1, tileSize - 3, tileSize - 3);
      g.fillStyle = "#373b40";
      g.fillRect(0, tileSize - 2, tileSize, 2);
      g.fillRect(tileSize - 2, 0, 2, tileSize);
      g.fillStyle = "#5b6168";
      g.fillRect(3, 3, 2, 2);
      g.fillRect(tileSize - 6, tileSize - 6, 2, 2);
    }
    TILE_CANVAS_CACHE.set(key, c);
  }
  return ctx.createPattern(c, "repeat");
}

/** Returns a crisp pixel-art CanvasPattern backed by a v2 atlas tile sprite. */
export function createPixelAtlasPattern(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  tileSize = 40,
): CanvasPattern | null {
  const tile = getPixelAtlasTileCanvas(genre, slug, tileSize);
  if (!tile) return null;
  return ctx.createPattern(tile, "repeat");
}

/**
 * Returns a crisp genre-matched pixel-art grass/ground tile pattern (matching
 * the v2 Pixor pixel-art palette with subtle 2px pixel grass tufts & dither).
 */
export function createPixelGroundPattern(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  tileSize = 64,
): CanvasPattern | null {
  if (typeof document === "undefined") return null;
  const key = `ground:${genre}:${tileSize}`;
  let c = TILE_CANVAS_CACHE.get(key);
  if (!c) {
    c = document.createElement("canvas");
    c.width = tileSize;
    c.height = tileSize;
    const gctx = c.getContext("2d");
    if (!gctx) return null;
    const palettes: Record<PixelAtlasGenre, [string, string, string, string]> = {
      fantasy:      ["#4c7f3b", "#437233", "#588d45", "#3b652d"],
      contemporary: ["#538444", "#49773b", "#5f9250", "#3f6933"],
      scifi:        ["#4a5f58", "#41544e", "#556c64", "#384843"],
      historical:   ["#58753e", "#4d6835", "#648348", "#425a2d"],
      postApoc:     ["#6d6644", "#60593b", "#7a734f", "#524c32"],
      interiors:    ["#4c7f3b", "#437233", "#588d45", "#3b652d"],
      dungeon:      ["#383542", "#2f2c38", "#433f4e", "#26232e"],
      cavern:       ["#2a2730", "#221f28", "#332f3a", "#1b1820"],
    };
    const [base, dark, light, accent] = palettes[genre];
    gctx.fillStyle = base;
    gctx.fillRect(0, 0, tileSize, tileSize);
    const px = 2;
    for (let y = 0; y < tileSize; y += px) {
      for (let x = 0; x < tileSize; x += px) {
        const h = Math.imul((x * 374761393 + y * 668265263) ^ 0x5bf03635, 1274126177) >>> 0;
        const r = (h & 0xff) / 255;
        if (r < 0.08) {
          gctx.fillStyle = dark;
          gctx.fillRect(x, y, px, px);
        } else if (r < 0.14) {
          gctx.fillStyle = light;
          gctx.fillRect(x, y, px, px);
        } else if (r < 0.165) {
          // 2-pixel grass tuft pair
          gctx.fillStyle = accent;
          gctx.fillRect(x, y, px, px);
          gctx.fillRect((x + px) % tileSize, y, px, px);
        }
      }
    }
    TILE_CANVAS_CACHE.set(key, c);
  }
  return ctx.createPattern(c, "repeat");
}

/**
 * Stamps a repeatable pixel sprite (such as `23-road-h` or `37-stonewall-h`)
 * seamlessly along a straight segment from `(x1, y1)` to `(x2, y2)`.
 */
export function drawPixelTiledSegment(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  x1: number,
  y1: number,
  x2: number,
  y2: number,
  thickness: number,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return false;

  const dx = x2 - x1;
  const dy = y2 - y1;
  const len = Math.hypot(dx, dy);
  if (len < 2) return true;
  const ang = Math.atan2(dy, dx);
  const step = Math.max(12, thickness);
  const count = Math.max(1, Math.ceil(len / step));
  const segLen = len / count;

  ctx.save();
  ctx.translate(x1, y1);
  ctx.rotate(ang);
  ctx.imageSmoothingEnabled = false;
  for (let i = 0; i < count; i++) {
    ctx.drawImage(
      atlas.img,
      rect.x,
      rect.y,
      rect.w,
      rect.h,
      Math.floor(i * segLen) - 1,
      Math.round(-thickness * 0.5),
      Math.ceil(segLen) + 2,
      Math.round(thickness),
    );
  }
  ctx.restore();
  return true;
}

/**
 * Draws a crisp v2 pixel-art road polyline using the genre's `23-road-h` tile
 * along every segment plus `30-road-x` at polyline vertices/joints.
 */
export function drawPixelRoadPolyline(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  pts: ReadonlyArray<readonly [number, number]>,
  width: number,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  if (pts.length < 2) return true;
  const tileW = Math.max(18, Math.round(width * 1.15));
  for (let i = 1; i < pts.length; i++) {
    drawPixelTiledSegment(ctx, genre, "23-road-h", pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1], tileW);
  }
  const jRect = atlas.bySlug.get("30-road-x");
  if (jRect && pts.length > 2) {
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    for (let i = 1; i < pts.length - 1; i++) {
      ctx.drawImage(
        atlas.img,
        jRect.x,
        jRect.y,
        jRect.w,
        jRect.h,
        Math.round(pts[i][0] - tileW * 0.5),
        Math.round(pts[i][1] - tileW * 0.5),
        tileW,
        tileW,
      );
    }
    ctx.restore();
  }
  return true;
}

/**
 * Draws a 3-piece pixel-art bridge (`20-bridge-v-top` / `21-bridge-v-span` /
 * `22-bridge-v-bot`) oriented along any river crossing.
 */
export function drawPixelBridge(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  cx: number,
  cy: number,
  span: number,
  width: number,
  angle: number,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const topR = atlas.bySlug.get("20-bridge-v-top");
  const midR = atlas.bySlug.get("21-bridge-v-span");
  const botR = atlas.bySlug.get("22-bridge-v-bot");
  if (!topR || !midR || !botR) return false;

  const w = Math.max(24, Math.round(width * 1.45));
  const totalLen = Math.max(42, Math.round(span));
  const endLen = Math.min(w, Math.round(totalLen * 0.32));
  const midLen = Math.max(8, totalLen - endLen * 2);

  ctx.save();
  ctx.translate(cx, cy);
  // 20/21/22 bridge sprites are vertical (N-S), so rotate by angle - PI/2 to align with crossing
  ctx.rotate(angle - Math.PI * 0.5);
  ctx.imageSmoothingEnabled = false;
  const x0 = Math.round(-w * 0.5);
  const y0 = Math.round(-totalLen * 0.5);
  ctx.drawImage(atlas.img, topR.x, topR.y, topR.w, topR.h, x0, y0, w, endLen + 1);
  ctx.drawImage(atlas.img, midR.x, midR.y, midR.w, midR.h, x0, y0 + endLen, w, midLen + 1);
  ctx.drawImage(atlas.img, botR.x, botR.y, botR.w, botR.h, x0, y0 + endLen + midLen, w, endLen);
  ctx.restore();
  return true;
}
