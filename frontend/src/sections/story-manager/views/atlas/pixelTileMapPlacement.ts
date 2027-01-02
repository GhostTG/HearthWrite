import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import type { PixelAtlasCompassDir, PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import * as AT from "./pixelTileMapAutoTile";
const { TILE, COLS, ROWS, SPRITE_SCALE, BIT_N, BIT_E, BIT_S, BIT_W, COMPASS_TO_RAD, hasAtlasSprite, makeGrid, inBounds, drawGridTile, drawTrueScaleSprite, mask4, renderAutoTiledWater, renderAutoTiledCliffs, renderAutoTiledRoadsAndBridges, renderAutoTiledWalls, canPlaceFootprint, markFootprint, frontingRoadMask, RADIAL_BUILDING_SLUGS, buildingSupportsDir } = AT;
type TileCell = AT.TileCell; type RoadFrontage = AT.RoadFrontage;
void AP; void TILE; void COLS; void ROWS; void SPRITE_SCALE; void BIT_N; void BIT_E; void BIT_S; void BIT_W; void COMPASS_TO_RAD; void hasAtlasSprite; void makeGrid; void inBounds; void drawGridTile; void drawTrueScaleSprite; void mask4; void renderAutoTiledWater; void renderAutoTiledCliffs; void renderAutoTiledRoadsAndBridges; void renderAutoTiledWalls; void canPlaceFootprint; void markFootprint; void frontingRoadMask; void RADIAL_BUILDING_SLUGS; void buildingSupportsDir;

export function pickFrontingCompassDir(
  frontage: RoadFrontage,
  genre: PixelAtlasGenre,
  slug: string,
  rng: () => number,
  assumeDirectional = false,
): PixelAtlasCompassDir | null {
  const { hasS, hasE, hasW, hasN } = frontage;
  if (!hasS && !hasE && !hasW && !hasN) return null;
  if (!assumeDirectional) {
    if (hasS && hasE && hasAtlasSprite(genre, `${slug}-se`) && rng() < 0.42) return "se";
    if (hasS && hasW && hasAtlasSprite(genre, `${slug}-sw`) && rng() < 0.42) return "sw";
    if (hasN && hasE && hasAtlasSprite(genre, `${slug}-ne`) && rng() < 0.42) return "ne";
    if (hasN && hasW && hasAtlasSprite(genre, `${slug}-nw`) && rng() < 0.42) return "nw";
  }
  if (hasS) return "s";
  if (hasE) return "e";
  if (hasW) return "w";
  if (hasN) return "n";
  return null;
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
      "m32-police-h", "m35-taxi-h", "m33-ambulance-h", "m34-firetruck-h", "m37-suv-h", "m39-sports-coupe-h", "m36-box-truck-h",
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
      "s106-hover-apc", "s107-spider-walker", "s108-science-rover", "s109-maglev-train", "s123-fuel-tanker",
      "s35-speeder-h", "s34-hover-tank", "s76-cargo-crawler", "s33-heavy-mech", "s37-hover-drone",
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
      "03-carriage",
      "h95-steam-omnibus", "h96-milk-float", "h97-horse-tram", "h98-steam-roller",
      "h36-steam-tram-h", "h37-hansom-cab-h", "h38-stagecoach-h", "h39-coal-wagon-h", "h40-steam-tractor-h",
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
      "01-wreck", "02-buggy", "03-bus", "04-tank",
      "p96-armored-convoy-truck", "p97-spiked-muscle-car", "p98-half-track", "p99-salvage-tow", "p100-rust-schoolbus",
      "p52-war-rig-h", "p54-interceptor-h", "p56-dune-buggy-h", "p58-armored-bus-h", "p60-moto-trike-h",
    ],
    parkProps: ["p108-burn-barrel-camp", "p114-scorched-crater", "p115-bone-totem", "p112-toxic-vat", "p64-scrap-pile", "p65-rad-barrels", "p66-dead-tree", "p67-billboard-ruin", "p68-water-cistern", "p70-spike-trap", "16-tires"],
    curbProp: "p72-street-lamp-bent",
    trees: ["p113-mutated-tree", "p66-dead-tree", "42-dead-tree", "40-oak-tree"],
  },
  interiors: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [],
    commercial: [],
    residential: [],
    industrial: [],
    plazaCenter: "17-stone-hearth",
    plazaCorner: null,
    vehicles: [],
    parkProps: [],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree"],
  },
  dungeon: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "d45-boss-altar-arcane", tw: 2, th: 2, scaleMul: 1.1 },
      { slug: "d124-boss-portal-altar", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "d61-bone-throne", tw: 2, th: 2, scaleMul: 1.08 },
      { slug: "d99-ritual-pentagram-dais", tw: 2, th: 2, scaleMul: 1.1 },
    ],
    commercial: [
      { slug: "d42-sarcophagus-closed", tw: 1, th: 1, scaleMul: 0.9 },
      { slug: "d68-necromancer-desk", tw: 1, th: 1, scaleMul: 0.92 },
      { slug: "d67-alchemical-still", tw: 1, th: 1, scaleMul: 0.92 },
      { slug: "d73-lava-forge", tw: 2, th: 2, scaleMul: 1.05 },
    ],
    residential: [
      { slug: "d59-statue-gargoyle", tw: 1, th: 1, scaleMul: 0.95 },
      { slug: "d64-demon-statue", tw: 1, th: 1, scaleMul: 0.95 },
      { slug: "d65-knight-statue", tw: 1, th: 1, scaleMul: 0.95 },
      { slug: "d77-oak-coffin-closed", tw: 1, th: 1, scaleMul: 0.88 },
    ],
    industrial: [
      { slug: "d58-crates-barrels", tw: 1, th: 1, scaleMul: 0.85 },
      { slug: "d75-dwarven-anvil", tw: 1, th: 1, scaleMul: 0.9 },
      { slug: "d86-weapon-rack-polearms", tw: 1, th: 1, scaleMul: 0.88 },
      { slug: "d102-treasure-vault-pile", tw: 1, th: 1, scaleMul: 0.92 },
    ],
    plazaCenter: "d99-ritual-pentagram-dais",
    plazaCorner: "d63-summoning-brazier",
    vehicles: ["d52-minecart-h"],
    parkProps: ["d36-crystal-cyan", "d37-mushroom-giant-teal", "d70-runic-obelisk", "d110-arcane-crystal-pylon"],
    curbProp: "d118-soul-lantern-post",
    trees: ["d39-stalagmite-lg", "d100-obsidian-pillar-runed"],
  },
  cavern: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "c53-cave-shrine", tw: 1, th: 1, scaleMul: 1.0 },
      { slug: "c104-dwarf-forge-shrine", tw: 2, th: 2, scaleMul: 1.12 },
      { slug: "c106-cave-altar-crystal", tw: 2, th: 2, scaleMul: 1.08 },
      { slug: "c112-subterranean-lighthouse", tw: 1, th: 2, scaleMul: 1.15 },
    ],
    commercial: [
      { slug: "c47-explorer-tent-tan", tw: 1, th: 1, scaleMul: 0.95 },
      { slug: "c81-miner-camp", tw: 2, th: 2, scaleMul: 1.05 },
      { slug: "c101-miner-workbench", tw: 1, th: 1, scaleMul: 0.92 },
    ],
    residential: [
      { slug: "c47b-explorer-tent-blue", tw: 1, th: 1, scaleMul: 0.95 },
      { slug: "c81-miner-camp", tw: 2, th: 2, scaleMul: 1.0 },
    ],
    industrial: [
      { slug: "c50-mining-crates", tw: 1, th: 1, scaleMul: 0.9 },
      { slug: "c75-mine-headframe", tw: 2, th: 2, scaleMul: 1.15 },
      { slug: "c76-ore-crusher", tw: 2, th: 2, scaleMul: 1.08 },
      { slug: "c77-mine-winch", tw: 1, th: 1, scaleMul: 0.96 },
    ],
    plazaCenter: "c82-cooking-fire",
    plazaCorner: "c86-crystal-lantern-post",
    vehicles: ["c49-minecart-ore", "c107-minecart-explosives", "c110-crystal-cart-hauler"],
    parkProps: ["c55-giant-crystal-spire-cyan", "c61-biolum-tree-teal", "c63-giant-spore-cap", "c37-crystal-cyan", "c38-ore-gold", "c44-mushroom-teal"],
    curbProp: "c86-crystal-lantern-post",
    trees: ["c61-biolum-tree-teal", "c62-biolum-tree-violet", "c55-giant-crystal-spire-cyan", "c39-stalagmite-lg"],
  },
};

