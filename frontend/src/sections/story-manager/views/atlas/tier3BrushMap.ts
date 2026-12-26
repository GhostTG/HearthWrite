import type { WorldSetting } from "./mapModel";
import type { SculptBrush } from "./worldSculpt";
import { GROUND_DECAL_VARIANTS_BY_GENRE, getDecalVariantsForGenre, getDecalVariantsForSetting, DOCK_BY_SETTING, HOUSE_BY_SETTING, KEEP_BY_SETTING, MANOR_BY_SETTING, TREE_VARIANTS, type Tier3VariantOption } from "./tier3BrushMapData";
import { getTier3VariantsForBrushExtra } from "./tier3BrushMapExtra";
export { GROUND_DECAL_VARIANTS_BY_GENRE, getDecalVariantsForGenre, getDecalVariantsForSetting, type Tier3VariantOption };
void DOCK_BY_SETTING; void HOUSE_BY_SETTING; void KEEP_BY_SETTING; void MANOR_BY_SETTING; void TREE_VARIANTS;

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
    case "city_fountain": {
      const decals = getDecalVariantsForSetting(setting);
      return setting === "scifi"
        ? [
            { id: "sci_geodesic_biodome", label: "Biodome" },
            { id: "sci_shade_pavilion", label: "Pavilion" },
            { id: "px:scifi:s113-holo-statue", label: "Holo Statue" },
            { id: "px:scifi:s118-alien-monolith", label: "Alien Monolith" },
            { id: "px:scifi:s128-gravity-well", label: "Gravity Well" },
            ...decals,
          ]
        : setting === "historical"
          ? [
              { id: "hist_obelisk_plaza", label: "Obelisk Plaza" },
              { id: "hist_market_cross", label: "Market Cross" },
              { id: "px:historical:h100-victorian-bandstand", label: "Victorian Bandstand" },
              { id: "px:historical:h102-war-memorial", label: "War Memorial" },
              { id: "px:historical:h103-public-pump", label: "Public Pump" },
              { id: "px:historical:h119-statue-plinth", label: "Statue Plinth" },
              ...decals,
            ]
          : setting === "contemporary"
            ? [
                { id: "con_skate_park", label: "Skate Bowl" },
                { id: "con_shopping_plaza", label: "Plaza" },
                { id: "px:contemporary:m95-skate-park", label: "Skate Park" },
                { id: "px:contemporary:m96-tennis-court", label: "Tennis Court" },
                { id: "px:contemporary:m123-modern-fountain", label: "Modern Fountain" },
                { id: "px:contemporary:m124-outdoor-cafe-deck", label: "Outdoor Cafe Deck" },
                ...decals,
              ]
            : setting === "post_apoc"
              ? [
                  { id: "pa_bonfire_pit", label: "Signal Pyre" },
                  { id: "pa_arena_pit", label: "Arena Pit" },
                  { id: "px:postApoc:p108-burn-barrel-camp", label: "Burn Barrel Camp" },
                  { id: "px:postApoc:p114-scorched-crater", label: "Scorched Crater" },
                  ...decals,
                ]
              : [
                  { id: "fan_fountain_plaza", label: "Fountain Plaza" },
                  { id: "hist_market_cross", label: "Market Cross" },
                  { id: "fan_market_fountain", label: "Fountain" },
                  { id: "px:fantasy:f72-dragon-statue", label: "Dragon Statue" },
                  { id: "px:fantasy:f73-hero-monument", label: "Hero Monument" },
                  { id: "px:fantasy:f75-wishing-well", label: "Wishing Well" },
                  { id: "px:fantasy:f84-waystone-portal", label: "Waystone Portal" },
                  ...decals,
                ];
    }
    case "city_monument":
      return setting === "scifi"
        ? [
            { id: "sci_beacon_spire", label: "Beacon Spire" },
            { id: "sci_orbital_uplink", label: "Orbital Uplink" },
            { id: "px:scifi:s113-holo-statue", label: "Holo Statue" },
            { id: "px:scifi:s114-neon-archway", label: "Neon Archway" },
            { id: "px:scifi:s118-alien-monolith", label: "Alien Monolith" },
            { id: "px:scifi:s125-sensor-mast", label: "Sensor Mast" },
          ]
        : setting === "historical"
          ? [
              { id: "hist_triumphal_arch", label: "Triumphal Arch" },
              { id: "hist_obelisk_plaza", label: "Obelisk Plaza" },
              { id: "px:historical:h102-war-memorial", label: "War Memorial" },
              { id: "px:historical:h105-street-clock", label: "Street Clock" },
              { id: "px:historical:h108-gas-streetlight-arch", label: "Gas Streetlight Arch" },
              { id: "px:historical:h118-wrought-iron-arch", label: "Wrought-Iron Arch" },
              { id: "px:historical:h119-statue-plinth", label: "Statue Plinth" },
            ]
          : setting === "contemporary"
            ? [
                { id: "con_radar_array", label: "Radar Array" },
                { id: "con_cell_tower", label: "Comm Tower" },
                { id: "px:contemporary:m103-radio-tower", label: "Radio Tower" },
                { id: "px:contemporary:m126-traffic-gantry", label: "Traffic Gantry" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "pa_signal_dish", label: "Signal Dish" },
                  { id: "pa_radio_mast", label: "Radio Mast" },
                  { id: "px:postApoc:p115-bone-totem", label: "Bone Totem" },
                  { id: "px:postApoc:p116-hanging-cage", label: "Hanging Cage" },
                ]
              : [
                  { id: "fan_waystone_arch", label: "Waystone Arch" },
                  { id: "fan_crossroads_post", label: "Crossroads Post" },
                  { id: "hist_triumphal_arch", label: "Triumphal Arch" },
                  { id: "px:fantasy:f72-dragon-statue", label: "Dragon Statue" },
                  { id: "px:fantasy:f73-hero-monument", label: "Hero Monument" },
                  { id: "px:fantasy:f78-stone-archway", label: "Stone Archway" },
                  { id: "px:fantasy:f84-waystone-portal", label: "Waystone Portal" },
                  { id: "px:fantasy:f85-hedge-maze-arch", label: "Hedge Maze Arch" },
                ];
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
          ? [
              { id: "con_bus_depot", label: "Bus Depot" },
              { id: "con_gas_station", label: "Service Stn" },
              { id: "px:contemporary:m99-bus-terminal", label: "Bus Terminal" },
              { id: "px:contemporary:m100-train-station", label: "Train Station" },
              { id: "px:contemporary:m127-toll-booth", label: "Toll Booth" },
              { id: "px:contemporary:m128-solar-carport", label: "Solar Carport" },
              { id: "px:contemporary:m129-ev-charging-hub", label: "EV Charging Hub" },
            ]
          : setting === "post_apoc"
            ? [
                { id: "pa_wrecked_bus", label: "Bus Barricade" },
                { id: "pa_shipping_fort", label: "Container Fort" },
                { id: "px:postApoc:p105-bus-barricade", label: "Wrecked Bus Barricade" },
                { id: "px:postApoc:p104-train-derailment", label: "Train Derailment" },
              ]
            : [
                { id: "fan_timber_stables", label: "Stables" },
                { id: "fan_crossroads_post", label: "Crossroads Post" },
                { id: "fan_covered_wagon", label: "Wagon" },
                { id: "px:fantasy:f66-royal-carriage", label: "Royal Carriage" },
                { id: "px:fantasy:f67-market-cart", label: "Market Cart" },
                { id: "px:fantasy:f70-covered-stagecoach", label: "Stagecoach" },
              ];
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
        : setting === "post_apoc"
          ? [{ id: "px:postApoc:p110-scrap-bridge", label: "Scrap Bridge" }, { id: "pa_scrap_bridge", label: "Overpass Ruin" }]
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
            { id: "px:scifi:s111-drone-pad", label: "Drone Pad" },
            { id: "px:scifi:s112-cryo-pod-row", label: "Cryo Pod Row" },
            { id: "px:scifi:s113-holo-statue", label: "Holo Statue" },
            { id: "px:scifi:s114-neon-archway", label: "Neon Archway" },
            { id: "px:scifi:s115-reactor-cooling-fin", label: "Reactor Cooling Fin" },
            { id: "px:scifi:s116-conduit-junction", label: "Conduit Junction" },
            { id: "px:scifi:s117-laser-fence-gate", label: "Laser Fence Gate" },
            { id: "px:scifi:s118-alien-monolith", label: "Alien Monolith" },
            { id: "px:scifi:s119-crystal-extractor", label: "Crystal Extractor" },
            { id: "px:scifi:s120-atmo-scrubber", label: "Atmo Scrubber" },
            { id: "px:scifi:s121-docking-clamp", label: "Docking Clamp" },
            { id: "px:scifi:s122-cargo-crane", label: "Cargo Crane" },
            { id: "px:scifi:s124-solar-sail-array", label: "Solar Sail Array" },
            { id: "px:scifi:s125-sensor-mast", label: "Sensor Mast" },
            { id: "px:scifi:s126-med-pod-kiosk", label: "Med-Pod Kiosk" },
            { id: "px:scifi:s127-repair-gantry", label: "Repair Gantry" },
            { id: "px:scifi:s128-gravity-well", label: "Gravity Well" },
            { id: "px:scifi:s130-landing-beacon", label: "Landing Beacon" },
            { id: "px:scifi:s131-xenobotany-pod", label: "Xenobotany Pod" },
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
              { id: "px:contemporary:m119-dumpster-enclosure", label: "Dumpster Enclosure" },
              { id: "px:contemporary:m120-bike-rack", label: "Bike Rack" },
              { id: "px:contemporary:m121-bus-shelter", label: "Bus Shelter" },
              { id: "px:contemporary:m122-atm-kiosk", label: "ATM Kiosk" },
              { id: "px:contemporary:m123-modern-fountain", label: "Modern Fountain" },
              { id: "px:contemporary:m124-outdoor-cafe-deck", label: "Outdoor Cafe Deck" },
              { id: "px:contemporary:m125-picnic-table", label: "Picnic Table" },
              { id: "px:contemporary:m126-traffic-gantry", label: "Traffic Gantry" },
              { id: "px:contemporary:m127-toll-booth", label: "Toll Booth" },
              { id: "px:contemporary:m128-solar-carport", label: "Solar Carport" },
              { id: "px:contemporary:m129-ev-charging-hub", label: "EV Charging Hub" },
              { id: "px:contemporary:m130-street-food-stall", label: "Street Food Stall" },
              { id: "px:contemporary:m131-concrete-plaza-planter", label: "Concrete Planter" },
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
                { id: "px:historical:h99-penny-farthing-rack", label: "Penny-Farthing Rack" },
                { id: "px:historical:h100-victorian-bandstand", label: "Victorian Bandstand" },
                { id: "px:historical:h101-cast-iron-urn", label: "Cast-Iron Urn" },
                { id: "px:historical:h102-war-memorial", label: "War Memorial" },
                { id: "px:historical:h103-public-pump", label: "Public Pump" },
                { id: "px:historical:h104-cobble-kiosk", label: "Cobble Kiosk" },
                { id: "px:historical:h105-street-clock", label: "Street Clock" },
                { id: "px:historical:h106-iron-bollards", label: "Iron Bollards" },
                { id: "px:historical:h107-coal-chute", label: "Coal Chute" },
                { id: "px:historical:h108-gas-streetlight-arch", label: "Gas Streetlight Arch" },
                { id: "px:historical:h110-semaphore-gantry", label: "Semaphore Gantry" },
                { id: "px:historical:h111-water-crane", label: "Water Crane" },
                { id: "px:historical:h115-harbor-bollard", label: "Harbor Bollard" },
                { id: "px:historical:h118-wrought-iron-arch", label: "Wrought-Iron Arch" },
                { id: "px:historical:h119-statue-plinth", label: "Statue Plinth" },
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
                  { id: "px:postApoc:p106-tire-wall", label: "Tire Wall" },
                  { id: "px:postApoc:p107-spiked-roadblock", label: "Spiked Roadblock" },
                  { id: "px:postApoc:p108-burn-barrel-camp", label: "Burn Barrel Camp" },
                  { id: "px:postApoc:p110-scrap-bridge", label: "Scrap Bridge" },
                  { id: "px:postApoc:p111-water-cisterns", label: "Water Cisterns" },
                  { id: "px:postApoc:p112-toxic-vat", label: "Toxic Vat" },
                  { id: "px:postApoc:p113-mutated-tree", label: "Mutated Tree" },
                  { id: "px:postApoc:p114-scorched-crater", label: "Scorched Crater" },
                  { id: "px:postApoc:p115-bone-totem", label: "Bone Totem" },
                  { id: "px:postApoc:p116-hanging-cage", label: "Hanging Cage" },
                  { id: "px:postApoc:p117-neon-scrap-sign", label: "Neon Scrap Sign" },
                  { id: "px:postApoc:p118-diesel-generator", label: "Diesel Generator" },
                  { id: "px:postApoc:p119-solar-scrap-array", label: "Solar Scrap Array" },
                  { id: "px:postApoc:p120-supply-drop-crate", label: "Supply Drop Crate" },
                  { id: "px:postApoc:p121-radiation-monitor", label: "Radiation Monitor" },
                  { id: "px:postApoc:p122-fuel-drum-rack", label: "Fuel Drum Rack" },
                  { id: "px:postApoc:p123-minefield-sign", label: "Minefield Sign" },
                  { id: "px:postApoc:p124-salvage-workbench", label: "Salvage Workbench" },
                  { id: "px:postApoc:p125-rusty-billboard", label: "Rusty Billboard" },
                ]
              : [
                  { id: "fan_market_stall", label: "Market Stall" },
                  { id: "fan_market_fountain", label: "Fountain" },
                  { id: "fan_covered_wagon", label: "Wagon" },
                  { id: "fan_cargo_crates", label: "Cargo Crates" },
                  { id: "nat_garden_plot", label: "Garden Plot" },
                  { id: "px:fantasy:f67-market-cart", label: "Market Cart" },
                  { id: "px:fantasy:f76-notice-board", label: "Notice Board" },
                  { id: "px:fantasy:f77-gallows-pillory", label: "Gallows & Pillory" },
                  { id: "px:fantasy:f79-archery-butts", label: "Archery Butts" },
                  { id: "px:fantasy:f81-forge-anvil-yard", label: "Forge Anvil Yard" },
                  { id: "px:fantasy:f82-beehive-apiary", label: "Beehive Apiary" },
                  { id: "px:fantasy:f83-vineyard-press", label: "Vineyard Press" },
                  { id: "px:fantasy:f86-herb-garden-bed", label: "Herb Garden Bed" },
                  { id: "px:fantasy:f87-execution-brazier", label: "Execution Brazier" },
                ];
    // Interiors (Full Interiors v4.5 Fantasy + Historical + Modern + Sci-Fi + Wasteland Suite)
    case "fp_table":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i61-holo-table", label: "Holo Table" },
            { id: "px:interiors:i60-bridge-helm", label: "Bridge Helm" },
            { id: "px:interiors:i69-lab-specimen", label: "Lab Specimen" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i76-conference-table", label: "Conference" },
            { id: "px:interiors:i117-tactical-command-console", label: "Tactical Console" },
            { id: "px:interiors:i124-mess-hall-booth", label: "Mess Hall Booth" },
            { id: "px:interiors:i127-nav-starmap-projector", label: "Starmap Projector" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i71-office-desk", label: "Office Desk" },
              { id: "px:interiors:i76-conference-table", label: "Conference" },
              { id: "px:interiors:i72-espresso-bar", label: "Espresso Bar" },
              { id: "px:interiors:i73-kitchen-island", label: "Kitchen Island" },
              { id: "px:interiors:i75-media-console", label: "Media Console" },
              { id: "px:interiors:i77-arcade-cabinet", label: "Arcade Cabinet" },
              { id: "px:interiors:i105-gaming-battlestation", label: "Gaming Battlestation" },
              { id: "px:interiors:i107-dining-set-modern", label: "Modern Dining Set" },
              { id: "px:interiors:i111-recording-studio-desk", label: "Studio Desk" },
              { id: "px:interiors:i112-reception-counter", label: "Reception Counter" },
              { id: "px:interiors:i115-cafe-pastry-case", label: "Cafe Pastry Case" },
            ]
          : setting === "historical"
            ? [
                { id: "px:interiors:i93-rolltop-bureau", label: "Rolltop Bureau" },
                { id: "px:interiors:i96-apothecary-counter", label: "Apothecary Counter" },
                { id: "px:interiors:i97-billiard-table", label: "Billiard Table" },
                { id: "px:interiors:i100-tea-parlor-table", label: "Tea Parlor Table" },
                { id: "px:interiors:i103-drafting-table", label: "Drafting Table" },
                { id: "px:interiors:i40-banquet-table", label: "Banquet Table" },
                { id: "int_writing_desk", label: "Study Desk" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:interiors:i131-ham-radio-station", label: "Ham Radio Station" },
                  { id: "px:interiors:i138-bunker-map-board", label: "Bunker Map Board" },
                  { id: "px:interiors:i128-scrap-workbench", label: "Scrap Workbench" },
                  { id: "int_round_table", label: "Tavern Table" },
                ]
              : [
                  { id: "px:interiors:i40-banquet-table", label: "Banquet Table" },
                  { id: "px:interiors:i47-map-table", label: "Map Table" },
                  { id: "px:interiors:i42-grand-piano", label: "Grand Piano" },
                  { id: "px:interiors:i80-enchanting-table", label: "Enchanting Table" },
                  { id: "px:interiors:i82-tavern-booth", label: "Tavern Booth" },
                  { id: "px:interiors:i85-wizard-orrery", label: "Wizard Orrery" },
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
            { id: "px:interiors:i116-stasis-pod-open", label: "Open Stasis Pod" },
            { id: "px:interiors:i123-bio-scanner-bed", label: "Bio-Scanner Bed" },
            { id: "px:interiors:i70-modern-sofa", label: "Lounge Sofa" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i74-modern-bed", label: "Modern Bed" },
              { id: "px:interiors:i70-modern-sofa", label: "Modern Sofa" },
              { id: "px:interiors:i104-l-sectional-sofa", label: "L-Sectional Sofa" },
              { id: "px:interiors:i110-modern-bathtub-vanity", label: "Modern Bathtub Vanity" },
              { id: "px:interiors:i113-aquarium-tank", label: "Aquarium Tank" },
              { id: "px:interiors:i78-potted-monstera", label: "Monstera Plant" },
              { id: "px:interiors:i79-vending-coffee", label: "Coffee Machine" },
            ]
          : setting === "historical"
            ? [
                { id: "px:interiors:i92-victorian-chesterfield", label: "Victorian Chesterfield" },
                { id: "px:interiors:i45-canopy-bed", label: "Canopy Bed" },
                { id: "px:interiors:i51-bathtub-copper", label: "Copper Tub" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:interiors:i130-pallet-mattress-cot", label: "Pallet Mattress Cot" },
                  { id: "px:interiors:i136-salvage-sofa-tires", label: "Salvage Tire Sofa" },
                  { id: "int_bed_single", label: "Inn Bed" },
                ]
              : [
                  { id: "px:interiors:i45-canopy-bed", label: "Canopy Bed" },
                  { id: "px:interiors:i86-royal-velvet-divan", label: "Royal Velvet Divan" },
                  { id: "int_bed_single", label: "Inn Bed" },
                  { id: "px:interiors:i51-bathtub-copper", label: "Copper Tub" },
                  { id: "px:interiors:i70-modern-sofa", label: "Lounge Sofa" },
                ];
    default:
      return getTier3VariantsForBrushExtra(brush, setting);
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
