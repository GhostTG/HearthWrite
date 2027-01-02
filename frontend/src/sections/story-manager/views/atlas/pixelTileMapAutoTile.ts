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

// Pixel-exact normalized crop bounds & calibrated scales for v4.5 fantasy fortification sprites
const FW = {
  vW: 24, gStub: 4, hIn: 3 / 71, hEdge: 1 / 71, hMid: 35.5 / 71, hV0: 1 / 61, hV1: 60 / 61,
  vU0: 1 / 33, vU1: 32 / 33, vOpenN: 6 / 98, vMid0: 19 / 98, vHalf: 38 / 98, vMid1: 57 / 98, vCap1: 97 / 98,
  // Ground-flush calibrated sizes: watchtower-n (88x163 -> 36x66), N/S gates (149x100 -> 74x50), E/W gates (55x176 -> 28x88)
  towerSize: TILE * 1.79, towerHalfH: 33, gateHSize: TILE * 2.02, gateHHalfH: 25, gateVSize: TILE * 2.4, gateVOffsetY: 22,
} as const;

type FantasyWallKind = "straightH" | "straightV" | "corner" | "gateH" | "gateV";
type FantasyWallCell = {
  c: number; r: number; hasN: boolean; hasE: boolean; hasS: boolean; hasW: boolean;
  kind: FantasyWallKind; isEast: boolean; isNorth: boolean;
};

function drawFantasyWallSlice(
  ctx: CanvasRenderingContext2D, slug: "f15-castle-wall-h" | "f15-castle-wall-v",
  u0: number, v0: number, u1: number, v1: number,
  dx: number, dy: number, dw: number, dh: number, flipX = false,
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
  const m = typeof ctx.getTransform === "function" ? ctx.getTransform() : null;
  const deviceScale = m ? Math.max(0.25, Math.hypot(m.a, m.b)) : 1;
  const smooth = atlas.quality === "mobile" || Math.min(dw / sw, dh / sh) * deviceScale < 0.5;
  ctx.save();
  ctx.imageSmoothingEnabled = smooth;
  if (smooth) ctx.imageSmoothingQuality = "high";
  if (flipX) {
    ctx.translate(dx + dw, dy);
    ctx.scale(-1, 1);
    ctx.drawImage(pageImg, sx, sy, sw, sh, 0, 0, dw, dh);
  } else {
    ctx.drawImage(pageImg, sx, sy, sw, sh, dx, dy, dw, dh);
  }
  ctx.restore();
  return true;
}

function drawFantasyHorizWallSegment(
  ctx: CanvasRenderingContext2D, u0: number, u1: number, dx: number, dy: number, dw: number,
): void {
  ctx.save();
  ctx.fillStyle = "rgba(12, 18, 22, 0.24)";
  ctx.fillRect(dx, dy + TILE - 1, dw, 3);
  ctx.fillStyle = "rgba(12, 18, 22, 0.11)";
  ctx.fillRect(dx, dy + TILE + 2, dw, 2);
  ctx.restore();
  drawFantasyWallSlice(ctx, "f15-castle-wall-h", u0, FW.hV0, u1, FW.hV1, dx, dy, dw, TILE);
}