export function carveRoadLine(grid: TileCell[][], c1: number, r1: number, c2: number, r2: number): void {
  let c = c1;
  let r = r1;
  while (c !== c2) {
    if (inBounds(c, r)) grid[r][c].road = true;
    c += c2 > c ? 1 : -1;
  }
  while (r !== r2) {
    if (inBounds(c, r)) grid[r][c].road = true;
    r += r2 > r ? 1 : -1;
  }
  if (inBounds(c2, r2)) grid[r2][c2].road = true;
}

/**
 * Carves a 4-connected stepped diagonal or meandering road between `(c1, r1)` and `(c2, r2)`,
 * alternating C and R steps (with optional organic waypoint wobble) so avenues never look
 * like harsh 90-degree L-bends. Returns the ordered grid polyline.
 */
export function carveSteppedRoad(
  grid: TileCell[][],
  c1: number,
  r1: number,
  c2: number,
  r2: number,
  skipWater = false,
): Array<[number, number]> {
  const pts: Array<[number, number]> = [];
  let c = Math.max(0, Math.min(COLS - 1, Math.round(c1)));
  let r = Math.max(0, Math.min(ROWS - 1, Math.round(r1)));
  const tc = Math.max(0, Math.min(COLS - 1, Math.round(c2)));
  const tr = Math.max(0, Math.min(ROWS - 1, Math.round(r2)));
  const mark = (cc: number, rr: number) => {
    if (!inBounds(cc, rr)) return;
    if (skipWater && grid[rr][cc].water) return;
    grid[rr][cc].road = true;
    pts.push([cc, rr]);
  };
  mark(c, r);
  const dcTotal = Math.abs(tc - c);
  const drTotal = Math.abs(tr - r);
  const sc = tc >= c ? 1 : -1;
  const sr = tr >= r ? 1 : -1;
  let err = dcTotal - drTotal;
  let guard = (COLS + ROWS) * 2;
  while ((c !== tc || r !== tr) && guard-- > 0) {
    if (c === tc) {
      r += sr;
    } else if (r === tr) {
      c += sc;
    } else if (err >= 0) {
      c += sc;
      err -= drTotal;
    } else {
      r += sr;
      err += dcTotal;
    }
    mark(c, r);
  }
  return pts;
}