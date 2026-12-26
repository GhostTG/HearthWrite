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

export type PixelAtlasCompassDir = "s" | "se" | "e" | "ne" | "n" | "nw" | "w" | "sw";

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
  page?: number;
}

export interface PixelAtlasManifest {
  version: number;
  pipeline?: string;
  genre: PixelAtlasGenre;
  title: string;
  atlasImage: string;
  pages?: string[];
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
  pages: Array<HTMLImageElement | null>;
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
  // --- Nature (Base Nature & Biomes v5 — 66 bespoke style-locked 3D->pixel sprites!) ---
  nat_oak_tree:       { genre: "fantasy", slug: "n01-ancient-oak" },
  nat_hollow_oak:     { genre: "fantasy", slug: "n01-ancient-oak" },
  nat_birch_grove:    { genre: "fantasy", slug: "n02-birch-grove" },
  nat_pine_conifer:   { genre: "fantasy", slug: "41-pine-tree" },
  nat_snow_pine:      { genre: "fantasy", slug: "n03-snow-pine" },
  nat_cypress_spire:  { genre: "fantasy", slug: "n04-cypress-spire" },
  nat_palm_fronds:    { genre: "fantasy", slug: "n05-tropical-palm" },
  nat_autumn_maple:   { genre: "fantasy", slug: "n12-autumn-maple" },
  nat_cherry_blossom: { genre: "fantasy", slug: "f18-blossom-tree" },
  nat_weeping_willow: { genre: "fantasy", slug: "n06-swamp-willow" },
  nat_dead_snag:      { genre: "fantasy", slug: "n13-deadwood-snag" },
  nat_fallen_log:     { genre: "fantasy", slug: "n29-fallen-mossy-log" },
  nat_berry_thicket:  { genre: "fantasy", slug: "n25-berry-thicket" },
  nat_hedgerow_strip: { genre: "fantasy", slug: "n26-hedge-h" },
  nat_fern_cluster:   { genre: "fantasy", slug: "n19-fern-cluster" },
  nat_cactus_cluster: { genre: "fantasy", slug: "n09-saguaro-cactus" },
  nat_marsh_reeds:    { genre: "fantasy", slug: "n20-cattails-reeds" },
  nat_lilypads:       { genre: "fantasy", slug: "n21-lily-pads-lotus" },
  nat_mushroom_ring:  { genre: "fantasy", slug: "n30-mushroom-fairy-ring" },
  nat_moss_boulder:   { genre: "fantasy", slug: "n37-boulder-cluster" },
  nat_sandstone_rock: { genre: "fantasy", slug: "n39-sandstone-mesa" },
  nat_sea_stack:      { genre: "fantasy", slug: "n38-sandstone-arch" },
  nat_scree_pile:     { genre: "fantasy", slug: "n37-boulder-cluster" },
  nat_cairn_marker:   { genre: "fantasy", slug: "n45-stone-cairn" },
  nat_crater_pit:     { genre: "fantasy", slug: "n41-basalt-columns" },
  nat_geyser_vent:    { genre: "fantasy", slug: "n42-hotspring-geyser" },
  nat_hot_spring:     { genre: "fantasy", slug: "n42-hotspring-geyser" },
  nat_waterfall_pool: { genre: "fantasy", slug: "n43-waterfall-pool" },
  nat_stepping_ford:  { genre: "fantasy", slug: "n48-log-footbridge" },
  nat_rope_bridge:    { genre: "fantasy", slug: "n48-log-footbridge" },
  nat_ancient_stump:  { genre: "fantasy", slug: "n18-giant-sequoia-stump" },
  nat_garden_plot:    { genre: "fantasy", slug: "n22-wildflower-meadow" },
  nat_campfire:       { genre: "fantasy", slug: "n49-woodland-campfire" },
  nat_camp_tent:      { genre: "fantasy", slug: "n50-ranger-tent" },
  nat_standing_stones:{ genre: "fantasy", slug: "n44-standing-stones" },
  nat_stone_well:     { genre: "fantasy", slug: "f25-well" },
  nat_wood_bridge:    { genre: "fantasy", slug: "n48-log-footbridge" },
  nat_stone_bridge:   { genre: "fantasy", slug: "n47-stone-footbridge" },
  nat_ruin_pillars:   { genre: "fantasy", slug: "n46-ruined-obelisk" },
  nat_crystal_cluster:{ genre: "fantasy", slug: "n40-ice-spire-cluster" },

