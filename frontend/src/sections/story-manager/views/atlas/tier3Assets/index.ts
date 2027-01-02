import {
  createTier3Rng,
  type Tier3AssetDomain,
  type Tier3AssetDrawFn,
  type Tier3AssetSpec,
  type Tier3Category,
} from "../tier3Cartography";
import type { WorldSetting } from "../mapModel";
import { drawPixelAtlasAsset, type PixelAtlasGenre } from "../atlasPixelAtlasLoader";

/* ============================================================================
   HearthWrite Tier 3 Asset Library Index (280 Assets = 7 x 40)
   Lightweight metadata catalog stays synchronous on the hot path while the
   heavy procedural fallback drawers (~9.7k LOC) are dynamically imported ONLY
   if a pixel atlas sprite is unavailable.
============================================================================ */

type Tier3MetaTuple = readonly [
  id: string,
  name: string,
  domain: Tier3AssetDomain,
  widthM: number,
  depthM: number,
];

const TIER3_CATALOG_META: Record<Tier3Category, readonly Tier3MetaTuple[]> = {
  nature: [
    ["nat_oak_tree", "Broadleaf Oak", "vegetation", 9, 9],
    ["nat_pine_conifer", "Spruce Conifer", "vegetation", 7, 7],
    ["nat_autumn_maple", "Autumn Maple", "vegetation", 9, 9],
    ["nat_birch_grove", "Silver Birch", "vegetation", 7, 7],
    ["nat_weeping_willow", "Weeping Willow", "vegetation", 10, 10],
    ["nat_snow_pine", "Snow-Laden Pine", "vegetation", 7, 7],
    ["nat_palm_fronds", "Coastal Palm", "vegetation", 7, 7],
    ["nat_cypress_spire", "Mediterranean Cypress", "vegetation", 5, 5],
    ["nat_dead_snag", "Dead Timber Snag", "vegetation", 6, 6],
    ["nat_hedgerow_strip", "Trimmed Hedgerow", "vegetation", 12, 3],
    ["nat_berry_thicket", "Berry Bush Thicket", "vegetation", 5, 5],
    ["nat_fern_cluster", "Woodland Ferns", "vegetation", 4, 4],
    ["nat_cactus_cluster", "Desert Saguaro Cluster", "vegetation", 5, 5],
    ["nat_marsh_reeds", "Marsh Reeds & Cattails", "vegetation", 6, 6],
    ["nat_lilypads", "Pond Lilypads", "vegetation", 5, 5],
    ["nat_moss_boulder", "Mossy Granite Boulder", "terrain", 6, 6],
    ["nat_sandstone_rock", "Sandstone Outcrop", "terrain", 7, 6],
    ["nat_sea_stack", "Coastal Sea Stack", "terrain", 10, 10],
    ["nat_scree_pile", "Rocky Scree Scatter", "terrain", 8, 6],
    ["nat_fallen_log", "Fallen Mossy Log", "prop", 8, 2],
    ["nat_crystal_cluster", "Bioluminescent Crystals", "terrain", 5, 5],
    ["nat_crater_pit", "Impact Crater", "terrain", 14, 14],
    ["nat_garden_plot", "Cultivated Garden Plot", "terrain", 10, 7],
    ["nat_campfire", "Lit Campfire Ring", "prop", 3, 3],
    ["nat_camp_tent", "Canvas Ridge Tent", "prop", 5, 4],
    ["nat_standing_stones", "Ancient Standing Stones", "terrain", 12, 12],
    ["nat_stone_well", "Village Stone Well", "prop", 4, 4],
    ["nat_wood_bridge", "Timber Footbridge", "infrastructure", 12, 4],
    ["nat_stone_bridge", "Arched Stone Bridge", "infrastructure", 16, 6],
    ["nat_ruin_pillars", "Overgrown Ruin Pillars", "terrain", 10, 8],
    ["nat_mushroom_ring", "Bioluminescent Fairy Ring", "vegetation", 7, 7],
    ["nat_ancient_stump", "Hollow Ancient Stump", "vegetation", 5, 5],
    ["nat_waterfall_pool", "Cascade Plunge Pool", "terrain", 12, 10],
    ["nat_rope_bridge", "Suspension Rope Bridge", "infrastructure", 14, 5],
    ["nat_cairn_marker", "Trailhead Stone Cairn", "prop", 3, 3],
    ["nat_geyser_vent", "Geothermal Steam Vent", "terrain", 8, 8],
    ["nat_cherry_blossom", "Cherry Blossom Tree", "vegetation", 9, 9],
    ["nat_stepping_ford", "Stepping-Stone Ford", "infrastructure", 12, 5],
    ["nat_hot_spring", "Steaming Hot Spring", "terrain", 10, 9],
    ["nat_hollow_oak", "Ancient Hollow Oak", "vegetation", 11, 11],
  ],
  fantasy: [
    ["fan_courtyard_inn", "L-Shaped Courtyard Inn", "building", 24, 18],
    ["fan_cross_guildhall", "Cross-Transept Guildhall", "civic", 26, 22],
    ["fan_merchant_rowhouses", "3-Unit Merchant Rowhouses", "building", 26, 12],
    ["fan_thatched_cottage", "Thatched Peasant Cottage", "building", 12, 8],
    ["fan_timber_warehouse", "Timber Harbor Warehouse", "building", 18, 10],
    ["fan_stone_keep", "Crenellated Stone Keep", "fortification", 18, 18],
    ["fan_gatehouse_twin", "Twin-Turret Gatehouse", "fortification", 18, 8],
    ["fan_copper_chapel", "Octagonal Copper Chapel", "civic", 14, 14],
    ["fan_drydock_slipway", "Timber Drydock Slipway", "maritime", 14, 18],
    ["fan_canal_watermill", "Canal Watermill", "building", 12, 10],
    ["fan_hillside_windmill", "Stone Windmill", "building", 12, 12],
    ["fan_harbor_lighthouse", "Harbor Lighthouse", "maritime", 10, 10],
    ["fan_wizard_tower", "Arcane Spire Tower", "building", 12, 12],
    ["fan_grand_abbey", "Cloistered Abbey", "civic", 30, 24],
    ["fan_amphitheater", "Stone Amphitheater", "civic", 26, 22],
    ["fan_smithy_forge", "Blacksmith Forge", "building", 12, 10],
    ["fan_timber_stables", "Livery Stables", "building", 16, 12],
    ["fan_noble_manor", "U-Wing Noble Manor", "building", 26, 20],
    ["fan_guard_barracks", "Garrison Barracks", "fortification", 20, 10],
    ["fan_stone_watchtower", "Conical Watchtower", "fortification", 10, 10],
    ["fan_market_stall", "Striped Market Stall", "prop", 5, 3],
    ["fan_market_fountain", "Tiered Plaza Fountain", "civic", 8, 8],
    ["fan_harbor_pier", "Timber Harbor Pier", "maritime", 8, 16],
    ["fan_harbor_crane", "Wooden Dock Crane", "maritime", 6, 8],
    ["fan_cargo_cog", "Medieval Cargo Cog", "vehicle", 16, 7],
    ["fan_lateen_sloop", "Lateen Coastal Sloop", "vehicle", 13, 5],
    ["fan_harbor_skiff", "Oared Harbor Skiff", "vehicle", 7, 3],
    ["fan_covered_wagon", "Merchant Covered Wagon", "vehicle", 6, 3],
    ["fan_cargo_crates", "Harbor Crates & Barrels", "prop", 4, 3],
    ["fan_curtain_wall_seg", "Fortified Curtain Wall", "fortification", 16, 4],
    ["fan_waystone_arch", "Runed Waystone Arch", "prop", 6, 4],
    ["fan_windmill", "Timber Windmill", "building", 10, 10],
    ["fan_alchemist_tower", "Alchemist Spire", "civic", 9, 9],
    ["fan_fountain_plaza", "Carved Fountain Basin", "civic", 10, 10],
    ["fan_crossroads_post", "Crossroads Signpost", "prop", 4, 4],
    ["fan_siege_trebuchet", "Siege Trebuchet", "fortification", 11, 7],
    ["fan_arched_bridge", "Arched Stone Canal Bridge", "infrastructure", 18, 6],
    ["fan_runic_obelisk", "Glowing Runic Obelisk", "civic", 6, 6],
    ["fan_airship_dock", "Skyship Mooring Pier", "maritime", 14, 22],
    ["fan_apothecary_shop", "Timber Apothecary Shop", "building", 14, 10],
  ],
  historical: [
    ["hist_roman_villa", "Atrium Courtyard Villa", "building", 24, 20],
    ["hist_colonnade_temple", "Classical Colonnade Temple", "civic", 22, 14],
    ["hist_aqueduct_span", "Stone Aqueduct Span", "infrastructure", 24, 5],
    ["hist_star_fort", "Star-Fort Bastion", "fortification", 32, 32],
    ["hist_brick_factory", "Victorian Brick Mill", "building", 26, 14],
    ["hist_canal_lock", "Masonry Canal Lock", "infrastructure", 12, 20],
    ["hist_georgian_terrace", "Georgian Townhouse Terrace", "building", 28, 10],
    ["hist_clocktower", "Civic Clocktower", "civic", 10, 10],
    ["hist_rail_depot", "Iron-Vault Train Depot", "infrastructure", 28, 14],
    ["hist_triumphal_arch", "Triumphal Stone Arch", "civic", 14, 6],
    ["hist_parterre_garden", "Formal Parterre Garden", "civic", 22, 18],
    ["hist_domed_basilica", "Renaissance Basilica", "civic", 30, 22],
    ["hist_opera_house", "Grand Opera House", "civic", 26, 20],
    ["hist_customs_house", "Harbor Customs House", "civic", 24, 14],
    ["hist_observatory", "Brass-Dome Observatory", "civic", 14, 14],
    ["hist_stone_granary", "Vaulted Stone Granary", "building", 18, 12],
    ["hist_bathhouse", "Thermal Bathhouse", "civic", 22, 16],
    ["hist_citadel_palace", "Baroque Courtyard Palace", "civic", 32, 24],
    ["hist_foundry_stack", "Ironworks Foundry", "building", 20, 14],
    ["hist_wooden_barrack", "Frontier Timber Fort", "fortification", 22, 22],
    ["hist_pagoda_pavilion", "Tiered Pagoda Pavilion", "civic", 14, 14],
    ["hist_stepped_ziggurat", "Stepped Sandstone Ziggurat", "civic", 24, 24],
    ["hist_stone_obelisk", "Plaza Obelisk Monument", "civic", 6, 6],
    ["hist_cannon_battery", "Coastal Cannon Battery", "fortification", 18, 10],
    ["hist_brigantine_ship", "Two-Mast Brigantine", "vehicle", 22, 8],
    ["hist_river_barge", "Flat-Bottom River Barge", "vehicle", 16, 6],
    ["hist_steam_locomotive", "Steam Train Engine", "vehicle", 14, 4],
    ["hist_stagecoach", "Horse Stagecoach", "vehicle", 7, 3],
    ["hist_stone_wharf", "Dressed Stone Wharf", "maritime", 12, 16],
    ["hist_vineyard_rows", "Estate Vineyard Trellis", "terrain", 18, 12],
    ["hist_viaduct_bridge", "Stone Viaduct Bridge", "infrastructure", 20, 5],
    ["hist_lighthouse", "Coastal Stone Lighthouse", "maritime", 9, 9],
    ["hist_stone_mill", "Dutch Stone Windmill", "building", 10, 10],
    ["hist_obelisk_plaza", "Civic Obelisk Plaza", "civic", 12, 6],
    ["hist_market_cross", "Civic Market Cross", "civic", 7, 7],
    ["hist_coastal_bastion", "Coastal Mortar Bastion", "fortification", 12, 8],
    ["hist_covered_bridge", "Covered Timber Bridge", "infrastructure", 20, 6],
    ["hist_bandstand_gazebo", "Victorian Bandstand Gazebo", "civic", 10, 10],
    ["hist_galleon_ship", "Three-Masted Galleon", "maritime", 26, 9],
    ["hist_stone_keep_gate", "Fortified Barbican Gate", "fortification", 18, 12],
  ],
  scifi: [
    ["sci_geodesic_biodome", "Terraced Geodesic Bio-Dome", "civic", 18, 18],
    ["sci_hex_citadel", "Hexagonal Command Citadel", "fortification", 22, 22],
    ["sci_hab_complex", "L-Wing Solarpunk Habitation", "building", 26, 20],
    ["sci_starport_pad", "Starport Landing Pad", "infrastructure", 28, 28],
    ["sci_ag_greenhouses", "Hydroponic Ag-Greenhouses", "building", 26, 12],
    ["sci_orbital_relay", "Orbital Relay Dish", "infrastructure", 14, 14],
    ["sci_solar_farm", "Solar Collector Array", "infrastructure", 18, 12],
    ["sci_starship_drydock", "Sunken Starship Drydock", "maritime", 16, 20],
    ["sci_hydro_plant", "Hydro-Turbine Intake Plant", "infrastructure", 14, 12],
    ["sci_tidal_beacon", "Tidal Navigation Beacon", "maritime", 10, 10],
    ["sci_cargo_depot", "Alloy Cargo Depot", "building", 20, 12],
    ["sci_research_lab", "Cross-Wing Research Lab", "civic", 24, 20],
    ["sci_fusion_reactor", "Fusion Reactor Core", "infrastructure", 18, 18],
    ["sci_maglev_station", "Mag-Lev Transit Hub", "infrastructure", 26, 12],
    ["sci_orbital_elevator", "Orbital Tether Base", "infrastructure", 30, 30],
    ["sci_shield_pylon", "Energy Shield Pylon", "fortification", 8, 8],
    ["sci_sensor_gate", "Perimeter Sensor Gatehouse", "fortification", 18, 8],
    ["sci_med_center", "Bio-Med Clinic", "civic", 18, 14],
    ["sci_water_reclaimer", "Atmos Water Reclaimer", "infrastructure", 16, 12],
    ["sci_coolant_tanks", "Cryo-Fuel Silo Bank", "infrastructure", 16, 10],
    ["sci_wind_turbine", "Vertical Wind Turbine", "infrastructure", 10, 10],
    ["sci_shade_pavilion", "Tensioned Plaza Pavilion", "prop", 6, 4],
    ["sci_alloy_pier", "Alloy Docking Pier", "maritime", 8, 16],
    ["sci_gantry_crane", "Automated Gantry Crane", "maritime", 8, 8],
    ["sci_hydro_barge", "Heavy Cargo Hydro-Barge", "vehicle", 18, 8],
    ["sci_trimaran_skimmer", "Trimaran Survey Skimmer", "vehicle", 14, 6],
    ["sci_dredger_drone", "Autonomous Canal Drone", "vehicle", 5, 3],
    ["sci_colony_rover", "Six-Wheel Colony Rover", "vehicle", 7, 4],
    ["sci_cargo_pods", "Stacked Alloy Cargo Pods", "prop", 5, 4],
    ["sci_barrier_wall", "Energy Barrier Wall", "fortification", 16, 4],
    ["sci_orbital_uplink", "Orbital Comms Dish", "civic", 12, 12],
    ["sci_cryo_pods", "Cryo-Pod Array", "building", 10, 8],
    ["sci_drone_bay", "Autonomous Drone Bay", "vehicle", 12, 10],
    ["sci_plasma_conduit", "Plasma Power Conduit", "infrastructure", 16, 4],
    ["sci_beacon_spire", "Nav Beacon Spire", "fortification", 6, 6],
    ["sci_hydro_tower", "Hydroponic Spire", "civic", 11, 11],
    ["sci_shuttle_craft", "Orbital Dropship Shuttle", "vehicle", 16, 12],
    ["sci_holo_monument", "Holographic Spire Plaza", "civic", 16, 16],
    ["sci_maglev_bridge", "Maglev Energy Bridge", "infrastructure", 26, 8],
    ["sci_mech_bay", "Exo-Mech Hangar Bay", "building", 22, 18],
  ],
  contemporary: [
    ["con_midrise_block", "Urban Midrise Block", "building", 24, 18],
    ["con_apartment_lwing", "L-Wing Apartment Complex", "building", 28, 22],
    ["con_glass_tower", "Glass Office Highrise", "building", 22, 22],
    ["con_suburban_house", "Suburban Pitched Home", "building", 12, 10],
    ["con_courtyard_school", "Courtyard School Campus", "civic", 34, 24],
    ["con_shopping_plaza", "Commercial Strip Plaza", "building", 30, 14],
    ["con_parking_lot", "Striped Parking Lot", "infrastructure", 24, 16],
    ["con_steel_bridge", "Steel Truss Bridge", "infrastructure", 24, 8],
    ["con_highway_overpass", "Concrete Highway Overpass", "infrastructure", 28, 12],
    ["con_rail_station", "Commuter Rail Station", "infrastructure", 28, 14],
    ["con_city_park", "Urban Park & Pond", "civic", 26, 20],
    ["con_stadium_arena", "Oval Sports Stadium", "civic", 40, 32],
    ["con_water_tower", "Municipal Water Tower", "infrastructure", 10, 10],
    ["con_marina_pier", "Marina Finger Pier", "maritime", 8, 18],
    ["con_container_yard", "Shipping Container Stack", "infrastructure", 20, 12],
    ["con_helipad", "Rooftop Helipad", "infrastructure", 14, 14],
    ["con_hospital_wing", "City Hospital Center", "civic", 30, 22],
    ["con_gas_station", "Fuel Canopy Station", "building", 16, 12],
    ["con_warehouse_dist", "Logistics Distribution Hub", "building", 32, 20],
    ["con_tennis_court", "Park Tennis Courts", "civic", 18, 12],
    ["con_swimming_pool", "Community Pool Deck", "civic", 18, 12],
    ["con_power_substation", "Electrical Substation", "infrastructure", 18, 14],
    ["con_civic_library", "Modern Civic Library", "civic", 24, 18],
    ["con_fuel_depot", "Industrial Storage Tanks", "infrastructure", 20, 14],
    ["con_cell_tower", "Telecom Lattice Mast", "infrastructure", 8, 8],
    ["con_sedan_car", "City Sedan", "vehicle", 5, 2],
    ["con_city_bus", "Transit City Bus", "vehicle", 12, 3],
    ["con_semi_truck", "Freight Semi-Trailer", "vehicle", 16, 3],
    ["con_marina_yacht", "Motor Cabin Yacht", "vehicle", 14, 5],
    ["con_plaza_fountain", "Modern Reflecting Pool", "civic", 14, 8],
    ["con_helipad_roof", "Rooftop Helipad", "infrastructure", 14, 14],
    ["con_silo_tank", "Municipal Silo Tank", "infrastructure", 9, 9],
    ["con_radar_array", "Weather Radar Array", "infrastructure", 6, 6],
    ["con_skate_park", "Concrete Skate Bowl", "civic", 16, 12],
    ["con_bus_depot", "Transit Bus Depot", "vehicle", 18, 10],
    ["con_solar_canopy", "Solar Parking Canopy", "building", 16, 9],
    ["con_coffee_corner", "Corner Cafe & Patio", "building", 14, 12],
    ["con_pedestrian_bridge", "Cable-Stayed Footbridge", "infrastructure", 24, 6],
    ["con_fire_station", "Civic Fire Station", "civic", 22, 16],
    ["con_metro_entrance", "Subway Plaza Entrance", "infrastructure", 14, 10],
  ],
  post_apoc: [
    ["pa_ruined_shell", "Collapsed Roof Shell", "building", 20, 14],
    ["pa_rusted_bunker", "Rusted Steel Bunker", "fortification", 18, 14],
    ["pa_scrap_gate", "Scrap-Walled Gatehouse", "fortification", 18, 8],
    ["pa_scaffold_tower", "Scaffold Watchtower", "fortification", 8, 8],
    ["pa_cracked_overpass", "Fractured Highway Span", "infrastructure", 26, 10],
    ["pa_overgrown_greenhouse", "Overgrown Glasshouse", "building", 18, 12],
    ["pa_jury_rig_wind", "Scrap Wind Generator", "infrastructure", 8, 8],
    ["pa_fuel_silos", "Rusted Fuel Silos", "infrastructure", 18, 12],
    ["pa_rusted_hulk", "Beached Cargo Ship Hulk", "maritime", 26, 9],
    ["pa_junk_barricade", "Junkyard Barricade", "fortification", 14, 4],
    ["pa_crater_plaza", "Blast-Cratered Plaza", "terrain", 20, 20],
    ["pa_tarp_market", "Patchwork Tarp Stall", "prop", 7, 5],
    ["pa_radio_mast", "Leaning Radio Tower", "infrastructure", 10, 10],
    ["pa_shanty_shack", "Corrugated Tin Shanty", "building", 10, 8],
    ["pa_shipping_fort", "Container Compound", "fortification", 24, 18],
    ["pa_water_cistern", "Patched Water Cistern", "infrastructure", 12, 12],
    ["pa_solar_scav", "Salvaged Solar Rig", "infrastructure", 12, 8],
    ["pa_vault_hatch", "Subterranean Vault Door", "fortification", 12, 12],
    ["pa_refinery_still", "Bio-Fuel Refinery Still", "infrastructure", 18, 12],
    ["pa_collapsed_tower", "Toppled Concrete Tower", "building", 24, 10],
    ["pa_sunken_pier", "Broken Salvage Pier", "maritime", 8, 16],
    ["pa_arena_pit", "Scrap Fighting Pit", "civic", 20, 20],
    ["pa_rubble_mound", "Concrete Rubble Heap", "terrain", 10, 8],
    ["pa_toxic_pool", "Chemical Seep Pool", "terrain", 12, 10],
    ["pa_convoy_truck", "Armored Convoy Rig", "vehicle", 14, 4],
    ["pa_buggy_raider", "Wasteland Scout Buggy", "vehicle", 5, 3],
    ["pa_salvage_raft", "Pontoon Salvage Raft", "vehicle", 10, 5],
    ["pa_wrecked_car", "Rusted Car Wreck", "prop", 5, 2],
    ["pa_drum_barrels", "Oil Drum Cluster", "prop", 4, 4],
    ["pa_bonfire_beacon", "Signal Tire Bonfire", "prop", 4, 4],
    ["pa_scrap_turret", "Scrap Watch Turret", "fortification", 6, 6],
    ["pa_rain_catcher", "Tarp Rain Catcher", "prop", 8, 8],
    ["pa_wrecked_bus", "Derelict Bus Barricade", "vehicle", 12, 4],
    ["pa_signal_dish", "Salvaged Signal Dish", "infrastructure", 7, 7],
    ["pa_bonfire_pit", "Scrapyard Signal Pyre", "prop", 6, 6],
    ["pa_crater_pond", "Irradiated Crater Pool", "terrain", 10, 10],
    ["pa_scrap_bridge", "Scrap-Iron Plank Bridge", "infrastructure", 24, 8],
    ["pa_watch_outpost", "Armored Scrap Watchtower", "fortification", 10, 10],
    ["pa_fungal_spores", "Glowing Mutant Spore Grove", "vegetation", 12, 12],
    ["pa_armored_train", "Derelict Armored Railcar", "vehicle", 22, 6],
  ],
  interiors: [
    ["int_banquet_table", "Long Banquet Table", "interior", 5, 2],
    ["int_round_table", "Tavern Table & Chairs", "interior", 3, 3],
    ["int_bar_counter", "Timber Bar Counter", "interior", 6, 2],
    ["int_hearth_fire", "Stone Hearth Fireplace", "interior", 3, 2],
    ["int_bed_single", "Timber Bed & Pillow", "interior", 2, 3],
    ["int_bed_canopy", "Four-Poster Canopy Bed", "interior", 3, 3.5],
    ["int_bookshelf", "Library Bookshelf", "interior", 3, 1],
    ["int_writing_desk", "Study Writing Desk", "interior", 2.5, 1.5],
    ["int_throne_dais", "Royal Throne & Dais", "interior", 4, 4],
    ["int_woven_rug", "Woven Carpet Runner", "interior", 5, 3],
    ["int_stairs_straight", "Straight Staircase", "interior", 3, 5],
    ["int_stairs_spiral", "Spiral Stone Stairs", "interior", 3, 3],
    ["int_stone_pillar", "Architectural Column", "interior", 1.5, 1.5],
    ["int_alchemy_bench", "Alchemy Workbench", "interior", 3, 1.5],
    ["int_altar_shrine", "Sanctuary Stone Altar", "interior", 4, 2],
    ["int_storage_barrels", "Cellar Casks & Crates", "interior", 3, 2],
    ["int_holotable", "Sci-Fi Tactical Holotable", "interior", 4, 4],
    ["int_command_console", "Bridge Command Console", "interior", 4, 1.5],
    ["int_cryopod_bay", "Stasis Cryopod Unit", "interior", 2, 3],
    ["int_airlock_bulkhead", "Pressurized Airlock Door", "interior", 4, 1.5],
    ["int_reactor_core", "Engine Room Reactor", "interior", 4, 4],
    ["int_med_biobed", "Med-Bay Scanner Bed", "interior", 2, 3],
    ["int_server_rack", "Data Server Rack", "interior", 2, 1],
    ["int_conference_table", "Modern Conference Table", "interior", 6, 2.5],
    ["int_lounge_sofa", "L-Shaped Lounge Sofa", "interior", 3, 3],
    ["int_lab_counter", "Cleanroom Lab Bench", "interior", 4, 1.5],
    ["int_kitchen_stove", "Kitchen Range & Counter", "interior", 3, 1.5],
    ["int_generator_unit", "Backup Diesel Generator", "interior", 3, 2],
    ["int_sandbag_cover", "Sandbag Barricade", "interior", 4, 1.5],
    ["int_wood_door", "Swing Door Symbol", "interior", 1.5, 1.5],
    ["int_spiral_stair", "Spiral Stone Staircase", "interior", 4, 4],
    ["int_scribing_desk", "Cartographer's Desk", "interior", 3.2, 1.4],
    ["int_war_table", "Tactical War Table", "interior", 4.5, 4.5],
    ["int_weapon_rack", "Armory Weapon Rack", "interior", 2.8, 0.9],
    ["int_grand_harp", "Concert Harp & Stage", "interior", 3.5, 2.5],
    ["int_hearth_rug", "Woven Hearth Tapestry Rug", "interior", 5, 3.2],
    ["int_cast_iron_stove", "Cast-Iron Wood Stove", "interior", 2, 2],
    ["int_wine_rack", "Stocked Wine Rack", "interior", 2.8, 1.2],
    ["int_grain_sacks", "Burlap Grain Sacks", "interior", 2.5, 2],
    ["int_wardrobe_cabinet", "Carved Oak Wardrobe", "interior", 2.6, 1.4],
  ],
};

