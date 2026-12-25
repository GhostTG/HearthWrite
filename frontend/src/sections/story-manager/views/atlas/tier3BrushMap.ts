import type { WorldSetting } from "./mapModel";
import type { SculptBrush } from "./worldSculpt";

export interface Tier3VariantOption {
  id: string;
  label: string;
}

const TREE_VARIANTS: readonly Tier3VariantOption[] = [
  { id: "px:fantasy:n55-oak-grove", label: "Oak Grove (Cluster)" },
  { id: "px:fantasy:n56-pine-stand", label: "Pine Stand (Cluster)" },
  { id: "px:fantasy:n57-snow-pine-stand", label: "Snow Pines (Cluster)" },
  { id: "px:fantasy:n58-birch-thicket", label: "Birch Thicket (Cluster)" },
  { id: "px:fantasy:n59-autumn-grove", label: "Autumn Grove (Cluster)" },
  { id: "px:fantasy:n60-blossom-grove", label: "Blossom Grove (Cluster)" },
  { id: "px:fantasy:n61-mixed-woodland", label: "Mixed Woodland (Cluster)" },
  { id: "px:fantasy:n62-cypress-orchard", label: "Cypress Orchard (Cluster)" },
  { id: "px:fantasy:n01-ancient-oak", label: "Ancient Oak" },
  { id: "px:fantasy:n02-birch-grove", label: "Birch Grove" },
  { id: "px:fantasy:n03-snow-pine", label: "Snow Pine" },
  { id: "px:fantasy:n04-cypress-spire", label: "Cypress Spire" },
  { id: "px:fantasy:n05-tropical-palm", label: "Tropical Palm" },
  { id: "px:fantasy:n06-swamp-willow", label: "Swamp Willow" },
  { id: "px:fantasy:n07-redwood-giant", label: "Giant Redwood" },
  { id: "px:fantasy:n08-bamboo-grove", label: "Bamboo Grove" },
  { id: "px:fantasy:n09-saguaro-cactus", label: "Saguaro Cactus" },
  { id: "px:fantasy:n10-joshua-tree", label: "Joshua Tree" },
  { id: "px:fantasy:n11-orchard-apple", label: "Apple Orchard" },
  { id: "px:fantasy:n12-autumn-maple", label: "Autumn Maple" },
  { id: "px:fantasy:n13-deadwood-snag", label: "Deadwood Snag" },
  { id: "px:fantasy:n14-bonsai-cliff-pine", label: "Cliff Pine" },
  { id: "px:fantasy:n15-mangrove-roots", label: "Mangrove" },
  { id: "px:fantasy:n16-olive-gnarled", label: "Olive Tree" },
  { id: "px:fantasy:n17-wisteria-arbor", label: "Wisteria Arbor" },
  { id: "px:fantasy:n18-giant-sequoia-stump", label: "Sequoia Stump" },
  { id: "nat_cherry_blossom", label: "Blossom Tree" },
  { id: "nat_pine_conifer", label: "Pine" },
];

