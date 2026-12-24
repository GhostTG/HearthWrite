/* ============================================================================
   HearthWrite v2 Grid-Native Pixel Map Generator (Urban Design & Natural Wilds)
   Builds true tile-aligned (30x19 @ 32px = 960x608) city and environment maps
   using our 6 v2 multi-genre pixel sprite atlases with:
     - True 4-bit cardinal auto-tiling for roads, water, cliffs, and walls
     - Strict road-frontage building lots with genre-authentic urban zoning
     - True-scale sprites (T/64 = 0.5x so cars < houses < apartments < offices)
     - Genre-appropriate street life (vehicles ON roads, lamps/hydrants on curbs,
       parks with benches/trees, NO medieval walls in Contemporary/Sci-Fi!)
     - Natural ecological clustering for Environment maps (rivers, cliffs+stairs,
       winding paths, groves, clearings, landmarks)
============================================================================ */

import { H, W } from "./engine";
import { createTier3Rng } from "./tier3Cartography";
import {
  createPixelGroundPattern,
  drawCrispPixelRoadTile,
  drawPixelAtlasSprite,
  getPixelAtlasTileCanvas,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import type { CityStyle } from "./presets";
import type { EnvironmentStyle } from "./environmentSim";

const TILE = 32;
const COLS = Math.ceil(W / TILE); // 30
const ROWS = Math.ceil(H / TILE); // 19
const SPRITE_SCALE = TILE / 64;   // 0.5x -> true 64px-per-tile architectural scale!

// 4-bit cardinal bitmasks
const BIT_N = 1;
const BIT_E = 2;
const BIT_S = 4;
const BIT_W = 8;

type TileCell = {
  water: boolean;
  road: boolean;
  plaza: boolean;
  wall: boolean;
  park: boolean;
  farm: boolean;
  elev: number; // 0 = base, 1 = raised plateau
  occupied: boolean;
};

type PlacedSprite = {
  genre: PixelAtlasGenre;
  slug: string;
  x: number;
  y: number; // ground-base Y for painter's Y-sort
  scaleMul: number;
  rotRad?: number;
  flipX?: boolean;
  layer: "ground" | "prop" | "building";
};

function makeGrid(): TileCell[][] {
  return Array.from({ length: ROWS }, () =>
    Array.from({ length: COLS }, () => ({
      water: false,
      road: false,
      plaza: false,
      wall: false,
      park: false,
      farm: false,
      elev: 0,
      occupied: false,
    })),
  );
}

function inBounds(c: number, r: number): boolean {
  return c >= 0 && c < COLS && r >= 0 && r < ROWS;
}

function drawGridTile(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  col: number,
  row: number,
  rotDeg = 0,
): boolean {
  const tile = getPixelAtlasTileCanvas(genre, slug, TILE);
  if (!tile) return false;
  const cx = col * TILE + TILE * 0.5;
  const cy = row * TILE + TILE * 0.5;
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  if (rotDeg !== 0) {
    ctx.translate(cx, cy);
    ctx.rotate((rotDeg * Math.PI) / 180);
    ctx.drawImage(tile, -TILE * 0.5, -TILE * 0.5, TILE, TILE);
  } else {
    ctx.drawImage(tile, col * TILE, row * TILE, TILE, TILE);
  }
  ctx.restore();
  return true;
}

/** Draws a sprite at its true architectural pixel scale anchored at its center `(x, baseY)`. */
function drawTrueScaleSprite(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  x: number,
  baseY: number,
  scaleMul = 1.0,
  rotRad = 0,
  flipX = false,
): boolean {
  const probe = getPixelAtlasTileCanvas(genre, slug, 64);
  if (!probe) return false;
  return drawPixelAtlasSprite(ctx, genre, slug, x, baseY, TILE * 1.35 * scaleMul, rotRad, flipX);
}

function mask4(
  grid: TileCell[][],
  c: number,
  r: number,
  pred: (cell: TileCell) => boolean,
  outOfBoundsValue = false,
): number {
  let m = 0;
  const check = (nc: number, nr: number) => (inBounds(nc, nr) ? pred(grid[nr][nc]) : outOfBoundsValue);
  if (check(c, r - 1)) m |= BIT_N;
  if (check(c + 1, r)) m |= BIT_E;
  if (check(c, r + 1)) m |= BIT_S;
  if (check(c - 1, r)) m |= BIT_W;
  return m;
}

function renderAutoTiledWater(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].water) continue;
      const m = mask4(grid, c, r, (cell) => cell.water, true);
      const hasN = (m & BIT_N) !== 0;
      const hasE = (m & BIT_E) !== 0;
      const hasS = (m & BIT_S) !== 0;
      const hasW = (m & BIT_W) !== 0;

      // Choose exact bank / bend / deep tile
      let slug = "11-water-deep";
      if (!hasN && !hasW && hasS && hasE) slug = "16-water-bend-nw";
      else if (!hasN && !hasE && hasS && hasW) slug = "17-water-bend-ne";
      else if (!hasS && !hasW && hasN && hasE) slug = "18-water-bend-sw";
      else if (!hasS && !hasE && hasN && hasW) slug = "19-water-bend-se";
      else if (!hasN) slug = "12-water-bank-n";
      else if (!hasS) slug = "13-water-bank-s";
      else if (!hasW) slug = "14-water-bank-w";
      else if (!hasE) slug = "15-water-bank-e";

      drawGridTile(ctx, genre, slug, c, r);
    }
  }
}