const ALL_CATEGORIES: readonly Tier3Category[] = [
  "nature",
  "fantasy",
  "historical",
  "scifi",
  "contemporary",
  "post_apoc",
  "interiors",
];

const proceduralDrawers = new Map<string, Tier3AssetDrawFn>();
const loadedCategories = new Set<Tier3Category>();
const inflightLoads = new Map<Tier3Category, Promise<void>>();
const readyListeners = new Set<() => void>();

function notifyProceduralReady(): void {
  for (const cb of readyListeners) {
    try {
      cb();
    } catch {
      // Ignore individual subscriber errors so other canvases still repaint
    }
  }
}

async function loadCategoryModule(category: Tier3Category): Promise<readonly Tier3AssetSpec[]> {
  switch (category) {
    case "nature":
      return (await import("./nature")).TIER3_NATURE_ASSETS;
    case "fantasy":
      return (await import("./fantasy")).TIER3_FANTASY_ASSETS;
    case "historical":
      return (await import("./historical")).TIER3_HISTORICAL_ASSETS;
    case "scifi":
      return (await import("./scifi")).TIER3_SCIFI_ASSETS;
    case "contemporary":
      return (await import("./contemporary")).TIER3_CONTEMPORARY_ASSETS;
    case "post_apoc":
      return (await import("./postApoc")).TIER3_POST_APOC_ASSETS;
    case "interiors":
      return (await import("./interiors")).TIER3_INTERIOR_ASSETS;
  }
}