const HOUSE_BY_SETTING: Record<WorldSetting, readonly Tier3VariantOption[]> = {
  fantasy: [
    { id: "fan_thatched_cottage", label: "Cottage" },
    { id: "fan_merchant_rowhouses", label: "Rowhouses" },
    { id: "fan_courtyard_inn", label: "Courtyard Inn" },
    { id: "fan_timber_warehouse", label: "Warehouse" },
    { id: "fan_smithy_forge", label: "Smithy" },
    { id: "fan_timber_stables", label: "Stables" },
    { id: "fan_windmill", label: "Windmill" },
  ],
  scifi: [
    { id: "sci_hab_complex", label: "Hab Complex" },
    { id: "sci_research_lab", label: "Research Lab" },
    { id: "sci_cargo_depot", label: "Cargo Depot" },
    { id: "sci_ag_greenhouses", label: "Greenhouses" },
    { id: "sci_solar_farm", label: "Solar Farm" },
    { id: "sci_med_center", label: "Med Center" },
    { id: "sci_cryo_pods", label: "Cryo Pods" },
    { id: "sci_drone_bay", label: "Drone Bay" },
  ],
  historical: [
    { id: "hist_georgian_terrace", label: "Terrace" },
    { id: "hist_roman_villa", label: "Villa" },
    { id: "hist_customs_house", label: "Customs" },
    { id: "hist_stone_granary", label: "Granary" },
    { id: "hist_brick_factory", label: "Factory" },
    { id: "hist_bathhouse", label: "Bathhouse" },
    { id: "hist_stone_mill", label: "Stone Mill" },
  ],
  contemporary: [
    { id: "con_suburban_house", label: "House" },
    { id: "con_midrise_block", label: "Midrise" },
    { id: "con_apartment_lwing", label: "Apartments" },
    { id: "con_shopping_plaza", label: "Plaza" },
    { id: "con_warehouse_dist", label: "Warehouse" },
    { id: "con_gas_station", label: "Service Stn" },
    { id: "con_bus_depot", label: "Bus Depot" },
    { id: "con_solar_canopy", label: "Solar Canopy" },
  ],
  post_apoc: [
    { id: "pa_shanty_shack", label: "Shanty" },
    { id: "pa_shipping_fort", label: "Container Fort" },
    { id: "pa_ruined_shell", label: "Ruined Shell" },
    { id: "pa_rusted_bunker", label: "Bunker" },
    { id: "pa_overgrown_greenhouse", label: "Greenhouse" },
    { id: "pa_fuel_silos", label: "Fuel Silos" },
    { id: "pa_rain_catcher", label: "Rain Catcher" },
    { id: "pa_wrecked_bus", label: "Bus Barricade" },
  ],
  custom: [
    { id: "fan_thatched_cottage", label: "Cottage" },
    { id: "fan_merchant_rowhouses", label: "Rowhouses" },
    { id: "fan_courtyard_inn", label: "Courtyard Inn" },
    { id: "hist_roman_villa", label: "Villa" },
    { id: "fan_timber_warehouse", label: "Warehouse" },
  ],
};

const MANOR_BY_SETTING: Record<WorldSetting, readonly Tier3VariantOption[]> = {
  fantasy: [
    { id: "fan_noble_manor", label: "Noble Manor" },
    { id: "fan_cross_guildhall", label: "Guildhall" },
    { id: "fan_grand_abbey", label: "Grand Abbey" },
    { id: "fan_copper_chapel", label: "Chapel" },
    { id: "fan_amphitheater", label: "Amphitheater" },
    { id: "fan_fountain_plaza", label: "Fountain Plaza" },
  ],
  scifi: [
    { id: "sci_geodesic_biodome", label: "Biodome" },
    { id: "sci_hex_citadel", label: "Hex Citadel" },
    { id: "sci_starport_pad", label: "Starport Pad" },
    { id: "sci_fusion_reactor", label: "Reactor" },
    { id: "sci_maglev_station", label: "Maglev Hub" },
    { id: "sci_hydro_tower", label: "Hydro Spire" },
  ],
  historical: [
    { id: "hist_domed_basilica", label: "Basilica" },
    { id: "hist_opera_house", label: "Opera House" },
    { id: "hist_colonnade_temple", label: "Temple" },
    { id: "hist_citadel_palace", label: "Palace" },
    { id: "hist_observatory", label: "Observatory" },
    { id: "hist_obelisk_plaza", label: "Obelisk Plaza" },
  ],
  contemporary: [
    { id: "con_glass_tower", label: "Glass Tower" },
    { id: "con_hospital_wing", label: "Hospital" },
    { id: "con_civic_library", label: "Library" },
    { id: "con_stadium_arena", label: "Stadium" },
    { id: "con_courtyard_school", label: "School" },
    { id: "con_skate_park", label: "Skate Park" },
  ],
  post_apoc: [
    { id: "pa_arena_pit", label: "Arena Pit" },
    { id: "pa_refinery_still", label: "Refinery" },
    { id: "pa_collapsed_tower", label: "Ruined Tower" },
    { id: "pa_vault_hatch", label: "Vault Hatch" },
    { id: "pa_crater_pond", label: "Crater Pool" },
  ],
  custom: [
    { id: "fan_noble_manor", label: "Noble Manor" },
    { id: "fan_cross_guildhall", label: "Guildhall" },
    { id: "hist_domed_basilica", label: "Basilica" },
    { id: "fan_grand_abbey", label: "Grand Abbey" },
  ],
};