  // --- Fantasy (40/40 explicit 1:1 mappings) ---
  fan_courtyard_inn:    { genre: "fantasy",    slug: "f01-tavern" },
  fan_cross_guildhall:  { genre: "historical", slug: "h29-coaching-inn" },
  fan_thatched_cottage: { genre: "fantasy",    slug: "f02-cottage" },
  fan_merchant_rowhouses:{ genre: "fantasy",   slug: "f06-bakery" },
  fan_apothecary_shop:  { genre: "historical", slug: "h26-apothecary" },
  fan_smithy_forge:     { genre: "fantasy",    slug: "f03-blacksmith" },
  fan_stone_watchtower: { genre: "fantasy",    slug: "f04-watchtower" },
  fan_hillside_windmill:{ genre: "fantasy",    slug: "f05-windmill" },
  fan_windmill:         { genre: "fantasy",    slug: "f05-windmill" },
  fan_copper_chapel:    { genre: "fantasy",    slug: "f07-chapel" },
  fan_grand_abbey:      { genre: "historical", slug: "h20-gothic-cathedral" },
  fan_canal_watermill:  { genre: "fantasy",    slug: "f08-watermill" },
  fan_stone_keep:       { genre: "fantasy",    slug: "f09-keep" },
  fan_noble_manor:      { genre: "historical", slug: "h24-victorian-manor" },
  fan_guard_barracks:   { genre: "fantasy",    slug: "f38-crypt" },
  fan_amphitheater:     { genre: "historical", slug: "h34-bandstand" },
  fan_timber_warehouse: { genre: "fantasy",    slug: "f10-barn" },
  fan_timber_stables:   { genre: "fantasy",    slug: "f10-barn-e" },
  fan_curtain_wall_seg: { genre: "fantasy",    slug: "f15-castle-wall" },
  fan_gatehouse_twin:   { genre: "fantasy",    slug: "f16-castle-gate" },
  fan_market_stall:     { genre: "fantasy",    slug: "f23-market-stall" },
  fan_market_fountain:  { genre: "fantasy",    slug: "f22-fountain" },
  fan_fountain_plaza:   { genre: "fantasy",    slug: "f22-fountain" },
  fan_covered_wagon:    { genre: "fantasy",    slug: "f24-wagon" },
  fan_cargo_crates:     { genre: "fantasy",    slug: "46-crate" },
  fan_crossroads_post:  { genre: "fantasy",    slug: "f26-signpost" },
  fan_waystone_arch:    { genre: "fantasy",    slug: "f27-ruined-arch" },
  fan_arched_bridge:    { genre: "fantasy",    slug: "f12-bridge-span" },
  fan_harbor_pier:      { genre: "fantasy",    slug: "f31-pier" },
  fan_drydock_slipway:  { genre: "fantasy",    slug: "f31-pier-ew" },
  fan_harbor_skiff:     { genre: "fantasy",    slug: "f32-rowboat" },
  fan_cargo_cog:        { genre: "historical", slug: "04-schooner" },
  fan_lateen_sloop:     { genre: "historical", slug: "h42-canal-barge" },
  fan_wizard_tower:     { genre: "fantasy",    slug: "f33-wizard-tower" },
  fan_alchemist_tower:  { genre: "fantasy",    slug: "f33-wizard-tower" },
  fan_siege_trebuchet:  { genre: "historical", slug: "17-cannon" },
  fan_runic_obelisk:    { genre: "historical", slug: "h35-stone-monument" },
  fan_harbor_lighthouse:{ genre: "historical", slug: "09-lighthouse" },
  fan_harbor_crane:     { genre: "historical", slug: "10-crane" },
  fan_airship_dock:     { genre: "historical", slug: "02-airship" },

