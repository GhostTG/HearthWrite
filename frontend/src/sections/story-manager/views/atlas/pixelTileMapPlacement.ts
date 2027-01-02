import type { PixelAtlasCompassDir, PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import * as AT from "./pixelTileMapAutoTile";
const { TILE, COLS, ROWS, inBounds, buildingSupportsDir } = AT;
type TileCell = AT.TileCell;
type RoadFrontage = AT.RoadFrontage;

/** Strictly cardinal road frontage picker (bans awkward 45-degree diagonal rotations on orthogonal grid blocks). */
export function pickFrontingCompassDir(
  frontage: RoadFrontage,
  genre: PixelAtlasGenre,
  slug: string,
  rng: () => number,
  assumeDirectional = false,
): PixelAtlasCompassDir | null {
  const dirs: PixelAtlasCompassDir[] = [];
  if (frontage.hasS) dirs.push("s");
  if (frontage.hasE) dirs.push("e");
  if (frontage.hasW) dirs.push("w");
  if (frontage.hasN) dirs.push("n");
  if (dirs.length === 0) return null;
  const supported = dirs.filter((d) => buildingSupportsDir(genre, slug, d, assumeDirectional));
  const pool = supported.length > 0 ? supported : dirs;
  if (pool.includes("s") && (pool.length === 1 || rng() < 0.58)) return "s";
  return pool[Math.floor(rng() * pool.length)];
}

export type BuildingSpec = {
  slug: string;
  tw: number; // tile footprint width
  th: number; // tile footprint height
  scaleMul: number;
};

export type GenreUrbanKit = {
  allowMedievalWalls: boolean;
  allowPiers: boolean;
  downtown: readonly BuildingSpec[];
  commercial: readonly BuildingSpec[];
  residential: readonly BuildingSpec[];
  industrial: readonly BuildingSpec[];
  plazaCenter: string;
  plazaCorner: string | null;
  vehicles: readonly string[];
  parkProps: readonly string[];
  curbProp: string;
  trees: readonly string[];
};

export const GENRE_URBAN_KITS: Record<PixelAtlasGenre, GenreUrbanKit> = {
  fantasy: {
    allowMedievalWalls: true,
    allowPiers: true,
    downtown: [
      { slug: "f54-grand-cathedral", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "f40-guildhall", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "f60-noble-manor", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "f44-scriptorium-library", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "f74-town-belltower", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "f07-chapel", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f63-tavern-inn-lwing", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "f01-tavern", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "f56-wizard-observatory", tw: 2, th: 3, scaleMul: 1.36 },
      { slug: "f33-wizard-tower", tw: 2, th: 3, scaleMul: 1.36 },
    ],
    commercial: [
      { slug: "f01-tavern", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f63-tavern-inn-lwing", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "f06-bakery", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f03-blacksmith", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f43-clockmaker-shop", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f45-brewery-malthouse", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "f46-butcher-shop", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f47-tailor-weaver", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f48-jeweler-vault", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f58-covered-market", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "f62-apothecary-house", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "f41-alchemist-tower", tw: 2, th: 2, scaleMul: 1.24 },
    ],
    residential: [
      { slug: "f02-cottage", tw: 2, th: 2, scaleMul: 1.12 },
      { slug: "f06-bakery", tw: 2, th: 2, scaleMul: 1.12 },
      { slug: "f61-nordic-longhouse", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f42-herbalist-greenhouse", tw: 2, th: 2, scaleMul: 1.14 },
      { slug: "f59-carriage-house", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f62-apothecary-house", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    industrial: [
      { slug: "f10-barn", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f05-windmill", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "f08-watermill", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f49-stables-paddock", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f50-stone-granary", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "f51-lumbermill", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "f52-dockside-warehouse", tw: 2, th: 2, scaleMul: 1.24 },
    ],
    plazaCenter: "f22-fountain",
    plazaCorner: "f23-market-stall",
    vehicles: ["f24-wagon", "f66-royal-carriage", "f67-market-cart", "f70-covered-stagecoach"],
    parkProps: ["f75-wishing-well", "f72-dragon-statue", "f73-hero-monument", "f25-well", "f86-herb-garden-bed", "f21-flowers", "44-bush"],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree", "41-pine-tree", "f17-autumn-oak", "f18-blossom-tree"],
  },
  contemporary: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "m20-glass-skyscraper", tw: 2, th: 3, scaleMul: 1.56 },
      { slug: "m74-artdeco-tower", tw: 2, th: 3, scaleMul: 1.52 },
      { slug: "m88-hotel-tower", tw: 2, th: 3, scaleMul: 1.52 },
      { slug: "m81-city-hall", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "m80-modern-library", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "m90-tech-campus", tw: 2, th: 2, scaleMul: 1.34 },
      { slug: "09-office", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "m21-hospital", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "m25-cinema-theater", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "m27-parking-garage", tw: 2, th: 2, scaleMul: 1.3 },
    ],
    commercial: [
      { slug: "m26-supermarket", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "m76-retro-diner", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m75-corner-bodega", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m82-bank-branch", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "m83-pharmacy", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m84-coffee-roastery", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m85-pizzeria", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m86-laundromat", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "m87-bookstore", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m93-drive-thru-burger", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m94-strip-mall", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "07-cafe", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "m22-police-station", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "m23-fire-station", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "m24-school-hall", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "m79-modern-chapel", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "08-gas-station", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    residential: [
      { slug: "m29-modern-villa", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m28-townhouse-row", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "m89-condo-midrise", tw: 2, th: 3, scaleMul: 1.36 },
      { slug: "m70-colonial-house", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m71-craftsman-bungalow", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "m72-brick-duplex", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m73-ranch-house", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "06-apartment", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "05-suburban", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    industrial: [
      { slug: "10-warehouse", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "m91-logistics-center", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "m92-car-dealership", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "m99-bus-terminal", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "m100-train-station", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "m101-water-treatment", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "m102-electrical-substation", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m78-auto-repair", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m27-parking-garage", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "m31-cell-tower", tw: 1, th: 2, scaleMul: 1.22 },
      { slug: "08-gas-station", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "m123-modern-fountain",
    plazaCorner: "m130-street-food-stall",
    vehicles: [
      "01-sedan", "02-pickup", "03-bus", "04-truck",
      "m105-delivery-van", "m106-garbage-truck", "m107-express-bus", "m108-semi-tractor",
      "m109-tow-truck", "m110-limousine", "m111-motorcycle", "m112-rv-camper", "m113-school-bus",
    ],
    parkProps: ["m123-modern-fountain", "m95-skate-park", "m64-park-gazebo", "m63-playground", "m124-outdoor-cafe-deck", "m125-picnic-table", "m131-concrete-plaza-planter", "15-bench", "44-bush"],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  scifi: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "s23-cyber-arcology", tw: 2, th: 3, scaleMul: 1.56 },
      { slug: "s83-orbital-elevator", tw: 2, th: 3, scaleMul: 1.56 },
      { slug: "s92-magistrate-spire", tw: 2, th: 3, scaleMul: 1.5 },
      { slug: "s82-terraforming-tower", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "s80-quantum-core", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "s85-mecha-hangar", tw: 2, th: 2, scaleMul: 1.36 },
      { slug: "s21-control-tower", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "s20-starport-hangar", tw: 3, th: 2, scaleMul: 1.52 },
      { slug: "s22-fusion-reactor", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "s30-warp-gate", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "s73-landing-pad", tw: 3, th: 2, scaleMul: 1.5 },
      { slug: "07-comms-tower", tw: 2, th: 3, scaleMul: 1.42 },
    ],
    commercial: [
      { slug: "s71-cyber-market", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s89-synth-market", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "s90-cyber-noodle-bar", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "s91-capsule-hotel", tw: 2, th: 3, scaleMul: 1.36 },
      { slug: "s93-security-precinct", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s94-holo-cinema", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "s70-medbay-clinic", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s81-exobiology-lab", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s84-cloning-vat", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "s24-cryo-lab", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "08-outpost", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "06-biodome", tw: 2, th: 2, scaleMul: 1.22 },
    ],
    residential: [
      { slug: "s29-colony-barrack", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s25-hydroponic-bay", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s91-capsule-hotel", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "s100-stasis-vault", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s101-biodome-alpha", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "05-hab-dome", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "06-biodome", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    industrial: [
      { slug: "s72-solar-powerplant", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s86-drydock-cradle", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "s87-plasma-refinery", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s88-antimatter-silo", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "s95-gravity-anchor", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s96-shield-relay", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s129-waste-incinerator", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "s28-refinery-silo", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "s74-mining-drill", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s26-orbital-cannon", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "09-mech-bay", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "11-solar-array", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    plazaCenter: "s113-holo-statue",
    plazaCorner: "s126-med-pod-kiosk",
    vehicles: [
      "02-rover", "03-hovercar", "04-hauler",
      "s106-hover-apc", "s108-science-rover", "s123-fuel-tanker",
    ],
    parkProps: ["s113-holo-statue", "s118-alien-monolith", "s131-xenobotany-pod", "s128-gravity-well", "s65-alien-obelisk", "s78-alien-crystals", "s63-alien-flora", "s54-holo-billboard", "15-crystals"],
    curbProp: "s66-scifi-lamp",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  historical: {
    allowMedievalWalls: true,
    allowPiers: true,
    downtown: [
      { slug: "h20-gothic-cathedral", tw: 2, th: 3, scaleMul: 1.54 },
      { slug: "h70-grand-train-depot", tw: 2, th: 2, scaleMul: 1.42 },
      { slug: "h85-natural-history-museum", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "h86-university-hall", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "h72-victorian-post-office", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "h73-police-precinct", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h74-firehouse", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h91-customs-house", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "h21-opera-house", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "h23-parliament-hall", tw: 2, th: 2, scaleMul: 1.4 },
      { slug: "h28-classical-bank", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "05-clocktower", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "08-station", tw: 2, th: 2, scaleMul: 1.28 },
    ],
    commercial: [
      { slug: "h26-apothecary", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h27-bookshop", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h75-tea-salon", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h76-millinery-boutique", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h77-watchmaker", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h78-printworks-press", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "h84-telegraph-office", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "h87-botanical-palm-house", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h29-coaching-inn", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "h30-conservatory", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "06-townhouse", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "15-newsstand", tw: 1, th: 1, scaleMul: 0.78 },
    ],
    residential: [
      { slug: "h24-victorian-manor", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h25-brick-tenement", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "h79-cobblestone-rowhouse", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "h80-brownstone", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "h88-orphanage", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "h116-victorian-greenhouse", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "06-townhouse", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    industrial: [
      { slug: "h22-steam-factory", tw: 2, th: 2, scaleMul: 1.34 },
      { slug: "h71-clockwork-factory", tw: 2, th: 2, scaleMul: 1.34 },
      { slug: "h81-canal-lockhouse", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "h82-iron-foundry", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "h83-gasworks-tank", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h89-workhouse", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h90-sail-loft", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "h109-signal-box", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "h31-harbor-warehouse", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h32-observatory", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h33-water-tower", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "07-foundry", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "10-crane", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "h102-war-memorial",
    plazaCorner: "h104-cobble-kiosk",
    vehicles: [
      "03-carriage", "h95-steam-omnibus", "h96-milk-float", "h97-horse-tram", "h98-steam-roller",
    ],
    parkProps: ["h100-victorian-bandstand", "h102-war-memorial", "h103-public-pump", "h105-street-clock", "h119-statue-plinth", "h34-bandstand", "h55-iron-bench", "h57-clock-pillar", "h56-pillar-mailbox", "44-bush"],
    curbProp: "h66-gas-streetlamp",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  postApoc: {
    allowMedievalWalls: true,
    allowPiers: false,
    downtown: [
      { slug: "p21-scrap-citadel", tw: 2, th: 3, scaleMul: 1.46 },
      { slug: "p22-ruined-skyscraper", tw: 2, th: 3, scaleMul: 1.5 },
      { slug: "p74-scrap-townhall", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "p75-water-baron-tower", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "p76-barter-dome", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "p82-ruined-hospital", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "p83-collapsed-mall", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "p85-bombed-church", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "p20-vault-bunker", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "p25-water-tower", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "05-bunker", tw: 2, th: 2, scaleMul: 1.24 },
    ],
    commercial: [
      { slug: "p26-scrap-market", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "p32-scrap-garage", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "p77-rusted-diner", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "p78-salvage-yard", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "p79-gunsmith-shack", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "p81-radio-bunker", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "p33-clinic-tent", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "p29-gas-station-ruin", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "07-gas-ruin", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    residential: [
      { slug: "p31-shipping-shanty", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "p80-scavenger-hut", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "p109-lean-to-shelter", tw: 2, th: 1, scaleMul: 1.02 },
      { slug: "p35-greenhouse-dome", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "p69-tent-camp", tw: 2, th: 1, scaleMul: 1.0 },
      { slug: "10-tent", tw: 2, th: 1, scaleMul: 0.96 },
      { slug: "09-container", tw: 2, th: 1, scaleMul: 0.96 },
    ],
    industrial: [
      { slug: "p28-hydro-purifier", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "p36-oil-derrick", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "p86-derelict-factory", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "p87-refinery-wreck", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "p88-grain-silo-ruin", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "p89-windmill-rig", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "p90-methane-digester", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "p91-rain-catcher-rig", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "p27-wind-generator", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "p34-radio-relay", tw: 1, th: 2, scaleMul: 1.24 },
      { slug: "p30-raider-watchtower", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "08-overpass", tw: 2, th: 2, scaleMul: 1.25 },
    ],
    plazaCenter: "p108-burn-barrel-camp",
    plazaCorner: "p106-tire-wall",
    vehicles: [
      "02-buggy", "03-bus", "04-tank",
      "p96-armored-convoy-truck", "p97-spiked-muscle-car", "p98-half-track", "p99-salvage-tow", "p100-rust-schoolbus",
    ],
    parkProps: ["p108-burn-barrel-camp", "p114-scorched-crater", "p115-bone-totem", "p112-toxic-vat", "p64-scrap-pile", "p65-rad-barrels", "p66-dead-tree", "p67-billboard-ruin", "p68-water-cistern", "p70-spike-trap", "16-tires"],
    curbProp: "p72-street-lamp-bent",
    trees: ["p113-mutated-tree", "p66-dead-tree", "42-dead-tree", "40-oak-tree"],
  },
  interiors: {
    allowMedievalWalls: false, allowPiers: false, downtown: [], commercial: [], residential: [], industrial: [],
    plazaCenter: "17-stone-hearth", plazaCorner: null, vehicles: [], parkProps: [], curbProp: "47-lamp-post", trees: ["40-oak-tree"],
  },
  dungeon: {
    allowMedievalWalls: false, allowPiers: false,
    downtown: [
      { slug: "d45-boss-altar-arcane", tw: 2, th: 2, scaleMul: 1.1 }, { slug: "d124-boss-portal-altar", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "d61-bone-throne", tw: 2, th: 2, scaleMul: 1.08 }, { slug: "d99-ritual-pentagram-dais", tw: 2, th: 2, scaleMul: 1.1 },
    ],
    commercial: [
      { slug: "d42-sarcophagus-closed", tw: 1, th: 1, scaleMul: 0.9 }, { slug: "d68-necromancer-desk", tw: 1, th: 1, scaleMul: 0.92 },
      { slug: "d67-alchemical-still", tw: 1, th: 1, scaleMul: 0.92 }, { slug: "d73-lava-forge", tw: 2, th: 2, scaleMul: 1.05 },
    ],
    residential: [
      { slug: "d59-statue-gargoyle", tw: 1, th: 1, scaleMul: 0.95 }, { slug: "d64-demon-statue", tw: 1, th: 1, scaleMul: 0.95 },
      { slug: "d65-knight-statue", tw: 1, th: 1, scaleMul: 0.95 }, { slug: "d77-oak-coffin-closed", tw: 1, th: 1, scaleMul: 0.88 },
    ],
    industrial: [
      { slug: "d58-crates-barrels", tw: 1, th: 1, scaleMul: 0.85 }, { slug: "d75-dwarven-anvil", tw: 1, th: 1, scaleMul: 0.9 },
      { slug: "d86-weapon-rack-polearms", tw: 1, th: 1, scaleMul: 0.88 }, { slug: "d102-treasure-vault-pile", tw: 1, th: 1, scaleMul: 0.92 },
    ],
    plazaCenter: "d99-ritual-pentagram-dais", plazaCorner: "d63-summoning-brazier", vehicles: ["d52-minecart-h"],
    parkProps: ["d36-crystal-cyan", "d37-mushroom-giant-teal", "d70-runic-obelisk", "d110-arcane-crystal-pylon"],
    curbProp: "d118-soul-lantern-post", trees: ["d39-stalagmite-lg", "d100-obsidian-pillar-runed"],
  },
  cavern: {
    allowMedievalWalls: false, allowPiers: false,
    downtown: [
      { slug: "c53-cave-shrine", tw: 1, th: 1, scaleMul: 1.0 }, { slug: "c104-dwarf-forge-shrine", tw: 2, th: 2, scaleMul: 1.12 },
      { slug: "c106-cave-altar-crystal", tw: 2, th: 2, scaleMul: 1.08 }, { slug: "c112-subterranean-lighthouse", tw: 1, th: 2, scaleMul: 1.15 },
    ],
    commercial: [
      { slug: "c47-explorer-tent-tan", tw: 1, th: 1, scaleMul: 0.95 }, { slug: "c81-miner-camp", tw: 2, th: 2, scaleMul: 1.05 },
      { slug: "c101-miner-workbench", tw: 1, th: 1, scaleMul: 0.92 },
    ],
    residential: [{ slug: "c47b-explorer-tent-blue", tw: 1, th: 1, scaleMul: 0.95 }, { slug: "c81-miner-camp", tw: 2, th: 2, scaleMul: 1.0 }],
    industrial: [
      { slug: "c50-mining-crates", tw: 1, th: 1, scaleMul: 0.9 }, { slug: "c75-mine-headframe", tw: 2, th: 2, scaleMul: 1.15 },
      { slug: "c76-ore-crusher", tw: 2, th: 2, scaleMul: 1.08 }, { slug: "c77-mine-winch", tw: 1, th: 1, scaleMul: 0.96 },
    ],
    plazaCenter: "c82-cooking-fire", plazaCorner: "c86-crystal-lantern-post",
    vehicles: ["c49-minecart-ore", "c107-minecart-explosives", "c110-crystal-cart-hauler"],
    parkProps: ["c55-giant-crystal-spire-cyan", "c61-biolum-tree-teal", "c63-giant-spore-cap", "c37-crystal-cyan", "c38-ore-gold", "c44-mushroom-teal"],
    curbProp: "c86-crystal-lantern-post", trees: ["c61-biolum-tree-teal", "c62-biolum-tree-violet", "c55-giant-crystal-spire-cyan", "c39-stalagmite-lg"],
  },
};

export function carveRoadLine(grid: TileCell[][], c1: number, r1: number, c2: number, r2: number): void {
  let c = c1, r = r1;
  while (c !== c2) { if (inBounds(c, r)) grid[r][c].road = true; c += c2 > c ? 1 : -1; }
  while (r !== r2) { if (inBounds(c, r)) grid[r][c].road = true; r += r2 > r ? 1 : -1; }
  if (inBounds(c2, r2)) grid[r2][c2].road = true;
}

/** Carves a 4-connected stepped diagonal or meandering road between `(c1, r1)` and `(c2, r2)`. */
export function carveSteppedRoad(
  grid: TileCell[][], c1: number, r1: number, c2: number, r2: number, skipWater = false,
): Array<[number, number]> {
  const pts: Array<[number, number]> = [];
  let c = Math.max(0, Math.min(COLS - 1, Math.round(c1))), r = Math.max(0, Math.min(ROWS - 1, Math.round(r1)));
  const tc = Math.max(0, Math.min(COLS - 1, Math.round(c2))), tr = Math.max(0, Math.min(ROWS - 1, Math.round(r2)));
  const mark = (cc: number, rr: number) => {
    if (!inBounds(cc, rr) || (skipWater && grid[rr][cc].water)) return;
    grid[rr][cc].road = true;
    pts.push([cc, rr]);
  };
  mark(c, r);
  const dcTotal = Math.abs(tc - c), drTotal = Math.abs(tr - r);
  const sc = tc >= c ? 1 : -1, sr = tr >= r ? 1 : -1;
  let err = dcTotal - drTotal, guard = (COLS + ROWS) * 2;
  while ((c !== tc || r !== tr) && guard-- > 0) {
    if (c === tc) r += sr;
    else if (r === tr) c += sc;
    else if (err >= 0) { c += sc; err -= drTotal; }
    else { r += sr; err += dcTotal; }
    mark(c, r);
  }
  return pts;
}

/** Normalizes vehicle sprite scale so all cars, vans, trucks, and buses sit at ~0.55-0.75 of road lane width. */
export function getVehicleScaleMul(slug: string): number {
  if (/(motorcycle|trike)/.test(slug)) return 0.3;
  if (/(sedan|hovercar|rover|milk-float|market-cart|buggy|muscle-car|minecart)/.test(slug)) return 0.36;
  if (/(pickup|delivery-van|tow-truck|carriage|wagon|apc|tank|half-track)/.test(slug)) return 0.41;
  return 0.47;
}

/** Spatial anti-repetition grid preventing identical building slugs within Chebyshev distance `<= radius`. */
export type PlacedSlugGrid = Array<Array<string | null>>;

export function createPlacedSlugGrid(): PlacedSlugGrid {
  return Array.from({ length: ROWS }, () => new Array<string | null>(COLS).fill(null));
}

export function normalizeBaseBuildingSlug(slug: string): string {
  return slug.replace(/-(s|se|e|ne|n|nw|w|sw)$/i, "");
}

export function hasSlugNearby(
  slugGrid: PlacedSlugGrid, c: number, r: number, tw: number, th: number, slug: string, radius = 3,
): boolean {
  const base = normalizeBaseBuildingSlug(slug);
  const r0 = Math.max(0, r - radius);
  const r1 = Math.min(ROWS - 1, r + th - 1 + radius);
  const c0 = Math.max(0, c - radius);
  const c1 = Math.min(COLS - 1, c + tw - 1 + radius);
  for (let rr = r0; rr <= r1; rr++) {
    for (let cc = c0; cc <= c1; cc++) {
      if (slugGrid[rr][cc] === base) return true;
    }
  }
  return false;
}

export function markPlacedSlug(slugGrid: PlacedSlugGrid, c: number, r: number, tw: number, th: number, slug: string): void {
  const base = normalizeBaseBuildingSlug(slug);
  for (let dr = 0; dr < th; dr++) {
    for (let dc = 0; dc < tw; dc++) {
      if (inBounds(c + dc, r + dr)) slugGrid[r + dr][c + dc] = base;
    }
  }
}

export type UrbanLotDescriptor = {
  slug: string;
  x: number;
  y: number;
  lotC?: number;
  lotR?: number;
  tw?: number;
  th?: number;
  facingDir?: PixelAtlasCompassDir;
  zone?: "downtown" | "commercial" | "residential" | "industrial" | "suburb";
};

function lotHash(a: number, b: number, salt: number): number {
  let h = Math.imul(a, 374761393) + Math.imul(b, 668265263) + Math.imul(salt, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return (h ^ (h >>> 16)) >>> 0;
}

/**
 * Renders urban block paving, formal park walkways, suburban turf refinement, and stone/concrete
 * waterfront embankment promenades so city interiors never read as bare neon-green grass carpets.
 */
export function drawUrbanBlockContextPass(
  ctx: CanvasRenderingContext2D,
  grid: TileCell[][],
  genre: PixelAtlasGenre,
  zoneAt: (c: number, r: number) => "downtown" | "commercial" | "residential" | "industrial" | "suburb",
  parkBounds: { c0: number; c1: number; r0: number; r1: number } | null,
  rng: () => number,
): void {
  const midParkC = parkBounds ? Math.floor((parkBounds.c0 + parkBounds.c1) * 0.5) : -1;
  const midParkR = parkBounds ? Math.floor((parkBounds.r0 + parkBounds.r1) * 0.5) : -1;
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (cell.water || cell.road || cell.plaza || cell.wall) continue;
      const x = c * TILE;
      const y = r * TILE;
      const wN = inBounds(c, r - 1) && grid[r - 1][c].water;
      const wS = inBounds(c, r + 1) && grid[r + 1][c].water;
      const wE = inBounds(c + 1, r) && grid[r][c + 1].water;
      const wW = inBounds(c - 1, r) && grid[r][c - 1].water;
      const adjWater = wN || wS || wE || wW;

      // 1. Stone / concrete waterfront quay embankment promenade on banks bordering water
      if (adjWater && !cell.farm) {
        const quayBase = genre === "scifi" ? "#304050" : genre === "postApoc" ? "#6d665c" : genre === "contemporary" ? "#a2a9b2" : "#968d7d";
        const quayAlt = genre === "scifi" ? "#3a4d60" : genre === "postApoc" ? "#5d574e" : genre === "contemporary" ? "#959ca6" : "#887f70";
        const quayLine = genre === "scifi" ? "#202b36" : genre === "contemporary" ? "#6d747e" : "#5c554a";
        ctx.fillStyle = quayBase;
        ctx.fillRect(x, y, TILE, TILE);
        for (let py = 0; py < TILE; py += 8) {
          for (let px = 0; px < TILE; px += 8) {
            if (((lotHash(c * 4 + (px >> 3), r * 4 + (py >> 3), 17) + Math.floor(rng() * 0)) & 3) === 0) {
              ctx.fillStyle = quayAlt;
              ctx.fillRect(x + px, y + py, 7, 7);
            }
            ctx.fillStyle = quayLine;
            ctx.fillRect(x + px, y + py + 7, 8, 1);
            ctx.fillRect(x + px + 7, y + py, 1, 8);
          }
        }
        // Crisp seawall coping lip + bollards along every water-facing edge
        const coping = genre === "scifi" ? "#4ae2f4" : genre === "contemporary" ? "#cbd1d9" : "#b2a999";
        const lip = genre === "scifi" ? "#1d4f62" : "#4a4e56";
        if (wN) { ctx.fillStyle = lip; ctx.fillRect(x, y, TILE, 3); ctx.fillStyle = coping; ctx.fillRect(x, y + 1, TILE, 1); }
        if (wS) { ctx.fillStyle = lip; ctx.fillRect(x, y + TILE - 3, TILE, 3); ctx.fillStyle = coping; ctx.fillRect(x, y + TILE - 2, TILE, 1); }
        if (wW) { ctx.fillStyle = lip; ctx.fillRect(x, y, 3, TILE); ctx.fillStyle = coping; ctx.fillRect(x + 1, y, 1, TILE); }
        if (wE) { ctx.fillStyle = lip; ctx.fillRect(x + TILE - 3, y, 3, TILE); ctx.fillStyle = coping; ctx.fillRect(x + TILE - 2, y, 1, TILE); }
        ctx.fillStyle = "#3c424b";
        if (wE) ctx.fillRect(x + TILE - 5, y + 14, 2, 2);
        else if (wW) ctx.fillRect(x + 3, y + 14, 2, 2);
        else if (wS) ctx.fillRect(x + 14, y + TILE - 5, 2, 2);
        else if (wN) ctx.fillRect(x + 14, y + 3, 2, 2);
        continue;
      }

      // 2. Formal city park turf, perimeter curb & cross-axis park walkways
      if (cell.park) {
        ctx.fillStyle = genre === "scifi" ? "rgba(38, 72, 70, 0.36)" : "rgba(56, 84, 44, 0.24)";
        ctx.fillRect(x, y, TILE, TILE);
        const pathCol = genre === "contemporary" ? "#bcb8ac" : genre === "scifi" ? "#46586a" : "#b2a486";
        const pathEdge = genre === "scifi" ? "#2a3846" : "#7e7664";
        if (c === midParkC) {
          ctx.fillStyle = pathEdge; ctx.fillRect(x + 11, y, 10, TILE);
          ctx.fillStyle = pathCol; ctx.fillRect(x + 12, y, 8, TILE);
        }
        if (r === midParkR) {
          ctx.fillStyle = pathEdge; ctx.fillRect(x, y + 11, TILE, 10);
          ctx.fillStyle = pathCol; ctx.fillRect(x, y + 12, TILE, 8);
        }
        // Subtle park bench marks along paths
        if ((c === midParkC && r !== midParkR) || (r === midParkR && c !== midParkC)) {
          ctx.fillStyle = "#6e4e34";
          ctx.fillRect(x + 7, y + 14, 3, 5);
        }
        continue;
      }

      if (cell.farm) continue;
      const zone = zoneAt(c, r);
      const isDense = zone === "downtown" || zone === "commercial" || zone === "industrial";
      if (isDense) {
        if (genre === "contemporary") {
          ctx.fillStyle = zone === "industrial" ? "#7e848c" : "#8d949e";
          ctx.fillRect(x, y, TILE, TILE);
          ctx.fillStyle = "#767d87";
          for (let gy = 0; gy < TILE; gy += 8) ctx.fillRect(x, y + gy + 7, TILE, 1);
          for (let gx = 0; gx < TILE; gx += 8) ctx.fillRect(x + gx + 7, y, 1, TILE);
          if (!cell.occupied && (lotHash(c, r, 31) & 3) === 0) {
            // Subtle sidewalk planter box on open urban plaza corner
            ctx.fillStyle = "#b5bcc5"; ctx.fillRect(x + 10, y + 10, 12, 12);
            ctx.fillStyle = "#486d37"; ctx.fillRect(x + 12, y + 12, 8, 8);
            ctx.fillStyle = "#65914b"; ctx.fillRect(x + 13, y + 13, 5, 5);
          }
        } else if (genre === "scifi") {
          ctx.fillStyle = "#293543"; ctx.fillRect(x, y, TILE, TILE);
          ctx.fillStyle = "#324152";
          for (let py = 0; py < TILE; py += 8) {
            for (let px = 0; px < TILE; px += 8) ctx.fillRect(x + px + 1, y + py + 1, 6, 6);
          }
          if ((lotHash(c, r, 41) & 7) === 0) { ctx.fillStyle = "rgba(72, 224, 242, 0.45)"; ctx.fillRect(x + 15, y + 15, 2, 2); }
        } else if (genre === "historical") {
          ctx.fillStyle = "#8a8376"; ctx.fillRect(x, y, TILE, TILE);
          ctx.fillStyle = "#625c52";
          for (let gy = 0; gy < TILE; gy += 6) ctx.fillRect(x, y + gy + 5, TILE, 1);
          for (let gx = 0; gx < TILE; gx += 8) ctx.fillRect(x + gx + 7, y, 1, TILE);
        } else if (genre === "postApoc") {
          ctx.fillStyle = "#665f56"; ctx.fillRect(x, y, TILE, TILE);
          ctx.fillStyle = "#4b453e";
          ctx.fillRect(x + 4, y + 12, 11, 1); ctx.fillRect(x + 14, y + 13, 8, 1);
        } else if (genre === "fantasy") {
          ctx.fillStyle = "rgba(148, 132, 102, 0.72)"; ctx.fillRect(x, y, TILE, TILE);
          ctx.fillStyle = "rgba(92, 82, 62, 0.35)";
          for (let gy = 0; gy < TILE; gy += 8) ctx.fillRect(x, y + gy + 7, TILE, 1);
        }
      } else if (genre === "contemporary" || genre === "historical") {
        // Soften bright base grass into natural, muted residential/suburban turf with subtle tuft variation
        ctx.fillStyle = "rgba(62, 82, 48, 0.24)";
        ctx.fillRect(x, y, TILE, TILE);
        const h = lotHash(c, r, 53);
        ctx.fillStyle = "rgba(92, 118, 62, 0.32)";
        ctx.fillRect(x + 4 + (h & 7), y + 6 + ((h >>> 3) & 7), 3, 2);
      }
    }
  }
  ctx.restore();
}

/**
 * Draws genre-authentic lot dressing (sidewalk aprons, cardinal driveways, parking bays, lawns/hedges,
 * stone courtyards, village yards, sci-fi alloy pads, or cracked post-apoc tarmac) beneath every placed building.
 */
export function drawUrbanLotGroundPass(
  ctx: CanvasRenderingContext2D,
  grid: TileCell[][],
  buildings: readonly UrbanLotDescriptor[],
  genre: PixelAtlasGenre,
  rng: () => number,
): void {
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  for (const b of buildings) {
    const tw = b.tw ?? 2;
    const th = b.th ?? 2;
    const lotC = b.lotC ?? Math.max(0, Math.min(COLS - tw, Math.floor(b.x / TILE - tw * 0.5)));
    const lotR = b.lotR ?? Math.max(0, Math.min(ROWS - th, Math.floor(b.y / TILE - th * 0.5)));
    const fDir = b.facingDir ?? "s";
    const isCommercial =
      b.zone === "downtown" || b.zone === "commercial" || b.zone === "industrial" ||
      /(diner|cafe|office|supermarket|mall|warehouse|hospital|hotel|garage|bank|pharmacy|station|cinema|shop|market|tavern|factory|foundry|hangar|reactor|outpost)/.test(b.slug);

    // Compute lot bounds + 3px apron, clamped cleanly away from water/road/wall tiles
    const canPad = (cc: number, rr: number) => inBounds(cc, rr) && !grid[rr][cc].water && !grid[rr][cc].road && !grid[rr][cc].wall;
    const padL = canPad(lotC - 1, lotR) ? 3 : 0;
    const padR = canPad(lotC + tw, lotR) ? 3 : 0;
    const padT = canPad(lotC, lotR - 1) ? 3 : 0;
    const padB = canPad(lotC, lotR + th) ? 3 : 0;
    const lx = lotC * TILE - padL;
    const ly = lotR * TILE - padT;
    const lw = tw * TILE + padL + padR;
    const lh = th * TILE + padT + padB;
    const h = lotHash(lotC, lotR, Math.floor(rng() * 17) + b.slug.length);

    if (genre === "contemporary") {
      // Concrete sidewalk border apron
      ctx.fillStyle = "#6e7580"; ctx.fillRect(lx, ly, lw, lh);
      ctx.fillStyle = "#b0b7c0"; ctx.fillRect(lx + 1, ly + 1, lw - 2, lh - 2);
      ctx.fillStyle = "#8d949e";
      for (let gx = lx + 8; gx < lx + lw - 2; gx += 8) ctx.fillRect(gx, ly + 1, 1, lh - 2);
      if (isCommercial) {
        // Asphalt parking lot pad with crisp white parking bay stall lines!
        ctx.fillStyle = "#454c56";
        ctx.fillRect(lx + 4, ly + 4, lw - 8, lh - 8);
        ctx.fillStyle = "rgba(236, 240, 246, 0.78)";
        const bayHoriz = fDir === "n" || fDir === "s";
        if (bayHoriz) {
          const bayY = fDir === "s" ? ly + 6 : ly + lh - 14;
          for (let px = lx + 9; px < lx + lw - 9; px += 9) ctx.fillRect(px, bayY, 1, 8);
          ctx.fillRect(lx + 8, bayY, lw - 16, 1);
        } else {
          const bayX = fDir === "e" ? lx + 6 : lx + lw - 14;
          for (let py = ly + 9; py < ly + lh - 9; py += 9) ctx.fillRect(bayX, py, 8, 1);
          ctx.fillRect(bayX, ly + 8, 1, lh - 16);
        }
      } else {
        // Neat trimmed striped residential lawn + patio slab + perimeter hedge border
        ctx.fillStyle = "#688848";
        ctx.fillRect(lx + 3, ly + 3, lw - 6, lh - 6);
        ctx.fillStyle = "#739451";
        for (let sy = ly + 4; sy < ly + lh - 4; sy += 6) ctx.fillRect(lx + 4, sy, lw - 8, 3);
        ctx.fillStyle = "#bcc2ca";
        ctx.fillRect(lx + lw - 18, ly + 5, 12, 10);
        // Dark-green trimmed hedges along non-street lot edges
        ctx.fillStyle = "#355327";
        if (fDir !== "n") ctx.fillRect(lx + 2, ly + 2, lw - 4, 3);
        if (fDir !== "s") ctx.fillRect(lx + 2, ly + lh - 5, lw - 4, 3);
        if (fDir !== "w") ctx.fillRect(lx + 2, ly + 2, 3, lh - 4);
        if (fDir !== "e") ctx.fillRect(lx + lw - 5, ly + 2, 3, lh - 4);
        ctx.fillStyle = "#527c3d";
        if (fDir !== "n") ctx.fillRect(lx + 3, ly + 2, lw - 6, 1);
      }
      // Straight cardinal paved driveway connecting lot cleanly to fronting street curb
      const cx = Math.round(lx + lw * 0.5);
      const cy = Math.round(ly + lh * 0.5);
      ctx.fillStyle = "#9ea5af";
      if (fDir === "s") ctx.fillRect(cx - 6, ly + lh - 12, 12, 14);
      else if (fDir === "n") ctx.fillRect(cx - 6, ly - 2, 12, 14);
      else if (fDir === "e") ctx.fillRect(lx + lw - 12, cy - 6, 14, 12);
      else if (fDir === "w") ctx.fillRect(lx - 2, cy - 6, 14, 12);
    } else if (genre === "historical") {
      // Worn stone-flagged courtyard + cobble carriage yard + walled garden border
      ctx.fillStyle = "#5b554b"; ctx.fillRect(lx, ly, lw, lh);
      ctx.fillStyle = "#928a7c"; ctx.fillRect(lx + 1, ly + 1, lw - 2, lh - 2);
      for (let py = ly + 2; py < ly + lh - 2; py += 6) {
        const stag = ((py / 6) & 1) * 4;
        for (let px = lx + 2 - stag; px < lx + lw - 2; px += 8) {
          const sx = Math.max(lx + 2, px);
          const ex = Math.min(lx + lw - 2, px + 7);
          if (ex <= sx) continue;
          ctx.fillStyle = ((px + py + h) & 4) === 0 ? "#827a6d" : "#978f81";
          ctx.fillRect(sx, py, ex - sx, 5);
          ctx.fillStyle = "#5f594e"; ctx.fillRect(sx, py + 5, ex - sx, 1);
        }
      }
      if (!isCommercial) {
        ctx.fillStyle = "#4d6b3b";
        ctx.fillRect(lx + 4, ly + 4, Math.min(18, lw - 8), 10);
      }
    } else if (genre === "fantasy") {
      // Warm packed-earth & flagstone village yard + timber fence & garden plot
      ctx.fillStyle = "#7a6648"; ctx.fillRect(lx + 1, ly + 1, lw - 2, lh - 2);
      ctx.fillStyle = "#988260"; ctx.fillRect(lx + 2, ly + 2, lw - 4, lh - 4);
      ctx.fillStyle = "#b09d7c";
      for (let i = 0; i < 6; i++) {
        const px = lx + 6 + ((h + i * 17) % Math.max(8, lw - 14));
        const py = ly + 6 + ((h + i * 23) % Math.max(8, lh - 14));
        ctx.fillRect(px, py, 5, 4);
      }
      if (!isCommercial) {
        ctx.fillStyle = "#62462b";
        if (fDir !== "n") ctx.fillRect(lx + 2, ly + 2, lw - 4, 2);
        if (fDir !== "w") ctx.fillRect(lx + 2, ly + 2, 2, lh - 4);
        ctx.fillStyle = "#584228";
        ctx.fillRect(lx + 6, ly + 6, 14, 9);
        ctx.fillStyle = "#5e8c42";
        ctx.fillRect(lx + 8, ly + 8, 10, 2);
        ctx.fillRect(lx + 8, ly + 12, 10, 2);
      }
    } else if (genre === "scifi") {
      // Chamfered brushed-alloy foundation pad + glowing cyan perimeter trim strips
      ctx.fillStyle = "#1d2733"; ctx.fillRect(lx + 2, ly, lw - 4, lh); ctx.fillRect(lx, ly + 2, lw, lh - 4);
      ctx.fillStyle = "#334455"; ctx.fillRect(lx + 2, ly + 2, lw - 4, lh - 4);
      ctx.fillStyle = "#263340";
      for (let gx = lx + 10; gx < lx + lw - 4; gx += 10) ctx.fillRect(gx, ly + 3, 1, lh - 6);
      for (let gy = ly + 10; gy < ly + lh - 4; gy += 10) ctx.fillRect(lx + 3, gy, lw - 6, 1);
      ctx.fillStyle = "rgba(72, 224, 242, 0.58)";
      ctx.fillRect(lx + 4, ly + 2, lw - 8, 1);
      ctx.fillRect(lx + 4, ly + lh - 3, lw - 8, 1);
      ctx.fillRect(lx + 2, ly + 4, 1, lh - 8);
      ctx.fillRect(lx + lw - 3, ly + 4, 1, lh - 8);
    } else if (genre === "postApoc") {
      // Cracked concrete slab pad, gravel scrap yard & oil-stained tarmac patches
      ctx.fillStyle = "#48423a"; ctx.fillRect(lx, ly, lw, lh);
      ctx.fillStyle = "#746d63"; ctx.fillRect(lx + 2, ly + 2, lw - 4, lh - 4);
      ctx.fillStyle = "#3c3630";
      ctx.fillRect(lx + 6, ly + 8, Math.min(18, lw - 12), 1);
      ctx.fillRect(lx + 14, ly + 9, 10, 1);
      ctx.fillStyle = "rgba(22, 18, 16, 0.38)";
      ctx.fillRect(lx + 6, ly + lh - 14, 14, 9);
      ctx.fillStyle = "#8a5a3a";
      ctx.fillRect(lx + lw - 12, ly + 6, 6, 4);
    }
  }
  ctx.restore();
}