function renderAutoTiledCliffs(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (grid[r][c].elev <= 0 || grid[r][c].water) continue;
      const m = mask4(grid, c, r, (cell) => cell.elev > 0, true);
      const hasN = (m & BIT_N) !== 0;
      const hasE = (m & BIT_E) !== 0;
      const hasS = (m & BIT_S) !== 0;
      const hasW = (m & BIT_W) !== 0;
      if (hasN && hasE && hasS && hasW) continue;

      // Embed cliff stairs cleanly wherever a road/path climbs the cliff edge
      if (grid[r][c].road) {
        if (!hasS || !hasN) {
          drawGridTile(ctx, genre, "09-cliff-stair-ns", c, r);
          continue;
        }
        if (!hasE || !hasW) {
          drawGridTile(ctx, genre, "10-cliff-stair-ew", c, r);
          continue;
        }
      }

      let slug = "01-cliff-s";
      if (!hasS && !hasW) slug = "05-cliff-sw";
      else if (!hasS && !hasE) slug = "06-cliff-se";
      else if (!hasN && !hasW) slug = "07-cliff-nw";
      else if (!hasN && !hasE) slug = "08-cliff-ne";
      else if (!hasS) slug = "01-cliff-s";
      else if (!hasN) slug = "02-cliff-n";
      else if (!hasW) slug = "03-cliff-w";
      else if (!hasE) slug = "04-cliff-e";

      drawGridTile(ctx, genre, slug, c, r);
    }
  }
}

function renderAutoTiledRoadsAndBridges(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (!cell.road && !cell.plaza) continue;

      // Plaza tiles render crisp Moire-free paved courtyard stone/asphalt
      if (cell.plaza && !cell.water) {
        drawCrispPixelRoadTile(ctx, genre, c * TILE, r * TILE, TILE, 15, true);
        continue;
      }

      const m = mask4(grid, c, r, (n) => n.road || n.plaza, false);
      const hasE = (m & BIT_E) !== 0;
      const hasW = (m & BIT_W) !== 0;

      // Bridge over water — 3-piece pixel bridge aligned strictly with crossing direction!
      if (cell.water) {
        const horiz = hasE || hasW;
        if (horiz) {
          const prevW = inBounds(c - 1, r) && grid[r][c - 1].water;
          const nextW = inBounds(c + 1, r) && grid[r][c + 1].water;
          const slug = !prevW ? "20-bridge-v-top" : !nextW ? "22-bridge-v-bot" : "21-bridge-v-span";
          drawGridTile(ctx, genre, slug, c, r, -90);
        } else {
          const prevW = inBounds(c, r - 1) && grid[r - 1][c].water;
          const nextW = inBounds(c, r + 1) && grid[r + 1][c].water;
          const slug = !prevW ? "20-bridge-v-top" : !nextW ? "22-bridge-v-bot" : "21-bridge-v-span";
          drawGridTile(ctx, genre, slug, c, r, 0);
        }
        continue;
      }

      // Skip overwriting cliff stair tiles
      if (cell.elev > 0) {
        const em = mask4(grid, c, r, (n) => n.elev > 0, true);
        if (em !== 15) continue;
      }

      // Crisp native 32px pixel-art road tile (zero 64->32 nearest-neighbor Moire glitch!)
      drawCrispPixelRoadTile(ctx, genre, c * TILE, r * TILE, TILE, m, false);
    }
  }
}

function renderAutoTiledWalls(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  const isPostApoc = genre === "postApoc";
  const isFantasy = genre === "fantasy";
  const gates: Array<{ c: number; r: number; isVertical: boolean }> = [];
  const corners: Array<{ c: number; r: number }> = [];

  // Pass 1: Draw continuous unified curtain wall tiles (same 64px/tile masonry as gates & bastions!)
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].wall || grid[r][c].water) continue;
      const m = mask4(grid, c, r, (n) => n.wall, false);
      const hasN = (m & BIT_N) !== 0;
      const hasE = (m & BIT_E) !== 0;
      const hasS = (m & BIT_S) !== 0;
      const hasW = (m & BIT_W) !== 0;

      if (grid[r][c].road) {
        const isVertical = (hasN || hasS) && !(hasE && hasW);
        gates.push({ c, r, isVertical });
        continue;
      }

      if (isPostApoc) {
        drawGridTile(ctx, "postApoc", hasN || hasS ? "34-fence-v" : "33-fence-h", c, r);
        continue;
      }

      const isCorner = (hasN || hasS) && (hasE || hasW);
      if (isCorner) {
        corners.push({ c, r });
        if (isFantasy) {
          // Draw BOTH horizontal & vertical wall segments through the corner so wall masonry
          // connects flush into all 4 sides of the corner bastion tower with zero grass gap!
          drawGridTile(ctx, "fantasy", "f15-castle-wall-h", c, r);
          drawGridTile(ctx, "fantasy", "f15-castle-wall-v", c, r);
        } else {
          drawGridTile(ctx, genre, "39-stonewall-c", c, r);
          if (genre === "historical") drawGridTile(ctx, "historical", "32-castle-bastion", c, r);
        }
      } else if (hasN || hasS) {
        drawGridTile(ctx, genre, isFantasy ? "f15-castle-wall-v" : "38-stonewall-v", c, r);
      } else {
        drawGridTile(ctx, genre, isFantasy ? "f15-castle-wall-h" : "37-stonewall-h", c, r);
      }
    }
  }

  // Pass 2: Draw cohesive Corner Bastion Watchtowers & Full-Road-Width Gatehouses cleanly ON TOP of wall joints!
  if (isFantasy) {
    for (const { c, r } of corners) {
      drawPixelAtlasSprite(ctx, "fantasy", "f04-watchtower", c * TILE + TILE * 0.5, r * TILE + TILE * 0.44, TILE * 1.48);
    }
    for (const { c, r, isVertical } of gates) {
      const gateSlug = isVertical ? "f16-castle-gate-ew" : "f16-castle-gate";
      drawPixelAtlasSprite(ctx, "fantasy", gateSlug, c * TILE + TILE * 0.5, r * TILE + TILE * 0.46, TILE * 2.02);
    }
  }
}