  // --- Sci-Fi & Starport (40/40 explicit 1:1 mappings — wired to high-craft v2!) ---
  sci_shuttle_craft:    { genre: "scifi", slug: "s75-interceptor-ship" },
  sci_colony_rover:     { genre: "scifi", slug: "s76-cargo-crawler" },
  sci_trimaran_skimmer: { genre: "scifi", slug: "s35-speeder-h" },
  sci_hydro_barge:      { genre: "scifi", slug: "s31-freighter-ship" },
  sci_dredger_drone:    { genre: "scifi", slug: "s37-hover-drone" },
  sci_hab_complex:      { genre: "scifi", slug: "s29-colony-barrack" },
  sci_med_center:       { genre: "scifi", slug: "s70-medbay-clinic" },
  sci_geodesic_biodome: { genre: "scifi", slug: "06-biodome" },
  sci_ag_greenhouses:   { genre: "scifi", slug: "s25-hydroponic-bay" },
  sci_orbital_relay:    { genre: "scifi", slug: "s21-control-tower" },
  sci_orbital_uplink:   { genre: "scifi", slug: "s59-radar-dish" },
  sci_orbital_elevator: { genre: "scifi", slug: "s23-cyber-arcology" },
  sci_hex_citadel:      { genre: "scifi", slug: "s23-cyber-arcology" },
  sci_research_lab:     { genre: "scifi", slug: "s24-cryo-lab" },
  sci_mech_bay:         { genre: "scifi", slug: "s33-heavy-mech" },
  sci_starship_drydock: { genre: "scifi", slug: "s20-starport-hangar" },
  sci_drone_bay:        { genre: "scifi", slug: "s32-dropship" },
  sci_starport_pad:     { genre: "scifi", slug: "s73-landing-pad" },
  sci_solar_farm:       { genre: "scifi", slug: "s72-solar-powerplant" },
  sci_shield_pylon:     { genre: "scifi", slug: "s47-energy-pylon" },
  sci_fusion_reactor:   { genre: "scifi", slug: "s22-fusion-reactor" },
  sci_hydro_plant:      { genre: "scifi", slug: "s28-refinery-silo" },
  sci_water_reclaimer:  { genre: "scifi", slug: "s28-refinery-silo" },
  sci_coolant_tanks:    { genre: "scifi", slug: "s58-fuel-cells" },
  sci_wind_turbine:     { genre: "scifi", slug: "s74-mining-drill" },
  sci_shade_pavilion:   { genre: "scifi", slug: "s71-cyber-market" },
  sci_alloy_pier:       { genre: "scifi", slug: "s42-deck-grate" },
  sci_gantry_crane:     { genre: "scifi", slug: "s74-mining-drill" },
  sci_maglev_station:   { genre: "scifi", slug: "s43-monorail-h" },
  sci_maglev_bridge:    { genre: "scifi", slug: "s43-monorail-h" },
  sci_plasma_conduit:   { genre: "scifi", slug: "s51-conduit-h" },
  sci_hydro_tower:      { genre: "scifi", slug: "s21-control-tower" },
  sci_sensor_gate:      { genre: "scifi", slug: "s79-airlock-bulkhead" },
  sci_barrier_wall:     { genre: "scifi", slug: "s61-barricade-h" },
  sci_beacon_spire:     { genre: "scifi", slug: "s30-warp-gate" },
  sci_holo_monument:    { genre: "scifi", slug: "s65-alien-obelisk" },
  sci_tidal_beacon:     { genre: "scifi", slug: "s54-holo-billboard" },
  sci_cryo_pods:        { genre: "scifi", slug: "s55-cryo-pod" },
  sci_cargo_pods:       { genre: "scifi", slug: "s57-scifi-crates" },
  sci_cargo_depot:      { genre: "scifi", slug: "s20-starport-hangar" },