const KEEP_BY_SETTING: Record<WorldSetting, readonly Tier3VariantOption[]> = {
  fantasy: [
    { id: "fan_stone_keep", label: "Stone Keep" },
    { id: "fan_guard_barracks", label: "Barracks" },
    { id: "fan_stone_watchtower", label: "Watchtower" },
    { id: "fan_wizard_tower", label: "Mage Tower" },
    { id: "fan_alchemist_tower", label: "Alchemist Tower" },
    { id: "fan_siege_trebuchet", label: "Trebuchet" },
  ],
  scifi: [
    { id: "sci_hex_citadel", label: "Citadel" },
    { id: "sci_orbital_relay", label: "Orbital Relay" },
    { id: "sci_shield_pylon", label: "Shield Pylon" },
    { id: "sci_orbital_elevator", label: "Space Elevator" },
    { id: "sci_orbital_uplink", label: "Orbital Uplink" },
    { id: "sci_beacon_spire", label: "Beacon Spire" },
  ],
  historical: [
    { id: "hist_star_fort", label: "Star Fort" },
    { id: "hist_clocktower", label: "Clocktower" },
    { id: "hist_cannon_battery", label: "Battery" },
    { id: "hist_coastal_bastion", label: "Coastal Bastion" },
    { id: "hist_lighthouse", label: "Lighthouse" },
    { id: "hist_wooden_barrack", label: "Barracks" },
  ],
  contemporary: [
    { id: "con_glass_tower", label: "Tower" },
    { id: "con_water_tower", label: "Water Tower" },
    { id: "con_silo_tank", label: "Silo Tank" },
    { id: "con_cell_tower", label: "Comm Tower" },
    { id: "con_radar_array", label: "Radar Array" },
    { id: "con_helipad_roof", label: "Helipad" },
  ],
  post_apoc: [
    { id: "pa_scaffold_tower", label: "Watchtower" },
    { id: "pa_radio_mast", label: "Radio Mast" },
    { id: "pa_signal_dish", label: "Signal Dish" },
    { id: "pa_scrap_turret", label: "Scrap Turret" },
    { id: "pa_jury_rig_wind", label: "Wind Rig" },
    { id: "pa_rusted_bunker", label: "Bunker" },
  ],
  custom: [
    { id: "fan_stone_keep", label: "Stone Keep" },
    { id: "fan_stone_watchtower", label: "Watchtower" },
    { id: "fan_wizard_tower", label: "Mage Tower" },
  ],
};

const DOCK_BY_SETTING: Record<WorldSetting, readonly Tier3VariantOption[]> = {
  fantasy: [
    { id: "fan_harbor_pier", label: "Timber Pier" },
    { id: "fan_drydock_slipway", label: "Drydock" },
    { id: "fan_harbor_crane", label: "Harbor Crane" },
    { id: "fan_cargo_cog", label: "Cargo Cog" },
    { id: "fan_lateen_sloop", label: "Sloop" },
    { id: "fan_harbor_skiff", label: "Skiff" },
  ],
  scifi: [
    { id: "sci_alloy_pier", label: "Alloy Pier" },
    { id: "sci_starship_drydock", label: "Ship Drydock" },
    { id: "sci_gantry_crane", label: "Gantry Crane" },
    { id: "sci_hydro_barge", label: "Hydro Barge" },
    { id: "sci_trimaran_skimmer", label: "Skimmer" },
  ],
  historical: [
    { id: "hist_stone_wharf", label: "Stone Wharf" },
    { id: "hist_canal_lock", label: "Canal Lock" },
    { id: "hist_brigantine_ship", label: "Brigantine" },
    { id: "hist_river_barge", label: "River Barge" },
  ],
  contemporary: [
    { id: "con_marina_pier", label: "Marina Pier" },
    { id: "con_container_yard", label: "Container Yard" },
    { id: "con_marina_yacht", label: "Yacht" },
  ],
  post_apoc: [
    { id: "pa_sunken_pier", label: "Sunken Pier" },
    { id: "pa_salvage_raft", label: "Salvage Raft" },
    { id: "pa_rusted_hulk", label: "Rusted Hulk" },
  ],
  custom: [
    { id: "fan_harbor_pier", label: "Timber Pier" },
    { id: "fan_cargo_cog", label: "Cargo Cog" },
    { id: "fan_lateen_sloop", label: "Sloop" },
  ],
};