/**
 * Dynamically loads one (or all) procedural Tier 3 fallback drawer modules on demand.
 * Deduplicated per category; triggers `onProceduralTier3Ready` subscribers once ready.
 */
export async function ensureProceduralTier3Loaded(category?: Tier3Category): Promise<void> {
  if (!category) {
    await Promise.all(ALL_CATEGORIES.map((c) => ensureProceduralTier3Loaded(c)));
    return;
  }
  if (loadedCategories.has(category)) return;
  const existing = inflightLoads.get(category);
  if (existing) return existing;

  const task = loadCategoryModule(category)
    .then((specs) => {
      for (const spec of specs) {
        proceduralDrawers.set(spec.id, spec.draw);
      }
      loadedCategories.add(category);
      notifyProceduralReady();
    })
    .finally(() => {
      inflightLoads.delete(category);
    });
  inflightLoads.set(category, task);
  return task;
}

export function isProceduralTier3Loaded(category?: Tier3Category): boolean {
  if (category) return loadedCategories.has(category);
  return ALL_CATEGORIES.every((c) => loadedCategories.has(c));
}

export function onProceduralTier3Ready(listener: () => void): () => void {
  readyListeners.add(listener);
  return () => {
    readyListeners.delete(listener);
  };
}

function buildCategorySpecs(category: Tier3Category): readonly Tier3AssetSpec[] {
  return TIER3_CATALOG_META[category].map(([id, name, domain, w, d]) => ({
    id,
    name,
    category,
    domain,
    footprintM: [w, d] as const,
    draw(ctx, size, rng) {
      const fn = proceduralDrawers.get(id);
      if (fn) {
        fn(ctx, size, rng);
      } else {
        void ensureProceduralTier3Loaded(category);
      }
    },
  }));
}