function drawFantasyVertWallSegment(
  ctx: CanvasRenderingContext2D, vx: number, dy: number, dh: number,
  v0: number, v1: number, isEast: boolean, topSeam = false,
): void {
  const vw = FW.vW;
  // Directional NW-sun cast shadow onto grass to the East + subtle West base AO
  ctx.save();
  ctx.fillStyle = "rgba(12, 18, 22, 0.16)";
  ctx.fillRect(vx - 2, dy, 2, dh);
  ctx.fillStyle = "rgba(12, 18, 22, 0.30)";
  ctx.fillRect(vx + vw, dy, 3, dh);
  ctx.fillStyle = "rgba(12, 18, 22, 0.19)";
  ctx.fillRect(vx + vw + 3, dy, 3, dh);
  ctx.fillStyle = "rgba(12, 18, 22, 0.09)";
  ctx.fillRect(vx + vw + 6, dy, 2, dh);
  ctx.restore();

  if (!drawFantasyWallSlice(ctx, "f15-castle-wall-v", FW.vU0, v0, FW.vU1, v1, vx, dy, vw, dh, isEast)) return;

  // 3D stone elevation cues: shaded East masonry flank + ashlar ticks, merlon drop shadow, sunlit West edge, crisp outlines
  ctx.save();
  ctx.fillStyle = isEast ? "rgba(38, 36, 46, 0.34)" : "rgba(40, 38, 48, 0.40)";
  ctx.fillRect(vx + vw - 4, dy, 4, dh);
  ctx.fillStyle = "rgba(22, 20, 28, 0.28)";
  ctx.fillRect(vx + vw - 2, dy, 2, dh);
  ctx.fillStyle = "rgba(16, 14, 22, 0.32)";
  for (let ty = Math.ceil(dy / 8) * 8; ty < dy + dh - 1; ty += 8) ctx.fillRect(vx + vw - 4, ty, 3, 1);
  if (!isEast) {
    ctx.fillStyle = "rgba(24, 22, 30, 0.24)";
    ctx.fillRect(vx + 7, dy, 2, dh);
  }
  ctx.fillStyle = "rgba(255, 248, 232, 0.22)";
  ctx.fillRect(vx + 1, dy, 1, dh);
  ctx.fillStyle = "rgba(20, 18, 24, 0.80)";
  ctx.fillRect(vx, dy, 1, dh);
  ctx.fillRect(vx + vw - 1, dy, 1, dh);
  if (topSeam) {
    ctx.fillStyle = "rgba(14, 16, 22, 0.36)";
    ctx.fillRect(vx + 1, dy, vw - 2, 2);
    ctx.fillStyle = "rgba(14, 16, 22, 0.16)";
    ctx.fillRect(vx + 2, dy + 2, vw - 4, 2);
  }
  ctx.restore();
}