function canPlaceFootprint(grid: TileCell[][], c: number, r: number, w: number, h: number): boolean {
  for (let dr = 0; dr < h; dr++) {
    for (let dc = 0; dc < w; dc++) {
      const nc = c + dc;
      const nr = r + dr;
      if (!inBounds(nc, nr)) return false;
      const cell = grid[nr][nc];
      if (cell.water || cell.road || cell.plaza || cell.wall || cell.park || cell.farm || cell.occupied) {
        return false;
      }
    }
  }
  return true;
}

function markFootprint(grid: TileCell[][], c: number, r: number, w: number, h: number): void {
  for (let dr = 0; dr < h; dr++) {
    for (let dc = 0; dc < w; dc++) {
      if (inBounds(c + dc, r + dr)) grid[r + dr][c + dc].occupied = true;
    }
  }
}

type RoadSide = "south" | "east" | "west";

/**
 * Returns the valid doorway-facing road/plaza side (`south`, `east`, or `west`).
 * Intentionally NEVER returns `north`, so South-facing 3/4 buildings never spawn
 * with their front doors facing away from a northern road into empty grass!
 */
function frontingRoadSide(grid: TileCell[][], c: number, r: number, w: number, h: number): RoadSide | null {
  for (let dc = 0; dc < w; dc++) {
    if (inBounds(c + dc, r + h) && (grid[r + h][c + dc].road || grid[r + h][c + dc].plaza)) return "south";
  }
  for (let dr = 0; dr < h; dr++) {
    if (inBounds(c + w, r + dr) && (grid[r + dr][c + w].road || grid[r + dr][c + w].plaza)) return "east";
  }
  for (let dr = 0; dr < h; dr++) {
    if (inBounds(c - 1, r + dr) && (grid[r + dr][c - 1].road || grid[r + dr][c - 1].plaza)) return "west";
  }
  return null;
}

/** Chooses a natural road-aware horizontal mirror (`flipX`) so buildings face their fronting avenue. */
function buildingFlipForSide(side: RoadSide, c: number, r: number): boolean {
  if (side === "east") return true;
  if (side === "west") return false;
  return ((c >> 1) + (r >> 1)) % 2 === 1;
}

type BuildingSpec = {
  slug: string;
  tw: number; // tile footprint width
  th: number; // tile footprint height
  scaleMul: number;
};

