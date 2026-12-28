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
import {
  drawCrispPixelRoadTile,
  drawPixelAtlasSprite,
  getPixelAtlasTileCanvas,
  hasLoadedAtlasSprite,
  type PixelAtlasCompassDir,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";

export const TILE = 32;
export const COLS = Math.ceil(W / TILE); // 30
export const ROWS = Math.ceil(H / TILE); // 19
export const SPRITE_SCALE = TILE / 64;   // 0.5x -> true 64px-per-tile architectural scale!

// 4-bit cardinal bitmasks
export const BIT_N = 1;
export const BIT_E = 2;
export const BIT_S = 4;
export const BIT_W = 8;

export type TileCell = {
  water: boolean;
  road: boolean;
  plaza: boolean;
  wall: boolean;
  park: boolean;
  farm: boolean;
  elev: number; // 0 = base, 1 = raised plateau
  occupied: boolean;
};

export type PlacedSprite = {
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

export const COMPASS_TO_RAD: Record<PixelAtlasCompassDir, number> = {
  s: 0,
  se: Math.PI * 0.25,
  e: Math.PI * 0.5,
  ne: Math.PI * 0.75,
  n: Math.PI,
  nw: Math.PI * 1.25,
  w: Math.PI * 1.5,
  sw: Math.PI * 1.75,
};

export function hasAtlasSprite(genre: PixelAtlasGenre, slug: string): boolean {
  return hasLoadedAtlasSprite(genre, slug);
}

export function makeGrid(): TileCell[][] {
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

export function inBounds(c: number, r: number): boolean {
  return c >= 0 && c < COLS && r >= 0 && r < ROWS;
}

export function drawGridTile(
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
export function drawTrueScaleSprite(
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

export function mask4(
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

export function renderAutoTiledWater(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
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

export function renderAutoTiledCliffs(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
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

export function renderAutoTiledRoadsAndBridges(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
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

export function renderAutoTiledWalls(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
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

export function canPlaceFootprint(grid: TileCell[][], c: number, r: number, w: number, h: number): boolean {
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

export function markFootprint(grid: TileCell[][], c: number, r: number, w: number, h: number): void {
  for (let dr = 0; dr < h; dr++) {
    for (let dc = 0; dc < w; dc++) {
      if (inBounds(c + dc, r + dr)) grid[r + dr][c + dc].occupied = true;
    }
  }
}

export type RoadFrontage = { hasS: boolean; hasE: boolean; hasW: boolean; hasN: boolean };

/** Checks which cardinal sides of a building lot border a road or plaza tile. */
export function frontingRoadMask(grid: TileCell[][], c: number, r: number, w: number, h: number): RoadFrontage {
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

export const RADIAL_BUILDING_SLUGS = new Set([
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

export function buildingSupportsDir(genre: PixelAtlasGenre, slug: string, dir: PixelAtlasCompassDir): boolean {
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
