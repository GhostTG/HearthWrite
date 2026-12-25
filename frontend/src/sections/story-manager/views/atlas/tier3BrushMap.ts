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
    { id: "px:scifi:s29-colony-barrack", label: "Colony Barrack" },
    { id: "px:scifi:s25-hydroponic-bay", label: "Hydroponic Bay" },
    { id: "px:scifi:s24-cryo-lab", label: "Cryo Lab" },
    { id: "px:scifi:s70-medbay-clinic", label: "Medbay Clinic" },
    { id: "px:scifi:s71-cyber-market", label: "Cyber Market" },
    { id: "px:scifi:s28-refinery-silo", label: "Refinery Silo" },
    { id: "px:scifi:s72-solar-powerplant", label: "Solar Plant" },
    { id: "px:scifi:s74-mining-drill", label: "Mining Drill" },
    { id: "sci_hab_complex", label: "Hab Dome" },
    { id: "sci_cargo_depot", label: "Cargo Depot" },
    { id: "sci_drone_bay", label: "Mech Bay" },
  ],
  historical: [
    { id: "px:historical:h25-brick-tenement", label: "Brick Tenement" },
    { id: "px:historical:h26-apothecary", label: "Apothecary" },
    { id: "px:historical:h27-bookshop", label: "Bookshop" },
    { id: "px:historical:h29-coaching-inn", label: "Coaching Inn" },
    { id: "px:historical:h28-classical-bank", label: "Classical Bank" },
    { id: "px:historical:h30-conservatory", label: "Conservatory" },
    { id: "px:historical:h31-harbor-warehouse", label: "Harbor Warehouse" },
    { id: "px:historical:h22-steam-factory", label: "Steam Factory" },
    { id: "hist_georgian_terrace", label: "Townhouse" },
    { id: "hist_customs_house", label: "Rail Station" },
  ],
  contemporary: [
    { id: "px:contemporary:m29-modern-villa", label: "Modern Villa" },
    { id: "px:contemporary:m28-townhouse-row", label: "Townhouse Row" },
    { id: "px:contemporary:m70-colonial-house", label: "Colonial House" },
    { id: "px:contemporary:m71-craftsman-bungalow", label: "Bungalow" },
    { id: "px:contemporary:m72-brick-duplex", label: "Brick Duplex" },
    { id: "px:contemporary:m73-ranch-house", label: "Ranch House" },
    { id: "px:contemporary:m75-corner-bodega", label: "Corner Bodega" },
    { id: "px:contemporary:m76-retro-diner", label: "Retro Diner" },
    { id: "px:contemporary:m78-auto-repair", label: "Auto Repair" },
    { id: "px:contemporary:m26-supermarket", label: "Supermarket" },
    { id: "con_suburban_house", label: "Suburban House" },
    { id: "con_apartment_lwing", label: "Apartments" },
    { id: "con_gas_station", label: "Gas Station" },
  ],
  post_apoc: [
    { id: "px:postApoc:p31-shipping-shanty", label: "Shipping Shanty" },
    { id: "px:postApoc:p32-scrap-garage", label: "Scrap Garage" },
    { id: "px:postApoc:p33-clinic-tent", label: "Clinic Tent" },
    { id: "px:postApoc:p35-greenhouse-dome", label: "Bio Greenhouse" },
    { id: "px:postApoc:p29-gas-station-ruin", label: "Gas Ruin" },
    { id: "px:postApoc:p26-scrap-market", label: "Scrap Market" },
    { id: "px:postApoc:p28-hydro-purifier", label: "Hydro Purifier" },
    { id: "px:postApoc:p69-tent-camp", label: "Tent Camp" },
    { id: "pa_rusted_bunker", label: "Bunker" },
    { id: "pa_shipping_fort", label: "Container" },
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
    { id: "px:scifi:s23-cyber-arcology", label: "Cyber Arcology" },
    { id: "px:scifi:s20-starport-hangar", label: "Starport Hangar" },
    { id: "px:scifi:s22-fusion-reactor", label: "Fusion Reactor" },
    { id: "px:scifi:s30-warp-gate", label: "Warp Gate" },
    { id: "px:scifi:s73-landing-pad", label: "Landing Pad" },
    { id: "px:scifi:s31-freighter-ship", label: "Freighter Ship" },
    { id: "px:scifi:s32-dropship", label: "Dropship" },
    { id: "px:scifi:s75-interceptor-ship", label: "Interceptor" },
    { id: "sci_geodesic_biodome", label: "Biodome" },
  ],
  historical: [
    { id: "px:historical:h20-gothic-cathedral", label: "Gothic Cathedral" },
    { id: "px:historical:h21-opera-house", label: "Opera House" },
    { id: "px:historical:h23-parliament-hall", label: "Parliament Hall" },
    { id: "px:historical:h24-victorian-manor", label: "Victorian Manor" },
    { id: "px:historical:h32-observatory", label: "Observatory" },
    { id: "px:historical:h34-bandstand", label: "Bandstand" },
    { id: "px:historical:h43-hot-air-balloon", label: "Air Balloon" },
    { id: "px:historical:h41-paddle-steamer", label: "Paddle Steamer" },
  ],
  contemporary: [
    { id: "px:contemporary:m20-glass-skyscraper", label: "Glass Skyscraper" },
    { id: "px:contemporary:m74-artdeco-tower", label: "Art Deco Tower" },
    { id: "px:contemporary:m21-hospital", label: "Hospital" },
    { id: "px:contemporary:m22-police-station", label: "Police Station" },
    { id: "px:contemporary:m23-fire-station", label: "Fire Station" },
    { id: "px:contemporary:m24-school-hall", label: "School Hall" },
    { id: "px:contemporary:m25-cinema-theater", label: "Cinema Theater" },
    { id: "px:contemporary:m27-parking-garage", label: "Parking Garage" },
    { id: "px:contemporary:m79-modern-chapel", label: "Modern Chapel" },
    { id: "px:contemporary:m38-helicopter", label: "Helicopter" },
  ],
  post_apoc: [
    { id: "px:postApoc:p21-scrap-citadel", label: "Scrap Citadel" },
    { id: "px:postApoc:p22-ruined-skyscraper", label: "Ruined Tower" },
    { id: "px:postApoc:p20-vault-bunker", label: "Vault Bunker" },
    { id: "px:postApoc:p24-crashed-airliner", label: "Crashed Airliner" },
    { id: "px:postApoc:p23-ruined-overpass", label: "Ruined Overpass" },
    { id: "px:postApoc:p36-oil-derrick", label: "Oil Derrick" },
    { id: "px:postApoc:p27-wind-generator", label: "Wind Generator" },
    { id: "px:postApoc:p61-gyro-copter", label: "Gyro Copter" },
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
    { id: "px:scifi:s21-control-tower", label: "Control Tower" },
    { id: "px:scifi:s26-orbital-cannon", label: "Orbital Cannon" },
    { id: "px:scifi:s47-energy-pylon", label: "Energy Pylon" },
    { id: "px:scifi:s77-plasma-turret", label: "Plasma Turret" },
    { id: "px:scifi:s59-radar-dish", label: "Radar Dish" },
    { id: "px:scifi:s33-heavy-mech", label: "Heavy Mech" },
    { id: "px:scifi:s34-hover-tank", label: "Hover Tank" },
    { id: "px:scifi:s79-airlock-bulkhead", label: "Airlock Bulkhead" },
  ],
  historical: [
    { id: "px:historical:h33-water-tower", label: "Water Tower" },
    { id: "px:historical:h35-stone-monument", label: "Monument" },
    { id: "px:historical:h60-steam-boiler", label: "Steam Boiler" },
    { id: "px:historical:h68-iron-gate", label: "Iron Gate" },
    { id: "hist_clocktower", label: "Clocktower" },
    { id: "hist_lighthouse", label: "Lighthouse" },
    { id: "hist_cannon_battery", label: "Cannon" },
  ],
  contemporary: [
    { id: "px:contemporary:m31-cell-tower", label: "Cell Tower" },
    { id: "px:contemporary:m30-subway-entrance", label: "Subway Entry" },
    { id: "px:contemporary:m32-police-h", label: "Police Cruiser" },
    { id: "px:contemporary:m33-ambulance-h", label: "Ambulance" },
    { id: "px:contemporary:m34-firetruck-h", label: "Firetruck" },
    { id: "px:contemporary:m35-taxi-h", label: "Taxi Cab" },
    { id: "px:contemporary:m36-box-truck-h", label: "Box Truck" },
    { id: "px:contemporary:m37-suv-h", label: "SUV" },
    { id: "px:contemporary:m39-sports-coupe-h", label: "Sports Coupe" },
    { id: "px:contemporary:m51-food-truck", label: "Food Truck" },
  ],
  post_apoc: [
    { id: "px:postApoc:p30-raider-watchtower", label: "Raider Tower" },
    { id: "px:postApoc:p25-water-tower", label: "Water Tower" },
    { id: "px:postApoc:p34-radio-relay", label: "Radio Relay" },
    { id: "px:postApoc:p37-bunker-gate", label: "Bunker Gate" },
    { id: "px:postApoc:p52-war-rig-h", label: "War Rig" },
    { id: "px:postApoc:p54-interceptor-h", label: "Interceptor" },
    { id: "px:postApoc:p56-dune-buggy-h", label: "Dune Buggy" },
    { id: "px:postApoc:p58-armored-bus-h", label: "Armored Bus" },
    { id: "px:postApoc:p59-tank-wreck", label: "Tank Wreck" },
    { id: "px:postApoc:p60-moto-trike-h", label: "Moto Trike" },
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
        ? [
            { id: "px:scifi:s67-data-kiosk", label: "Data Kiosk" },
            { id: "px:scifi:s54-holo-billboard", label: "Holo Billboard" },
            { id: "px:scifi:s57-scifi-crates", label: "Sci-Fi Crates" },
            { id: "px:scifi:s58-fuel-cells", label: "Fuel Cells" },
            { id: "px:scifi:s61-barricade-h", label: "Energy Barricade" },
            { id: "px:scifi:s35-speeder-h", label: "Speeder" },
            { id: "px:scifi:s76-cargo-crawler", label: "Cargo Crawler" },
            { id: "px:scifi:s37-hover-drone", label: "Hover Drone" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:contemporary:m54-park-fountain", label: "Park Fountain" },
              { id: "px:contemporary:m64-park-gazebo", label: "Park Gazebo" },
              { id: "px:contemporary:m63-playground", label: "Playground" },
              { id: "px:contemporary:m65-news-kiosk", label: "News Kiosk" },
              { id: "px:contemporary:m52-patio-umbrella", label: "Patio Umbrella" },
              { id: "px:contemporary:m56-ev-charger", label: "EV Charger" },
              { id: "px:contemporary:m57-vending-machine", label: "Vending Machine" },
              { id: "px:contemporary:m62-street-planter", label: "Planter" },
              { id: "px:contemporary:m59-roadwork-cones", label: "Road Cones" },
            ]
          : setting === "historical"
            ? [
                { id: "px:historical:h58-market-cart", label: "Market Cart" },
                { id: "px:historical:h36-steam-tram-h", label: "Steam Tram" },
                { id: "px:historical:h37-hansom-cab-h", label: "Hansom Cab" },
                { id: "px:historical:h38-stagecoach-h", label: "Stagecoach" },
                { id: "px:historical:h39-coal-wagon-h", label: "Coal Wagon" },
                { id: "px:historical:h40-steam-tractor-h", label: "Steam Tractor" },
                { id: "px:historical:h57-clock-pillar", label: "Clock Pillar" },
                { id: "px:historical:h55-iron-bench", label: "Iron Bench" },
                { id: "px:historical:h66-gas-streetlamp", label: "Gas Lamp" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:postApoc:p62-barrel-fire", label: "Barrel Fire" },
                  { id: "px:postApoc:p63-sandbag-wall", label: "Sandbag Wall" },
                  { id: "px:postApoc:p64-scrap-pile", label: "Scrap Pile" },
                  { id: "px:postApoc:p65-rad-barrels", label: "Rad Barrels" },
                  { id: "px:postApoc:p67-billboard-ruin", label: "Billboard Ruin" },
                  { id: "px:postApoc:p68-water-cistern", label: "Water Cistern" },
                  { id: "px:postApoc:p70-spike-trap", label: "Spike Trap" },
                  { id: "px:postApoc:p71-solar-rig", label: "Solar Rig" },
                  { id: "px:postApoc:p73-cargo-crate-pile", label: "Cargo Crates" },
                ]
              : [
                  { id: "fan_market_stall", label: "Market Stall" },
                  { id: "fan_market_fountain", label: "Fountain" },
                  { id: "fan_covered_wagon", label: "Wagon" },
                  { id: "fan_cargo_crates", label: "Cargo Crates" },
                  { id: "nat_garden_plot", label: "Garden Plot" },
                ];
    // Interiors (Full Interiors v3 Fantasy + Modern + Sci-Fi Suite)
    case "fp_table":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i61-holo-table", label: "Holo Table" },
            { id: "px:interiors:i60-bridge-helm", label: "Bridge Helm" },
            { id: "px:interiors:i69-lab-specimen", label: "Lab Specimen" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i76-conference-table", label: "Conference" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i71-office-desk", label: "Office Desk" },
              { id: "px:interiors:i76-conference-table", label: "Conference" },
              { id: "px:interiors:i72-espresso-bar", label: "Espresso Bar" },
              { id: "px:interiors:i73-kitchen-island", label: "Kitchen Island" },
              { id: "px:interiors:i75-media-console", label: "Media Console" },
              { id: "px:interiors:i77-arcade-cabinet", label: "Arcade Cabinet" },
            ]
          : [
              { id: "px:interiors:i40-banquet-table", label: "Banquet Table" },
              { id: "px:interiors:i47-map-table", label: "Map Table" },
              { id: "px:interiors:i42-grand-piano", label: "Grand Piano" },
              { id: "int_round_table", label: "Tavern Table" },
              { id: "int_bar_counter", label: "Tavern Bar" },
              { id: "int_writing_desk", label: "Study Desk" },
              { id: "int_alchemy_bench", label: "Alchemy Bench" },
            ];
    case "fp_bed":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i63-cryo-chamber", label: "Cryo Chamber" },
            { id: "px:interiors:i62-medbay-bed", label: "Medbay Bed" },
            { id: "px:interiors:i68-crew-bunk", label: "Crew Bunk" },
            { id: "px:interiors:i70-modern-sofa", label: "Lounge Sofa" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i74-modern-bed", label: "Modern Bed" },
              { id: "px:interiors:i70-modern-sofa", label: "Modern Sofa" },
              { id: "px:interiors:i78-potted-monstera", label: "Monstera Plant" },
              { id: "px:interiors:i79-vending-coffee", label: "Coffee Machine" },
            ]
          : [
              { id: "px:interiors:i45-canopy-bed", label: "Canopy Bed" },
              { id: "int_bed_single", label: "Inn Bed" },
              { id: "px:interiors:i51-bathtub-copper", label: "Copper Tub" },
              { id: "px:interiors:i70-modern-sofa", label: "Lounge Sofa" },
            ];
    case "fp_hearth":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i64-warp-core-int", label: "Warp Core" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i69-lab-specimen", label: "Lab Vat" },
          ]
        : [
            { id: "int_hearth_fire", label: "Stone Hearth" },
            { id: "px:interiors:i43-kitchen-stove", label: "Kitchen Stove" },
            { id: "px:interiors:i50-chandelier-floor", label: "Chandelier" },
            { id: "px:dungeon:d34-brazier-lit", label: "Lit Brazier" },
          ];
    case "fp_rug":
      return [
        { id: "px:interiors:i36-rug-ornate", label: "Ornate Rug" },
        { id: "int_woven_rug", label: "Woven Rug" },
        { id: "px:interiors:i41-royal-throne", label: "Royal Throne" },
        { id: "px:dungeon:d45-boss-altar-arcane", label: "Arcane Altar" },
        { id: "px:interiors:i42-grand-piano", label: "Grand Piano" },
        { id: "int_fountain_basin", label: "Fountain" },
      ];
    case "fp_chest":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i66-armory-locker", label: "Armory Locker" },
            { id: "px:interiors:i67-cargo-bay-stack", label: "Cargo Stack" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
          ]
        : [
            { id: "int_treasure_chest", label: "Treasure Chest" },
            { id: "px:interiors:i46-wardrobe", label: "Wardrobe" },
            { id: "px:interiors:i44-wine-rack", label: "Wine Rack" },
            { id: "px:interiors:i49-grandfather-clock", label: "Grandfather Clock" },
            { id: "px:interiors:i48-armor-stand", label: "Armor Stand" },
            { id: "int_bookshelf", label: "Bookshelf" },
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
    // Environment / Dungeon / Cavern / Wilds (Full Dungeon & Cavern v2 Atlases)
    case "cave_crystal":
      return [
        { id: "px:cavern:c37-crystal-cyan", label: "Cyan Crystal" },
        { id: "px:cavern:c37b-crystal-amethyst", label: "Amethyst Crystal" },
        { id: "px:cavern:c37c-crystal-amber", label: "Amber Crystal" },
        { id: "px:cavern:c37d-crystal-ruby", label: "Ruby Crystal" },
        { id: "px:cavern:c38-ore-gold", label: "Gold Ore" },
        { id: "px:cavern:c38b-ore-iron", label: "Iron Ore" },
        { id: "px:cavern:c38c-ore-mithril", label: "Mithril Ore" },
        { id: "px:cavern:c39-stalagmite-lg", label: "Stalagmite" },
        { id: "px:cavern:c42-cave-boulder", label: "Cave Boulder" },
      ];
    case "cave_pillar":
      return [
        { id: "px:dungeon:d31-pillar-intact", label: "Stone Pillar" },
        { id: "px:dungeon:d31b-pillar-mossy", label: "Mossy Pillar" },
        { id: "px:dungeon:d31c-pillar-obsidian", label: "Obsidian Pillar" },
        { id: "px:dungeon:d32-pillar-broken", label: "Broken Pillar" },
        { id: "px:dungeon:d33-pillar-chained", label: "Chained Pillar" },
        { id: "px:cavern:c40-cave-column", label: "Cave Column" },
        { id: "px:dungeon:d59-statue-gargoyle", label: "Gargoyle Statue" },
        { id: "px:dungeon:d59c-statue-gold", label: "Gold Statue" },
      ];
    case "cave_torch":
      return [
        { id: "px:dungeon:d34-brazier-lit", label: "Fire Brazier" },
        { id: "px:dungeon:d34b-brazier-soulfire", label: "Soulfire Brazier" },
        { id: "px:dungeon:d34c-brazier-fel", label: "Fel Brazier" },
        { id: "px:cavern:c46-campfire-lit", label: "Cave Campfire" },
        { id: "px:cavern:c46b-campfire-soul", label: "Soul Campfire" },
        { id: "px:cavern:c48-lantern-post", label: "Lantern Post" },
        { id: "px:dungeon:d56b-cauldron-arcane", label: "Arcane Cauldron" },
      ];
    case "cave_bridge":
      return [
        { id: "px:cavern:c29-rock-bridge-h", label: "Rock Bridge" },
        { id: "px:cavern:c27-rope-bridge-h", label: "Rope Bridge" },
        { id: "px:dungeon:d19-bridge-stone-h", label: "Dungeon Bridge" },
        { id: "nat_timber_bridge", label: "Timber Bridge" },
      ];
    case "cave_rope_bridge":
      return [
        { id: "px:cavern:c27-rope-bridge-h", label: "Rope Bridge" },
        { id: "px:cavern:c28-rope-bridge-v", label: "Rope Bridge (V)" },
        { id: "px:cavern:c35-stepping-stones", label: "Stepping Stones" },
      ];
    case "cave_tree":
      return TREE_VARIANTS;
    case "cave_mushroom":
      return [
        { id: "px:dungeon:d37-mushroom-giant-teal", label: "Giant Teal Shroom" },
        { id: "px:dungeon:d37b-mushroom-giant-violet", label: "Giant Violet Shroom" },
        { id: "px:dungeon:d37c-mushroom-giant-amber", label: "Giant Amber Shroom" },
        { id: "px:cavern:c44-mushroom-teal", label: "Cave Shrooms" },
        { id: "px:cavern:c44b-mushroom-violet", label: "Violet Shrooms" },
        { id: "px:cavern:c52-spiderweb", label: "Spiderweb" },
      ];
    case "cave_waterfall":
      return [
        { id: "px:cavern:c11-cliff-n-waterfall", label: "Cave Waterfall" },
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
        { id: "px:cavern:c47-explorer-tent-tan", label: "Explorer Tent" },
        { id: "px:cavern:c47b-explorer-tent-blue", label: "Blue Tent" },
        { id: "px:cavern:c49-minecart-ore", label: "Ore Minecart" },
        { id: "px:cavern:c49b-minecart-crystal", label: "Crystal Minecart" },
        { id: "px:cavern:c50-mining-crates", label: "Mining Crates" },
        { id: "px:cavern:c51-cave-rowboat", label: "Cave Rowboat" },
        { id: "px:cavern:c54-fallen-explorer", label: "Fallen Explorer" },
      ];
    case "cave_cairn":
      return [
        { id: "px:cavern:c53-cave-shrine", label: "Cave Shrine" },
        { id: "px:cavern:c34-mine-timber", label: "Mine Timber" },
        { id: "px:cavern:c36-mine-ladder", label: "Mine Ladder" },
        { id: "nat_cairn_marker", label: "Stone Cairn" },
        { id: "nat_standing_stones", label: "Standing Stones" },
      ];
    case "cave_ruins":
      return [
        { id: "px:dungeon:d45-boss-altar-arcane", label: "Arcane Altar" },
        { id: "px:dungeon:d45b-boss-altar-blood", label: "Blood Altar" },
        { id: "px:dungeon:d46-rune-circle-arcane", label: "Rune Circle" },
        { id: "px:dungeon:d42-sarcophagus-closed", label: "Sarcophagus" },
        { id: "px:dungeon:d42b-sarcophagus-royal", label: "Royal Tomb" },
        { id: "px:dungeon:d49-treasure-hoard", label: "Treasure Hoard" },
        { id: "px:dungeon:d50-chest-closed", label: "Dungeon Chest" },
        { id: "px:dungeon:d47-spike-trap-armed", label: "Spike Trap" },
        { id: "px:cavern:c53-cave-shrine", label: "Cave Shrine" },
      ];
    default:
      return [];
  }
}