  // --- Contemporary / Modern (40/40 explicit 1:1 mappings — wired to high-craft v2!) ---
  con_sedan_car:        { genre: "contemporary", slug: "m39-sports-coupe-h" },
  con_city_bus:         { genre: "contemporary", slug: "03-bus" },
  con_semi_truck:       { genre: "contemporary", slug: "m36-box-truck-h" },
  con_marina_yacht:     { genre: "historical",   slug: "h41-paddle-steamer" },
  con_suburban_house:   { genre: "contemporary", slug: "m70-colonial-house" },
  con_apartment_lwing:  { genre: "contemporary", slug: "m72-brick-duplex" },
  con_midrise_block:    { genre: "contemporary", slug: "m28-townhouse-row" },
  con_coffee_corner:    { genre: "contemporary", slug: "m76-retro-diner" },
  con_shopping_plaza:   { genre: "contemporary", slug: "m26-supermarket" },
  con_gas_station:      { genre: "contemporary", slug: "m78-auto-repair" },
  con_fuel_depot:       { genre: "contemporary", slug: "08-gas-station" },
  con_glass_tower:      { genre: "contemporary", slug: "m20-glass-skyscraper" },
  con_civic_library:    { genre: "contemporary", slug: "m74-artdeco-tower" },
  con_hospital_wing:    { genre: "contemporary", slug: "m21-hospital" },
  con_courtyard_school: { genre: "contemporary", slug: "m24-school-hall" },
  con_fire_station:     { genre: "contemporary", slug: "m23-fire-station" },
  con_metro_entrance:   { genre: "contemporary", slug: "m30-subway-entrance" },
  con_cell_tower:       { genre: "contemporary", slug: "m31-cell-tower" },
  con_parking_lot:      { genre: "contemporary", slug: "m27-parking-garage" },
  con_warehouse_dist:   { genre: "contemporary", slug: "10-warehouse" },
  con_container_yard:   { genre: "contemporary", slug: "10-warehouse-e" },
  con_bus_depot:        { genre: "contemporary", slug: "12-bus-stop" },
  con_rail_station:     { genre: "historical",   slug: "08-station" },
  con_city_park:        { genre: "contemporary", slug: "m64-park-gazebo" },
  con_stadium_arena:    { genre: "contemporary", slug: "m25-cinema-theater" },
  con_tennis_court:     { genre: "contemporary", slug: "m47-basketball-court" },
  con_swimming_pool:    { genre: "contemporary", slug: "m29-modern-villa" },
  con_skate_park:       { genre: "contemporary", slug: "m63-playground" },
  con_helipad:          { genre: "contemporary", slug: "m38-helicopter" },
  con_helipad_roof:     { genre: "contemporary", slug: "m38-helicopter" },
  con_water_tower:      { genre: "historical",   slug: "h33-water-tower" },
  con_silo_tank:        { genre: "scifi",        slug: "s28-refinery-silo" },
  con_power_substation: { genre: "contemporary", slug: "m56-ev-charger" },
  con_radar_array:      { genre: "scifi",        slug: "s59-radar-dish" },
  con_solar_canopy:     { genre: "scifi",        slug: "s72-solar-powerplant" },
  con_marina_pier:      { genre: "fantasy",      slug: "f31-pier" },
  con_highway_overpass: { genre: "contemporary", slug: "21-bridge-v-span" },
  con_steel_bridge:     { genre: "contemporary", slug: "21-bridge-v-span" },
  con_pedestrian_bridge:{ genre: "contemporary", slug: "21-bridge-v-span" },
  con_plaza_fountain:   { genre: "contemporary", slug: "m54-park-fountain" },

  // --- Historical / Victorian / Gaslamp (40/40 explicit 1:1 mappings — wired to high-craft v2!) ---
  hist_steam_locomotive:{ genre: "historical", slug: "01-locomotive" },
  hist_stagecoach:      { genre: "historical", slug: "h38-stagecoach-h" },
  hist_brigantine_ship: { genre: "historical", slug: "04-schooner" },
  hist_galleon_ship:    { genre: "historical", slug: "h41-paddle-steamer" },
  hist_river_barge:     { genre: "historical", slug: "h42-canal-barge" },
  hist_clocktower:      { genre: "historical", slug: "05-clocktower" },
  hist_georgian_terrace:{ genre: "historical", slug: "h25-brick-tenement" },
  hist_roman_villa:     { genre: "historical", slug: "h24-victorian-manor" },
  hist_customs_house:   { genre: "historical", slug: "h28-classical-bank" },
  hist_brick_factory:   { genre: "historical", slug: "h22-steam-factory" },
  hist_foundry_stack:   { genre: "historical", slug: "07-foundry" },
  hist_rail_depot:      { genre: "historical", slug: "08-station" },
  hist_domed_basilica:  { genre: "historical", slug: "h20-gothic-cathedral" },
  hist_opera_house:     { genre: "historical", slug: "h21-opera-house" },
  hist_colonnade_temple:{ genre: "historical", slug: "h23-parliament-hall" },
  hist_citadel_palace:  { genre: "historical", slug: "h23-parliament-hall" },
  hist_observatory:     { genre: "historical", slug: "h32-observatory" },
  hist_bathhouse:       { genre: "historical", slug: "h30-conservatory" },
  hist_stone_granary:   { genre: "historical", slug: "h31-harbor-warehouse" },
  hist_stone_mill:      { genre: "historical", slug: "h22-steam-factory" },
  hist_wooden_barrack:  { genre: "historical", slug: "h29-coaching-inn" },
  hist_pagoda_pavilion: { genre: "historical", slug: "h34-bandstand" },
  hist_bandstand_gazebo:{ genre: "historical", slug: "h34-bandstand" },
  hist_stepped_ziggurat:{ genre: "historical", slug: "h35-stone-monument" },
  hist_parterre_garden: { genre: "historical", slug: "h30-conservatory" },
  hist_vineyard_rows:   { genre: "fantasy",    slug: "f36-crop-patch" },
  hist_star_fort:       { genre: "fantasy",    slug: "f09-keep" },
  hist_coastal_bastion: { genre: "fantasy",    slug: "f04-watchtower" },
  hist_aqueduct_span:   { genre: "fantasy",    slug: "f12-bridge-span" },
  hist_viaduct_bridge:  { genre: "fantasy",    slug: "f12-bridge-span" },
  hist_covered_bridge:  { genre: "fantasy",    slug: "f14-bridge-wood" },
  hist_canal_lock:      { genre: "historical", slug: "h51-canal-water" },
  hist_lighthouse:      { genre: "historical", slug: "09-lighthouse" },
  hist_stone_wharf:     { genre: "historical", slug: "10-crane" },
  hist_stone_keep_gate: { genre: "historical", slug: "14-gate" },
  hist_triumphal_arch:  { genre: "historical", slug: "h68-iron-gate" },
  hist_cannon_battery:  { genre: "historical", slug: "17-cannon" },
  hist_market_cross:    { genre: "historical", slug: "h57-clock-pillar" },
  hist_stone_obelisk:   { genre: "historical", slug: "h35-stone-monument" },
  hist_obelisk_plaza:   { genre: "historical", slug: "h35-stone-monument" },

