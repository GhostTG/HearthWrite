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
  drawBuildingTransitionDecals,
  drawCrispPixelRoadTile,
  drawPixelAtlasSprite,
  getPixelAtlasTileCanvas,
  quantizeCompassDir,
  type PixelAtlasCompassDir,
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
  facingDir?: PixelAtlasCompassDir;
};

const COMPASS_TO_RAD: Record<PixelAtlasCompassDir, number> = {
  s: 0,
  se: Math.PI * 0.25,
  e: Math.PI * 0.5,
  ne: Math.PI * 0.75,
  n: Math.PI,
  nw: Math.PI * 1.25,
  w: Math.PI * 1.5,
  sw: Math.PI * 1.75,
};

function hasAtlasSprite(genre: PixelAtlasGenre, slug: string): boolean {
  return getPixelAtlasTileCanvas(genre, slug, 16) !== null;
}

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

      // Embed cliff stairs ONLY where a road crosses perpendicularly across the cliff edge
      // (never turn a road running parallel along a cliff border into a row of battlements!)
      if (grid[r][c].road) {
        const roadN = inBounds(c, r - 1) && grid[r - 1][c].road;
        const roadS = inBounds(c, r + 1) && grid[r + 1][c].road;
        const roadE = inBounds(c + 1, r) && grid[r][c + 1].road;
        const roadW = inBounds(c - 1, r) && grid[r][c - 1].road;
        const crossesNS = ((!hasS && roadS) || (!hasN && roadN)) && (roadN && roadS);
        const crossesEW = ((!hasE && roadE) || (!hasW && roadW)) && (roadE && roadW);
        if (crossesNS && !crossesEW) {
          drawGridTile(ctx, genre, "09-cliff-stair-ns", c, r);
          continue;
        }
        if (crossesEW && !crossesNS) {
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
        const hasN = (m & BIT_N) !== 0;
        const hasS = (m & BIT_S) !== 0;
        const vertCross = hasN && hasS;
        const horizCross = hasE && hasW;
        const horiz = horizCross ? true : vertCross ? false : hasE || hasW;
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

type RoadFrontage = { hasS: boolean; hasE: boolean; hasW: boolean; hasN: boolean };

/** Checks which cardinal sides of a building lot border a road or plaza tile. */
function frontingRoadMask(grid: TileCell[][], c: number, r: number, w: number, h: number): RoadFrontage {
  let hasS = false;
  let hasE = false;
  let hasW = false;
  let hasN = false;
  for (let dc = 0; dc < w; dc++) {
    if (inBounds(c + dc, r + h) && (grid[r + h][c + dc].road || grid[r + h][c + dc].plaza)) hasS = true;
    if (inBounds(c + dc, r - 1) && (grid[r - 1][c + dc].road || grid[r - 1][c + dc].plaza)) hasN = true;
  }
  for (let dr = 0; dr < h; dr++) {
    if (inBounds(c + w, r + dr) && (grid[r + dr][c + w].road || grid[r + dr][c + w].plaza)) hasE = true;
    if (inBounds(c - 1, r + dr) && (grid[r + dr][c - 1].road || grid[r + dr][c - 1].plaza)) hasW = true;
  }
  return { hasS, hasE, hasW, hasN };
}

const RADIAL_BUILDING_SLUGS = new Set([
  "05-hab-dome",
  "06-biodome",
  "10-landing-pad",
  "07-comms-tower",
  "f05-windmill",
  "f33-wizard-tower",
  "s22-fusion-reactor",
  "s73-landing-pad",
  "h32-observatory",
  "h33-water-tower",
  "p25-water-tower",
]);

function buildingSupportsDir(genre: PixelAtlasGenre, slug: string, dir: PixelAtlasCompassDir): boolean {
  if (dir === "s" || RADIAL_BUILDING_SLUGS.has(slug)) return true;
  if (hasAtlasSprite(genre, `${slug}-${dir}`)) return true;
  if (dir === "w" && hasAtlasSprite(genre, `${slug}-e`)) return true;
  return false;
}

/**
 * Picks the street-facing 8-way compass direction for a building lot.
 * Supports corner diagonals (`se`/`sw`/`ne`/`nw`) when true 8-way sprites exist,
 * and North frontage when true `-n` sprites exist so doorways always open onto streets.
 */
function pickFrontingCompassDir(
  frontage: RoadFrontage,
  genre: PixelAtlasGenre,
  slug: string,
  rng: () => number,
): PixelAtlasCompassDir | null {
  const { hasS, hasE, hasW, hasN } = frontage;
  if (!hasS && !hasE && !hasW && !hasN) return null;
  if (hasS && hasE && hasAtlasSprite(genre, `${slug}-se`) && rng() < 0.42) return "se";
  if (hasS && hasW && hasAtlasSprite(genre, `${slug}-sw`) && rng() < 0.42) return "sw";
  if (hasN && hasE && hasAtlasSprite(genre, `${slug}-ne`) && rng() < 0.42) return "ne";
  if (hasN && hasW && hasAtlasSprite(genre, `${slug}-nw`) && rng() < 0.42) return "nw";
  if (hasS) return "s";
  if (hasE) return "e";
  if (hasW) return "w";
  if (hasN) return "n";
  return null;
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

  const rng = createTier3Rng(`pixel-city-v3:${seed}:${cityStyle}:${genre}`);
  // Warm up RNG so neighboring seeds diverge dramatically right away
  for (let i = 0; i < 8; i++) rng();
  const kit = GENRE_URBAN_KITS[genre];
  const grid = makeGrid();

  // 1. SEED-DRIVEN MACRO GEOGRAPHY (6 distinct water & terrain topologies!)
  let riverCol = -1;
  let riverRow = -1;
  let waterLayout: "none" | "vert_east" | "vert_west" | "horiz" | "l_bend" | "coast_east" | "coast_west" | "coast_south" | "twin_canal" = "none";

  if (cityStyle === "coastal_bay") {
    const roll = rng();
    waterLayout = roll < 0.36 ? "coast_east" : roll < 0.72 ? "coast_west" : "coast_south";
  } else if (cityStyle === "canal_city") {
    waterLayout = rng() < 0.55 ? "twin_canal" : "l_bend";
  } else if (cityStyle === "river_port") {
    const roll = rng();
    waterLayout = roll < 0.28 ? "vert_east" : roll < 0.56 ? "vert_west" : roll < 0.80 ? "horiz" : "l_bend";
  } else if (cityStyle !== "hillside" && rng() < 0.32) {
    // Even planned_grid / walled_radial / crossroads occasionally feature a scenic river or canal!
    const roll = rng();
    waterLayout = roll < 0.4 ? "vert_east" : roll < 0.75 ? "vert_west" : "horiz";
  }

  const carveVerticalRiver = (startC: number, width: number, bendRow: number, bendDir: number) => {
    for (let r = 0; r < ROWS; r++) {
      const shift = r > bendRow ? bendDir : 0;
      for (let dc = 0; dc < width; dc++) {
        const c = startC + shift + dc;
        if (inBounds(c, r)) grid[r][c].water = true;
      }
      if (r === bendRow + 1 && bendDir !== 0) {
        const bridgeC = bendDir > 0 ? startC : startC + width - 1;
        if (inBounds(bridgeC, r)) grid[r][bridgeC].water = true;
      }
    }
  };

  const carveHorizontalRiver = (startR: number, height: number, bendCol: number, bendDir: number) => {
    for (let c = 0; c < COLS; c++) {
      const shift = c > bendCol ? bendDir : 0;
      for (let dr = 0; dr < height; dr++) {
        const r = startR + shift + dr;
        if (inBounds(c, r)) grid[r][c].water = true;
      }
      if (c === bendCol + 1 && bendDir !== 0) {
        const bridgeR = bendDir > 0 ? startR : startR + height - 1;
        if (inBounds(c, bridgeR)) grid[bridgeR][c].water = true;
      }
    }
  };

  if (waterLayout === "vert_east") {
    riverCol = 18 + Math.floor(rng() * 5); // cols 18..22
    const rw = rng() < 0.5 ? 2 : 3;
    const bendR = 6 + Math.floor(rng() * 7);
    const bendD = rng() < 0.5 ? 1 : -1;
    carveVerticalRiver(riverCol, rw, bendR, bendD);
  } else if (waterLayout === "vert_west") {
    riverCol = 5 + Math.floor(rng() * 5); // cols 5..9
    const rw = rng() < 0.5 ? 2 : 3;
    const bendR = 6 + Math.floor(rng() * 7);
    const bendD = rng() < 0.5 ? 1 : -1;
    carveVerticalRiver(riverCol, rw, bendR, bendD);
  } else if (waterLayout === "horiz") {
    riverRow = rng() < 0.5 ? 4 + Math.floor(rng() * 3) : 11 + Math.floor(rng() * 3);
    const rh = rng() < 0.5 ? 2 : 3;
    const bendC = 9 + Math.floor(rng() * 11);
    const bendD = rng() < 0.5 ? 1 : -1;
    carveHorizontalRiver(riverRow, rh, bendC, bendD);
  } else if (waterLayout === "l_bend") {
    const fromRight = rng() < 0.5;
    riverCol = fromRight ? 18 + Math.floor(rng() * 4) : 7 + Math.floor(rng() * 4);
    riverRow = 8 + Math.floor(rng() * 4);
    for (let r = 0; r <= riverRow + 1; r++) {
      for (let dc = 0; dc < 2; dc++) if (inBounds(riverCol + dc, r)) grid[r][riverCol + dc].water = true;
    }
    const cStart = fromRight ? riverCol : 0;
    const cEnd = fromRight ? COLS - 1 : riverCol + 1;
    for (let c = cStart; c <= cEnd; c++) {
      for (let dr = 0; dr < 2; dr++) if (inBounds(c, riverRow + dr)) grid[riverRow + dr][c].water = true;
    }
  } else if (waterLayout === "coast_east") {
    riverCol = COLS - 5;
    for (let r = 0; r < ROWS; r++) {
      const bayInset = r > 4 && r < 14 ? 1 : 0;
      for (let c = COLS - 4 - bayInset; c < COLS; c++) grid[r][c].water = true;
    }
  } else if (waterLayout === "coast_west") {
    riverCol = 0;
    for (let r = 0; r < ROWS; r++) {
      const bayInset = r > 4 && r < 14 ? 1 : 0;
      for (let c = 0; c < 4 + bayInset; c++) grid[r][c].water = true;
    }
  } else if (waterLayout === "coast_south") {
    riverRow = ROWS - 4;
    for (let c = 0; c < COLS; c++) {
      const bayInset = c > 6 && c < 22 ? 1 : 0;
      for (let r = ROWS - 3 - bayInset; r < ROWS; r++) grid[r][c].water = true;
    }
  } else if (waterLayout === "twin_canal") {
    const c1 = 8 + Math.floor(rng() * 3);
    const c2 = 19 + Math.floor(rng() * 3);
    riverCol = c2;
    carveVerticalRiver(c1, 2, 99, 0);
    carveVerticalRiver(c2, 2, 99, 0);
  } else if (cityStyle === "hillside") {
    const hillMode = Math.floor(rng() * 3);
    const r0 = hillMode === 0 ? 1 : hillMode === 1 ? 5 : 2;
    const r1 = hillMode === 0 ? 7 : hillMode === 1 ? 12 : 8;
    const c0 = hillMode === 0 ? 6 + Math.floor(rng() * 4) : hillMode === 1 ? 9 : 14;
    const c1 = Math.min(COLS - 2, c0 + 12);
    for (let r = r0; r <= r1; r++) {
      for (let c = c0; c <= c1; c++) grid[r][c].elev = 1;
    }
  }

  // Determine fortification perimeter FIRST (adapts cleanly to whichever bank holds the main town!)
  const wantsWall =
    kit.allowMedievalWalls &&
    (cityStyle === "walled_radial" || cityStyle === "fortress" || (genre === "fantasy" && cityStyle === "river_port" && rng() < 0.72));
  let wLeft = 2;
  let wRight = COLS - 3;
  let wTop = 2;
  let wBot = ROWS - 3;
  if (wantsWall) {
    if (waterLayout === "vert_east" || waterLayout === "coast_east") {
      wLeft = 2 + Math.floor(rng() * 2);
      wRight = Math.max(wLeft + 10, riverCol - 2);
    } else if (waterLayout === "vert_west" || waterLayout === "coast_west") {
      wLeft = Math.min(COLS - 13, (riverCol > 0 ? riverCol + 4 : 6));
      wRight = COLS - 3;
    } else if (waterLayout === "horiz" && riverRow >= 10) {
      wTop = 1;
      wBot = Math.max(wTop + 7, riverRow - 2);
    } else if (waterLayout === "horiz" && riverRow < 10) {
      wTop = Math.min(ROWS - 9, riverRow + 4);
      wBot = ROWS - 2;
    } else if (waterLayout === "coast_south") {
      wTop = 2;
      wBot = Math.max(wTop + 8, riverRow - 2);
    }
  }

  // 2. SEED-VARIED URBAN STREET NETWORK (Dynamic block widths & setbacks!)
  const vRoads: number[] = [];
  const hRoads: number[] = [];

  if (cityStyle === "crossroads") {
    const mc = 11 + Math.floor(rng() * 8);
    const mr = 7 + Math.floor(rng() * 5);
    vRoads.push(mc);
    hRoads.push(mr);
    carveRoadLine(grid, mc, 0, mc, ROWS - 1);
    carveRoadLine(grid, 0, mr, COLS - 1, mr);
  } else {
    // Generate vertical avenues with seed-varied start & 5..7 tile block widths
    let vc = 2 + Math.floor(rng() * 3);
    while (vc < COLS - 2) {
      const hitsVertWater =
        (waterLayout === "vert_east" || waterLayout === "vert_west" || waterLayout === "twin_canal" || waterLayout === "l_bend") &&
        Math.abs(vc - (riverCol + 1)) <= 2;
      const hitsCoast =
        (waterLayout === "coast_east" && vc >= COLS - 6) ||
        (waterLayout === "coast_west" && vc <= 5);
      const hitsWall = wantsWall && (Math.abs(vc - wLeft) <= 2 || Math.abs(vc - wRight) <= 2);
      if (!hitsVertWater && !hitsCoast && !hitsWall) {
        vRoads.push(vc);
        carveRoadLine(grid, vc, 0, vc, ROWS - 1);
      }
      vc += 5 + Math.floor(rng() * 3); // 5, 6, or 7 tile blocks!
    }
    if (vRoads.length === 0) {
      vRoads.push(14);
      carveRoadLine(grid, 14, 0, 14, ROWS - 1);
    }

    // Generate horizontal avenues with seed-varied start & 4..6 tile block heights
    let hr = 2 + Math.floor(rng() * 3);
    while (hr < ROWS - 2) {
      const hitsHorizWater =
        (waterLayout === "horiz" || waterLayout === "l_bend") &&
        riverRow > 0 &&
        Math.abs(hr - (riverRow + 1)) <= 2;
      const hitsCoastS = waterLayout === "coast_south" && hr >= ROWS - 5;
      const hitsWall = wantsWall && (Math.abs(hr - wTop) <= 2 || Math.abs(hr - wBot) <= 2);
      if (!hitsHorizWater && !hitsCoastS && !hitsWall) {
        hRoads.push(hr);
        carveRoadLine(grid, 0, hr, COLS - 1, hr);
      }
      hr += 4 + Math.floor(rng() * 3); // 4, 5, or 6 tile blocks!
    }
    if (hRoads.length === 0) {
      hRoads.push(9);
      carveRoadLine(grid, 0, 9, COLS - 1, 9);
    }
  }

  // 3. SEED-VARIED CIVIC PLAZA & GREEN PARK BLOCK
  const validIntersections: Array<[number, number]> = [];
  for (const vc of vRoads) {
    for (const hr of hRoads) {
      if (!grid[hr][vc].water && vc >= 4 && vc <= COLS - 5 && hr >= 3 && hr <= ROWS - 4) {
        validIntersections.push([vc, hr]);
      }
    }
  }
  const [plazaC, plazaR] =
    validIntersections.length > 0
      ? validIntersections[Math.floor(rng() * validIntersections.length)]
      : [vRoads[0] ?? 12, hRoads[0] ?? 8];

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

  // Pick a random interior block (not containing the plaza) as a City Park!
  const parkCandidates: Array<[number, number, number, number]> = [];
  for (let vi = 0; vi < vRoads.length - 1; vi++) {
    for (let hi = 0; hi < hRoads.length - 1; hi++) {
      const c0 = vRoads[vi] + 1;
      const c1 = vRoads[vi + 1] - 1;
      const r0 = hRoads[hi] + 1;
      const r1 = hRoads[hi + 1] - 1;
      if (c1 - c0 >= 2 && r1 - r0 >= 2) {
        parkCandidates.push([c0, c1, r0, r1]);
      }
    }
  }
  let parkC0 = -1, parkC1 = -1, parkR0 = -1, parkR1 = -1;
  if (parkCandidates.length > 0) {
    [parkC0, parkC1, parkR0, parkR1] = parkCandidates[Math.floor(rng() * parkCandidates.length)];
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
        const keepFront = frontingRoadMask(grid, c, r, 3, 3);
        const keepDir = pickFrontingCompassDir(keepFront, "fantasy", "f09-keep", rng);
        if (!keepDir || !buildingSupportsDir("fantasy", "f09-keep", keepDir)) continue;
        markFootprint(grid, c, r, 3, 3);
        const keepLegacyWest =
          keepDir === "w" && !hasAtlasSprite("fantasy", "f09-keep-w") && hasAtlasSprite("fantasy", "f09-keep-e");
        sprites.push({
          genre: "fantasy",
          slug: keepLegacyWest ? "f09-keep-e" : "f09-keep",
          x: (c + 1.5) * TILE,
          y: (r + 1.65) * TILE,
          scaleMul: 2.15,
          rotRad: keepLegacyWest ? 0 : COMPASS_TO_RAD[keepDir],
          flipX: keepLegacyWest,
          facingDir: keepDir,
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
      const frontage = frontingRoadMask(grid, c, r, spec.tw, spec.th);
      const facingDir = pickFrontingCompassDir(frontage, genre, spec.slug, rng);
      if (!facingDir) continue;
      // Require true directional sprite for E/W/N/diagonal frontage so doorways always face the street!
      if (!buildingSupportsDir(genre, spec.slug, facingDir)) {
        const dirCandidate = [...pool, ...kit.commercial, ...kit.residential, ...kit.industrial].find(
          (s) => s.tw <= spec.tw && s.th <= spec.th && buildingSupportsDir(genre, s.slug, facingDir),
        );
        if (!dirCandidate) continue;
        spec = dirCandidate;
      }
      // Leave occasional landscaped yard/courtyard breathing room in residential neighborhoods
      if (pool === kit.residential && rng() < 0.14) continue;

      markFootprint(grid, c, r, spec.tw, spec.th);
      // Nudge buildings flush up to their fronting street curb!
      const curbNudgeX =
        facingDir === "e"
          ? TILE * 0.28
          : facingDir === "w"
            ? -TILE * 0.28
            : facingDir === "se" || facingDir === "ne"
              ? TILE * 0.16
              : facingDir === "sw" || facingDir === "nw"
                ? -TILE * 0.16
                : 0;
      const curbNudgeY =
        facingDir === "s"
          ? TILE * 0.10
          : facingDir === "n"
            ? -TILE * 0.10
            : facingDir === "se" || facingDir === "sw"
              ? TILE * 0.08
              : facingDir === "ne" || facingDir === "nw"
                ? -TILE * 0.08
                : 0;
      const cx = (c + spec.tw * 0.5) * TILE + curbNudgeX;
      // Anchor tall 3-row hero buildings in their lower 2 rows so spires rise cleanly into their reserved north tile
      const cy = (spec.th >= 3 ? (r + spec.th - 1.15) * TILE : (r + spec.th * 0.5) * TILE) + curbNudgeY;
      // Prefer true 3D directional sprites (zero mirrored sun shadows); mirror -e only for legacy West-facing packs lacking -w
      const useLegacyWestMirror =
        facingDir === "w" && !hasAtlasSprite(genre, `${spec.slug}-w`) && hasAtlasSprite(genre, `${spec.slug}-e`);
      const finalSlug = useLegacyWestMirror ? `${spec.slug}-e` : spec.slug;
      const finalRotRad = useLegacyWestMirror ? 0 : COMPASS_TO_RAD[facingDir];
      const finalFlipX = useLegacyWestMirror;
      sprites.push({
        genre,
        slug: finalSlug,
        x: cx,
        y: cy,
        scaleMul: spec.scaleMul,
        rotRad: finalRotRad,
        flipX: finalFlipX,
        facingDir,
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
        const hasEast = hasAtlasSprite(genre, `${vSlug}-e`);
        const hasWest = hasAtlasSprite(genre, `${vSlug}-w`);
        const hasNorth = hasAtlasSprite(genre, `${vSlug}-n`);
        let finalVSlug = vSlug;
        let finalVRot = 0;
        let finalFlipX = false;
        if (isStraightH) {
          if (reverseDir && hasWest) {
            finalVRot = COMPASS_TO_RAD.w;
          } else if (!reverseDir && hasEast) {
            finalVRot = COMPASS_TO_RAD.e;
          } else {
            finalVSlug = hasEast ? `${vSlug}-e` : vSlug;
            finalFlipX = reverseDir;
          }
        } else if (reverseDir && hasNorth) {
          finalVRot = COMPASS_TO_RAD.n;
        }
        sprites.push({
          genre,
          slug: finalVSlug,
          x: vx,
          y: vy,
          scaleMul: 0.62,
          rotRad: finalVRot,
          flipX: finalFlipX,
          layer: "prop",
        });
        placedVehicles++;
      }
    }
  }

  // 9. PIERS & BOATS (Auto-detects any open West, East, or North waterfront bank — never on walls or bridges!)
  if (kit.allowPiers && waterLayout !== "none") {
    let piersPlaced = 0;
    for (let r = 3; r < ROWS - 3 && piersPlaced < 3; r += 3) {
      for (let c = 1; c < COLS - 1 && piersPlaced < 3; c++) {
        if (!grid[r][c].water || grid[r][c].road) continue;
        const nearBridge =
          (inBounds(c, r - 1) && grid[r - 1][c].road) ||
          (inBounds(c, r + 1) && grid[r + 1][c].road) ||
          (inBounds(c - 1, r) && grid[r][c - 1].road) ||
          (inBounds(c + 1, r) && grid[r][c + 1].road);
        if (nearBridge) continue;
        // West bank -> pier extends East into water
        if (!grid[r][c - 1].water && !grid[r][c - 1].wall && inBounds(c + 1, r) && grid[r][c + 1].water) {
          if (rng() < 0.45) {
            sprites.push({
              genre: "fantasy",
              slug: "f31-pier-ew",
              x: c * TILE + TILE * 0.72,
              y: r * TILE + TILE * 0.5,
              scaleMul: 0.92,
              flipX: false,
              layer: "prop",
            });
            piersPlaced++;
          }
        } else if (!grid[r][c + 1].water && !grid[r][c + 1].wall && inBounds(c - 1, r) && grid[r][c - 1].water) {
          // East bank -> pier extends West into water
          if (rng() < 0.45) {
            sprites.push({
              genre: "fantasy",
              slug: "f31-pier-ew",
              x: c * TILE + TILE * 0.28,
              y: r * TILE + TILE * 0.5,
              scaleMul: 0.92,
              flipX: true,
              layer: "prop",
            });
            piersPlaced++;
          }
        }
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

  // 10b. GROUND & DOORSTEP TRANSITION DECALS (strictly underneath all buildings & props!)
  if (genre !== "contemporary" && inBounds(plazaC, plazaR) && !grid[plazaR][plazaC].water) {
    drawPixelAtlasSprite(
      ctx,
      genre,
      "dec-plaza-ring-lg",
      plazaC * TILE + TILE * 0.5,
      plazaR * TILE + TILE * 0.5,
      TILE * 2.25,
      0,
    );
  }
  for (const sp of sprites) {
    if (sp.layer === "building") {
      drawBuildingTransitionDecals(
        ctx,
        sp.genre,
        sp.x,
        sp.y,
        TILE * 1.35 * sp.scaleMul,
        sp.facingDir ?? quantizeCompassDir(sp.rotRad ?? 0),
      );
    }
  }

  // 11. PAINTER'S Y-SORTED RENDERING
  sprites.sort((a, b) => a.y - b.y);
  for (const sp of sprites) {
    drawTrueScaleSprite(ctx, sp.genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }
  return true;
}

type EnvBiomePalette = {
  primaryTrees: readonly string[];
  accentTrees: readonly string[];
  edgeUndergrowth: readonly string[];
  meadowClusters: readonly string[];
  riparianProps: readonly string[];
  landmarks: readonly string[];
  trailBase: string;
  trailAlt: string;
  trailEdge: string;
  trailPebble: string;
  canopyShade: string;
};

const FOREST_SUB_BIOMES: readonly EnvBiomePalette[] = [
  {
    // Emerald Oak Woods (classic RPG woodland: oaks + subtle birch accents)
    primaryTrees: ["n55-oak-grove", "n01-ancient-oak", "40-oak-tree"],
    accentTrees: ["n02-birch-grove", "n58-birch-thicket"],
    edgeUndergrowth: ["n19-fern-cluster", "n63-woodland-thicket", "n29-fallen-mossy-log", "44-bush"],
    meadowClusters: ["n22-wildflower-meadow", "n34-prairie-grass", "n65-meadow-shrub-flowers"],
    riparianProps: ["n66-riverside-reeds-shrubs", "n19-fern-cluster", "43-rock-mossy"],
    landmarks: ["n50-ranger-tent", "n44-standing-stones", "n52-trailhead-shrine", "f27-ruined-arch", "f35-stone-circle"],
    trailBase: "#a88d65",
    trailAlt: "#9a7f58",
    trailEdge: "#7a6443",
    trailPebble: "#bfa67e",
    canopyShade: "rgba(18, 42, 22, 0.24)",
  },
  {
    // Deep Pine Timberland (evergreen conifers + mossy boulders)
    primaryTrees: ["n56-pine-stand", "41-pine-tree", "n07-redwood-giant"],
    accentTrees: ["n04-cypress-spire", "n01-ancient-oak"],
    edgeUndergrowth: ["n19-fern-cluster", "n29-fallen-mossy-log", "n37-boulder-cluster", "n63-woodland-thicket"],
    meadowClusters: ["n34-prairie-grass", "n63-woodland-thicket"],
    riparianProps: ["n66-riverside-reeds-shrubs", "43-rock-mossy", "n37-boulder-cluster"],
    landmarks: ["n50-ranger-tent", "n44-standing-stones", "n42-hotspring-geyser", "f37-camp"],
    trailBase: "#9e8664",
    trailAlt: "#8e7756",
    trailEdge: "#6e5c42",
    trailPebble: "#b69e7c",
    canopyShade: "rgba(14, 34, 24, 0.28)",
  },
  {
    // Autumn Maple Hollow (warm amber maples + golden oaks)
    primaryTrees: ["n59-autumn-grove", "n12-autumn-maple"],
    accentTrees: ["n55-oak-grove", "n58-birch-thicket"],
    edgeUndergrowth: ["n64-berry-bramble-cluster", "n29-fallen-mossy-log", "n30-mushroom-fairy-ring", "n19-fern-cluster"],
    meadowClusters: ["n24-sunflower-patch", "n34-prairie-grass"],
    riparianProps: ["n66-riverside-reeds-shrubs", "43-rock-mossy"],
    landmarks: ["n52-trailhead-shrine", "n50-ranger-tent", "f27-ruined-arch", "n46-ruined-obelisk"],
    trailBase: "#ab895c",
    trailAlt: "#9b7a4e",
    trailEdge: "#795d3a",
    trailPebble: "#c3a376",
    canopyShade: "rgba(44, 28, 14, 0.22)",
  },
  {
    // Blossom & Wisteria Glade (pastel spring grove — harmonious pinks/lavenders/birch)
    primaryTrees: ["n60-blossom-grove", "f18-blossom-tree"],
    accentTrees: ["n17-wisteria-arbor", "n02-birch-grove"],
    edgeUndergrowth: ["n65-meadow-shrub-flowers", "n19-fern-cluster", "n23-lavender-rows"],
    meadowClusters: ["n22-wildflower-meadow", "n65-meadow-shrub-flowers", "n23-lavender-rows"],
    riparianProps: ["n66-riverside-reeds-shrubs", "n19-fern-cluster", "43-rock-mossy"],
    landmarks: ["n52-trailhead-shrine", "n43-waterfall-pool", "n44-standing-stones", "f35-stone-circle"],
    trailBase: "#b19978",
    trailAlt: "#a38b6a",
    trailEdge: "#826e52",
    trailPebble: "#c8b292",
    canopyShade: "rgba(32, 28, 42, 0.16)",
  },
  {
    // River Willow & Birch Vale (lush riparian greens)
    primaryTrees: ["n58-birch-thicket", "n02-birch-grove", "n55-oak-grove"],
    accentTrees: ["n06-swamp-willow", "n01-ancient-oak"],
    edgeUndergrowth: ["n19-fern-cluster", "n66-riverside-reeds-shrubs", "n29-fallen-mossy-log", "44-bush"],
    meadowClusters: ["n22-wildflower-meadow", "n34-prairie-grass"],
    riparianProps: ["n06-swamp-willow", "n66-riverside-reeds-shrubs", "43-rock-mossy"],
    landmarks: ["n50-ranger-tent", "n43-waterfall-pool", "f37-camp", "n44-standing-stones"],
    trailBase: "#a38c67",
    trailAlt: "#947e5a",
    trailEdge: "#736143",
    trailPebble: "#baa47f",
    canopyShade: "rgba(16, 40, 26, 0.24)",
  },
];

function selectEnvironmentPalette(
  genre: PixelAtlasGenre,
  style: EnvironmentStyle,
  rng: () => number,
): EnvBiomePalette {
  if (genre === "postApoc" || style === "battlefield") {
    return {
      primaryTrees: ["n13-deadwood-snag", "42-dead-tree"],
      accentTrees: ["n01-ancient-oak"],
      edgeUndergrowth: ["n37-boulder-cluster", "n29-fallen-mossy-log", "43-rock-mossy"],
      meadowClusters: ["n34-prairie-grass", "n45-stone-cairn"],
      riparianProps: ["43-rock-mossy", "n37-boulder-cluster"],
      landmarks: genre === "postApoc" ? ["p20-vault-bunker", "n46-ruined-obelisk"] : ["n46-ruined-obelisk", "f27-ruined-arch", "f38-crypt"],
      trailBase: "#8e7d67",
      trailAlt: "#7f6f5b",
      trailEdge: "#625545",
      trailPebble: "#a4937d",
      canopyShade: "rgba(30, 26, 22, 0.22)",
    };
  }
  if (style === "mountain_pass") {
    return {
      primaryTrees: ["n57-snow-pine-stand", "n56-pine-stand", "n03-snow-pine"],
      accentTrees: ["n07-redwood-giant", "n14-bonsai-cliff-pine", "41-pine-tree"],
      edgeUndergrowth: ["n35-alpine-heather", "n37-boulder-cluster", "n19-fern-cluster", "n45-stone-cairn"],
      meadowClusters: ["n35-alpine-heather", "n45-stone-cairn"],
      riparianProps: ["n37-boulder-cluster", "43-rock-mossy", "n40-ice-spire-cluster"],
      landmarks: ["n44-standing-stones", "n50-ranger-tent", "n52-trailhead-shrine", "n42-hotspring-geyser"],
      trailBase: "#9c9488",
      trailAlt: "#8c8478",
      trailEdge: "#6c655c",
      trailPebble: "#b4aca0",
      canopyShade: "rgba(18, 28, 36, 0.22)",
    };
  }
  if (style === "coastline") {
    return {
      primaryTrees: ["n62-cypress-orchard", "n04-cypress-spire", "n16-olive-gnarled"],
      accentTrees: ["n05-tropical-palm", "n15-mangrove-roots"],
      edgeUndergrowth: ["n66-riverside-reeds-shrubs", "n37-boulder-cluster", "n34-prairie-grass"],
      meadowClusters: ["n34-prairie-grass", "n22-wildflower-meadow"],
      riparianProps: ["n15-mangrove-roots", "n66-riverside-reeds-shrubs", "43-rock-mossy"],
      landmarks: ["n50-ranger-tent", "f27-ruined-arch", "n44-standing-stones"],
      trailBase: "#bfa77c",
      trailAlt: "#b0986d",
      trailEdge: "#8e7853",
      trailPebble: "#d4be96",
      canopyShade: "rgba(20, 40, 28, 0.18)",
    };
  }
  if (style === "desert_oasis") {
    return {
      primaryTrees: ["n05-tropical-palm", "n16-olive-gnarled"],
      accentTrees: ["n09-saguaro-cactus", "n04-cypress-spire"],
      edgeUndergrowth: ["n37-boulder-cluster", "n34-prairie-grass", "n45-stone-cairn"],
      meadowClusters: ["n34-prairie-grass", "n09-saguaro-cactus"],
      riparianProps: ["n05-tropical-palm", "n66-riverside-reeds-shrubs", "43-rock-mossy"],
      landmarks: ["n50-ranger-tent", "n46-ruined-obelisk", "n44-standing-stones"],
      trailBase: "#c7ab7c",
      trailAlt: "#b89c6d",
      trailEdge: "#967d54",
      trailPebble: "#dbc297",
      canopyShade: "rgba(48, 34, 16, 0.16)",
    };
  }
  return FOREST_SUB_BIOMES[Math.floor(rng() * FOREST_SUB_BIOMES.length)];
}

/** Draws a crisp 32px pixel-art dirt footpath tile (packed earth + organic verge) for wilderness maps. */
function drawPixelDirtTrailTile(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  size: number,
  mask: number,
  palette: EnvBiomePalette,
  isClearing = false,
): void {
  const hasN = (mask & BIT_N) !== 0;
  const hasE = (mask & BIT_E) !== 0;
  const hasS = (mask & BIT_S) !== 0;
  const hasW = (mask & BIT_W) !== 0;
  const m = isClearing ? 0 : 6; // 20px dirt trail width (slimmer & more natural than city streets)

  const hLeft = hasW ? 0 : m;
  const hRight = hasE ? size : size - m;
  const vTop = hasN ? 0 : m;
  const vBot = hasS ? size : size - m;

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  // Clip to connected trail arms (or full tile for clearing floor)
  ctx.beginPath();
  if (isClearing) {
    ctx.rect(x, y, size, size);
  } else {
    ctx.rect(x + hLeft, y + m, hRight - hLeft, size - m * 2);
    ctx.rect(x + m, y + vTop, size - m * 2, vBot - vTop);
  }
  ctx.clip();

  // Warm packed earth base
  ctx.fillStyle = palette.trailBase;
  ctx.fillRect(x, y, size, size);

  // Subtle 2px pixel-dithered earth variation & tiny pebbles
  const step = 4;
  for (let ry = 0; ry < size; ry += step) {
    for (let rx = 0; rx < size; rx += step) {
      const h = ((Math.floor((x + rx) / step) * 73 + Math.floor((y + ry) / step) * 31) & 15);
      if (h === 0 || h === 5 || h === 11) {
        ctx.fillStyle = palette.trailAlt;
        ctx.fillRect(x + rx, y + ry, step, step);
      } else if (h === 14) {
        ctx.fillStyle = palette.trailPebble;
        ctx.fillRect(x + rx + 1, y + ry + 1, 2, 2);
      }
    }
  }

  // Soft 2px earthy verge along grass-facing borders
  if (!isClearing) {
    ctx.fillStyle = palette.trailEdge;
    if (!hasN) ctx.fillRect(x + hLeft, y + m, hRight - hLeft, 2);
    if (!hasS) ctx.fillRect(x + hLeft, y + size - m - 2, hRight - hLeft, 2);
    if (!hasW) ctx.fillRect(x + m, y + vTop, 2, vBot - vTop);
    if (!hasE) ctx.fillRect(x + size - m - 2, y + vTop, 2, vBot - vTop);
  }

  ctx.restore();
}

/** Deterministic smooth 2D value noise in [0, 1] for organic woodland massing. */
function tileValueNoise(c: number, r: number, scale: number, seedOffset: number): number {
  const sx = c / scale + seedOffset;
  const sy = r / scale + seedOffset * 0.71;
  const ix = Math.floor(sx);
  const iy = Math.floor(sy);
  const fx = sx - ix;
  const fy = sy - iy;
  const ux = fx * fx * (3 - 2 * fx);
  const uy = fy * fy * (3 - 2 * fy);
  const hash = (x: number, y: number) => {
    const n = Math.sin(x * 127.1 + y * 311.7) * 43758.5453123;
    return n - Math.floor(n);
  };
  const a = hash(ix, iy);
  const b = hash(ix + 1, iy);
  const c0 = hash(ix, iy + 1);
  const d = hash(ix + 1, iy + 1);
  return a + (b - a) * ux + (c0 - a) * uy + (a - b - c0 + d) * ux * uy;
}

/**
 * Generates and renders a cohesive, grid-aligned v2 pixel-art Environment map
 * with seed-locked single-biome palettes, organic rivers/plateaus, worn-earth
 * footpaths + clean perpendicular bridges, a storytelling focal clearing vignette,
 * and spatially zoned woodland masses with uncluttered meadow breathing room.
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

  const rng = createTier3Rng(`pixel-env-v4:${seed}:${style}:${genre}`);
  for (let i = 0; i < 8; i++) rng();
  const grid = makeGrid();
  const palette = selectEnvironmentPalette(genre, style, rng);
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];

  // Track organic dirt clearing tiles separately from roads
  const clearingMask: boolean[][] = Array.from({ length: ROWS }, () => Array(COLS).fill(false));

  // 1. COHESIVE MACRO GEOGRAPHY (Gentle meandering river, scenic pond, or highland pass)
  const envTopology: "vert_river" | "horiz_river" | "lake" | "cliff_only" =
    style === "desert_oasis"
      ? "lake"
      : style === "mountain_pass"
        ? (rng() < 0.45 ? "cliff_only" : "vert_river")
        : rng() < 0.38
          ? "vert_river"
          : rng() < 0.74
            ? "horiz_river"
            : "lake";

  let bridgeCol = Math.floor(COLS * 0.5);
  let bridgeRow = Math.floor(ROWS * 0.5);

  if (envTopology === "vert_river") {
    const baseCol = 9 + Math.floor(rng() * (COLS - 18)); // cols 9..20
    const riverW = style === "coastline" ? 3 : 2;
    const amp = 1.6 + rng() * 1.4;
    const phase = rng() * Math.PI * 2;
    bridgeRow = 6 + Math.floor(rng() * (ROWS - 12)); // clean bridge crossing row
    let prevCenter = baseCol;
    for (let r = 0; r < ROWS; r++) {
      // Keep a straight 3-row approach around bridgeRow so the bridge always spans cleanly
      const distBridge = Math.abs(r - bridgeRow);
      const rawOffset = Math.round(Math.sin((r / ROWS) * Math.PI * 1.6 + phase) * amp);
      const target = Math.max(4, Math.min(COLS - 6, baseCol + rawOffset));
      const center = distBridge <= 1 ? prevCenter : prevCenter + Math.sign(target - prevCenter);
      const minC = Math.min(prevCenter, center);
      const maxC = Math.max(prevCenter, center) + riverW - 1;
      for (let c = minC; c <= maxC; c++) if (inBounds(c, r)) grid[r][c].water = true;
      prevCenter = center;
    }
  } else if (envTopology === "horiz_river") {
    const baseRow = 6 + Math.floor(rng() * (ROWS - 12)); // rows 6..12
    const amp = 1.3 + rng() * 1.1;
    const phase = rng() * Math.PI * 2;
    bridgeCol = 8 + Math.floor(rng() * (COLS - 16)); // clean bridge crossing col
    let prevRow = baseRow;
    for (let c = 0; c < COLS; c++) {
      const distBridge = Math.abs(c - bridgeCol);
      const rawOffset = Math.round(Math.sin((c / COLS) * Math.PI * 1.6 + phase) * amp);
      const target = Math.max(4, Math.min(ROWS - 6, baseRow + rawOffset));
      const row = distBridge <= 1 ? prevRow : prevRow + Math.sign(target - prevRow);
      const minR = Math.min(prevRow, row);
      const maxR = Math.max(prevRow, row) + 1;
      for (let r = minR; r <= maxR; r++) if (inBounds(c, r)) grid[r][c].water = true;
      prevRow = row;
    }
  } else if (envTopology === "lake") {
    const lc = 9 + Math.floor(rng() * (COLS - 18));
    const lr = 6 + Math.floor(rng() * (ROWS - 12));
    const rx = 3 + Math.floor(rng() * 2);
    const ry = 2 + Math.floor(rng() * 2);
    for (let r = lr - ry; r <= lr + ry; r++) {
      for (let c = lc - rx; c <= lc + rx; c++) {
        if (inBounds(c, r) && Math.hypot((c - lc) / (rx + 0.45), (r - lr) / (ry + 0.45)) <= 1.0) {
          grid[r][c].water = true;
        }
      }
    }
    bridgeRow = lr < ROWS * 0.5 ? Math.min(ROWS - 4, lr + ry + 2) : Math.max(3, lr - ry - 2);
    bridgeCol = lc;
  }

  // 2. PRIMARY WINDING FOOTPATH (Carved BEFORE plateau so cliffs never collide parallel with roads!)
  if (envTopology === "horiz_river") {
    // Clean N-S trail crossing the river squarely at bridgeCol with one gentle bend well clear of water
    const bendSide = bridgeCol > COLS * 0.5 ? -1 : 1;
    const bendOffset = 3 + Math.floor(rng() * 3);
    const northTarget = Math.max(3, Math.min(COLS - 4, bridgeCol + bendSide * bendOffset));
    carveRoadLine(grid, bridgeCol, 0, bridgeCol, ROWS - 1);
    // Optional gentle branch well away from the river bank
    if (rng() < 0.45) {
      const branchR = 2;
      if (!grid[branchR][bridgeCol].water && !grid[branchR + 1][bridgeCol].water) {
        carveRoadLine(grid, bridgeCol, branchR, northTarget > bridgeCol ? COLS - 1 : 0, branchR);
      }
    }
  } else {
    // Clean E-W trail crossing the river (or skirting the pond) squarely at bridgeRow
    carveRoadLine(grid, 0, bridgeRow, COLS - 1, bridgeRow);
  }

  // 3. ORGANIC CORNER CLIFF PLATEAU (Strict 2-tile clearance from roads & water -> zero broken stair rows!)
  const hasPlateau = style === "mountain_pass" || envTopology === "cliff_only" || rng() < 0.42;
  if (hasPlateau) {
    const quad = Math.floor(rng() * 4); // 0=NW, 1=NE, 2=SW, 3=SE
    const pw = 8 + Math.floor(rng() * 4);
    const ph = 5 + Math.floor(rng() * 3);
    const pc0 = quad === 0 || quad === 2 ? 0 : COLS - pw;
    const pr0 = quad === 0 || quad === 1 ? 0 : ROWS - ph;
    const pc1 = pc0 + pw - 1;
    const pr1 = pr0 + ph - 1;

    const isClearForPlateau = (c: number, r: number): boolean => {
      for (let dr = -1; dr <= 1; dr++) {
        for (let dc = -1; dc <= 1; dc++) {
          const nc = c + dc;
          const nr = r + dr;
          if (!inBounds(nc, nr)) continue;
          if (grid[nr][nc].water || grid[nr][nc].road) return false;
        }
      }
      return true;
    };

    for (let r = pr0; r <= pr1; r++) {
      for (let c = pc0; c <= pc1; c++) {
        // Round the inner corner so the plateau looks organic rather than a rigid box
        const innerC = quad === 0 || quad === 2 ? pc1 : pc0;
        const innerR = quad === 0 || quad === 1 ? pr1 : pr0;
        if (Math.abs(c - innerC) + Math.abs(r - innerR) <= 1) continue;
        if (inBounds(c, r) && isClearForPlateau(c, r)) {
          grid[r][c].elev = 1;
        }
      }
    }
  }

  // 4. FOCAL STORYTELLING CLEARING VIGNETTE (Connected to main trail via dirt spur!)
  const sprites: PlacedSprite[] = [];
  let focalC = -1;
  let focalR = -1;
  const candidateSpots: Array<{ c: number; r: number; distRoad: number }> = [];

  for (let r = 3; r < ROWS - 3; r++) {
    for (let c = 4; c < COLS - 4; c++) {
      if (grid[r][c].elev > 0) continue;
      if (!canPlaceFootprint(grid, c - 1, r - 1, 3, 3)) continue;
      // Ensure 3x3 clearing doesn't straddle a cliff edge
      let flat = true;
      for (let dr = -1; dr <= 1 && flat; dr++) {
        for (let dc = -1; dc <= 1 && flat; dc++) {
          if (grid[r + dr][c + dc].elev > 0) flat = false;
        }
      }
      if (!flat) continue;
      // Measure distance to nearest road tile (ideal: 3..6 tiles off the main trail)
      let minRoad = 99;
      for (let rr = 0; rr < ROWS; rr++) {
        for (let cc = 0; cc < COLS; cc++) {
          if (grid[rr][cc].road) {
            const d = Math.abs(cc - c) + Math.abs(rr - r);
            if (d < minRoad) minRoad = d;
          }
        }
      }
      if (minRoad >= 3 && minRoad <= 7) {
        candidateSpots.push({ c, r, distRoad: minRoad });
      }
    }
  }

  if (candidateSpots.length > 0) {
    const chosen = pick(candidateSpots);
    focalC = chosen.c;
    focalR = chosen.r;
    markFootprint(grid, focalC - 1, focalR - 1, 3, 3);

    // Paint a soft organic dirt clearing floor under the focal vignette
    for (let dr = -1; dr <= 1; dr++) {
      for (let dc = -1; dc <= 1; dc++) {
        if (Math.abs(dr) === 1 && Math.abs(dc) === 1 && rng() < 0.65) continue;
        if (inBounds(focalC + dc, focalR + dr) && !grid[focalR + dr][focalC + dc].water) {
          clearingMask[focalR + dr][focalC + dc] = true;
        }
      }
    }

    // Connect clearing cleanly to the nearest non-water road tile via a short dirt spur
    let nearestRoad: { c: number; r: number } | null = null;
    let bestD = 99;
    for (let rr = 0; rr < ROWS; rr++) {
      for (let cc = 0; cc < COLS; cc++) {
        if (grid[rr][cc].road && !grid[rr][cc].water && grid[rr][cc].elev === 0) {
          const d = Math.abs(cc - focalC) + Math.abs(rr - focalR);
          if (d < bestD) {
            bestD = d;
            nearestRoad = { c: cc, r: rr };
          }
        }
      }
    }
    if (nearestRoad) {
      // Only carve spur if it won't cross water or cliff
      let cc = focalC;
      let rr = focalR;
      const spurCells: Array<[number, number]> = [];
      let spurSafe = true;
      while (cc !== nearestRoad.c && spurSafe) {
        cc += nearestRoad.c > cc ? 1 : -1;
        if (grid[rr][cc].water || grid[rr][cc].elev > 0) spurSafe = false;
        else spurCells.push([cc, rr]);
      }
      while (rr !== nearestRoad.r && spurSafe) {
        rr += nearestRoad.r > rr ? 1 : -1;
        if (grid[rr][cc].water || grid[rr][cc].elev > 0) spurSafe = false;
        else spurCells.push([cc, rr]);
      }
      if (spurSafe) {
        for (const [sc, sr] of spurCells) grid[sr][sc].road = true;
      }
    }

    // Place the focal landmark + story-consistent companion vignette props
    const landmarkSlug =
      genre === "scifi"
        ? "08-outpost"
        : genre === "contemporary"
          ? "n50-ranger-tent"
          : pick(palette.landmarks);

    sprites.push({
      genre: landmarkSlug.startsWith("f") || landmarkSlug.startsWith("n") ? "fantasy" : genre,
      slug: landmarkSlug,
      x: focalC * TILE + TILE * 0.5,
      y: focalR * TILE + TILE * 0.45,
      scaleMul: 1.28,
      layer: "building",
    });

    if (landmarkSlug === "n50-ranger-tent" || landmarkSlug === "f37-camp") {
      // Complete camp vignette: campfire + fallen log seat + wood-chopping stump
      sprites.push({
        genre: "fantasy",
        slug: "n49-woodland-campfire",
        x: (focalC + 0.95) * TILE,
        y: (focalR + 0.85) * TILE,
        scaleMul: 0.82,
        layer: "prop",
      });
      sprites.push({
        genre: "fantasy",
        slug: "n29-fallen-mossy-log",
        x: (focalC - 0.75) * TILE,
        y: (focalR + 1.1) * TILE,
        scaleMul: 0.72,
        layer: "prop",
      });
      sprites.push({
        genre: "fantasy",
        slug: "n18-giant-sequoia-stump",
        x: (focalC + 1.35) * TILE,
        y: (focalR - 0.25) * TILE,
        scaleMul: 0.65,
        layer: "prop",
      });
    } else if (landmarkSlug.startsWith("n44") || landmarkSlug.startsWith("n52") || landmarkSlug.startsWith("f35") || landmarkSlug.startsWith("n46")) {
      // Ancient ruin/shrine vignette: flanking cairns / mossy stones
      sprites.push({
        genre: "fantasy",
        slug: "n45-stone-cairn",
        x: (focalC - 0.9) * TILE,
        y: (focalR + 0.95) * TILE,
        scaleMul: 0.7,
        layer: "prop",
      });
      sprites.push({
        genre: "fantasy",
        slug: "43-rock-mossy",
        x: (focalC + 1.05) * TILE,
        y: (focalR + 0.8) * TILE,
        scaleMul: 0.68,
        layer: "prop",
      });
    }
  }

  // 5. CONTINUOUS WOODLAND DENSITY FIELD (Cohesive forest masses + uncluttered meadow center!)
  const noiseSeed = rng() * 100;
  const forestMask: number[][] = Array.from({ length: ROWS }, () => Array(COLS).fill(0));
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      // Natural perimeter framing: woods naturally thicken toward outer edges & corners
      const edgeDist = Math.min(c, COLS - 1 - c, r, ROWS - 1 - r);
      const edgeBias = edgeDist <= 2 ? 0.34 : edgeDist <= 4 ? 0.16 : -0.06;
      const n1 = tileValueNoise(c, r, 5.2, noiseSeed);
      const n2 = tileValueNoise(c, r, 2.6, noiseSeed + 17.3) * 0.28;
      let val = n1 * 0.78 + n2 + edgeBias;

      // Carve generous sunlit breathing room around focal clearing so it reads as a true glade
      if (focalC >= 0) {
        const dFocal = Math.hypot(c - focalC, r - focalR);
        if (dFocal < 3.6) val -= 0.55;
        else if (dFocal < 5.0) val -= 0.2;
      }
      forestMask[r][c] = Math.max(0, Math.min(1, val));
    }
  }

  // 6. BASE PIXEL GROUND -> SUBTLE CANOPY FLOOR SHADING -> CLEARING EARTH -> WATER -> CLIFFS -> DIRT TRAILS & BRIDGES
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.fillStyle = groundPat;
  ctx.fillRect(0, 0, W, H);

  // Ground dense woodland canopies with subtle moss-shadow floor tint so forest vs meadow reads instantly
  ctx.fillStyle = palette.canopyShade;
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (grid[r][c].water || grid[r][c].road || clearingMask[r][c]) continue;
      if (forestMask[r][c] >= 0.56) {
        ctx.fillRect(c * TILE, r * TILE, TILE, TILE);
      }
    }
  }
  ctx.restore();

  // Paint worn-earth focal clearing tiles
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (clearingMask[r][c] && !grid[r][c].water) {
        drawPixelDirtTrailTile(ctx, c * TILE, r * TILE, TILE, 15, palette, true);
      }
    }
  }

  renderAutoTiledWater(ctx, grid, genre);
  renderAutoTiledCliffs(ctx, grid, genre);

  // Render wilderness dirt footpaths + crisp 3-piece pixel bridges over water
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      if (!cell.road) continue;
      const m = mask4(grid, c, r, (n) => n.road, false);

      if (cell.water) {
        const hasN = (m & BIT_N) !== 0;
        const hasS = (m & BIT_S) !== 0;
        const hasE = (m & BIT_E) !== 0;
        const hasW = (m & BIT_W) !== 0;
        const horiz = (hasE && hasW) ? true : (hasN && hasS) ? false : (hasE || hasW);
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

      // Skip overwriting cliff stairs
      if (cell.elev > 0 && mask4(grid, c, r, (n) => n.elev > 0, true) !== 15) continue;

      // Use crisp dirt trail for natural wilds; use genre road for sci-fi/postApoc industrial
      if (genre === "scifi" || style === "industrial") {
        drawCrispPixelRoadTile(ctx, genre, c * TILE, r * TILE, TILE, m, false);
      } else {
        drawPixelDirtTrailTile(ctx, c * TILE, r * TILE, TILE, m, palette, false);
      }
    }
  }

  // 7. ECOLOGICALLY ZONED SPRITE PLACEMENT (Zero random confetti!)
  // Pre-pick 2 small intentional meadow wildflower/grass patch centers in open meadow
  const meadowPatches: Array<{ c: number; r: number; slug: string }> = [];
  for (let attempt = 0; attempt < 20 && meadowPatches.length < 2; attempt++) {
    const mc = 3 + Math.floor(rng() * (COLS - 6));
    const mr = 3 + Math.floor(rng() * (ROWS - 6));
    if (grid[mr][mc].water || grid[mr][mc].road || grid[mr][mc].occupied || clearingMask[mr][mc]) continue;
    if (forestMask[mr][mc] >= 0.42) continue;
    if (meadowPatches.some((p) => Math.hypot(p.c - mc, p.r - mr) < 7)) continue;
    meadowPatches.push({ c: mc, r: mr, slug: pick(palette.meadowClusters) });
  }

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];

      // A) Shallow water bank flora (lily pads & cattails strictly along banks, clear of bridges)
      if (cell.water && !cell.road) {
        const nearBridge =
          (inBounds(c - 1, r) && grid[r][c - 1].road) ||
          (inBounds(c + 1, r) && grid[r][c + 1].road) ||
          (inBounds(c, r - 1) && grid[r - 1][c].road) ||
          (inBounds(c, r + 1) && grid[r + 1][c].road);
        const wm = mask4(grid, c, r, (n) => n.water, true);
        if (!nearBridge && wm !== 15 && rng() < 0.18) {
          sprites.push({
            genre: "fantasy",
            slug: rng() < 0.58 ? "n21-lily-pads-lotus" : "n20-cattails-reeds",
            x: c * TILE + TILE * (0.32 + rng() * 0.36),
            y: r * TILE + TILE * (0.32 + rng() * 0.36),
            scaleMul: 0.7,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }

      if (cell.road || cell.occupied || clearingMask[r][c]) continue;
      // Keep cliff walls crisp and uncluttered
      if (cell.elev > 0 && mask4(grid, c, r, (n) => n.elev > 0, true) !== 15) continue;

      const nearRoad =
        (inBounds(c - 1, r) && grid[r][c - 1].road) ||
        (inBounds(c + 1, r) && grid[r][c + 1].road) ||
        (inBounds(c, r - 1) && grid[r - 1][c].road) ||
        (inBounds(c, r + 1) && grid[r + 1][c].road);
      const nearWater =
        (inBounds(c - 1, r) && grid[r][c - 1].water) ||
        (inBounds(c + 1, r) && grid[r][c + 1].water) ||
        (inBounds(c, r - 1) && grid[r - 1][c].water) ||
        (inBounds(c, r + 1) && grid[r + 1][c].water);

      const density = forestMask[r][c];
      const roll = rng();

      // B) Dense Woodland Core: cohesive overlapping canopy (78% primary, 22% harmonious accent)
      if (density >= 0.62 && !nearRoad) {
        if (roll < 0.68) {
          const slug = rng() < 0.78 ? pick(palette.primaryTrees) : pick(palette.accentTrees);
          sprites.push({
            genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
            slug,
            x: c * TILE + TILE * (0.25 + rng() * 0.5),
            y: r * TILE + TILE * (0.25 + rng() * 0.5),
            scaleMul: 1.05 + rng() * 0.25,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }

      // C) Forest Edge Fringe: softer tree taper + woodland undergrowth tucked strictly at forest border
      if (density >= 0.44) {
        if (!nearRoad && roll < 0.24) {
          const slug = rng() < 0.72 ? pick(palette.primaryTrees) : pick(palette.accentTrees);
          sprites.push({
            genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
            slug,
            x: c * TILE + TILE * (0.28 + rng() * 0.44),
            y: r * TILE + TILE * (0.28 + rng() * 0.44),
            scaleMul: 0.92 + rng() * 0.22,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        } else if (roll < 0.42) {
          const slug = pick(palette.edgeUndergrowth);
          sprites.push({
            genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
            slug,
            x: c * TILE + TILE * (0.3 + rng() * 0.4),
            y: r * TILE + TILE * (0.3 + rng() * 0.4),
            scaleMul: 0.68 + rng() * 0.16,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }

      // D) Riparian Bank Zone: reeds, mossy rocks, occasional shoreline willow
      if (nearWater && !nearRoad && roll < 0.22) {
        const slug = pick(palette.riparianProps);
        sprites.push({
          genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
          slug,
          x: c * TILE + TILE * (0.3 + rng() * 0.4),
          y: r * TILE + TILE * (0.3 + rng() * 0.4),
          scaleMul: slug.includes("willow") || slug.includes("palm") ? 0.96 : 0.7,
          flipX: rng() < 0.5,
          layer: "prop",
        });
        continue;
      }

      // E) Open Meadow: mostly clean negative space + 2 intentional cohesive flower/grass patches
      const matchedPatch = meadowPatches.find((p) => Math.hypot(p.c - c, p.r - r) <= 1.5);
      if (matchedPatch && roll < 0.58) {
        sprites.push({
          genre: matchedPatch.slug.startsWith("f") || matchedPatch.slug.startsWith("n") ? "fantasy" : genre,
          slug: matchedPatch.slug,
          x: c * TILE + TILE * (0.3 + rng() * 0.4),
          y: r * TILE + TILE * (0.3 + rng() * 0.4),
          scaleMul: 0.68 + rng() * 0.14,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      }
    }
  }

  // Ground transition decals strictly beneath focal environment landmarks
  for (const sp of sprites) {
    if (sp.layer === "building") {
      drawBuildingTransitionDecals(
        ctx,
        sp.genre,
        sp.x,
        sp.y,
        TILE * 1.35 * sp.scaleMul,
        sp.facingDir ?? quantizeCompassDir(sp.rotRad ?? 0),
      );
    }
  }

  sprites.sort((a, b) => a.y - b.y);
  for (const sp of sprites) {
    drawTrueScaleSprite(ctx, sp.genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
  }
  return true;
}

export { SPRITE_SCALE };
