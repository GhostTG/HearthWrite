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
  ensureGenreLoaded,
  getPixelAtlasTileCanvas,
  hasLoadedAtlasSprite,
  resolveSpriteSourceRect,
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

// Pixel-exact normalized crop bounds for v4.5 fantasy fortification sprites (71x61 h, 33x98 v)
const FW = {
  vW: 22, gStub: 6, hIn: 3 / 71, hEdge: 1 / 71, hMid: 35.5 / 71, hV0: 1 / 61, hV1: 60 / 61,
  vU0: 1 / 33, vU1: 32 / 33, vOpenN: 6 / 98, vMid0: 19 / 98, vHalf: 38 / 98, vMid1: 57 / 98, vCap1: 97 / 98,
} as const;

function drawFantasyWallSlice(
  ctx: CanvasRenderingContext2D, slug: "f15-castle-wall-h" | "f15-castle-wall-v",
  u0: number, v0: number, u1: number, v1: number, dx: number, dy: number, dw: number, dh: number,
): boolean {
  const atlas = ensureGenreLoaded("fantasy");
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const rect = atlas.bySlug.get(slug);
  const pageImg = rect ? (atlas.pages[rect.page ?? 0] ?? atlas.img) : null;
  if (!rect || !pageImg) return false;
  const src = resolveSpriteSourceRect(atlas, rect, pageImg);
  const sx = src.sx + src.sw * u0;
  const sy = src.sy + src.sh * v0;
  const sw = Math.max(1, src.sw * (u1 - u0));
  const sh = Math.max(1, src.sh * (v1 - v0));
  let deviceScale = 1;
  if (typeof ctx.getTransform === "function") {
    const m = ctx.getTransform();
    deviceScale = Math.max(0.25, Math.hypot(m.a, m.b));
  }
  const effectiveScale = Math.min(dw / sw, dh / sh) * deviceScale;
  const smooth = atlas.quality === "mobile" || effectiveScale < 0.5;
  ctx.save();
  ctx.imageSmoothingEnabled = smooth;
  if (smooth) ctx.imageSmoothingQuality = "high";
  ctx.drawImage(pageImg, sx, sy, sw, sh, dx, dy, dw, dh);
  ctx.restore();
  return true;
}

function drawFantasyWallTile(
  ctx: CanvasRenderingContext2D, c: number, r: number,
  hasN: boolean, hasE: boolean, hasS: boolean, hasW: boolean,
  mode: "straight" | "corner" | "gateV" | "gateH",
): void {
  const x0 = c * TILE;
  const y0 = r * TILE;
  const half = TILE * 0.5;
  const vx = Math.round(x0 + half - FW.vW * 0.5);

  if (mode === "gateV") {
    if (hasN) drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vMid0, FW.vU1, FW.vHalf, vx, y0, FW.vW, half + 1);
    if (hasS) drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vHalf, FW.vU1, FW.vMid1, vx, y0 + half, FW.vW, half + 1);
    return;
  }
  if (mode === "gateH") {
    const stubU = ((1 - FW.hIn * 2) * FW.gStub) / TILE;
    if (hasW) drawFantasyWallSlice(ctx, "f15-castle-wall-h", FW.hIn, FW.hV0, FW.hIn + stubU, FW.hV1, x0, y0, FW.gStub, TILE);
    if (hasE) drawFantasyWallSlice(ctx, "f15-castle-wall-h", 1 - FW.hIn - stubU, FW.hV0, 1 - FW.hIn, FW.hV1, x0 + TILE - FW.gStub, y0, FW.gStub + 1, TILE);
    return;
  }
  if (mode === "corner") {
    if (hasW) drawFantasyWallSlice(ctx, "f15-castle-wall-h", FW.hIn, FW.hV0, FW.hMid, FW.hV1, x0, y0, half, TILE);
    if (hasE) drawFantasyWallSlice(ctx, "f15-castle-wall-h", FW.hMid, FW.hV0, 1 - FW.hIn, FW.hV1, x0 + half, y0, half + 1, TILE);
    if (hasN) drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vMid0, FW.vU1, FW.vHalf, vx, y0, FW.vW, half + 1);
    if (hasS) drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vHalf, FW.vU1, FW.vMid1, vx, y0 + half, FW.vW, half + 1);
    return;
  }
  if (hasN || hasS) {
    if (!hasS) {
      drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vMid0, FW.vU1, FW.vHalf, vx, y0, FW.vW, half + 1);
      drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vMid1, FW.vU1, FW.vCap1, vx, y0 + half, FW.vW, half + 6);
    } else if (!hasN) {
      drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vOpenN, FW.vU1, FW.vMid1, vx, y0, FW.vW, TILE + 1);
    } else {
      drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, FW.vMid0, FW.vU1, FW.vMid1, vx, y0, FW.vW, TILE + 1);
    }
    return;
  }
  const u0 = hasW ? FW.hIn : FW.hEdge;
  const u1 = hasE ? 1 - FW.hIn : 1 - FW.hEdge;
  drawFantasyWallSlice(ctx, "f15-castle-wall-h", u0, FW.hV0, u1, FW.hV1, x0, y0, hasE ? TILE + 1 : TILE, TILE);
}

export function renderAutoTiledWalls(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  const isPostApoc = genre === "postApoc";
  const isFantasy = genre === "fantasy";
  const pass2: Array<{ c: number; r: number; kind: "corner" | "gateV" | "gateH" }> = [];

  // Pass 1: Draw continuous unified curtain wall tiles (cropped seamless masonry for Fantasy v4.5)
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
        const kind = isVertical ? "gateV" : "gateH";
        pass2.push({ c, r, kind });
        if (isFantasy) drawFantasyWallTile(ctx, c, r, hasN, hasE, hasS, hasW, kind);
        continue;
      }

      if (isPostApoc) {
        drawGridTile(ctx, "postApoc", hasN || hasS ? "34-fence-v" : "33-fence-h", c, r);
        continue;
      }

      const isCorner = (hasN || hasS) && (hasE || hasW);
      if (isCorner) {
        pass2.push({ c, r, kind: "corner" });
        if (isFantasy) {
          drawFantasyWallTile(ctx, c, r, hasN, hasE, hasS, hasW, "corner");
        } else {
          drawGridTile(ctx, genre, "39-stonewall-c", c, r);
          if (genre === "historical") drawGridTile(ctx, "historical", "32-castle-bastion", c, r);
        }
      } else if (isFantasy) {
        drawFantasyWallTile(ctx, c, r, hasN, hasE, hasS, hasW, "straight");
      } else if (hasN || hasS) {
        drawGridTile(ctx, genre, "38-stonewall-v", c, r);
      } else {
        drawGridTile(ctx, genre, "37-stonewall-h", c, r);
      }
    }
  }

  // Pass 2: Draw Y-sorted Corner Watchtowers & Full-Road-Width Gatehouses cleanly ON TOP of wall joints
  if (isFantasy) {
    pass2.sort((a, b) => a.r - b.r || a.c - b.c);
    for (const { c, r, kind } of pass2) {
      const cx = c * TILE + TILE * 0.5;
      if (kind === "corner") {
        drawPixelAtlasSprite(ctx, "fantasy", "f04-watchtower", cx, r * TILE + TILE * 0.02, TILE * 1.96);
      } else if (kind === "gateV") {
        drawPixelAtlasSprite(ctx, "fantasy", "f16-castle-gate-ew", cx, r * TILE + TILE * 0.72, TILE * 2.4);
      } else {
        drawPixelAtlasSprite(ctx, "fantasy", "f16-castle-gate", cx, r * TILE + TILE * 0.26, TILE * 2.02);
      }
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