const ALL_WORLD_SETTINGS: readonly WorldSetting[] = [
  "fantasy",
  "contemporary",
  "scifi",
  "historical",
  "post_apoc",
];

/**
 * Returns variants for a brush with the current setting's assets FIRST,
 * followed by all unique variants from every other setting below so authors
 * are never locked out of cross-genre assets during manual placement.
 */
export function getAllTier3VariantsForBrush(
  brush: SculptBrush,
  setting: WorldSetting = "fantasy",
): { primary: readonly Tier3VariantOption[]; others: readonly Tier3VariantOption[]; all: readonly Tier3VariantOption[] } {
  const primary = getTier3VariantsForBrush(brush, setting);
  const seen = new Set(primary.map((v) => v.id));
  const others: Tier3VariantOption[] = [];
  for (const s of ALL_WORLD_SETTINGS) {
    if (s === setting) continue;
    for (const v of getTier3VariantsForBrush(brush, s)) {
      if (!seen.has(v.id)) {
        seen.add(v.id);
        others.push(v);
      }
    }
  }
  return { primary, others, all: [...primary, ...others] };
}

export function defaultTier3AssetForBrush(
  brush: SculptBrush,
  setting: WorldSetting = "fantasy",
): string | undefined {
  return getTier3VariantsForBrush(brush, setting)[0]?.id;
}