export const TIER3_ASSETS_BY_CATEGORY: Record<Tier3Category, readonly Tier3AssetSpec[]> = {
  nature: buildCategorySpecs("nature"),
  fantasy: buildCategorySpecs("fantasy"),
  historical: buildCategorySpecs("historical"),
  scifi: buildCategorySpecs("scifi"),
  contemporary: buildCategorySpecs("contemporary"),
  post_apoc: buildCategorySpecs("post_apoc"),
  interiors: buildCategorySpecs("interiors"),
};

export const TIER3_ALL_ASSETS: readonly Tier3AssetSpec[] = [
  ...TIER3_ASSETS_BY_CATEGORY.nature,
  ...TIER3_ASSETS_BY_CATEGORY.fantasy,
  ...TIER3_ASSETS_BY_CATEGORY.historical,
  ...TIER3_ASSETS_BY_CATEGORY.scifi,
  ...TIER3_ASSETS_BY_CATEGORY.contemporary,
  ...TIER3_ASSETS_BY_CATEGORY.post_apoc,
  ...TIER3_ASSETS_BY_CATEGORY.interiors,
];

export const TIER3_ASSET_MAP: ReadonlyMap<string, Tier3AssetSpec> = new Map(
  TIER3_ALL_ASSETS.map((a) => [a.id, a]),
);