/** Returns the full list of Tier 3 procedural asset variations for a given brush and genre setting. */
export function getTier3VariantsForBrush(
  brush: SculptBrush,
  setting: WorldSetting = "fantasy",
): readonly Tier3VariantOption[] {
  switch (brush) {
    case "city_house":
      return HOUSE_BY_SETTING[setting] ?? HOUSE_BY_SETTING.fantasy;
    case "city_manor":
      return MANOR_BY_SETTING[setting] ?? MANOR_BY_SETTING.fantasy;
    case "city_keep":
    case "city_tower":
      return KEEP_BY_SETTING[setting] ?? KEEP_BY_SETTING.fantasy;
    case "city_tree":
      return TREE_VARIANTS;
    case "city_dock":
      return DOCK_BY_SETTING[setting] ?? DOCK_BY_SETTING.fantasy;
    case "city_mill":
      return setting === "scifi"
        ? [{ id: "sci_hydro_tower", label: "Hydro Spire" }, { id: "sci_solar_farm", label: "Solar Farm" }, { id: "sci_plasma_conduit", label: "Plasma Conduit" }]
        : setting === "historical"
          ? [{ id: "hist_stone_mill", label: "Stone Mill" }, { id: "hist_stone_granary", label: "Granary" }]
          : setting === "contemporary"
            ? [{ id: "con_solar_canopy", label: "Solar Canopy" }, { id: "con_silo_tank", label: "Silo Tank" }]
            : setting === "post_apoc"
              ? [{ id: "pa_rain_catcher", label: "Rain Catcher" }, { id: "pa_jury_rig_wind", label: "Wind Rig" }]
              : [{ id: "fan_windmill", label: "Windmill" }, { id: "hist_stone_mill", label: "Stone Mill" }, { id: "fan_smithy_forge", label: "Smithy" }];
    case "city_fountain":
      return setting === "scifi"
        ? [{ id: "sci_geodesic_biodome", label: "Biodome" }, { id: "sci_shade_pavilion", label: "Pavilion" }]
        : setting === "historical"
          ? [{ id: "hist_obelisk_plaza", label: "Obelisk Plaza" }, { id: "hist_market_cross", label: "Market Cross" }]
          : setting === "contemporary"
            ? [{ id: "con_skate_park", label: "Skate Bowl" }, { id: "con_shopping_plaza", label: "Plaza" }]
            : setting === "post_apoc"
              ? [{ id: "pa_bonfire_pit", label: "Signal Pyre" }, { id: "pa_arena_pit", label: "Arena Pit" }]
              : [{ id: "fan_fountain_plaza", label: "Fountain Plaza" }, { id: "hist_market_cross", label: "Market Cross" }, { id: "fan_market_fountain", label: "Fountain" }];
    case "city_monument":
      return setting === "scifi"
        ? [{ id: "sci_beacon_spire", label: "Beacon Spire" }, { id: "sci_orbital_uplink", label: "Orbital Uplink" }]
        : setting === "historical"
          ? [{ id: "hist_triumphal_arch", label: "Triumphal Arch" }, { id: "hist_obelisk_plaza", label: "Obelisk Plaza" }]
          : setting === "contemporary"
            ? [{ id: "con_radar_array", label: "Radar Array" }, { id: "con_cell_tower", label: "Comm Tower" }]
            : setting === "post_apoc"
              ? [{ id: "pa_signal_dish", label: "Signal Dish" }, { id: "pa_radio_mast", label: "Radio Mast" }]
              : [{ id: "fan_waystone_arch", label: "Waystone Arch" }, { id: "fan_crossroads_post", label: "Crossroads Post" }, { id: "hist_triumphal_arch", label: "Triumphal Arch" }];
    case "city_lighthouse":
      return setting === "scifi"
        ? [{ id: "sci_orbital_uplink", label: "Orbital Uplink" }, { id: "sci_orbital_relay", label: "Orbital Relay" }]
        : setting === "contemporary"
          ? [{ id: "con_water_tower", label: "Water Tower" }, { id: "con_silo_tank", label: "Silo Tank" }]
          : setting === "post_apoc"
            ? [{ id: "pa_radio_mast", label: "Radio Mast" }, { id: "pa_scaffold_tower", label: "Watchtower" }]
            : [{ id: "hist_lighthouse", label: "Lighthouse" }, { id: "fan_alchemist_tower", label: "Alchemist Tower" }, { id: "fan_wizard_tower", label: "Mage Tower" }];
    case "city_fort":
      return setting === "scifi"
        ? [{ id: "sci_shield_pylon", label: "Shield Pylon" }, { id: "sci_beacon_spire", label: "Beacon Spire" }]
        : setting === "historical"
          ? [{ id: "hist_coastal_bastion", label: "Coastal Bastion" }, { id: "hist_cannon_battery", label: "Cannon Battery" }]
          : setting === "contemporary"
            ? [{ id: "con_helipad_roof", label: "Helipad" }, { id: "con_radar_array", label: "Radar Array" }]
            : setting === "post_apoc"
              ? [{ id: "pa_scrap_turret", label: "Scrap Turret" }, { id: "pa_wrecked_bus", label: "Bus Barricade" }]
              : [{ id: "fan_siege_trebuchet", label: "Trebuchet" }, { id: "hist_coastal_bastion", label: "Bastion" }, { id: "fan_guard_barracks", label: "Barracks" }];
    case "city_depot":
      return setting === "scifi"
        ? [{ id: "sci_drone_bay", label: "Drone Bay" }, { id: "sci_cryo_pods", label: "Cryo Pods" }, { id: "sci_cargo_depot", label: "Cargo Depot" }]
        : setting === "contemporary"
          ? [{ id: "con_bus_depot", label: "Bus Depot" }, { id: "con_gas_station", label: "Service Stn" }]
          : setting === "post_apoc"
            ? [{ id: "pa_wrecked_bus", label: "Bus Barricade" }, { id: "pa_shipping_fort", label: "Container Fort" }]
            : [{ id: "fan_timber_stables", label: "Stables" }, { id: "fan_crossroads_post", label: "Crossroads Post" }, { id: "fan_covered_wagon", label: "Wagon" }];
    case "city_garden":
      return [
        { id: "px:fantasy:n63-woodland-thicket", label: "Woodland Thicket (Cluster)" },
        { id: "px:fantasy:n64-berry-bramble-cluster", label: "Berry Bramble (Cluster)" },
        { id: "px:fantasy:n65-meadow-shrub-flowers", label: "Meadow Shrubs (Cluster)" },
        { id: "px:fantasy:n66-riverside-reeds-shrubs", label: "Riverside Shrubs (Cluster)" },
        { id: "px:fantasy:n22-wildflower-meadow", label: "Wildflowers" },
        { id: "px:fantasy:n19-fern-cluster", label: "Fern Cluster" },
        { id: "px:fantasy:n23-lavender-rows", label: "Lavender Rows" },
        { id: "px:fantasy:n24-sunflower-patch", label: "Sunflowers" },
        { id: "px:fantasy:n25-berry-thicket", label: "Berry Thicket" },
        { id: "px:fantasy:n26-hedge-h", label: "Hedge (H)" },
        { id: "px:fantasy:n27-hedge-v", label: "Hedge (V)" },
        { id: "px:fantasy:n28-hedge-corner", label: "Hedge Corner" },
        { id: "px:fantasy:n36-rose-bramble", label: "Rose Trellis" },
        { id: "px:fantasy:n32-vineyard-trellis", label: "Vineyard" },
        { id: "px:fantasy:n31-wheat-sheaves", label: "Wheat Sheaves" },
        { id: "px:fantasy:n33-pumpkin-patch", label: "Pumpkin Patch" },
        { id: "px:fantasy:n20-cattails-reeds", label: "Cattails & Reeds" },
        { id: "px:fantasy:n21-lily-pads-lotus", label: "Lily Pads & Lotus" },
        { id: "px:fantasy:n34-prairie-grass", label: "Prairie Grass" },
        { id: "px:fantasy:n35-alpine-heather", label: "Alpine Heather" },
        { id: "px:fantasy:n29-fallen-mossy-log", label: "Mossy Log" },
        { id: "px:fantasy:n30-mushroom-fairy-ring", label: "Fairy Ring" },
        { id: "px:fantasy:n43-waterfall-pool", label: "Waterfall Pool" },
        { id: "px:fantasy:n42-hotspring-geyser", label: "Hot Spring" },
        { id: "px:fantasy:n37-boulder-cluster", label: "Boulders" },
        { id: "px:fantasy:n38-sandstone-arch", label: "Sandstone Arch" },
        { id: "px:fantasy:n39-sandstone-mesa", label: "Sandstone Mesa" },
        { id: "px:fantasy:n40-ice-spire-cluster", label: "Ice Spires" },
        { id: "px:fantasy:n41-basalt-columns", label: "Basalt Columns" },
        { id: "px:fantasy:n44-standing-stones", label: "Standing Stones" },
        { id: "px:fantasy:n45-stone-cairn", label: "Stone Cairn" },
        { id: "px:fantasy:n46-ruined-obelisk", label: "Ruined Obelisk" },
        { id: "px:fantasy:n47-stone-footbridge", label: "Stone Bridge" },
        { id: "px:fantasy:n48-log-footbridge", label: "Log Bridge" },
        { id: "px:fantasy:n49-woodland-campfire", label: "Campfire" },
        { id: "px:fantasy:n50-ranger-tent", label: "Ranger Tent" },
        { id: "px:fantasy:n51-wooden-signpost", label: "Signpost" },
        { id: "px:fantasy:n52-trailhead-shrine", label: "Wayside Shrine" },
        { id: "px:fantasy:n53-beached-rowboat", label: "Rowboat" },
        { id: "px:fantasy:n54-fishing-jetty", label: "Fishing Jetty" },
      ];
    case "city_gate":
      return setting === "scifi"
        ? [{ id: "sci_sensor_gate", label: "Sensor Gate" }, { id: "sci_barrier_wall", label: "Barrier" }]
        : setting === "post_apoc"
          ? [{ id: "pa_scrap_gate", label: "Scrap Gate" }, { id: "pa_junk_barricade", label: "Barricade" }]
          : [{ id: "fan_gatehouse_twin", label: "Gatehouse" }, { id: "hist_triumphal_arch", label: "Triumphal Arch" }];
    case "city_bridge":
      return setting === "contemporary"
        ? [{ id: "con_steel_bridge", label: "Steel Bridge" }, { id: "con_highway_overpass", label: "Overpass" }]
        : [{ id: "nat_stone_bridge", label: "Stone Bridge" }, { id: "nat_timber_bridge", label: "Timber Bridge" }, { id: "nat_rope_bridge", label: "Rope Bridge" }, { id: "hist_viaduct_bridge", label: "Viaduct" }];
    case "city_market":
      return setting === "scifi"
        ? [{ id: "sci_shade_pavilion", label: "Pavilion" }, { id: "sci_cargo_pods", label: "Cargo Pods" }, { id: "sci_colony_rover", label: "Rover" }]
        : setting === "post_apoc"
          ? [{ id: "pa_tarp_market", label: "Tarp Market" }, { id: "pa_drum_barrels", label: "Barrels" }, { id: "pa_bonfire_beacon", label: "Bonfire" }]
          : [
              { id: "fan_market_stall", label: "Market Stall" },
              { id: "fan_market_fountain", label: "Fountain" },
              { id: "fan_covered_wagon", label: "Wagon" },
              { id: "fan_cargo_crates", label: "Cargo Crates" },
              { id: "nat_garden_plot", label: "Garden Plot" },
            ];
    // Interiors
    case "fp_table":
      return setting === "scifi"
        ? [
            { id: "int_holotable", label: "Holotable" },
            { id: "int_command_console", label: "Console" },
            { id: "int_lab_counter", label: "Lab Counter" },
            { id: "int_conference_table", label: "Conference" },
          ]
        : [
            { id: "int_banquet_table", label: "Banquet Table" },
            { id: "int_round_table", label: "Tavern Table" },
            { id: "int_bar_counter", label: "Bar Counter" },
            { id: "int_writing_desk", label: "Writing Desk" },
            { id: "int_scribing_desk", label: "Cartographer Desk" },
            { id: "int_war_table", label: "War Table" },
            { id: "int_alchemy_bench", label: "Alchemy Bench" },
          ];
    case "fp_bed":
      return setting === "scifi"
        ? [
            { id: "int_cryopod_bay", label: "Cryopod Bay" },
            { id: "int_med_biobed", label: "Med Biobed" },
            { id: "int_lounge_sofa", label: "Lounge Sofa" },
          ]
        : [
            { id: "int_bed_single", label: "Single Bed" },
            { id: "int_bed_canopy", label: "Canopy Bed" },
            { id: "int_lounge_sofa", label: "Sofa" },
          ];
    case "fp_hearth":
      return setting === "scifi"
        ? [
            { id: "int_reactor_core", label: "Reactor Core" },
            { id: "int_generator_unit", label: "Generator" },
          ]
        : [
            { id: "int_hearth_fire", label: "Hearth" },
            { id: "int_kitchen_stove", label: "Stove" },
            { id: "int_brazier", label: "Brazier" },
          ];
    case "fp_rug":
      return [
        { id: "int_woven_rug", label: "Woven Rug" },
        { id: "int_hearth_rug", label: "Hearth Rug" },
        { id: "int_throne_dais", label: "Throne Dais" },
        { id: "int_altar_shrine", label: "Altar Shrine" },
        { id: "int_grand_harp", label: "Harp Stage" },
        { id: "int_fountain_basin", label: "Fountain" },
      ];
    case "fp_chest":
      return setting === "scifi"
        ? [
            { id: "int_server_rack", label: "Server Rack" },
            { id: "int_storage_barrels", label: "Storage Pods" },
          ]
        : [
            { id: "int_treasure_chest", label: "Chest" },
            { id: "int_storage_barrels", label: "Barrels" },
            { id: "int_bookshelf", label: "Bookshelf" },
            { id: "int_weapon_rack", label: "Weapon Rack" },
            { id: "int_sarcophagus", label: "Sarcophagus" },
          ];
    case "fp_pillar":
      return [
        { id: "nat_ruin_pillars", label: "Stone Pillar" },
        { id: "int_brazier", label: "Brazier" },
        { id: "int_fountain_basin", label: "Basin" },
      ];
    case "fp_spiral":
      return [{ id: "int_spiral_stair", label: "Spiral Stair" }];
    case "fp_throne":
      return [
        { id: "int_throne_dais", label: "Throne Dais" },
        { id: "int_war_table", label: "War Table" },
        { id: "int_altar_shrine", label: "Altar Shrine" },
      ];
    case "fp_alchemy":
      return [
        { id: "int_alchemy_bench", label: "Alchemy Bench" },
        { id: "int_scribing_desk", label: "Cartographer Desk" },
        { id: "int_writing_desk", label: "Writing Desk" },
        { id: "int_lab_counter", label: "Lab Counter" },
      ];
    case "fp_bookshelf":
      return setting === "scifi"
        ? [{ id: "int_server_rack", label: "Server Rack" }, { id: "int_bookshelf", label: "Archive Shelf" }]
        : [{ id: "int_bookshelf", label: "Bookshelf" }, { id: "int_weapon_rack", label: "Weapon Rack" }];
    case "fp_weapons":
      return [
        { id: "int_weapon_rack", label: "Weapon Rack" },
        { id: "int_sandbag_cover", label: "Sandbag Cover" },
        { id: "int_sarcophagus", label: "Sarcophagus" },
      ];
    case "fp_harp":
      return [
        { id: "int_grand_harp", label: "Concert Harp" },
        { id: "int_lounge_sofa", label: "Lounge Sofa" },
        { id: "int_hearth_rug", label: "Tapestry Rug" },
        { id: "int_fountain_basin", label: "Fountain Basin" },
      ];
    // Environment / Dungeon / Wilds
    case "cave_crystal":
      return [
        { id: "nat_crystal_cluster", label: "Crystal" },
        { id: "nat_moss_boulder", label: "Boulder" },
        { id: "nat_sandstone_rock", label: "Sandstone" },
        { id: "nat_scree_pile", label: "Scree" },
      ];
    case "cave_pillar":
      return [
        { id: "nat_ruin_pillars", label: "Ruin Pillar" },
        { id: "nat_standing_stones", label: "Standing Stone" },
        { id: "nat_stone_well", label: "Stone Well" },
        { id: "nat_cairn_marker", label: "Stone Cairn" },
      ];
    case "cave_torch":
      return [
        { id: "nat_campfire", label: "Campfire" },
        { id: "nat_camp_tent", label: "Camp Tent" },
        { id: "int_brazier", label: "Brazier" },
        { id: "pa_bonfire_pit", label: "Signal Pyre" },
      ];
    case "cave_bridge":
      return [
        { id: "nat_timber_bridge", label: "Timber Bridge" },
        { id: "nat_stone_bridge", label: "Stone Bridge" },
        { id: "nat_fallen_log", label: "Fallen Log" },
      ];
    case "cave_rope_bridge":
      return [
        { id: "nat_rope_bridge", label: "Rope Bridge" },
        { id: "nat_timber_bridge", label: "Timber Bridge" },
        { id: "nat_fallen_log", label: "Fallen Log" },
      ];
    case "cave_tree":
      return TREE_VARIANTS;
    case "cave_mushroom":
      return [
        { id: "nat_mushroom_ring", label: "Fairy Ring" },
        { id: "nat_ancient_stump", label: "Ancient Stump" },
        { id: "nat_berry_thicket", label: "Berry Thicket" },
      ];
    case "cave_waterfall":
      return [
        { id: "nat_waterfall_pool", label: "Waterfall Pool" },
        { id: "nat_geyser_vent", label: "Geyser Vent" },
      ];
    case "cave_geyser":
      return [
        { id: "nat_geyser_vent", label: "Geyser Vent" },
        { id: "pa_crater_pond", label: "Crater Pool" },
      ];
    case "cave_camp":
      return [
        { id: "nat_camp_tent", label: "Camp Tent" },
        { id: "nat_campfire", label: "Campfire" },
        { id: "fan_covered_wagon", label: "Covered Wagon" },
      ];
    case "cave_cairn":
      return [
        { id: "nat_cairn_marker", label: "Stone Cairn" },
        { id: "nat_standing_stones", label: "Standing Stones" },
        { id: "fan_waystone_arch", label: "Waystone Arch" },
        { id: "fan_crossroads_post", label: "Crossroads Post" },
      ];
    case "cave_ruins":
      return [
        { id: "nat_ruin_pillars", label: "Ruin Pillars" },
        { id: "nat_stone_well", label: "Stone Well" },
        { id: "nat_ancient_stump", label: "Ancient Stump" },
      ];
    default:
      return [];
  }
}

export function defaultTier3AssetForBrush(
  brush: SculptBrush,
  setting: WorldSetting = "fantasy",
): string | undefined {
  return getTier3VariantsForBrush(brush, setting)[0]?.id;
}
