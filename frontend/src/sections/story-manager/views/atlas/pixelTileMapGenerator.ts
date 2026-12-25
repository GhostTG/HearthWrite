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
      { slug: "m20-glass-skyscraper", tw: 2, th: 3, scaleMul: 1.56 },
      { slug: "m74-artdeco-tower", tw: 2, th: 3, scaleMul: 1.52 },
      { slug: "09-office", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "m21-hospital", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "m25-cinema-theater", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "m27-parking-garage", tw: 2, th: 2, scaleMul: 1.3 },
    ],
    commercial: [
      { slug: "m26-supermarket", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "m76-retro-diner", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m75-corner-bodega", tw: 2, th: 2, scaleMul: 1.22 },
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
      { slug: "m70-colonial-house", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "m71-craftsman-bungalow", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "m72-brick-duplex", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m73-ranch-house", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "06-apartment", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "05-suburban", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    industrial: [
      { slug: "10-warehouse", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "m78-auto-repair", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "m27-parking-garage", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "m31-cell-tower", tw: 1, th: 2, scaleMul: 1.22 },
      { slug: "08-gas-station", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "m54-park-fountain",
    plazaCorner: "m65-news-kiosk",
    vehicles: ["m32-police-h", "m35-taxi-h", "m33-ambulance-h", "m34-firetruck-h", "m37-suv-h", "m39-sports-coupe-h", "m36-box-truck-h", "01-sedan", "02-pickup", "03-bus"],
    parkProps: ["m64-park-gazebo", "m63-playground", "m52-patio-umbrella", "m62-street-planter", "15-bench", "44-bush"],
    curbProp: "47-lamp-post",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  scifi: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [
      { slug: "s23-cyber-arcology", tw: 2, th: 3, scaleMul: 1.56 },
      { slug: "s21-control-tower", tw: 2, th: 3, scaleMul: 1.48 },
      { slug: "s20-starport-hangar", tw: 3, th: 2, scaleMul: 1.52 },
      { slug: "s22-fusion-reactor", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "s30-warp-gate", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "s73-landing-pad", tw: 3, th: 2, scaleMul: 1.5 },
      { slug: "07-comms-tower", tw: 2, th: 3, scaleMul: 1.42 },
    ],
    commercial: [
      { slug: "s71-cyber-market", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s70-medbay-clinic", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s24-cryo-lab", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "08-outpost", tw: 2, th: 2, scaleMul: 1.22 },
      { slug: "06-biodome", tw: 2, th: 2, scaleMul: 1.22 },
    ],
    residential: [
      { slug: "s29-colony-barrack", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s25-hydroponic-bay", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "05-hab-dome", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "06-biodome", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    industrial: [
      { slug: "s72-solar-powerplant", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "s28-refinery-silo", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "s74-mining-drill", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "s26-orbital-cannon", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "09-mech-bay", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "11-solar-array", tw: 2, th: 2, scaleMul: 1.16 },
    ],
    plazaCenter: "s47-energy-pylon",
    plazaCorner: "s67-data-kiosk",
    vehicles: ["s35-speeder-h", "s34-hover-tank", "s76-cargo-crawler", "s33-heavy-mech", "s37-hover-drone", "02-rover", "03-hovercar", "04-hauler"],
    parkProps: ["s65-alien-obelisk", "s78-alien-crystals", "s63-alien-flora", "s54-holo-billboard", "15-crystals"],
    curbProp: "s66-scifi-lamp",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  historical: {
    allowMedievalWalls: true,
    allowPiers: true,
    downtown: [
      { slug: "h20-gothic-cathedral", tw: 2, th: 3, scaleMul: 1.54 },
      { slug: "h21-opera-house", tw: 2, th: 2, scaleMul: 1.38 },
      { slug: "h23-parliament-hall", tw: 2, th: 2, scaleMul: 1.4 },
      { slug: "h28-classical-bank", tw: 2, th: 2, scaleMul: 1.32 },
      { slug: "05-clocktower", tw: 2, th: 3, scaleMul: 1.42 },
      { slug: "08-station", tw: 2, th: 2, scaleMul: 1.28 },
    ],
    commercial: [
      { slug: "h26-apothecary", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h27-bookshop", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "h29-coaching-inn", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "h30-conservatory", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "06-townhouse", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "15-newsstand", tw: 1, th: 1, scaleMul: 0.78 },
    ],
    residential: [
      { slug: "h24-victorian-manor", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h25-brick-tenement", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "06-townhouse", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    industrial: [
      { slug: "h22-steam-factory", tw: 2, th: 2, scaleMul: 1.34 },
      { slug: "h31-harbor-warehouse", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h32-observatory", tw: 2, th: 2, scaleMul: 1.28 },
      { slug: "h33-water-tower", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "07-foundry", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "10-crane", tw: 2, th: 2, scaleMul: 1.18 },
    ],
    plazaCenter: "h35-stone-monument",
    plazaCorner: "h58-market-cart",
    vehicles: ["h36-steam-tram-h", "h37-hansom-cab-h", "h38-stagecoach-h", "h39-coal-wagon-h", "h40-steam-tractor-h", "03-carriage"],
    parkProps: ["h34-bandstand", "h55-iron-bench", "h57-clock-pillar", "h56-pillar-mailbox", "44-bush"],
    curbProp: "h66-gas-streetlamp",
    trees: ["40-oak-tree", "41-pine-tree"],
  },
  postApoc: {
    allowMedievalWalls: true,
    allowPiers: false,
    downtown: [
      { slug: "p21-scrap-citadel", tw: 2, th: 3, scaleMul: 1.46 },
      { slug: "p22-ruined-skyscraper", tw: 2, th: 3, scaleMul: 1.5 },
      { slug: "p20-vault-bunker", tw: 2, th: 2, scaleMul: 1.3 },
      { slug: "p25-water-tower", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "05-bunker", tw: 2, th: 2, scaleMul: 1.24 },
    ],
    commercial: [
      { slug: "p26-scrap-market", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "p32-scrap-garage", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "p33-clinic-tent", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "p29-gas-station-ruin", tw: 2, th: 2, scaleMul: 1.24 },
      { slug: "07-gas-ruin", tw: 2, th: 2, scaleMul: 1.2 },
    ],
    residential: [
      { slug: "p31-shipping-shanty", tw: 2, th: 2, scaleMul: 1.18 },
      { slug: "p35-greenhouse-dome", tw: 2, th: 2, scaleMul: 1.2 },
      { slug: "p69-tent-camp", tw: 2, th: 1, scaleMul: 1.0 },
      { slug: "10-tent", tw: 2, th: 1, scaleMul: 0.96 },
      { slug: "09-container", tw: 2, th: 1, scaleMul: 0.96 },
    ],
    industrial: [
      { slug: "p28-hydro-purifier", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "p36-oil-derrick", tw: 2, th: 3, scaleMul: 1.34 },
      { slug: "p27-wind-generator", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "p34-radio-relay", tw: 1, th: 2, scaleMul: 1.24 },
      { slug: "p30-raider-watchtower", tw: 2, th: 2, scaleMul: 1.26 },
      { slug: "08-overpass", tw: 2, th: 2, scaleMul: 1.25 },
    ],
    plazaCenter: "p62-barrel-fire",
    plazaCorner: "p63-sandbag-wall",
    vehicles: ["p52-war-rig-h", "p54-interceptor-h", "p56-dune-buggy-h", "p58-armored-bus-h", "p60-moto-trike-h", "03-bus"],
    parkProps: ["p64-scrap-pile", "p65-rad-barrels", "p66-dead-tree", "p67-billboard-ruin", "p68-water-cistern", "p70-spike-trap", "16-tires"],
    curbProp: "p72-street-lamp-bent",
    trees: ["p66-dead-tree", "42-dead-tree", "40-oak-tree"],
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
    downtown: [{ slug: "d45-boss-altar-arcane", tw: 2, th: 2, scaleMul: 1.1 }],
    commercial: [{ slug: "d42-sarcophagus-closed", tw: 1, th: 1, scaleMul: 0.9 }],
    residential: [{ slug: "d59-statue-gargoyle", tw: 1, th: 1, scaleMul: 0.95 }],
    industrial: [{ slug: "d58-crates-barrels", tw: 1, th: 1, scaleMul: 0.85 }],
    plazaCenter: "d46-rune-circle-arcane",
    plazaCorner: "d34-brazier-lit",
    vehicles: ["d52-minecart-h"],
    parkProps: ["d36-crystal-cyan", "d37-mushroom-giant-teal"],
    curbProp: "d34-brazier-lit",
    trees: ["d39-stalagmite-lg"],
  },
  cavern: {
    allowMedievalWalls: false,
    allowPiers: false,
    downtown: [{ slug: "c53-cave-shrine", tw: 1, th: 1, scaleMul: 1.0 }],
    commercial: [{ slug: "c47-explorer-tent-tan", tw: 1, th: 1, scaleMul: 0.95 }],
    residential: [{ slug: "c47b-explorer-tent-blue", tw: 1, th: 1, scaleMul: 0.95 }],
    industrial: [{ slug: "c50-mining-crates", tw: 1, th: 1, scaleMul: 0.9 }],
    plazaCenter: "c46-campfire-lit",
    plazaCorner: "c48-lantern-post",
    vehicles: ["c49-minecart-ore"],
    parkProps: ["c37-crystal-cyan", "c38-ore-gold", "c44-mushroom-teal"],
    curbProp: "c48-lantern-post",
    trees: ["c39-stalagmite-lg"],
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

  const rng = createTier3Rng(`pixel-env-v3:${seed}:${style}:${genre}`);
  for (let i = 0; i < 8; i++) rng();
  const grid = makeGrid();

  // 1. SEED-VARIED NATURAL GEOGRAPHY (Vertical river, Horizontal river, Forest lake, or Cliff pass!)
  const envTopology =
    style === "desert_oasis"
      ? "lake"
      : style === "mountain_pass"
        ? (rng() < 0.5 ? "cliff_only" : "vert_river")
        : rng() < 0.34
          ? "vert_river"
          : rng() < 0.66
            ? "horiz_river"
            : "lake";

  if (envTopology === "vert_river") {
    let rc = 5 + Math.floor(rng() * (COLS - 12));
    const riverW = style === "coastline" ? 3 : 2;
    const b1 = 4 + Math.floor(rng() * 5);
    const b2 = 10 + Math.floor(rng() * 5);
    for (let r = 0; r < ROWS; r++) {
      const prevRc = rc;
      if (r === b1 || r === b2) rc = Math.max(3, Math.min(COLS - 6, rc + (rng() < 0.5 ? 1 : -1)));
      const minC = Math.min(prevRc, rc);
      const maxC = Math.max(prevRc, rc) + riverW - 1;
      for (let c = minC; c <= maxC; c++) if (inBounds(c, r)) grid[r][c].water = true;
    }
  } else if (envTopology === "horiz_river") {
    let rr = 4 + Math.floor(rng() * (ROWS - 10));
    const b1 = 8 + Math.floor(rng() * 6);
    const b2 = 17 + Math.floor(rng() * 6);
    for (let c = 0; c < COLS; c++) {
      const prevRr = rr;
      if (c === b1 || c === b2) rr = Math.max(3, Math.min(ROWS - 6, rr + (rng() < 0.5 ? 1 : -1)));
      const minR = Math.min(prevRr, rr);
      const maxR = Math.max(prevRr, rr) + 1;
      for (let r = minR; r <= maxR; r++) if (inBounds(c, r)) grid[r][c].water = true;
    }
  } else if (envTopology === "lake") {
    const lc = 7 + Math.floor(rng() * (COLS - 14));
    const lr = 5 + Math.floor(rng() * (ROWS - 10));
    const rx = 3 + Math.floor(rng() * 3);
    const ry = 2 + Math.floor(rng() * 2);
    for (let r = lr - ry; r <= lr + ry; r++) {
      for (let c = lc - rx; c <= lc + rx; c++) {
        if (inBounds(c, r) && Math.hypot((c - lc) / (rx + 0.5), (r - lr) / (ry + 0.5)) <= 1.0) {
          grid[r][c].water = true;
        }
      }
    }
  }

  // 2. SEED-VARIED RAISED CLIFF PLATEAU (North, West, or East quadrant!)
  const hasPlateau = style === "mountain_pass" || envTopology === "cliff_only" || rng() < 0.55;
  if (hasPlateau) {
    const quad = Math.floor(rng() * 3);
    const pr0 = quad === 0 ? 1 : quad === 1 ? 1 : 10;
    const pr1 = quad === 0 ? 6 : quad === 1 ? 7 : ROWS - 2;
    const pc0 = quad === 0 ? 15 + Math.floor(rng() * 4) : quad === 1 ? 1 : 15 + Math.floor(rng() * 4);
    const pc1 = quad === 1 ? 11 + Math.floor(rng() * 3) : COLS - 2;
    for (let r = pr0; r <= pr1; r++) {
      for (let c = pc0; c <= pc1; c++) {
        if (inBounds(c, r) && !grid[r][c].water) grid[r][c].elev = 1;
      }
    }
  }

  // 3. SEED-VARIED WINDING FOOTPATH WITH FLUSH BRIDGE & CLIFF STAIRS
  if (envTopology === "horiz_river") {
    const bridgeCol = 7 + Math.floor(rng() * (COLS - 14));
    const turnRow = 5 + Math.floor(rng() * (ROWS - 10));
    carveRoadLine(grid, bridgeCol, 0, bridgeCol, ROWS - 1);
    if (rng() < 0.65) carveRoadLine(grid, bridgeCol, turnRow, rng() < 0.5 ? 0 : COLS - 1, turnRow);
  } else {
    const bridgeRow = 5 + Math.floor(rng() * (ROWS - 10));
    const pathTurnC = 10 + Math.floor(rng() * 12);
    carveRoadLine(grid, 0, bridgeRow, pathTurnC, bridgeRow);
    carveRoadLine(grid, pathTurnC, bridgeRow, pathTurnC, rng() < 0.5 ? 0 : ROWS - 1);
    if (rng() < 0.7) {
      carveRoadLine(grid, pathTurnC, bridgeRow, COLS - 1, Math.max(2, Math.min(ROWS - 3, bridgeRow + (rng() < 0.5 ? 3 : -3))));
    }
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

  // 5. SEED-VARIED FOCAL CLEARING LANDMARK
  const sprites: PlacedSprite[] = [];
  const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rng() * arr.length)];
  const fantasyLandmarks = [
    "n44-standing-stones", "n50-ranger-tent", "n52-trailhead-shrine",
    "n42-hotspring-geyser", "n46-ruined-obelisk", "n43-waterfall-pool",
    "f37-camp", "f35-stone-circle", "f27-ruined-arch", "f38-crypt",
  ] as const;
  for (let attempt = 0; attempt < 24; attempt++) {
    const clearC = 4 + Math.floor(rng() * (COLS - 8));
    const clearR = 3 + Math.floor(rng() * (ROWS - 6));
    if (!canPlaceFootprint(grid, clearC - 1, clearR - 1, 3, 3)) continue;
    const landmarkSlug =
      genre === "scifi"
        ? "08-outpost"
        : genre === "postApoc"
          ? "p20-vault-bunker"
          : genre === "contemporary"
            ? "n50-ranger-tent"
            : style === "battlefield"
              ? "n46-ruined-obelisk"
              : pick(fantasyLandmarks);
    markFootprint(grid, clearC - 1, clearR - 1, 3, 3);
    sprites.push({
      genre: landmarkSlug.startsWith("f") || landmarkSlug.startsWith("n") ? "fantasy" : genre,
      slug: landmarkSlug,
      x: clearC * TILE + TILE * 0.5,
      y: clearR * TILE + TILE * 0.5,
      scaleMul: 1.32,
      layer: "building",
    });
    if (landmarkSlug === "n50-ranger-tent") {
      sprites.push({
        genre: "fantasy",
        slug: "n49-woodland-campfire",
        x: (clearC + 1.1) * TILE,
        y: (clearR + 0.8) * TILE,
        scaleMul: 0.85,
        layer: "prop",
      });
    }
    break;
  }

  // 6. RICH ECOLOGICAL WOODLAND CLUSTERS, WATER PLANTS, UNDERGROWTH & GEOLOGY (Base Nature v5 + Clusters!)
  const treePool: readonly string[] =
    genre === "postApoc" || style === "battlefield"
      ? ["n13-deadwood-snag", "42-dead-tree", "n01-ancient-oak"]
      : style === "mountain_pass"
        ? ["n57-snow-pine-stand", "n56-pine-stand", "n03-snow-pine", "n07-redwood-giant", "n14-bonsai-cliff-pine", "41-pine-tree"]
        : style === "coastline"
          ? ["n62-cypress-orchard", "n05-tropical-palm", "n15-mangrove-roots", "n04-cypress-spire", "n16-olive-gnarled"]
          : [
              "n55-oak-grove", "n56-pine-stand", "n58-birch-thicket",
              "n59-autumn-grove", "n60-blossom-grove", "n61-mixed-woodland",
              "n01-ancient-oak", "n02-birch-grove", "n04-cypress-spire",
              "n07-redwood-giant", "n11-orchard-apple", "n12-autumn-maple",
              "n17-wisteria-arbor", "n06-swamp-willow", "40-oak-tree", "41-pine-tree",
            ];

  const undergrowthPool: readonly string[] =
    style === "mountain_pass"
      ? ["n63-woodland-thicket", "n35-alpine-heather", "n37-boulder-cluster", "n40-ice-spire-cluster", "n45-stone-cairn", "n19-fern-cluster"]
      : [
          "n63-woodland-thicket", "n64-berry-bramble-cluster", "n65-meadow-shrub-flowers",
          "n66-riverside-reeds-shrubs", "n19-fern-cluster", "n22-wildflower-meadow",
          "n25-berry-thicket", "n29-fallen-mossy-log", "n30-mushroom-fairy-ring",
          "n34-prairie-grass", "n23-lavender-rows", "n24-sunflower-patch",
          "n37-boulder-cluster", "n18-giant-sequoia-stump", "n45-stone-cairn", "43-rock-mossy", "44-bush",
        ];

  const groveCount = 5 + Math.floor(rng() * 3);
  const groveCenters: Array<[number, number]> = Array.from({ length: groveCount }, () => [
    2 + Math.floor(rng() * (COLS - 4)),
    2 + Math.floor(rng() * (ROWS - 4)),
  ]);

  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const cell = grid[r][c];
      // Shoreline water flora (lily pads, cattails & beached rowboats!)
      if (cell.water && !cell.road) {
        const m = mask4(grid, c, r, (n) => n.water, true);
        if (m !== 15 && rng() < 0.22) {
          const wSlug = rng() < 0.55 ? "n21-lily-pads-lotus" : "n20-cattails-reeds";
          sprites.push({
            genre: "fantasy",
            slug: wSlug,
            x: c * TILE + TILE * (0.3 + rng() * 0.4),
            y: r * TILE + TILE * (0.3 + rng() * 0.4),
            scaleMul: 0.72,
            flipX: rng() < 0.5,
            layer: "prop",
          });
        }
        continue;
      }
      if (cell.road || cell.occupied) continue;
      // Don't place trees on cliff wall edges
      if (cell.elev > 0 && mask4(grid, c, r, (n) => n.elev > 0, true) !== 15) continue;

      const nearGrove = groveCenters.some(([gc, gr]) => Math.hypot(c - gc, r - gr) < 4.6);
      const roll = rng();

      if (nearGrove && roll < 0.46) {
        const slug = pick(treePool);
        sprites.push({
          genre: slug.startsWith("f") || slug.startsWith("n") ? "fantasy" : genre,
          slug,
          x: c * TILE + TILE * (0.28 + rng() * 0.44),
          y: r * TILE + TILE * (0.28 + rng() * 0.44),
          scaleMul: 1.0 + rng() * 0.28,
          flipX: rng() < 0.5,
          layer: "prop",
        });
      } else if (roll < 0.28) {
        const propSlug = pick(undergrowthPool);
        sprites.push({
          genre: propSlug.startsWith("f") || propSlug.startsWith("n") ? "fantasy" : genre,
          slug: propSlug,
          x: c * TILE + TILE * (0.25 + rng() * 0.5),
          y: r * TILE + TILE * (0.25 + rng() * 0.5),
          scaleMul: 0.68 + rng() * 0.24,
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