type GenreUrbanKit = {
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

const GENRE_URBAN_KITS: Record<PixelAtlasGenre, GenreUrbanKit> = {
  fantasy: {
    allowMedievalWalls: true,
    allowPiers: true,
    downtown: [
      { slug: "f07-chapel", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f01-tavern", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "f33-wizard-tower", tw: 2, th: 3, scaleMul: 1.36 },
    ],
    commercial: [
      { slug: "f01-tavern", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "f06-bakery", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f03-blacksmith", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    residential: [
      { slug: "f02-cottage", tw: 2, th: 2, scaleMul: 1.12 },
      { slug: "f06-bakery", tw: 2, th: 2, scaleMul: 1.12 },
    ],
    industrial: [
      { slug: "f10-barn", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "f05-windmill", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "f08-watermill", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    plazaCenter: "f22-fountain",
    plazaCorner: "f23-market-stall",
    vehicles: ["f24-wagon"],
    parkProps: ["f25-well", "f21-flowers", "44-bush"],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree", "41-pine-tree", "f17-autumn-oak", "f18-blossom-tree"],
  },
  contemporary: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "09-office", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "06-apartment", tw: 2, th: 3, scaleMul: 1.36 },
    ],
    commercial: [
      { slug: "07-cafe", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "06-apartment", tw: 2, th: 3, scaleMul: 1.32 },
      { slug: "08-gas-station", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    residential: [
      { slug: "05-suburban", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    industrial: [
      { slug: "10-warehouse", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "08-gas-station", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "12-bus-stop",
    plazaCorner: null,
    vehicles: ["01-sedan", "02-pickup", "03-bus", "04-truck"],
    parkProps: ["15-bench", "44-bush"],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  scifi: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "07-comms-tower", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "09-mech-bay", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "10-landing-pad", tw: 3, th: 2, scaleMul: 1.55 },
    ],
    commercial: [
      { slug: "08-outpost", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "06-biodome", tw: 2, th: 2, scaleMul: 1.22 },
    ],
    residential: [
      { slug: "05-hab-dome", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "06-biodome", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    industrial: [
      { slug: "11-solar-array", tw: 2, th: 2, scaleMul: 1.16 },
      { slug: "09-mech-bay", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "18-cargo-pod", tw: 1, th: 1, scaleMul: 0.78 },
    ],
    plazaCenter: "12-shield-gen",
    plazaCorner: "16-holo-beacon",
    vehicles: ["02-rover", "03-hovercar", "04-hauler"],
    parkProps: ["15-crystals", "44-bush"],
    curbProp: "16-holo-beacon",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  historical: {
    allowMedievalWalls: true,
    allowPiers: true,
    downtown: [
      { slug: "05-clocktower", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "08-station", tw: 2, th: 2, scaleMul: 1.28 },
    ],
    commercial: [
      { slug: "06-townhouse", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "15-newsstand", tw: 1, th: 1, scaleMul: 0.78 },
    ],
    residential: [
      { slug: "06-townhouse", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    industrial: [
      { slug: "07-foundry", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "10-crane", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "05-clocktower",
    plazaCorner: "15-newsstand",
    vehicles: ["01-locomotive"],
    parkProps: ["44-bush", "43-rock-mossy"],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  postApoc: {
    allowMedievalWalls: true,
    allowPiers: false,
    downtown: [
      { slug: "05-bunker", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "12-watertower", tw: 2, th: 3, scaleMul: 1.32 },
    ],
    commercial: [
      { slug: "07-gas-ruin", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "09-container", tw: 2, th: 1, scaleMul: 1.0 },
    ],
    residential: [
      { slug: "10-tent", tw: 2, th: 1, scaleMul: 0.96 },
      { slug: "09-container", tw: 2, th: 1, scaleMul: 0.96 },
    ],
    industrial: [
      { slug: "08-overpass", tw: 2, th: 2, scaleMul: 1.25 },
      { slug: "14-radio-mast", tw: 1, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "13-barrel-fire",
    plazaCorner: "11-barricade",
    vehicles: ["03-bus"],
    parkProps: ["16-tires", "42-dead-tree", "43-rock-mossy"],
    curbProp: "17-rad-sign",
    trees: ["42-dead-tree", "40-oak-tree"],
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
};

function carveRoadLine(grid: TileCell[][], c1: number, r1: number, c2: number, r2: number): void {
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
 * Generates and renders a complete, cohesive, grid-aligned v2 pixel-art City map
 * with real urban design (auto-tiled road network, zoned blocks, strict road-frontage
 * buildings, vehicles on roads, genre-authentic civic plazas & parks).
 * Returns `false` if the target pixel atlas is still loading so caller can fall back.
 */
export function renderPixelCityMap(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  cityStyle: CityStyle,
  seed: string,
): boolean {
  const groundPat = createPixelGroundPattern(ctx, genre, 64);
  const probeRoad = getPixelAtlasTileCanvas(genre, "23-road-h", TILE);
  const probeWater = getPixelAtlasTileCanvas(genre, "11-water-deep", TILE);
  if (!groundPat || !probeRoad || !probeWater) return false;

  const rng = createTier3Rng(`pixel-city-v2:${seed}:${cityStyle}:${genre}`);
  const kit = GENRE_URBAN_KITS[genre];
  const grid = makeGrid();

  // 1. GEOGRAPHY (River / Coast / Hillside Elevation)
  let riverCol = -1;
  if (cityStyle === "river_port" || cityStyle === "canal_city" || cityStyle === "coastal_bay") {
    riverCol = cityStyle === "coastal_bay" ? COLS - 4 : Math.floor(COLS * (0.64 + (rng() - 0.5) * 0.14));
    const riverW = cityStyle === "coastal_bay" ? 4 : 3;
    for (let r = 0; r < ROWS; r++) {
      // Seamless 2-row overlap bend so water bank auto-tiles connect with zero step notches
      const shifted = r > 10 && cityStyle !== "coastal_bay";
      const shift = shifted ? 1 : 0;
      for (let dc = 0; dc < riverW; dc++) {
        const c = riverCol + shift + dc;
        if (inBounds(c, r)) grid[r][c].water = true;
      }
      if (r === 11 && cityStyle !== "coastal_bay") {
        // Overlap row: bridge the 1-col bend cleanly
        if (inBounds(riverCol, r)) grid[r][riverCol].water = true;
      }
    }
  } else if (cityStyle === "hillside") {
    for (let r = 2; r <= 8; r++) {
      for (let c = 8; c <= 21; c++) {
        grid[r][c].elev = 1;
      }
    }
  }

  // Determine fortification perimeter FIRST so roads maintain clean setback from parallel walls!
  const wantsWall =
    kit.allowMedievalWalls &&
    (cityStyle === "walled_radial" || cityStyle === "fortress" || (genre === "fantasy" && cityStyle === "river_port"));
  const wLeft = 2;
  const wRight = riverCol > 0 ? riverCol - 2 : COLS - 3;
  const wTop = 2;
  const wBot = ROWS - 3;

  // 2. REAL URBAN STREET NETWORK (Orthogonal avenues & secondary streets)
  const vRoads: number[] = [];
  const hRoads: number[] = [];

  if (cityStyle === "crossroads") {
    const mc = 14 + Math.floor((rng() - 0.5) * 4);
    const mr = 9 + Math.floor((rng() - 0.5) * 2);
    vRoads.push(mc);
    hRoads.push(mr);
    carveRoadLine(grid, mc, 0, mc, ROWS - 1);
    carveRoadLine(grid, 0, mr, COLS - 1, mr);
  } else {
    // 4-5 vertical streets + 3-4 horizontal avenues forming real city blocks (with strict wall setback!)
    const vCandidates = wantsWall ? [8, 14, 25] : [3, 9, 15, 21, 26];
    const hCandidates = wantsWall ? [6, 11] : [3, 8, 13, 17];
    for (const vc of vCandidates) {
      if (riverCol > 0 && Math.abs(vc - (riverCol + 1)) <= 2) continue;
      if (wantsWall && (Math.abs(vc - wLeft) <= 2 || Math.abs(vc - wRight) <= 2)) continue;
      vRoads.push(vc);
      carveRoadLine(grid, vc, 0, vc, ROWS - 1);
    }
    for (const hr of hCandidates) {
      if (wantsWall && (Math.abs(hr - wTop) <= 2 || Math.abs(hr - wBot) <= 2)) continue;
      hRoads.push(hr);
      carveRoadLine(grid, 0, hr, COLS - 1, hr);
    }
  }

  // 3. CENTRAL CIVIC PLAZA & DEDICATED GREEN PARK BLOCK
  const plazaC = vRoads[Math.min(1, vRoads.length - 1)] ?? 12;
  const plazaR = hRoads[Math.min(1, hRoads.length - 1)] ?? 8;
  // 3x3 civic square centered on main downtown intersection (only in fantasy/scifi/historical;
  // contemporary gets a real green city park block instead of a roundabout plaza!)
  if (genre !== "contemporary") {
    for (let dr = -1; dr <= 1; dr++) {
      for (let dc = -1; dc <= 1; dc++) {
        const nc = plazaC + dc;
        const nr = plazaR + dr;
        if (inBounds(nc, nr) && !grid[nr][nc].water) {
          grid[nr][nc].plaza = true;
          grid[nr][nc].occupied = true;
        }
      }
    }
  }

  // Designate 1 full block as a City Park (trees, benches, flowers, no buildings)
  const parkC0 = (vRoads[0] ?? 3) + 1;
  const parkC1 = (vRoads[1] ?? 9) - 1;
  const parkR0 = (hRoads[1] ?? 8) + 1;
  const parkR1 = (hRoads[2] ?? 13) - 1;
  if (parkC1 - parkC0 >= 2 && parkR1 - parkR0 >= 2) {
    for (let r = parkR0; r <= parkR1; r++) {
      for (let c = parkC0; c <= parkC1; c++) {
        if (!grid[r][c].water && !grid[r][c].road && !grid[r][c].plaza) {
          grid[r][c].park = true;
        }
      }
    }
  }

  // 4. FORTIFICATION WALLS (STRICTLY Fantasy / Historical / Post-Apoc walled styles ONLY!)
  if (wantsWall) {
    for (let c = wLeft; c <= wRight; c++) {
      if (!grid[wTop][c].water) grid[wTop][c].wall = true;
      if (!grid[wBot][c].water) grid[wBot][c].wall = true;
    }
    for (let r = wTop; r <= wBot; r++) {
      if (!grid[r][wLeft].water) grid[r][wLeft].wall = true;
      if (!grid[r][wRight].water) grid[r][wRight].wall = true;
    }
  }

  // 5. BASE RENDER PASS: CRISP PIXEL GROUND -> WATER -> CLIFFS -> ROADS & BRIDGES -> WALLS
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.fillStyle = groundPat;
  ctx.fillRect(0, 0, W, H);
  ctx.restore();

  renderAutoTiledWater(ctx, grid, genre);
  renderAutoTiledCliffs(ctx, grid, genre);
  renderAutoTiledRoadsAndBridges(ctx, grid, genre);
  renderAutoTiledWalls(ctx, grid, genre);

  // 6. GRAND HERO LANDMARK (At most ONE massive 3x3 Castle Keep inside Fantasy cities!)
  const sprites: PlacedSprite[] = [];
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  const uniquePlaced = new Set<string>();

  if (genre === "fantasy") {
    // Search inside the fortified core near downtown for a clean 3x3 keep lot fronting a street
    let keepPlaced = false;
    for (let r = wTop + 1; r < wBot - 3 && !keepPlaced; r++) {
      for (let c = wLeft + 1; c < wRight - 3 && !keepPlaced; c++) {
        if (!canPlaceFootprint(grid, c, r, 3, 3)) continue;
        if (!frontingRoadSide(grid, c, r, 3, 3)) continue;
        markFootprint(grid, c, r, 3, 3);
        sprites.push({
          genre: "fantasy",
          slug: "f09-keep",
          x: (c + 1.5) * TILE,
          y: (r + 1.65) * TILE,
          scaleMul: 2.15,
          layer: "building",
        });
        keepPlaced = true;
      }
    }
  }

  // 6b. ZONED, ROAD-FRONTAGE BUILDING PLACEMENT (ZERO OFF-ROAD FLOATING HOUSES!)
  for (let r = 1; r < ROWS - 2; r++) {
    for (let c = 1; c < COLS - 2; c++) {
      if (grid[r][c].occupied || grid[r][c].road || grid[r][c].water || grid[r][c].park || grid[r][c].wall) continue;

      // Determine urban zone by distance to downtown plaza & river
      const distCenter = Math.hypot(c - plazaC, r - plazaR);
      const nearRiver = riverCol > 0 && Math.abs(c - riverCol) <= 4;
      const pool =
        distCenter < 6.5
          ? kit.downtown.length > 0 && rng() < 0.55
            ? kit.downtown
            : kit.commercial
          : nearRiver && kit.industrial.length > 0 && rng() < 0.65
            ? kit.industrial
            : distCenter < 11 && rng() < 0.45
              ? kit.commercial
              : kit.residential;

      if (pool.length === 0) continue;
      let spec = pick(pool);
      // Limit unique fantasy wizard tower to at most 1 per city
      if (spec.slug === "f33-wizard-tower" && uniquePlaced.has("f33-wizard-tower")) {
        spec = kit.commercial[0] ?? spec;
      }
      if (spec.slug === "f33-wizard-tower") uniquePlaced.add("f33-wizard-tower");

      if (!canPlaceFootprint(grid, c, r, spec.tw, spec.th)) continue;
      // HARD URBAN DESIGN RULE: Every doorway MUST open directly onto a road or plaza!
      const roadSide = frontingRoadSide(grid, c, r, spec.tw, spec.th);
      if (!roadSide) continue;
      // On East/West vertical avenues, require a true East-facing `-e` sprite (or radially symmetric dome/tower)
      // so South-facing houses never sit sideways with their front door facing away from the road!
      const eastSlug = `${spec.slug}-e`;
      const hasEastVariant = getPixelAtlasTileCanvas(genre, eastSlug, 32) !== null;
      const isRadial =
        spec.slug === "05-hab-dome" ||
        spec.slug === "06-biodome" ||
        spec.slug === "10-landing-pad" ||
        spec.slug === "07-comms-tower" ||
        spec.slug === "f05-windmill" ||
        spec.slug === "f33-wizard-tower";
      if ((roadSide === "east" || roadSide === "west") && !hasEastVariant && !isRadial) {
        // Swap to a genre building that DOES have a true East/West rotated sprite if available
        const eastCandidate = [...kit.commercial, ...kit.residential, ...kit.industrial].find(
          (s) => s.tw <= spec.tw && s.th <= spec.th && getPixelAtlasTileCanvas(genre, `${s.slug}-e`, 32) !== null,
        );
        if (!eastCandidate) continue;
        spec = eastCandidate;
      }
      // Leave occasional landscaped yard/courtyard breathing room in residential neighborhoods
      if (pool === kit.residential && rng() < 0.14) continue;

      markFootprint(grid, c, r, spec.tw, spec.th);
      // Nudge East/West & South-facing buildings flush up to their fronting street curb!
      const curbNudgeX = roadSide === "east" ? TILE * 0.28 : roadSide === "west" ? -TILE * 0.28 : 0;
      const curbNudgeY = roadSide === "south" ? TILE * 0.10 : 0;
      const cx = (c + spec.tw * 0.5) * TILE + curbNudgeX;
      // Anchor tall 3-row hero buildings in their lower 2 rows so spires rise cleanly into their reserved north tile
      const cy = (spec.th >= 3 ? (r + spec.th - 1.15) * TILE : (r + spec.th * 0.5) * TILE) + curbNudgeY;
      const finalEastSlug = `${spec.slug}-e`;
      const useEastVariant =
        (roadSide === "east" || roadSide === "west") &&
        getPixelAtlasTileCanvas(genre, finalEastSlug, 32) !== null;
      const finalSlug = useEastVariant ? finalEastSlug : spec.slug;
      const finalFlipX = useEastVariant
        ? roadSide === "west"
        : buildingFlipForSide(roadSide, c, r);
      sprites.push({
        genre,
        slug: finalSlug,
        x: cx,
        y: cy,
        scaleMul: spec.scaleMul,
        flipX: finalFlipX,
        layer: "building",
      });
    }
  }

  // 7. CIVIC PLAZA FOCAL FEATURE (Fountain/Shield Gen/Clocktower — NEVER piled benches!)
  if (genre !== "contemporary" && inBounds(plazaC, plazaR) && !grid[plazaR][plazaC].water) {
    sprites.push({
      genre,
      slug: kit.plazaCenter,
      x: plazaC * TILE + TILE * 0.5,
      y: plazaR * TILE + TILE * 0.5,
      scaleMul: 1.05,
      layer: "prop",
    });
    if (kit.plazaCorner) {
      for (const [dc, dr] of [[-1, -1], [1, -1], [-1, 1], [1, 1]]) {
        const nc = plazaC + dc;
        const nr = plazaR + dr;
        if (inBounds(nc, nr) && grid[nr][nc].plaza) {
          sprites.push({
            genre,
            slug: kit.plazaCorner,
            x: nc * TILE + TILE * 0.5,
            y: nr * TILE + TILE * 0.5,
            scaleMul: 0.82,
            layer: "prop",
          });
        }
      }
    }
  }

  // 8. VEHICLES STRICTLY ON ROAD TILES (True scale!)
  if (kit.vehicles.length > 0) {
    let placedVehicles = 0;
    for (let r = 1; r < ROWS - 1 && placedVehicles < 9; r++) {
      for (let c = 1; c < COLS - 1 && placedVehicles < 9; c++) {
        const cell = grid[r][c];
        if (!cell.road || cell.water || cell.plaza || cell.wall) continue;
        const m = mask4(grid, c, r, (n) => n.road || n.plaza, false);
        // Only place vehicles on straight road segments (never blocking intersections)
        const isStraightH = m === (BIT_E | BIT_W);
        const isStraightV = m === (BIT_N | BIT_S);
        if (!isStraightH && !isStraightV) continue;
        if (rng() > 0.14) continue;
        const vSlug = pick(kit.vehicles);
        // Use TRUE 3D rotated upright vehicle sprites (rotRad = 0 always — zero sky-tilted 2D rotations!)
        const reverseDir = rng() < 0.5;
        const laneOffset = 3;
        const vx = c * TILE + TILE * 0.5 + (isStraightV ? (reverseDir ? -laneOffset : laneOffset) : 0);
        const vy = r * TILE + TILE * 0.5 + (isStraightH ? (reverseDir ? -laneOffset : laneOffset) : 0);
        const eastSlug = `${vSlug}-e`;
        const northSlug = `${vSlug}-n`;
        const hasEast = getPixelAtlasTileCanvas(genre, eastSlug, 32) !== null;
        const hasNorth = getPixelAtlasTileCanvas(genre, northSlug, 32) !== null;
        const finalVSlug = isStraightH
          ? (hasEast ? eastSlug : vSlug)
          : (reverseDir && hasNorth ? northSlug : vSlug);
        const finalFlipX = isStraightH ? reverseDir : false;
        sprites.push({
          genre,
          slug: finalVSlug,
          x: vx,
          y: vy,
          scaleMul: 0.62,
          rotRad: 0,
          flipX: finalFlipX,
          layer: "prop",
        });
        placedVehicles++;
      }
    }
  }

  // 9. PIERS & BOATS (Fantasy / Historical riverfronts ONLY — strictly perpendicular in water, never on walls!)
  if (kit.allowPiers && riverCol > 0) {
    for (const pr of [4, 9, 15]) {
      const bankC = riverCol - 1;
      const nearBridge =
        (inBounds(riverCol, pr) && grid[pr][riverCol].road) ||
        (inBounds(riverCol, pr - 1) && grid[pr - 1][riverCol].road) ||
        (inBounds(riverCol, pr + 1) && grid[pr + 1][riverCol].road);
      if (
        !nearBridge &&
        inBounds(riverCol, pr) &&
        grid[pr][riverCol].water &&
        inBounds(bankC, pr) &&
        !grid[pr][bankC].wall
      ) {
        sprites.push({
          genre: "fantasy",
          slug: "f31-pier-ew",
          x: riverCol * TILE + TILE * 0.72,
          y: pr * TILE + TILE * 0.5,
          scaleMul: 0.92,
          layer: "prop",
        });
      }
    }
  }

  // 10. CITY PARK TREES, BENCHES & GREENBELT LANDSCAPING (STRICT CLEARANCE — ZERO TREES ON WALLS/ROADS/STALLS!)
  const hasTreeClearance = (tc: number, tr: number): boolean => {
    for (let dr = -1; dr <= 1; dr++) {
      for (let dc = -1; dc <= 1; dc++) {
        const nc = tc + dc;
        const nr = tr + dr;
        if (!inBounds(nc, nr)) continue;
        const n = grid[nr][nc];
        if (n.wall || n.plaza) return false;
        if (dc === 0 && dr !== 0 && (n.road || n.occupied)) return false;
      }
    }
    return true;
  };

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (cell.water || cell.road || cell.plaza || cell.wall || cell.occupied) continue;

      if (cell.park) {
        if (c === Math.floor((parkC0 + parkC1) * 0.5) && r === Math.floor((parkR0 + parkR1) * 0.5) && kit.parkProps.length > 0) {
          sprites.push({
            genre,
            slug: kit.parkProps[0],
            x: c * TILE + TILE * 0.5,
            y: r * TILE + TILE * 0.5,
            scaleMul: 0.72,
            layer: "prop",
          });
        } else if (hasTreeClearance(c, r) && rng() < 0.34) {
          sprites.push({
            genre,
            slug: pick(kit.trees),
            x: c * TILE + TILE * 0.5,
            y: r * TILE + TILE * 0.5,
            scaleMul: 0.78 + rng() * 0.12,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
      } else if (hasTreeClearance(c, r) && rng() < 0.2) {
        // Greenbelt trees & bushes in remaining open yard/meadow tiles (strictly clear of walls/roads!)
        const isTree = rng() < 0.7;
        sprites.push({
          genre,
          slug: isTree ? pick(kit.trees) : "44-bush",
          x: c * TILE + TILE * 0.5,
          y: r * TILE + TILE * 0.5,
          scaleMul: isTree ? 0.76 + rng() * 0.12 : 0.6,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      }
    }
  }

  // 11. PAINTER'S Y-SORTED RENDERING
  sprites.sort((a, b) => a.y - b.y);
  for (const sp of sprites) {
    drawTrueScaleSprite(ctx, sp.genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }
  return true;
}

/**
 * Generates and renders a cohesive, grid-aligned v2 pixel-art Environment map
 * with natural auto-tiled rivers, cliff plateaus + flush stairs, winding footpaths,
 * ecological woodland groves, and a genre-appropriate clearing landmark.
 */
export function renderPixelEnvironmentMap(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  style: EnvironmentStyle,
  seed: string,
): boolean {
  // Let subterranean caverns use the specialized cavern SDF renderer
  if (style === "crystal_grotto" || style === "mine_network") return false;

  const groundPat = createPixelGroundPattern(ctx, genre, 64);
  const probeWater = getPixelAtlasTileCanvas(genre, "11-water-deep", TILE);
  const probeRoad = getPixelAtlasTileCanvas(genre, "23-road-h", TILE);
  if (!groundPat || !probeWater || !probeRoad) return false;

  const rng = createTier3Rng(`pixel-env-v2:${seed}:${style}:${genre}`);
  const grid = makeGrid();

  // 1. NATURAL MEANDERING GRID-ALIGNED RIVER (2-3 tiles wide, seamless overlap bends)
  if (style !== "desert_oasis") {
    let rc = Math.floor(COLS * (0.28 + rng() * 0.16));
    const riverW = style === "coastline" ? 3 : 2;
    for (let r = 0; r < ROWS; r++) {
      const prevRc = rc;
      if (r === 6 || r === 12) rc = Math.max(4, Math.min(COLS - 8, rc + (rng() < 0.5 ? 1 : -1)));
      const minC = Math.min(prevRc, rc);
      const maxC = Math.max(prevRc, rc) + riverW - 1;
      for (let c = minC; c <= maxC; c++) {
        if (inBounds(c, r)) grid[r][c].water = true;
      }
    }
  }

  // 2. OPTIONAL RAISED CLIFF PLATEAU (mountain_pass / forest_glade)
  const hasPlateau = style === "mountain_pass" || (style === "forest_glade" && rng() < 0.65);
  if (hasPlateau) {
    for (let r = 1; r <= 6; r++) {
      for (let c = 17; c <= COLS - 2; c++) {
        if (!grid[r][c].water) grid[r][c].elev = 1;
      }
    }
  }

  // 3. WINDING FOOTPATH WITH FLUSH BRIDGE & CLIFF STAIRS
  const bridgeRow = 9 + Math.floor((rng() - 0.5) * 3);
  const pathTurnC = 19 + Math.floor((rng() - 0.5) * 3);
  carveRoadLine(grid, 0, bridgeRow, pathTurnC, bridgeRow);
  carveRoadLine(grid, pathTurnC, bridgeRow, pathTurnC, 0);
  if (rng() < 0.65) {
    carveRoadLine(grid, pathTurnC, bridgeRow, COLS - 1, bridgeRow + 3);
  }

  // 4. BASE PIXEL GROUND -> WATER -> CLIFFS & STAIRS -> PATHS & BRIDGES
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.fillStyle = groundPat;
  ctx.fillRect(0, 0, W, H);
  ctx.restore();

  renderAutoTiledWater(ctx, grid, genre);
  renderAutoTiledCliffs(ctx, grid, genre);
  renderAutoTiledRoadsAndBridges(ctx, grid, genre);

  // 5. FOCAL CLEARING LANDMARK
  const sprites: PlacedSprite[] = [];
  const clearC = 22;
  const clearR = 13;
  if (inBounds(clearC, clearR) && !grid[clearR][clearC].water) {
    const landmarkSlug =
      genre === "scifi"
        ? "08-outpost"
        : genre === "postApoc"
          ? "05-bunker"
          : genre === "contemporary"
            ? "05-suburban"
            : style === "battlefield"
              ? "f27-ruined-arch"
              : "f37-camp";
    markFootprint(grid, clearC - 1, clearR - 1, 3, 3);
    sprites.push({
      genre: landmarkSlug.startsWith("f") ? "fantasy" : genre,
      slug: landmarkSlug,
      x: clearC * TILE + TILE * 0.5,
      y: clearR * TILE + TILE * 0.5,
      scaleMul: 1.35,
      layer: "building",
    });
  }

  // 6. ECOLOGICAL WOODLAND CLUSTERS, ROCKS, BUSHES & WILDFLOWERS (True Scale!)
  const treePool: readonly string[] =
    genre === "postApoc" || style === "battlefield"
      ? ["42-dead-tree", "40-oak-tree"]
      : genre === "fantasy"
        ? ["40-oak-tree", "41-pine-tree", "f17-autumn-oak", "f19-willow-tree", "f18-blossom-tree"]
        : ["40-oak-tree", "41-pine-tree"];

  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  const groveCenters: Array<[number, number]> = [
    [4, 3],
    [5, 14],
    [15, 4],
    [25, 4],
    [26, 15],
  ];

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (cell.water || cell.road || cell.occupied) continue;
      // Don't place trees on cliff wall edges
      if (cell.elev > 0 && mask4(grid, c, r, (n) => n.elev > 0, true) !== 15) continue;

      const nearGrove = groveCenters.some(([gc, gr]) => Math.hypot(c - gc, r - gr) < 4.5);
      const roll = rng();

      if (nearGrove && roll < 0.42) {
        const slug = pick(treePool);
        sprites.push({
          genre: slug.startsWith("f") ? "fantasy" : genre,
          slug,
          x: c * TILE + TILE * (0.3 + rng() * 0.4),
          y: r * TILE + TILE * (0.3 + rng() * 0.4),
          scaleMul: 1.0 + rng() * 0.25,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      } else if (roll < 0.14) {
        const propSlug = roll < 0.05 ? "43-rock-mossy" : roll < 0.10 ? "44-bush" : genre === "fantasy" ? "f21-flowers" : "44-bush";
        sprites.push({
          genre: propSlug.startsWith("f") ? "fantasy" : genre,
          slug: propSlug,
          x: c * TILE + TILE * (0.3 + rng() * 0.4),
          y: r * TILE + TILE * (0.3 + rng() * 0.4),
          scaleMul: propSlug === "f21-flowers" ? 0.55 : 0.72,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      }
    }
  }

  sprites.sort((a, b) => a.y - b.y);
  for (const sp of sprites) {
    drawTrueScaleSprite(ctx, sp.genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }
  return true;
}

export { SPRITE_SCALE };