  // --- Post-Apocalyptic Wasteland (40/40 explicit 1:1 mappings — wired to high-craft v3!) ---
  pa_wrecked_car:       { genre: "postApoc", slug: "p54-interceptor-h" },
  pa_buggy_raider:      { genre: "postApoc", slug: "p56-dune-buggy-h" },
  pa_wrecked_bus:       { genre: "postApoc", slug: "p58-armored-bus-h" },
  pa_convoy_truck:      { genre: "postApoc", slug: "p52-war-rig-h" },
  pa_armored_train:     { genre: "postApoc", slug: "p52-war-rig-h" },
  pa_salvage_raft:      { genre: "postApoc", slug: "p60-moto-trike-h" },
  pa_rusted_hulk:       { genre: "postApoc", slug: "p24-crashed-airliner" },
  pa_vault_hatch:       { genre: "postApoc", slug: "p20-vault-bunker" },
  pa_rusted_bunker:     { genre: "postApoc", slug: "p20-vault-bunker" },
  pa_ruined_shell:      { genre: "postApoc", slug: "p22-ruined-skyscraper" },
  pa_collapsed_tower:   { genre: "postApoc", slug: "p22-ruined-skyscraper" },
  pa_cracked_overpass:  { genre: "postApoc", slug: "p23-ruined-overpass" },
  pa_scrap_bridge:      { genre: "postApoc", slug: "p23-ruined-overpass" },
  pa_scrap_gate:        { genre: "postApoc", slug: "p37-bunker-gate" },
  pa_scaffold_tower:    { genre: "postApoc", slug: "p30-raider-watchtower" },
  pa_watch_outpost:     { genre: "postApoc", slug: "p30-raider-watchtower" },
  pa_shipping_fort:     { genre: "postApoc", slug: "p21-scrap-citadel" },
  pa_shanty_shack:      { genre: "postApoc", slug: "p31-shipping-shanty" },
  pa_tarp_market:       { genre: "postApoc", slug: "p26-scrap-market" },
  pa_overgrown_greenhouse:{ genre: "postApoc", slug: "p35-greenhouse-dome" },
  pa_jury_rig_wind:     { genre: "postApoc", slug: "p27-wind-generator" },
  pa_refinery_still:    { genre: "postApoc", slug: "p28-hydro-purifier" },
  pa_fuel_silos:        { genre: "postApoc", slug: "p36-oil-derrick" },
  pa_water_cistern:     { genre: "postApoc", slug: "p25-water-tower" },
  pa_rain_catcher:      { genre: "postApoc", slug: "p68-water-cistern" },
  pa_solar_scav:        { genre: "postApoc", slug: "p71-solar-rig" },
  pa_arena_pit:         { genre: "postApoc", slug: "p32-scrap-garage" },
  pa_sunken_pier:       { genre: "postApoc", slug: "p29-gas-station-ruin" },
  pa_crater_plaza:      { genre: "postApoc", slug: "p51-rubble-floor" },
  pa_crater_pond:       { genre: "postApoc", slug: "p44-rad-sludge" },
  pa_toxic_pool:        { genre: "postApoc", slug: "p44-rad-sludge" },
  pa_rubble_mound:      { genre: "postApoc", slug: "p64-scrap-pile" },
  pa_junk_barricade:    { genre: "postApoc", slug: "p63-sandbag-wall" },
  pa_scrap_turret:      { genre: "postApoc", slug: "p59-tank-wreck" },
  pa_bonfire_beacon:    { genre: "postApoc", slug: "p62-barrel-fire" },
  pa_bonfire_pit:       { genre: "postApoc", slug: "p69-tent-camp" },
  pa_drum_barrels:      { genre: "postApoc", slug: "p65-rad-barrels" },
  pa_radio_mast:        { genre: "postApoc", slug: "p34-radio-relay" },
  pa_signal_dish:       { genre: "postApoc", slug: "p34-radio-relay" },
  pa_fungal_spores:     { genre: "cavern",   slug: "c44b-mushroom-violet" },

