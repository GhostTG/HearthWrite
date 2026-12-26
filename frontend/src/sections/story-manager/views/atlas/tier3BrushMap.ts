import type { WorldSetting } from "./mapModel";
import type { SculptBrush } from "./worldSculpt";
import { settingToPixelGenre, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";

export interface Tier3VariantOption {
  id: string;
  label: string;
}

function buildGroundDecals(genre: PixelAtlasGenre): readonly Tier3VariantOption[] {
  return [
    { id: `px:${genre}:dec-skirt-cardinal`, label: "Foundation Skirt" },
    { id: `px:${genre}:dec-skirt-diag`, label: "Diagonal Skirt" },
    { id: `px:${genre}:dec-doorstep`, label: "Doorstep Apron" },
    { id: `px:${genre}:dec-plaza-ring-sm`, label: "Small Plaza Ring" },
    { id: `px:${genre}:dec-plaza-ring-lg`, label: "Grand Plaza Ring" },
    { id: `px:${genre}:dec-hugger-base`, label: "Base Hugger" },
    { id: `px:${genre}:dec-hugger-accent`, label: "Accent Hugger" },
    { id: `px:${genre}:dec-ground-patch`, label: "Ground Patch" },
  ];
}

/** Ground & Doorstep Transition Decals available across all 8 genres (flat ground overlays + 8-way doorstep). */
export const GROUND_DECAL_VARIANTS_BY_GENRE: Record<PixelAtlasGenre, readonly Tier3VariantOption[]> = {
  fantasy: buildGroundDecals("fantasy"),
  historical: buildGroundDecals("historical"),
  contemporary: buildGroundDecals("contemporary"),
  scifi: buildGroundDecals("scifi"),
  postApoc: buildGroundDecals("postApoc"),
  interiors: buildGroundDecals("interiors"),
  dungeon: buildGroundDecals("dungeon"),
  cavern: buildGroundDecals("cavern"),
};

export function getDecalVariantsForGenre(genre: PixelAtlasGenre): readonly Tier3VariantOption[] {
  return GROUND_DECAL_VARIANTS_BY_GENRE[genre] ?? GROUND_DECAL_VARIANTS_BY_GENRE.fantasy;
}

export function getDecalVariantsForSetting(setting: WorldSetting = "fantasy"): readonly Tier3VariantOption[] {
  return getDecalVariantsForGenre(settingToPixelGenre(setting));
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
    { id: "px:fantasy:f63-tavern-inn-lwing", label: "L-Wing Tavern Inn" },
    { id: "px:fantasy:f61-nordic-longhouse", label: "Nordic Longhouse" },
    { id: "px:fantasy:f62-apothecary-house", label: "Apothecary House" },
    { id: "px:fantasy:f43-clockmaker-shop", label: "Clockmaker Shop" },
    { id: "px:fantasy:f45-brewery-malthouse", label: "Brewery Malthouse" },
    { id: "px:fantasy:f46-butcher-shop", label: "Butcher Shop" },
    { id: "px:fantasy:f47-tailor-weaver", label: "Tailor & Weaver" },
    { id: "px:fantasy:f48-jeweler-vault", label: "Jeweler Vault" },
    { id: "px:fantasy:f42-herbalist-greenhouse", label: "Herbalist Greenhouse" },
    { id: "px:fantasy:f49-stables-paddock", label: "Stables & Paddock" },
    { id: "px:fantasy:f50-stone-granary", label: "Stone Granary" },
    { id: "px:fantasy:f51-lumbermill", label: "Lumbermill" },
    { id: "px:fantasy:f52-dockside-warehouse", label: "Dockside Warehouse" },
    { id: "px:fantasy:f58-covered-market", label: "Covered Market" },
    { id: "px:fantasy:f59-carriage-house", label: "Carriage House" },
    { id: "px:fantasy:f80-woodpile-shed", label: "Woodpile Shed" },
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
    { id: "px:scifi:s81-exobiology-lab", label: "Exo-Biology Lab" },
    { id: "px:scifi:s84-cloning-vat", label: "Cloning Vat Facility" },
    { id: "px:scifi:s87-plasma-refinery", label: "Plasma Refinery" },
    { id: "px:scifi:s88-antimatter-silo", label: "Antimatter Silo" },
    { id: "px:scifi:s89-synth-market", label: "Synth Market" },
    { id: "px:scifi:s90-cyber-noodle-bar", label: "Cyber Noodle Bar" },
    { id: "px:scifi:s91-capsule-hotel", label: "Capsule Hotel" },
    { id: "px:scifi:s93-security-precinct", label: "Security Precinct" },
    { id: "px:scifi:s94-holo-cinema", label: "Holo-Cinema" },
    { id: "px:scifi:s100-stasis-vault", label: "Stasis Vault" },
    { id: "px:scifi:s101-biodome-alpha", label: "Bio-Dome Alpha" },
    { id: "px:scifi:s129-waste-incinerator", label: "Waste Incinerator" },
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
    { id: "px:historical:h75-tea-salon", label: "Tea Salon" },
    { id: "px:historical:h76-millinery-boutique", label: "Millinery Boutique" },
    { id: "px:historical:h77-watchmaker", label: "Watchmaker" },
    { id: "px:historical:h78-printworks-press", label: "Printworks Press" },
    { id: "px:historical:h79-cobblestone-rowhouse", label: "Cobblestone Rowhouse" },
    { id: "px:historical:h80-brownstone", label: "Brownstone" },
    { id: "px:historical:h81-canal-lockhouse", label: "Canal Lockhouse" },
    { id: "px:historical:h84-telegraph-office", label: "Telegraph Office" },
    { id: "px:historical:h88-orphanage", label: "Orphanage" },
    { id: "px:historical:h89-workhouse", label: "Workhouse" },
    { id: "px:historical:h90-sail-loft", label: "Sail Loft" },
    { id: "px:historical:h109-signal-box", label: "Signal Box" },
    { id: "px:historical:h116-victorian-greenhouse", label: "Victorian Greenhouse" },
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
    { id: "px:contemporary:m89-condo-midrise", label: "Condo Midrise" },
    { id: "px:contemporary:m82-bank-branch", label: "Bank Branch" },
    { id: "px:contemporary:m83-pharmacy", label: "Pharmacy" },
    { id: "px:contemporary:m84-coffee-roastery", label: "Coffee Roastery" },
    { id: "px:contemporary:m85-pizzeria", label: "Pizzeria" },
    { id: "px:contemporary:m86-laundromat", label: "Laundromat" },
    { id: "px:contemporary:m87-bookstore", label: "Bookstore" },
    { id: "px:contemporary:m92-car-dealership", label: "Car Dealership" },
    { id: "px:contemporary:m93-drive-thru-burger", label: "Drive-Thru Burger" },
    { id: "px:contemporary:m94-strip-mall", label: "Strip Mall" },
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
    { id: "px:postApoc:p77-rusted-diner", label: "Rusted Diner" },
    { id: "px:postApoc:p78-salvage-yard", label: "Salvage Yard" },
    { id: "px:postApoc:p79-gunsmith-shack", label: "Gunsmith Shack" },
    { id: "px:postApoc:p80-scavenger-hut", label: "Scavenger Hut" },
    { id: "px:postApoc:p88-grain-silo-ruin", label: "Grain Silo Ruin" },
    { id: "px:postApoc:p89-windmill-rig", label: "Windmill Rig" },
    { id: "px:postApoc:p90-methane-digester", label: "Methane Digester" },
    { id: "px:postApoc:p91-rain-catcher-rig", label: "Rain Catcher Rig" },
    { id: "px:postApoc:p109-lean-to-shelter", label: "Lean-To Shelter" },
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
    { id: "px:fantasy:f40-guildhall", label: "Timber Guildhall" },
    { id: "px:fantasy:f60-noble-manor", label: "Stone Noble Manor" },
    { id: "px:fantasy:f54-grand-cathedral", label: "Grand Cathedral" },
    { id: "px:fantasy:f44-scriptorium-library", label: "Scriptorium Library" },
    { id: "px:fantasy:f55-ruined-abbey", label: "Ruined Abbey" },
    { id: "px:fantasy:f74-town-belltower", label: "Town Belltower" },
  ],
  scifi: [
    { id: "px:scifi:s23-cyber-arcology", label: "Cyber Arcology" },
    { id: "px:scifi:s20-starport-hangar", label: "Starport Hangar" },
    { id: "px:scifi:s22-fusion-reactor", label: "Fusion Reactor" },
    { id: "px:scifi:s30-warp-gate", label: "Warp Gate" },
    { id: "px:scifi:s73-landing-pad", label: "Landing Pad" },
    { id: "px:scifi:s80-quantum-core", label: "Quantum Core" },
    { id: "px:scifi:s82-terraforming-tower", label: "Terraforming Tower" },
    { id: "px:scifi:s83-orbital-elevator", label: "Orbital Elevator" },
    { id: "px:scifi:s85-mecha-hangar", label: "Mecha Hangar" },
    { id: "px:scifi:s86-drydock-cradle", label: "Drydock Cradle" },
    { id: "px:scifi:s92-magistrate-spire", label: "Magistrate Spire" },
    { id: "px:scifi:s95-gravity-anchor", label: "Gravity Anchor" },
    { id: "px:scifi:s31-freighter-ship", label: "Freighter Ship" },
    { id: "px:scifi:s32-dropship", label: "Dropship" },
    { id: "px:scifi:s75-interceptor-ship", label: "Interceptor" },
    { id: "px:scifi:s102-asteroid-miner", label: "Asteroid Miner" },
    { id: "px:scifi:s103-heavy-dropship", label: "Heavy Dropship" },
    { id: "px:scifi:s104-recon-shuttle", label: "Recon Shuttle" },
    { id: "px:scifi:s105-cargo-hauler-mk2", label: "Cargo Hauler Mk2" },
    { id: "px:scifi:s110-escape-capsule", label: "Escape Capsule" },
    { id: "px:scifi:s123-fuel-tanker", label: "Fuel Tanker" },
    { id: "sci_geodesic_biodome", label: "Biodome" },
  ],
  historical: [
    { id: "px:historical:h20-gothic-cathedral", label: "Gothic Cathedral" },
    { id: "px:historical:h21-opera-house", label: "Opera House" },
    { id: "px:historical:h23-parliament-hall", label: "Parliament Hall" },
    { id: "px:historical:h24-victorian-manor", label: "Victorian Manor" },
    { id: "px:historical:h70-grand-train-depot", label: "Grand Train Depot" },
    { id: "px:historical:h71-clockwork-factory", label: "Clockwork Factory" },
    { id: "px:historical:h72-victorian-post-office", label: "Victorian Post Office" },
    { id: "px:historical:h73-police-precinct", label: "Police Precinct" },
    { id: "px:historical:h74-firehouse", label: "Firehouse" },
    { id: "px:historical:h82-iron-foundry", label: "Iron Foundry" },
    { id: "px:historical:h83-gasworks-tank", label: "Gasworks Tank" },
    { id: "px:historical:h85-natural-history-museum", label: "Natural History Museum" },
    { id: "px:historical:h86-university-hall", label: "University Hall" },
    { id: "px:historical:h87-botanical-palm-house", label: "Botanical Palm House" },
    { id: "px:historical:h91-customs-house", label: "Customs House" },
    { id: "px:historical:h117-cemetery-mausoleum", label: "Cemetery Mausoleum" },
    { id: "px:historical:h32-observatory", label: "Observatory" },
    { id: "px:historical:h34-bandstand", label: "Bandstand" },
    { id: "px:historical:h43-hot-air-balloon", label: "Air Balloon" },
    { id: "px:historical:h41-paddle-steamer", label: "Paddle Steamer" },
  ],
  contemporary: [
    { id: "px:contemporary:m20-glass-skyscraper", label: "Glass Skyscraper" },
    { id: "px:contemporary:m74-artdeco-tower", label: "Art Deco Tower" },
    { id: "px:contemporary:m88-hotel-tower", label: "Hotel Tower" },
    { id: "px:contemporary:m81-city-hall", label: "City Hall" },
    { id: "px:contemporary:m80-modern-library", label: "Modern Library" },
    { id: "px:contemporary:m90-tech-campus", label: "Tech Campus" },
    { id: "px:contemporary:m91-logistics-center", label: "Logistics Center" },
    { id: "px:contemporary:m99-bus-terminal", label: "Bus Terminal" },
    { id: "px:contemporary:m100-train-station", label: "Train Station" },
    { id: "px:contemporary:m97-public-pool-house", label: "Public Pool House" },
    { id: "px:contemporary:m98-soccer-bleachers", label: "Soccer Bleachers" },
    { id: "px:contemporary:m101-water-treatment", label: "Water Treatment" },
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
    { id: "px:postApoc:p74-scrap-townhall", label: "Scrap Townhall" },
    { id: "px:postApoc:p75-water-baron-tower", label: "Water Baron Tower" },
    { id: "px:postApoc:p76-barter-dome", label: "Barter Dome" },
    { id: "px:postApoc:p81-radio-bunker", label: "Radio Bunker" },
    { id: "px:postApoc:p82-ruined-hospital", label: "Ruined Hospital" },
    { id: "px:postApoc:p83-collapsed-mall", label: "Collapsed Mall" },
    { id: "px:postApoc:p84-sunken-subway", label: "Sunken Subway" },
    { id: "px:postApoc:p85-bombed-church", label: "Bombed Church" },
    { id: "px:postApoc:p86-derelict-factory", label: "Derelict Factory" },
    { id: "px:postApoc:p87-refinery-wreck", label: "Refinery Wreck" },
    { id: "px:postApoc:p92-junkyard-crane", label: "Junkyard Crane" },
    { id: "px:postApoc:p104-train-derailment", label: "Train Derailment" },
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
    { id: "px:fantasy:f41-alchemist-tower", label: "Alchemist Spire" },
    { id: "px:fantasy:f53-lighthouse-keep", label: "Lighthouse Keep" },
    { id: "px:fantasy:f56-wizard-observatory", label: "Wizard Observatory" },
    { id: "px:fantasy:f57-gatehouse-keep", label: "Gatehouse Keep" },
    { id: "px:fantasy:f68-siege-trebuchet", label: "Siege Trebuchet" },
    { id: "px:fantasy:f69-ballista-tower", label: "Ballista Tower" },
  ],
  scifi: [
    { id: "px:scifi:s21-control-tower", label: "Control Tower" },
    { id: "px:scifi:s26-orbital-cannon", label: "Orbital Cannon" },
    { id: "px:scifi:s47-energy-pylon", label: "Energy Pylon" },
    { id: "px:scifi:s77-plasma-turret", label: "Plasma Turret" },
    { id: "px:scifi:s59-radar-dish", label: "Radar Dish" },
    { id: "px:scifi:s96-shield-relay", label: "Shield Relay" },
    { id: "px:scifi:s97-comm-array-dish", label: "Comm Array Dish" },
    { id: "px:scifi:s98-railgun-battery", label: "Railgun Battery" },
    { id: "px:scifi:s99-ion-turret", label: "Ion Turret" },
    { id: "px:scifi:s117-laser-fence-gate", label: "Laser Fence Gate" },
    { id: "px:scifi:s128-gravity-well", label: "Gravity Well" },
    { id: "px:scifi:s33-heavy-mech", label: "Heavy Mech" },
    { id: "px:scifi:s34-hover-tank", label: "Hover Tank" },
    { id: "px:scifi:s106-hover-apc", label: "Hover APC" },
    { id: "px:scifi:s107-spider-walker", label: "Spider Walker" },
    { id: "px:scifi:s108-science-rover", label: "Science Rover" },
    { id: "px:scifi:s109-maglev-train", label: "Maglev Train" },
    { id: "px:scifi:s79-airlock-bulkhead", label: "Airlock Bulkhead" },
  ],
  historical: [
    { id: "px:historical:h33-water-tower", label: "Water Tower" },
    { id: "px:historical:h35-stone-monument", label: "Monument" },
    { id: "px:historical:h60-steam-boiler", label: "Steam Boiler" },
    { id: "px:historical:h68-iron-gate", label: "Iron Gate" },
    { id: "px:historical:h94-coal-tender", label: "Coal Tender" },
    { id: "px:historical:h95-steam-omnibus", label: "Steam Omnibus" },
    { id: "px:historical:h96-milk-float", label: "Milk Float" },
    { id: "px:historical:h97-horse-tram", label: "Horse Tram" },
    { id: "px:historical:h98-steam-roller", label: "Steam Roller" },
    { id: "px:historical:h112-freight-wagon", label: "Freight Wagon" },
    { id: "px:historical:h113-passenger-coach", label: "Passenger Coach" },
    { id: "px:historical:h110-semaphore-gantry", label: "Semaphore Gantry" },
    { id: "px:historical:h111-water-crane", label: "Water Crane" },
    { id: "hist_clocktower", label: "Clocktower" },
    { id: "hist_lighthouse", label: "Lighthouse" },
    { id: "hist_cannon_battery", label: "Cannon" },
  ],
  contemporary: [
    { id: "px:contemporary:m31-cell-tower", label: "Cell Tower" },
    { id: "px:contemporary:m103-radio-tower", label: "Radio Tower" },
    { id: "px:contemporary:m102-electrical-substation", label: "Substation" },
    { id: "px:contemporary:m104-rooftop-helipad", label: "Rooftop Helipad" },
    { id: "px:contemporary:m30-subway-entrance", label: "Subway Entry" },
    { id: "px:contemporary:m32-police-h", label: "Police Cruiser" },
    { id: "px:contemporary:m33-ambulance-h", label: "Ambulance" },
    { id: "px:contemporary:m34-firetruck-h", label: "Firetruck" },
    { id: "px:contemporary:m35-taxi-h", label: "Taxi Cab" },
    { id: "px:contemporary:m36-box-truck-h", label: "Box Truck" },
    { id: "px:contemporary:m37-suv-h", label: "SUV" },
    { id: "px:contemporary:m39-sports-coupe-h", label: "Sports Coupe" },
    { id: "px:contemporary:m51-food-truck", label: "Food Truck" },
    { id: "px:contemporary:m105-delivery-van", label: "Delivery Van" },
    { id: "px:contemporary:m106-garbage-truck", label: "Garbage Truck" },
    { id: "px:contemporary:m107-express-bus", label: "Express Bus" },
    { id: "px:contemporary:m108-semi-tractor", label: "Semi Tractor" },
    { id: "px:contemporary:m109-tow-truck", label: "Tow Truck" },
    { id: "px:contemporary:m110-limousine", label: "Limousine" },
    { id: "px:contemporary:m111-motorcycle", label: "Motorcycle" },
    { id: "px:contemporary:m112-rv-camper", label: "RV Camper" },
    { id: "px:contemporary:m113-school-bus", label: "School Bus" },
    { id: "px:contemporary:m116-construction-crane", label: "Construction Crane" },
    { id: "px:contemporary:m117-excavator", label: "Excavator" },
    { id: "px:contemporary:m118-forklift", label: "Forklift" },
  ],
  post_apoc: [
    { id: "px:postApoc:p30-raider-watchtower", label: "Raider Tower" },
    { id: "px:postApoc:p25-water-tower", label: "Water Tower" },
    { id: "px:postApoc:p34-radio-relay", label: "Radio Relay" },
    { id: "px:postApoc:p37-bunker-gate", label: "Bunker Gate" },
    { id: "px:postApoc:p93-barbed-gatehouse", label: "Barbed Gatehouse" },
    { id: "px:postApoc:p94-killbox-turret", label: "Killbox Turret" },
    { id: "px:postApoc:p95-sniper-nest", label: "Sniper Nest" },
    { id: "px:postApoc:p103-tank-turret-bunker", label: "Tank Turret Bunker" },
    { id: "px:postApoc:p105-bus-barricade", label: "Bus Barricade" },
    { id: "px:postApoc:p52-war-rig-h", label: "War Rig" },
    { id: "px:postApoc:p54-interceptor-h", label: "Interceptor" },
    { id: "px:postApoc:p56-dune-buggy-h", label: "Dune Buggy" },
    { id: "px:postApoc:p58-armored-bus-h", label: "Armored Bus" },
    { id: "px:postApoc:p59-tank-wreck", label: "Tank Wreck" },
    { id: "px:postApoc:p60-moto-trike-h", label: "Moto Trike" },
    { id: "px:postApoc:p96-armored-convoy-truck", label: "Convoy Truck" },
    { id: "px:postApoc:p97-spiked-muscle-car", label: "Spiked Muscle Car" },
    { id: "px:postApoc:p98-half-track", label: "Half-Track" },
    { id: "px:postApoc:p99-salvage-tow", label: "Salvage Tow" },
    { id: "px:postApoc:p100-rust-schoolbus", label: "Rust Schoolbus" },
    { id: "px:postApoc:p102-crashed-chopper", label: "Crashed Chopper" },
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
    { id: "px:fantasy:f64-sailing-cog", label: "Sailing Cog" },
    { id: "px:fantasy:f65-fishing-skiff", label: "Fishing Skiff" },
    { id: "px:fantasy:f71-river-barge", label: "River Barge" },
  ],
  scifi: [
    { id: "sci_alloy_pier", label: "Alloy Pier" },
    { id: "sci_starship_drydock", label: "Ship Drydock" },
    { id: "sci_gantry_crane", label: "Gantry Crane" },
    { id: "sci_hydro_barge", label: "Hydro Barge" },
    { id: "sci_trimaran_skimmer", label: "Skimmer" },
    { id: "px:scifi:s86-drydock-cradle", label: "Drydock Cradle" },
    { id: "px:scifi:s102-asteroid-miner", label: "Asteroid Miner" },
    { id: "px:scifi:s103-heavy-dropship", label: "Heavy Dropship" },
    { id: "px:scifi:s105-cargo-hauler-mk2", label: "Cargo Hauler Mk2" },
    { id: "px:scifi:s121-docking-clamp", label: "Docking Clamp" },
    { id: "px:scifi:s122-cargo-crane", label: "Cargo Crane" },
    { id: "px:scifi:s123-fuel-tanker", label: "Fuel Tanker" },
    { id: "px:scifi:s127-repair-gantry", label: "Repair Gantry" },
  ],
  historical: [
    { id: "hist_stone_wharf", label: "Stone Wharf" },
    { id: "hist_canal_lock", label: "Canal Lock" },
    { id: "hist_brigantine_ship", label: "Brigantine" },
    { id: "hist_river_barge", label: "River Barge" },
    { id: "px:historical:h92-drydock", label: "Drydock" },
    { id: "px:historical:h93-ironclad-gunboat", label: "Ironclad Gunboat" },
    { id: "px:historical:h114-wharf-crane", label: "Wharf Crane" },
    { id: "px:historical:h115-harbor-bollard", label: "Harbor Bollard" },
  ],
  contemporary: [
    { id: "con_marina_pier", label: "Marina Pier" },
    { id: "con_container_yard", label: "Container Yard" },
    { id: "con_marina_yacht", label: "Yacht" },
    { id: "px:contemporary:m114-speedboat", label: "Speedboat" },
    { id: "px:contemporary:m115-luxury-yacht", label: "Luxury Yacht" },
  ],
  post_apoc: [
    { id: "pa_sunken_pier", label: "Sunken Pier" },
    { id: "pa_salvage_raft", label: "Salvage Raft" },
    { id: "pa_rusted_hulk", label: "Rusted Hulk" },
    { id: "px:postApoc:p101-swamp-airboat", label: "Swamp Airboat" },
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
    case "fp_hearth":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i64-warp-core-int", label: "Warp Core" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i69-lab-specimen", label: "Lab Vat" },
            { id: "px:interiors:i118-quantum-server-core", label: "Quantum Server Core" },
            { id: "px:interiors:i121-airlock-bulkhead-door", label: "Airlock Bulkhead Door" },
            { id: "px:interiors:i122-droid-charging-dock", label: "Droid Charging Dock" },
            { id: "px:interiors:i125-fusion-power-conduit", label: "Fusion Power Conduit" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i114-modern-fireplace-tv", label: "Modern Fireplace TV" },
              { id: "px:interiors:i106-modern-refrigerator", label: "Modern Refrigerator" },
              { id: "px:interiors:i108-washer-dryer-unit", label: "Washer-Dryer Unit" },
              { id: "px:interiors:i43-kitchen-stove", label: "Kitchen Stove" },
            ]
          : setting === "historical"
            ? [
                { id: "int_hearth_fire", label: "Stone Hearth" },
                { id: "px:interiors:i99-cast-iron-radiator", label: "Cast-Iron Radiator" },
                { id: "px:interiors:i43-kitchen-stove", label: "Kitchen Stove" },
                { id: "px:interiors:i50-chandelier-floor", label: "Chandelier" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:interiors:i129-oil-drum-stove", label: "Oil Drum Stove" },
                  { id: "px:interiors:i132-water-purifier-rig", label: "Water Purifier Rig" },
                  { id: "px:interiors:i135-diesel-generator-int", label: "Diesel Generator" },
                  { id: "int_hearth_fire", label: "Stone Hearth" },
                ]
              : [
                  { id: "int_hearth_fire", label: "Stone Hearth" },
                  { id: "px:interiors:i83-hearth-cauldron-rack", label: "Hearth Cauldron Rack" },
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
        ...GROUND_DECAL_VARIANTS_BY_GENRE.interiors,
      ];
    case "fp_chest":
      return setting === "scifi"
        ? [
            { id: "px:interiors:i66-armory-locker", label: "Armory Locker" },
            { id: "px:interiors:i67-cargo-bay-stack", label: "Cargo Stack" },
            { id: "px:interiors:i65-server-bank", label: "Server Bank" },
            { id: "px:interiors:i119-hydroponic-grow-bay", label: "Hydroponic Grow Bay" },
          ]
        : setting === "contemporary"
          ? [
              { id: "px:interiors:i109-home-gym-rack", label: "Home Gym Rack" },
              { id: "px:interiors:i106-modern-refrigerator", label: "Refrigerator" },
              { id: "px:interiors:i108-washer-dryer-unit", label: "Washer-Dryer" },
              { id: "int_bookshelf", label: "Bookshelf" },
            ]
          : setting === "historical"
            ? [
                { id: "px:interiors:i102-bank-safe-vault", label: "Bank Safe Vault" },
                { id: "px:interiors:i101-tailor-mannequin", label: "Tailor Mannequin" },
                { id: "px:interiors:i46-wardrobe", label: "Wardrobe" },
                { id: "px:interiors:i49-grandfather-clock", label: "Grandfather Clock" },
              ]
            : setting === "post_apoc"
              ? [
                  { id: "px:interiors:i133-gun-locker-cage", label: "Gun Locker Cage" },
                  { id: "px:interiors:i134-barricade-shelf", label: "Barricade Shelf" },
                  { id: "px:interiors:i139-ration-supply-pallet", label: "Ration Supply Pallet" },
                  { id: "int_treasure_chest", label: "Supply Chest" },
                ]
              : [
                  { id: "int_treasure_chest", label: "Treasure Chest" },
                  { id: "px:interiors:i84-guild-trophy-rack", label: "Guild Trophy Rack" },
                  { id: "px:interiors:i87-potion-apothecary-cabinet", label: "Apothecary Cabinet" },
                  { id: "px:interiors:i88-mead-keg-stand", label: "Mead Keg Stand" },
                  { id: "px:interiors:i91-wizard-book-pile", label: "Wizard Book Pile" },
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
        { id: "px:dungeon:d61-bone-throne", label: "Bone Throne" },
        { id: "px:dungeon:d99-ritual-pentagram-dais", label: "Ritual Pentagram Dais" },
        { id: "px:dungeon:d124-boss-portal-altar", label: "Boss Portal Altar" },
      ];
    case "fp_alchemy":
      return [
        { id: "int_alchemy_bench", label: "Alchemy Bench" },
        { id: "int_scribing_desk", label: "Cartographer Desk" },
        { id: "int_writing_desk", label: "Writing Desk" },
        { id: "int_lab_counter", label: "Lab Counter" },
        { id: "px:interiors:i80-enchanting-table", label: "Enchanting Table" },
        { id: "px:interiors:i81-scrying-orb-pedestal", label: "Scrying Orb Pedestal" },
        { id: "px:interiors:i85-wizard-orrery", label: "Wizard Orrery" },
        { id: "px:interiors:i90-tapestry-loom", label: "Tapestry Loom" },
        { id: "px:interiors:i95-printing-press", label: "Printing Press" },
        { id: "px:interiors:i103-drafting-table", label: "Drafting Table" },
        { id: "px:interiors:i120-fabricator-replicator", label: "Fabricator Replicator" },
        { id: "px:interiors:i126-weapon-mod-bench", label: "Weapon Mod Bench" },
        { id: "px:interiors:i128-scrap-workbench", label: "Scrap Workbench" },
        { id: "px:interiors:i137-chem-distillery-int", label: "Chem Distillery" },
      ];
    case "fp_bookshelf":
      return setting === "scifi"
        ? [{ id: "int_server_rack", label: "Server Rack" }, { id: "int_bookshelf", label: "Archive Shelf" }]
        : [{ id: "int_bookshelf", label: "Bookshelf" }, { id: "int_weapon_rack", label: "Weapon Rack" }, { id: "px:dungeon:d116-scroll-archive-rack", label: "Scroll Archive Rack" }];
    case "fp_weapons":
      return [
        { id: "int_weapon_rack", label: "Weapon Rack" },
        { id: "int_sandbag_cover", label: "Sandbag Cover" },
        { id: "int_sarcophagus", label: "Sarcophagus" },
        { id: "px:dungeon:d84-war-banner-crimson", label: "Crimson War Banner" },
        { id: "px:dungeon:d85-war-banner-violet", label: "Violet War Banner" },
        { id: "px:dungeon:d86-weapon-rack-polearms", label: "Polearm Rack" },
        { id: "px:dungeon:d87-shield-rack", label: "Shield Rack" },
        { id: "px:dungeon:d88-crossbow-turret", label: "Crossbow Turret" },
      ];
    case "fp_harp":
      return [
        { id: "int_grand_harp", label: "Concert Harp" },
        { id: "px:interiors:i89-bard-harp-stool", label: "Bard Harp & Stool" },
        { id: "px:interiors:i94-gramophone-stand", label: "Gramophone Stand" },
        { id: "px:interiors:i98-brass-globe-stand", label: "Brass Globe Stand" },
        { id: "int_lounge_sofa", label: "Lounge Sofa" },
        { id: "int_hearth_rug", label: "Tapestry Rug" },
        { id: "int_fountain_basin", label: "Fountain Basin" },
      ];
    // Environment / Dungeon / Cavern / Wilds (Full Dungeon & Cavern v4.5 Atlases)
    case "cave_crystal":
      return [
        { id: "px:cavern:c37-crystal-cyan", label: "Cyan Crystal" },
        { id: "px:cavern:c37b-crystal-amethyst", label: "Amethyst Crystal" },
        { id: "px:cavern:c37c-crystal-amber", label: "Amber Crystal" },
        { id: "px:cavern:c37d-crystal-ruby", label: "Ruby Crystal" },
        { id: "px:cavern:c55-giant-crystal-spire-cyan", label: "Giant Cyan Spire" },
        { id: "px:cavern:c56-giant-crystal-spire-amethyst", label: "Giant Amethyst Spire" },
        { id: "px:cavern:c57-giant-crystal-spire-amber", label: "Giant Amber Spire" },
        { id: "px:cavern:c58-crystal-arch", label: "Crystal Arch" },
        { id: "px:cavern:c60-geode-cluster", label: "Geode Cluster" },
        { id: "px:cavern:c68-obsidian-spire", label: "Obsidian Spire" },
        { id: "px:cavern:c69-basalt-pillar-hex", label: "Hex Basalt Pillar" },
        { id: "px:cavern:c70-flowstone-cascade", label: "Flowstone Cascade" },
        { id: "px:cavern:c38-ore-gold", label: "Gold Ore" },
        { id: "px:cavern:c38b-ore-iron", label: "Iron Ore" },
        { id: "px:cavern:c38c-ore-mithril", label: "Mithril Ore" },
        { id: "px:cavern:c91-ore-vein-gold", label: "Gold Ore Vein" },
        { id: "px:cavern:c92-ore-vein-mithril", label: "Mithril Ore Vein" },
        { id: "px:cavern:c93-ore-vein-ruby", label: "Ruby Ore Vein" },
        { id: "px:cavern:c94-ice-stalagmite", label: "Ice Stalagmite" },
        { id: "px:cavern:c108-stalagmite-arch-natural", label: "Natural Stalagmite Arch" },
        { id: "px:cavern:c111-ice-crystal-arch", label: "Ice Crystal Arch" },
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
        { id: "px:dungeon:d100-obsidian-pillar-runed", label: "Runed Obsidian Pillar" },
        { id: "px:cavern:c40-cave-column", label: "Cave Column" },
        { id: "px:dungeon:d59-statue-gargoyle", label: "Gargoyle Statue" },
        { id: "px:dungeon:d59c-statue-gold", label: "Gold Statue" },
        { id: "px:dungeon:d64-demon-statue", label: "Demon Statue" },
        { id: "px:dungeon:d65-knight-statue", label: "Knight Statue" },
        { id: "px:dungeon:d66-gargoyle-perch", label: "Gargoyle Perch" },
        { id: "px:dungeon:d101-stone-golem-dormant", label: "Dormant Stone Golem" },
        { id: "px:dungeon:d70-runic-obelisk", label: "Runic Obelisk" },
        { id: "px:dungeon:d71-teleport-archway", label: "Teleport Archway" },
        { id: "px:dungeon:d72-vault-door", label: "Vault Door" },
        { id: "px:dungeon:d79-ossuary-wall", label: "Ossuary Wall" },
        { id: "px:dungeon:d105-sewer-sluice-arch", label: "Sewer Sluice Arch" },
        { id: "px:dungeon:d115-collapsed-arch-rubble", label: "Collapsed Arch Rubble" },
        { id: "px:dungeon:d119-dwarf-runestone-gate", label: "Dwarf Runestone Gate" },
        { id: "px:dungeon:d122-arrow-slit-bunker", label: "Arrow Slit Bunker" },
      ];
    case "cave_torch":
      return [
        { id: "px:dungeon:d34-brazier-lit", label: "Fire Brazier" },
        { id: "px:dungeon:d34b-brazier-soulfire", label: "Soulfire Brazier" },
        { id: "px:dungeon:d34c-brazier-fel", label: "Fel Brazier" },
        { id: "px:dungeon:d63-summoning-brazier", label: "Summoning Brazier" },
        { id: "px:dungeon:d73-lava-forge", label: "Lava Forge" },
        { id: "px:dungeon:d74-acid-vat", label: "Acid Vat" },
        { id: "px:dungeon:d75-dwarven-anvil", label: "Dwarven Anvil" },
        { id: "px:dungeon:d89-iron-candelabra", label: "Iron Candelabra" },
        { id: "px:dungeon:d104-bellows-quench-station", label: "Bellows Quench Station" },
        { id: "px:dungeon:d107-iron-chandelier-fallen", label: "Fallen Chandelier" },
        { id: "px:dungeon:d110-arcane-crystal-pylon", label: "Arcane Crystal Pylon" },
        { id: "px:dungeon:d111-plague-cauldron", label: "Plague Cauldron" },
        { id: "px:dungeon:d117-iron-brazier-bowl", label: "Iron Brazier Bowl" },
        { id: "px:dungeon:d118-soul-lantern-post", label: "Soul Lantern Post" },
        { id: "px:cavern:c46-campfire-lit", label: "Cave Campfire" },
        { id: "px:cavern:c46b-campfire-soul", label: "Soul Campfire" },
        { id: "px:cavern:c82-cooking-fire", label: "Cooking Fire" },
        { id: "px:cavern:c48-lantern-post", label: "Lantern Post" },
        { id: "px:cavern:c83-lantern-arch", label: "Lantern Arch" },
        { id: "px:cavern:c86-crystal-lantern-post", label: "Crystal Lantern Post" },
        { id: "px:cavern:c112-subterranean-lighthouse", label: "Subterranean Lighthouse" },
        { id: "px:dungeon:d56b-cauldron-arcane", label: "Arcane Cauldron" },
      ];
    case "cave_bridge":
      return [
        { id: "px:cavern:c29-rock-bridge-h", label: "Rock Bridge" },
        { id: "px:cavern:c27-rope-bridge-h", label: "Rope Bridge" },
        { id: "px:cavern:c59-crystal-bridge", label: "Crystal Bridge" },
        { id: "px:cavern:c98-chasm-bridge-timber", label: "Timber Chasm Bridge" },
        { id: "px:cavern:c102-magma-bridge-basalt", label: "Basalt Magma Bridge" },
        { id: "px:dungeon:d19-bridge-stone-h", label: "Dungeon Bridge" },
        { id: "px:dungeon:d93-bone-bridge", label: "Bone Bridge" },
        { id: "nat_timber_bridge", label: "Timber Bridge" },
      ];
    case "cave_rope_bridge":
      return [
        { id: "px:cavern:c27-rope-bridge-h", label: "Rope Bridge" },
        { id: "px:cavern:c28-rope-bridge-v", label: "Rope Bridge (V)" },
        { id: "px:cavern:c35-stepping-stones", label: "Stepping Stones" },
        { id: "px:cavern:c98-chasm-bridge-timber", label: "Timber Chasm Bridge" },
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
        { id: "px:cavern:c61-biolum-tree-teal", label: "Biolum Teal Tree" },
        { id: "px:cavern:c62-biolum-tree-violet", label: "Biolum Violet Tree" },
        { id: "px:cavern:c63-giant-spore-cap", label: "Giant Spore Cap" },
        { id: "px:cavern:c64-shelf-fungus-cluster", label: "Shelf Fungus Cluster" },
        { id: "px:cavern:c103-mushroom-ring-fairy", label: "Cave Fairy Ring" },
        { id: "px:cavern:c109-spore-vent-pod", label: "Spore Vent Pod" },
        { id: "px:cavern:c97-spider-cocoon-post", label: "Spider Cocoon Post" },
        { id: "px:cavern:c52-spiderweb", label: "Spiderweb" },
        { id: "px:dungeon:d91-spider-egg-sac", label: "Spider Egg Sac" },
        { id: "px:dungeon:d92-sewer-grate", label: "Sewer Grate" },
        { id: "px:dungeon:d114-rat-nest-debris", label: "Rat Nest Debris" },
        { id: "px:dungeon:d121-dungeon-well-grate", label: "Dungeon Well Grate" },
      ];
    case "cave_waterfall":
      return [
        { id: "px:cavern:c11-cliff-n-waterfall", label: "Cave Waterfall" },
        { id: "px:cavern:c65-waterfall-pool", label: "Underground Waterfall Pool" },
        { id: "px:cavern:c95-frozen-pond", label: "Frozen Pond" },
        { id: "px:cavern:c99-glowing-lily-pool", label: "Glowing Lily Pool" },
        { id: "nat_waterfall_pool", label: "Waterfall Pool" },
        { id: "nat_geyser_vent", label: "Geyser Vent" },
      ];
    case "cave_geyser":
      return [
        { id: "nat_geyser_vent", label: "Geyser Vent" },
        { id: "px:cavern:c66-steam-geyser", label: "Steam Geyser" },
        { id: "px:cavern:c67-magma-vent", label: "Magma Vent" },
        { id: "pa_crater_pond", label: "Crater Pool" },
      ];
    case "cave_camp":
      return [
        { id: "px:cavern:c47-explorer-tent-tan", label: "Explorer Tent" },
        { id: "px:cavern:c47b-explorer-tent-blue", label: "Blue Tent" },
        { id: "px:cavern:c81-miner-camp", label: "Miner Camp" },
        { id: "px:cavern:c49-minecart-ore", label: "Ore Minecart" },
        { id: "px:cavern:c49b-minecart-crystal", label: "Crystal Minecart" },
        { id: "px:cavern:c107-minecart-explosives", label: "Explosives Minecart" },
        { id: "px:cavern:c110-crystal-cart-hauler", label: "Crystal Cart Hauler" },
        { id: "px:cavern:c50-mining-crates", label: "Mining Crates" },
        { id: "px:cavern:c80-dynamite-crate", label: "Dynamite Crate" },
        { id: "px:cavern:c51-cave-rowboat", label: "Cave Rowboat" },
        { id: "px:cavern:c84-wooden-dock", label: "Cave Wooden Dock" },
        { id: "px:cavern:c85-subterranean-skiff", label: "Subterranean Skiff" },
        { id: "px:cavern:c75-mine-headframe", label: "Mine Headframe" },
        { id: "px:cavern:c76-ore-crusher", label: "Ore Crusher" },
        { id: "px:cavern:c77-mine-winch", label: "Mine Winch" },
        { id: "px:cavern:c78-timber-support-arch", label: "Timber Support Arch" },
        { id: "px:cavern:c79-rail-turntable", label: "Rail Turntable" },
        { id: "px:cavern:c87-rope-ladder-cliff", label: "Cliff Rope Ladder" },
        { id: "px:cavern:c88-pulley-lift-cage", label: "Pulley Lift Cage" },
        { id: "px:cavern:c89-sluice-box", label: "Sluice Box" },
        { id: "px:cavern:c90-minecart-dump", label: "Minecart Dump" },
        { id: "px:cavern:c100-collapsed-tunnel", label: "Collapsed Tunnel" },
        { id: "px:cavern:c101-miner-workbench", label: "Miner Workbench" },
        { id: "px:cavern:c105-water-wheel-pump", label: "Water Wheel Pump" },
        { id: "px:cavern:c54-fallen-explorer", label: "Fallen Explorer" },
      ];
    case "cave_cairn":
      return [
        { id: "px:cavern:c53-cave-shrine", label: "Cave Shrine" },
        { id: "px:cavern:c104-dwarf-forge-shrine", label: "Dwarf Forge Shrine" },
        { id: "px:cavern:c106-cave-altar-crystal", label: "Crystal Cave Altar" },
        { id: "px:cavern:c96-carved-idol", label: "Carved Idol" },
        { id: "px:cavern:c74-sunken-ruin-arch", label: "Sunken Ruin Arch" },
        { id: "px:cavern:c71-fossil-ribcage", label: "Fossil Ribcage" },
        { id: "px:cavern:c72-giant-ammonite", label: "Giant Ammonite" },
        { id: "px:cavern:c73-leviathan-skull", label: "Leviathan Skull" },
        { id: "px:cavern:c34-mine-timber", label: "Mine Timber" },
        { id: "px:cavern:c36-mine-ladder", label: "Mine Ladder" },
        { id: "nat_cairn_marker", label: "Stone Cairn" },
        { id: "nat_standing_stones", label: "Standing Stones" },
        ...GROUND_DECAL_VARIANTS_BY_GENRE.cavern,
      ];
    case "cave_ruins":
      return [
        { id: "px:dungeon:d45-boss-altar-arcane", label: "Arcane Altar" },
        { id: "px:dungeon:d45b-boss-altar-blood", label: "Blood Altar" },
        { id: "px:dungeon:d124-boss-portal-altar", label: "Boss Portal Altar" },
        { id: "px:dungeon:d46-rune-circle-arcane", label: "Rune Circle" },
        { id: "px:dungeon:d99-ritual-pentagram-dais", label: "Ritual Pentagram Dais" },
        { id: "px:dungeon:d97-lich-phylactery-shrine", label: "Lich Phylactery Shrine" },
        { id: "px:dungeon:d123-sunken-sarcophagus-shrine", label: "Sunken Sarcophagus" },
        { id: "px:dungeon:d42-sarcophagus-closed", label: "Sarcophagus" },
        { id: "px:dungeon:d42b-sarcophagus-royal", label: "Royal Tomb" },
        { id: "px:dungeon:d77-oak-coffin-closed", label: "Oak Coffin (Closed)" },
        { id: "px:dungeon:d78-oak-coffin-open", label: "Oak Coffin (Open)" },
        { id: "px:dungeon:d106-catacomb-urn-shelf", label: "Catacomb Urn Shelf" },
        { id: "px:dungeon:d49-treasure-hoard", label: "Treasure Hoard" },
        { id: "px:dungeon:d102-treasure-vault-pile", label: "Treasure Vault Pile" },
        { id: "px:dungeon:d50-chest-closed", label: "Dungeon Chest" },
        { id: "px:dungeon:d83-mimic-chest", label: "Mimic Chest" },
        { id: "px:dungeon:d47-spike-trap-armed", label: "Spike Trap" },
        { id: "px:dungeon:d80-poison-dart-trap", label: "Poison Dart Trap" },
        { id: "px:dungeon:d81-flame-jet-trap", label: "Flame Jet Trap" },
        { id: "px:dungeon:d82-blade-pendulum-trap", label: "Blade Pendulum Trap" },
        { id: "px:dungeon:d108-lever-mechanism", label: "Lever Mechanism" },
        { id: "px:dungeon:d109-pressure-plate-runed", label: "Runed Pressure Plate" },
        { id: "px:dungeon:d60-iron-maiden", label: "Iron Maiden" },
        { id: "px:dungeon:d61-bone-throne", label: "Bone Throne" },
        { id: "px:dungeon:d62-dragon-skull-trophy", label: "Dragon Skull Trophy" },
        { id: "px:dungeon:d67-alchemical-still", label: "Alchemical Still" },
        { id: "px:dungeon:d68-necromancer-desk", label: "Necromancer Desk" },
        { id: "px:dungeon:d69-grimoire-lectern", label: "Grimoire Lectern" },
        { id: "px:dungeon:d76-hanging-prison-cage", label: "Hanging Prison Cage" },
        { id: "px:dungeon:d84-war-banner-crimson", label: "Crimson War Banner" },
        { id: "px:dungeon:d85-war-banner-violet", label: "Violet War Banner" },
        { id: "px:dungeon:d86-weapon-rack-polearms", label: "Polearm Rack" },
        { id: "px:dungeon:d87-shield-rack", label: "Shield Rack" },
        { id: "px:dungeon:d88-crossbow-turret", label: "Crossbow Turret" },
        { id: "px:dungeon:d90-blood-basin", label: "Blood Basin" },
        { id: "px:dungeon:d94-torture-rack", label: "Torture Rack" },
        { id: "px:dungeon:d95-pillory-stocks", label: "Pillory Stocks" },
        { id: "px:dungeon:d96-shackled-wall-post", label: "Shackled Wall Post" },
        { id: "px:dungeon:d98-cursed-mirror", label: "Cursed Mirror" },
        { id: "px:dungeon:d103-crystal-prison-pod", label: "Crystal Prison Pod" },
        { id: "px:dungeon:d112-executioner-block", label: "Executioner Block" },
        { id: "px:dungeon:d113-goblin-barricade", label: "Goblin Barricade" },
        { id: "px:dungeon:d116-scroll-archive-rack", label: "Scroll Archive Rack" },
        { id: "px:dungeon:d120-crypt-table-autopsy", label: "Crypt Autopsy Table" },
        { id: "px:cavern:c53-cave-shrine", label: "Cave Shrine" },
        ...GROUND_DECAL_VARIANTS_BY_GENRE.dungeon,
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