export function drawTier3Asset(
  ctx: CanvasRenderingContext2D,
  assetId: string,
  x: number,
  y: number,
  size: number,
  rotRad = 0,
  seed: number | string = assetId,
  preferredGenre?: PixelAtlasGenre,
): boolean {
  if (drawPixelAtlasAsset(ctx, assetId, x, y, size, rotRad, preferredGenre)) return true;
  const spec = TIER3_ASSET_MAP.get(assetId);
  if (!spec) return false;
  const drawFn = proceduralDrawers.get(assetId);
  if (!drawFn) {
    void ensureProceduralTier3Loaded(spec.category);
    return false;
  }
  ctx.save();
  ctx.translate(x, y);
  if (rotRad !== 0) ctx.rotate(rotRad);
  drawFn(ctx, size, createTier3Rng(seed));
  ctx.restore();
  return true;
}

export function categoryForSetting(setting: WorldSetting): Tier3Category {
  if (setting === "scifi") return "scifi";
  if (setting === "historical") return "historical";
  if (setting === "contemporary") return "contemporary";
  if (setting === "post_apoc") return "post_apoc";
  return "fantasy";
}

export function getGenreBuildingIds(setting: WorldSetting): readonly string[] {
  const cat = categoryForSetting(setting);
  return TIER3_ASSETS_BY_CATEGORY[cat]
    .filter((a) => a.domain === "building" || a.domain === "civic" || a.domain === "fortification")
    .map((a) => a.id);
}

export function getGenreMaritimeIds(setting: WorldSetting): readonly string[] {
  const cat = categoryForSetting(setting);
  return TIER3_ASSETS_BY_CATEGORY[cat]
    .filter((a) => a.domain === "maritime" || a.domain === "vehicle")
    .map((a) => a.id);
}

export function pickTier3AssetId(
  pool: readonly string[],
  hash: number,
): string {
  return pool[Math.abs(Math.floor(hash)) % pool.length];
}
