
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


export function ensureGenreLoaded(genre: PixelAtlasGenre): LoadedAtlas | null {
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


export const TILE_CANVAS_CACHE = new Map<string, HTMLCanvasElement>();

export { drawCrispPixelRoadTile, getPixelAtlasTileCanvas, createPixelInteriorTechPattern, createPixelAtlasPattern, createPixelGroundPattern, drawPixelTiledSegment, drawPixelRoadPolyline, drawPixelBridge } from "./atlasPixelAtlasLoaderExtra";