  // --- Interiors & Dungeons (40/40 explicit 1:1 mappings — wired to high-craft v3!) ---
  int_bar_counter:      { genre: "interiors", slug: "13-tavern-bar" },
  int_banquet_table:    { genre: "interiors", slug: "i40-banquet-table" },
  int_round_table:      { genre: "interiors", slug: "14-table-chairs" },
  int_conference_table: { genre: "interiors", slug: "i76-conference-table" },
  int_bookshelf:        { genre: "interiors", slug: "15-bookshelf" },
  int_writing_desk:     { genre: "interiors", slug: "16-study-desk" },
  int_scribing_desk:    { genre: "interiors", slug: "16-study-desk" },
  int_hearth_fire:      { genre: "interiors", slug: "17-stone-hearth" },
  int_bed_single:       { genre: "interiors", slug: "18-inn-bed" },
  int_bed_canopy:       { genre: "interiors", slug: "i45-canopy-bed" },
  int_throne_dais:      { genre: "interiors", slug: "i41-royal-throne" },
  int_woven_rug:        { genre: "interiors", slug: "i36-rug-ornate" },
  int_hearth_rug:       { genre: "interiors", slug: "i36-rug-ornate" },
  int_stairs_straight:  { genre: "interiors", slug: "i34-stairs-wood-up" },
  int_stairs_spiral:    { genre: "interiors", slug: "i35-stairs-spiral" },
  int_spiral_stair:     { genre: "interiors", slug: "i35-stairs-spiral" },
  int_stone_pillar:     { genre: "dungeon",   slug: "d31-pillar-intact" },
  int_alchemy_bench:    { genre: "interiors", slug: "20-alchemy-bench" },
  int_lab_counter:      { genre: "interiors", slug: "i69-lab-specimen" },
  int_altar_shrine:     { genre: "dungeon",   slug: "d45-boss-altar-arcane" },
  int_storage_barrels:  { genre: "interiors", slug: "19-treasure-chest" },
  int_grain_sacks:      { genre: "dungeon",   slug: "d58-crates-barrels" },
  int_holotable:        { genre: "interiors", slug: "i61-holo-table" },
  int_command_console:  { genre: "interiors", slug: "i60-bridge-helm" },
  int_cryopod_bay:      { genre: "interiors", slug: "i63-cryo-chamber" },
  int_airlock_bulkhead: { genre: "interiors", slug: "i32-door-scifi-h" },
  int_reactor_core:     { genre: "interiors", slug: "i64-warp-core-int" },
  int_med_biobed:       { genre: "interiors", slug: "i62-medbay-bed" },
  int_server_rack:      { genre: "interiors", slug: "i65-server-bank" },
  int_lounge_sofa:      { genre: "interiors", slug: "i70-modern-sofa" },
  int_kitchen_stove:    { genre: "interiors", slug: "i43-kitchen-stove" },
  int_cast_iron_stove:  { genre: "interiors", slug: "i43-kitchen-stove" },
  int_generator_unit:   { genre: "interiors", slug: "i64-warp-core-int" },
  int_sandbag_cover:    { genre: "postApoc",  slug: "p63-sandbag-wall" },
  int_wood_door:        { genre: "interiors", slug: "i31-door-wood-h" },
  int_war_table:        { genre: "interiors", slug: "i47-map-table" },
  int_weapon_rack:      { genre: "dungeon",   slug: "d57-weapon-rack" },
  int_grand_harp:       { genre: "interiors", slug: "i42-grand-piano" },
  int_wine_rack:        { genre: "interiors", slug: "i44-wine-rack" },
  int_wardrobe_cabinet: { genre: "interiors", slug: "i46-wardrobe" },
  int_fountain_basin:   { genre: "fantasy",   slug: "f22-fountain" },
};