function renderFantasyWalls(ctx: CanvasRenderingContext2D, grid: TileCell[][]): void {
  const atlas = ensureGenreLoaded("fantasy");
  if (!atlas || atlas.status !== "ready" || !atlas.img) return;

  let minC = COLS, maxC = -1, minR = ROWS, maxR = -1;
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].wall || grid[r][c].water) continue;
      if (c < minC) minC = c;
      if (c > maxC) maxC = c;
      if (r < minR) minR = r;
      if (r > maxR) maxR = r;
    }
  }
  if (maxC < 0) return;
  const midC = (minC + maxC) * 0.5;
  const midR = (minR + maxR) * 0.5;

  const byRow: FantasyWallCell[][] = Array.from({ length: ROWS }, () => []);
  const cellKind: Array<Array<FantasyWallKind | null>> = Array.from({ length: ROWS }, () =>
    new Array<FantasyWallKind | null>(COLS).fill(null),
  );
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].wall || grid[r][c].water) continue;
      const m = mask4(grid, c, r, (n) => n.wall, false);
      const hasN = (m & BIT_N) !== 0, hasE = (m & BIT_E) !== 0, hasS = (m & BIT_S) !== 0, hasW = (m & BIT_W) !== 0;
      const kind: FantasyWallKind = grid[r][c].road
        ? ((hasN || hasS) && !(hasE && hasW) ? "gateV" : "gateH")
        : (hasN || hasS) && (hasE || hasW) ? "corner" : hasN || hasS ? "straightV" : "straightH";
      cellKind[r][c] = kind;
      byRow[r].push({ c, r, hasN, hasE, hasS, hasW, kind, isEast: maxC > minC && c > midC, isNorth: maxR > minR && r <= midR });
    }
  }

  const half = TILE * 0.5;
  const stubU = ((1 - FW.hIn * 2) * FW.gStub) / TILE;

  // True 3/4 Painter's Y-Order sweep (North -> South): A) walls behind row r -> B) towers/gates -> C) south-emerging walls
  for (let r = 0; r < ROWS; r++) {
    const rowCells = byRow[r];
    if (rowCells.length === 0) continue;
    const y0 = r * TILE;

    for (const { c, hasN, hasE, hasS, hasW, kind, isEast } of rowCells) {
      const x0 = c * TILE;
      const vx = Math.round(x0 + half - FW.vW * 0.5);
      const belowGateV = r > 0 && cellKind[r - 1][c] === "gateV";
      if (kind === "straightH") {
        drawFantasyHorizWallSegment(ctx, hasW ? FW.hIn : FW.hEdge, hasE ? 1 - FW.hIn : 1 - FW.hEdge, x0, y0, hasE ? TILE + 1 : TILE);
      } else if (kind === "straightV") {
        if (belowGateV) {
          drawFantasyVertWallSegment(ctx, vx, y0 + half, hasS ? half + 1 : half + 6, hasS ? FW.vHalf : FW.vMid1, hasS ? FW.vMid1 : FW.vCap1, isEast, true);
        } else if (!hasS) {
          drawFantasyVertWallSegment(ctx, vx, y0, half + 1, FW.vMid0, FW.vHalf, isEast);
          drawFantasyVertWallSegment(ctx, vx, y0 + half, half + 6, FW.vMid1, FW.vCap1, isEast);
        } else {
          drawFantasyVertWallSegment(ctx, vx, y0, TILE + 1, hasN ? FW.vMid0 : FW.vOpenN, FW.vMid1, isEast);
        }
      } else if (kind === "corner") {
        if (hasW) drawFantasyHorizWallSegment(ctx, FW.hIn, FW.hMid, x0, y0, half);
        if (hasE) drawFantasyHorizWallSegment(ctx, FW.hMid, 1 - FW.hIn, x0 + half, y0, half + 1);
        if (hasN && !belowGateV) drawFantasyVertWallSegment(ctx, vx, y0, half + 1, FW.vMid0, FW.vHalf, isEast);
      } else if (kind === "gateH") {
        if (hasW) drawFantasyHorizWallSegment(ctx, FW.hIn, FW.hIn + stubU, x0, y0, FW.gStub);
        if (hasE) drawFantasyHorizWallSegment(ctx, 1 - FW.hIn - stubU, 1 - FW.hIn, x0 + TILE - FW.gStub, y0, FW.gStub + 1);
      }
    }

    for (const { c, kind, isEast, isNorth } of rowCells) {
      const cx = c * TILE + half;
      if (kind === "corner") {
        drawPixelAtlasSprite(ctx, "fantasy", "f04-watchtower-n", cx, (r + 1) * TILE - FW.towerHalfH, FW.towerSize);
      } else if (kind === "gateH") {
        drawPixelAtlasSprite(ctx, "fantasy", isNorth ? "f16-castle-gate-n" : "f16-castle-gate", cx, (r + 1) * TILE - FW.gateHHalfH, FW.gateHSize);
      } else if (kind === "gateV") {
        drawPixelAtlasSprite(ctx, "fantasy", isEast ? "f16-castle-gate-e" : "f16-castle-gate-w", cx, y0 + FW.gateVOffsetY, FW.gateVSize);
      }
    }

    for (const cell of rowCells) {
      if (cell.kind !== "corner" || !cell.hasS) continue;
      const vx = Math.round(cell.c * TILE + half - FW.vW * 0.5);
      drawFantasyVertWallSegment(ctx, vx, y0 + half, half + 1, FW.vHalf, FW.vMid1, cell.isEast, true);
    }
  }
}

export function renderAutoTiledWalls(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  if (genre === "fantasy") {
    renderFantasyWalls(ctx, grid);
    return;
  }
  const isPostApoc = genre === "postApoc";
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].wall || grid[r][c].water || grid[r][c].road) continue;
      const m = mask4(grid, c, r, (n) => n.wall, false);
      const hasN = (m & BIT_N) !== 0, hasE = (m & BIT_E) !== 0, hasS = (m & BIT_S) !== 0, hasW = (m & BIT_W) !== 0;
      if (isPostApoc) {
        drawGridTile(ctx, "postApoc", hasN || hasS ? "34-fence-v" : "33-fence-h", c, r);
      } else if ((hasN || hasS) && (hasE || hasW)) {
        drawGridTile(ctx, genre, "39-stonewall-c", c, r);
        if (genre === "historical") drawGridTile(ctx, "historical", "32-castle-bastion", c, r);
      } else {
        drawGridTile(ctx, genre, hasN || hasS ? "38-stonewall-v" : "37-stonewall-h", c, r);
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