export function pixelAtlasBaseUrl(): string {
  const win = typeof window !== "undefined" ? (window as unknown as Record<string, unknown>) : null;
  if (typeof win?.HW_THEME_URL === "string" && win.HW_THEME_URL.trim() !== "") {
    return `${win.HW_THEME_URL.replace(/\/$/, "")}/app/atlas-pixel-atlases`;
  }
  try {
    const resolved = new URL("../atlas-pixel-atlases", import.meta.url).href.replace(/\/$/, "");
    if (/^https?:\/\//i.test(resolved) && resolved.includes("/app/atlas-pixel-atlases")) {
      return resolved;
    }
  } catch {
    // Non-browser / unit-test fallback
  }
  return "/wp-content/themes/kadence-child/app/atlas-pixel-atlases";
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

  const entry: LoadedAtlas = { status: "loading", img: null, pages: [], bySlug: new Map() };
  ATLAS_CACHE.set(genre, entry);

  const base = pixelAtlasBaseUrl();
  fetch(`${base}/${genre}_atlas.json`)
    .then((res) => (res.ok ? (res.json() as Promise<PixelAtlasManifest>) : Promise.reject(new Error("404"))))
    .then((manifest) => {
      for (const s of manifest.sprites) entry.bySlug.set(s.slug, s);
      const pageFiles = Array.isArray(manifest.pages) && manifest.pages.length > 0
        ? manifest.pages
        : [manifest.atlasImage];
      entry.pages = new Array(pageFiles.length).fill(null);
      let loadedCount = 0;
      let failed = false;
      pageFiles.forEach((fname, idx) => {
        const img = new Image();
        img.decoding = "async";
        img.onload = () => {
          if (failed) return;
          entry.pages[idx] = img;
          if (idx === 0) entry.img = img;
          loadedCount += 1;
          if (loadedCount === pageFiles.length) {
            entry.status = "ready";
            notifyReady();
          }
        };
        img.onerror = () => {
          failed = true;
          entry.status = "missing";
        };
        img.src = `${base}/${fname}`;
      });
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

const VALID_PIXEL_GENRES: ReadonlySet<string> = new Set<PixelAtlasGenre>([
  "fantasy",
  "contemporary",
  "scifi",
  "historical",
  "postApoc",
  "interiors",
  "dungeon",
  "cavern",
]);

/**
 * Resolves ANY HearthWrite Tier 3 Asset ID or direct `px:<genre>:<slug>` ID to a
 * guaranteed v2 pixel atlas sprite (direct `px:` first, explicit 1:1 mapping second,
 * deterministic genre pool fallback third).
 */
export function resolvePixelAtlasMapping(assetId: string): PixelAtlasMapping | null {
  if (assetId.startsWith("px:")) {
    const parts = assetId.split(":");
    if (parts.length === 3 && VALID_PIXEL_GENRES.has(parts[1]) && parts[2]) {
      return { genre: parts[1] as PixelAtlasGenre, slug: parts[2] };
    }
  }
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

const COMPASS_DIRS_8: readonly PixelAtlasCompassDir[] = ["s", "se", "e", "ne", "n", "nw", "w", "sw"];

/** Quantizes any rotation angle (radians) to one of the 8 compass headings (0° = S, 45° = SE, 90° = E, ...). */
export function quantizeCompassDir(rotRad: number): PixelAtlasCompassDir {
  const deg = ((((rotRad * 180) / Math.PI) % 360) + 360) % 360;
  const idx = Math.round(deg / 45) % 8;
  return COMPASS_DIRS_8[idx];
}

const DIR_FALLBACK_ORDER: Record<PixelAtlasCompassDir, readonly PixelAtlasCompassDir[]> = {
  s:  ["s"],
  se: ["se", "e", "s"],
  e:  ["e", "se", "ne", "s"],
  ne: ["ne", "e", "n", "s"],
  n:  ["n", "ne", "nw", "s"],
  nw: ["nw", "w", "n", "s"],
  w:  ["w", "nw", "sw", "e", "s"],
  sw: ["sw", "w", "s"],
};

/**
 * Resolves a sprite slug + rotation angle against a loaded atlas's directional variants.
 * When true 3D-rendered directional variants (`-se`, `-e`, `-ne`, `-n`, `-nw`, `-w`, `-sw`)
 * exist, picks the upright directional sprite so buildings/vehicles NEVER tilt sideways in 2D!
 */
export function resolveDirectionalSprite(
  bySlug: ReadonlyMap<string, PixelAtlasSpriteRect>,
  slug: string,
  rotRad: number,
): { rect: PixelAtlasSpriteRect; use2DRotate: boolean } | null {
  const direct = bySlug.get(slug);
  if (Math.abs(rotRad) < 1e-4) {
    return direct ? { rect: direct, use2DRotate: false } : null;
  }

  // Strip any existing directional suffix only if caller passed a base slug + nonzero rotRad
  const base = slug.replace(/-(s|se|e|ne|n|nw|w|sw)$/i, "");
  const hasAnyDirVariant =
    bySlug.has(`${base}-e`) ||
    bySlug.has(`${base}-se`) ||
    bySlug.has(`${base}-n`) ||
    bySlug.has(`${base}-w`) ||
    bySlug.has(`${base}-ew`);

  if (hasAnyDirVariant) {
    const targetDir = quantizeCompassDir(rotRad);
    for (const cand of DIR_FALLBACK_ORDER[targetDir]) {
      const candSlug = cand === "s" ? base : `${base}-${cand}`;
      const hit = bySlug.get(candSlug);
      if (hit) return { rect: hit, use2DRotate: false };
      if ((cand === "e" || cand === "w") && bySlug.has(`${base}-ew`)) {
        return { rect: bySlug.get(`${base}-ew`)!, use2DRotate: false };
      }
    }
  }

  if (!direct) return null;
  // Flat decals / ground markings rotate cleanly in 2D; 3/4 buildings & towers stay upright!
  const allow2D = direct.shadowKind === "none";
  return { rect: direct, use2DRotate: allow2D };
}

/**
 * Draws a specific sprite directly by `(genre, slug)` from the v2/v4.5 pixel atlas.
 * Automatically picks true 8-way 3D directional sprites when rotated, and supports multi-page atlases.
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
  const resolved = resolveDirectionalSprite(atlas.bySlug, slug, rotRad);
  if (!resolved) return false;
  const { rect, use2DRotate } = resolved;
  const pageImg = atlas.pages[rect.page ?? 0] ?? atlas.img;
  if (!pageImg) return false;

  const maxDim = Math.max(rect.w, rect.h);
  const scale = maxDim > 0 ? (size * 1.15) / maxDim : 1;
  const dw = Math.max(4, Math.round(rect.w * scale));
  const dh = Math.max(4, Math.round(rect.h * scale));
  const dx = Math.round(-dw * 0.5);
  const dy = Math.round(-dh * 0.5);

  ctx.save();
  ctx.translate(x, y);
  if (use2DRotate && rotRad !== 0) ctx.rotate(rotRad);
  ctx.imageSmoothingEnabled = false;
  // Draw cast shadow BEFORE flipX so global sun direction stays 100% consistent!
  drawDirectionalShadow(ctx, dx, dy, dw, dh, rect.shadowKind);
  if (flipX) ctx.scale(-1, 1);
  ctx.drawImage(pageImg, rect.x, rect.y, rect.w, rect.h, dx, dy, dw, dh);
  ctx.restore();
  return true;
}

/**
 * Stamps genre-matched foundation earth/cobble skirts & directional doorstep transition
 * aprons beneath a building so structures blend organically into terrain & road curbs.
 */
export function drawBuildingTransitionDecals(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  facingDir: PixelAtlasCompassDir = "s",
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready") return false;
  const isDiag = facingDir.length === 2;
  const skirtSlug = isDiag
    ? (facingDir === "se" || facingDir === "nw" ? "dec-skirt-diag" : "dec-skirt-diag-alt")
    : "dec-skirt-cardinal";
  const doorSlug = facingDir === "s" ? "dec-doorstep" : `dec-doorstep-${facingDir}`;

  let drew = false;
  if (atlas.bySlug.has(skirtSlug)) {
    drew = drawPixelAtlasSprite(ctx, genre, skirtSlug, x, y + size * 0.24, size * 1.18, 0) || drew;
  }
  if (atlas.bySlug.has(doorSlug)) {
    const dirOffsets: Record<PixelAtlasCompassDir, [number, number]> = {
      s:  [0, 0.48],
      se: [0.34, 0.36],
      e:  [0.46, 0.14],
      ne: [0.34, -0.18],
      n:  [0, -0.34],
      nw: [-0.34, -0.18],
      w:  [-0.46, 0.14],
      sw: [-0.34, 0.36],
    };
    const [ox, oy] = dirOffsets[facingDir];
    drew = drawPixelAtlasSprite(ctx, genre, doorSlug, x + size * ox, y + size * oy, size * 0.52, 0) || drew;
  }
  return drew;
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
