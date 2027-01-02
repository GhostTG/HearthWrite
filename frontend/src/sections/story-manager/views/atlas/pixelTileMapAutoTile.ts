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
import type { SculptOp } from "./worldSculpt";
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

/** Returns true if world-pixel point `(wx, wy)` falls inside any user `clear_zone` mask. */
export function isInClearZone(
  wx: number,
  wy: number,
  sculptOps?: readonly SculptOp[],
  padPx = 0,
): boolean {
  if (!sculptOps?.length) return false;
  for (const op of sculptOps) {
    if (op.k !== "clear_zone") continue;
    const rad = Math.max(12, op.r * W * 0.9) + padPx;
    if (Math.hypot(wx - op.x * W, wy - op.y * H) <= rad) return true;
  }
  return false;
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

// Ground-flush 1:1 architectural scale (SPRITE_SCALE = 0.5) modular wall & welded corner kits
export type ModularWallKitSpec = {
  wallN: string;
  wallS: string;
  wallW: string;
  wallE: string;
  cornerNW: string;
  cornerNE: string;
  cornerSW: string;
  cornerSE: string;
  gateN: string;
  gateS: string;
  gateW: string;
  gateE: string;
  gateAlt?: { n: string; s: string; w: string; e: string };
  gateHSize: number;
  gateHHalfH: number;
  gateNHalfH?: number;
  gateVSize: number;
  belowGateVOffset: number;
  belowGateVFrac: number;
  legacyWallH?: string;
  legacyWallV?: string;
  legacyCornerTower?: { slug: string; size: number; halfH: number };
};

export const MODULAR_WALL_KITS: Partial<Record<PixelAtlasGenre, ModularWallKitSpec>> = {
  fantasy: {
    wallN: "f15-castle-wall-n", wallS: "f15-castle-wall-s", wallW: "f15-castle-wall-w", wallE: "f15-castle-wall-e",
    cornerNW: "f15-castle-corner-nw", cornerNE: "f15-castle-corner-ne", cornerSW: "f15-castle-corner-sw", cornerSE: "f15-castle-corner-se",
    gateN: "f16-castle-gate-n", gateS: "f16-castle-gate", gateW: "f16-castle-gate-w", gateE: "f16-castle-gate-e",
    gateHSize: Math.ceil(149 * SPRITE_SCALE) / 1.15, gateHHalfH: Math.round(100 * SPRITE_SCALE) * 0.5,
    gateVSize: Math.ceil(176 * SPRITE_SCALE) / 1.15, belowGateVOffset: 6, belowGateVFrac: 12 / 64,
    legacyWallH: "f15-castle-wall-h", legacyWallV: "f15-castle-wall-v",
    legacyCornerTower: { slug: "f04-watchtower-n", size: TILE * 1.79, halfH: 33 },
  },
  historical: {
    wallN: "h15-bastion-wall-n", wallS: "h15-bastion-wall-s", wallW: "h15-bastion-wall-w", wallE: "h15-bastion-wall-e",
    cornerNW: "h15-bastion-corner-nw", cornerNE: "h15-bastion-corner-ne", cornerSW: "h15-bastion-corner-sw", cornerSE: "h15-bastion-corner-se",
    gateN: "14-gate-n", gateS: "14-gate", gateW: "14-gate-w", gateE: "14-gate-e",
    gateHSize: Math.ceil(110 * SPRITE_SCALE) / 1.15, gateHHalfH: TILE * 0.5,
    gateVSize: Math.ceil(124 * SPRITE_SCALE) / 1.15, belowGateVOffset: 14, belowGateVFrac: 28 / 64,
  },
  scifi: {
    wallN: "s15-energy-wall-n", wallS: "s15-energy-wall-s", wallW: "s15-energy-wall-w", wallE: "s15-energy-wall-e",
    cornerNW: "s15-energy-corner-nw", cornerNE: "s15-energy-corner-ne", cornerSW: "s15-energy-corner-sw", cornerSE: "s15-energy-corner-se",
    gateN: "13-airlock-gate-n", gateS: "13-airlock-gate", gateW: "13-airlock-gate-w", gateE: "13-airlock-gate-e",
    gateAlt: { n: "s117-laser-fence-gate-n", s: "s117-laser-fence-gate", w: "s117-laser-fence-gate-w", e: "s117-laser-fence-gate-e" },
    gateHSize: Math.ceil(124 * SPRITE_SCALE) / 1.15, gateHHalfH: Math.round(82 * SPRITE_SCALE) * 0.5,
    gateVSize: Math.ceil(145 * SPRITE_SCALE) / 1.15, belowGateVOffset: 19, belowGateVFrac: 38 / 64,
  },
  postApoc: {
    wallN: "p15-scrap-wall-n", wallS: "p15-scrap-wall-s", wallW: "p15-scrap-wall-w", wallE: "p15-scrap-wall-e",
    cornerNW: "p15-scrap-corner-nw", cornerNE: "p15-scrap-corner-ne", cornerSW: "p15-scrap-corner-sw", cornerSE: "p15-scrap-corner-se",
    gateN: "p93-barbed-gatehouse-n", gateS: "p93-barbed-gatehouse", gateW: "p93-barbed-gatehouse-w", gateE: "p93-barbed-gatehouse-e",
    gateHSize: Math.ceil(119 * SPRITE_SCALE) / 1.15, gateHHalfH: Math.round(86 * SPRITE_SCALE) * 0.5,
    gateNHalfH: Math.round(76 * SPRITE_SCALE) * 0.5,
    gateVSize: Math.ceil(136 * SPRITE_SCALE) / 1.15, belowGateVOffset: 17, belowGateVFrac: 34 / 64,
  },
};

type ModularWallKind = "straightH" | "straightV" | "corner" | "gateH" | "gateV";
type ModularWallCell = {
  c: number; r: number; hasN: boolean; hasE: boolean; hasS: boolean; hasW: boolean;
  kind: ModularWallKind; isEast: boolean; isNorth: boolean;
};

function drawModularKitSprite(
  ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, slug: string,
  dx: number, dy: number, dw: number, dh: number, v0 = 0, flipX = false,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const rect = atlas.bySlug.get(slug);
  const pageImg = rect ? (atlas.pages[rect.page ?? 0] ?? atlas.img) : null;
  if (!rect || !pageImg) return false;
  const src = resolveSpriteSourceRect(atlas, rect, pageImg);
  const sy = src.sy + src.sh * v0;
  const sh = Math.max(1, src.sh * (1 - v0));
  const m = typeof ctx.getTransform === "function" ? ctx.getTransform() : null;
  const deviceScale = m ? Math.max(0.25, Math.hypot(m.a, m.b)) : 1;
  const smooth = atlas.quality === "mobile" || Math.min(dw / src.sw, dh / sh) * deviceScale < 0.5;
  ctx.save();
  ctx.imageSmoothingEnabled = smooth;
  if (smooth) ctx.imageSmoothingQuality = "high";
  if (flipX) {
    ctx.translate(dx + dw, dy);
    ctx.scale(-1, 1);
    ctx.drawImage(pageImg, src.sx, sy, src.sw, sh, 0, 0, dw, dh);
  } else {
    ctx.drawImage(pageImg, src.sx, sy, src.sw, sh, dx, dy, dw, dh);
  }
  ctx.restore();
  return true;
}

function drawWallBottomAO(ctx: CanvasRenderingContext2D, x: number, yBottom: number, w: number): void {
  ctx.save();
  ctx.fillStyle = "rgba(12, 18, 22, 0.22)";
  ctx.fillRect(x, yBottom - 1, w, 2.5);
  ctx.fillStyle = "rgba(12, 18, 22, 0.10)";
  ctx.fillRect(x, yBottom + 1.5, w, 1.5);
  ctx.restore();
}

function drawModularHorizWall(
  ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, kit: ModularWallKitSpec,
  x0: number, y0: number, isNorth: boolean, hasE: boolean,
): void {
  const dw = hasE ? TILE + 0.5 : TILE;
  drawWallBottomAO(ctx, x0, y0 + TILE, dw);
  if (!drawModularKitSprite(ctx, genre, isNorth ? kit.wallN : kit.wallS, x0, y0, dw, TILE) && kit.legacyWallH) {
    drawModularKitSprite(ctx, genre, kit.legacyWallH, x0, y0, dw, TILE);
  }
}

function drawModularVertWall(
  ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, kit: ModularWallKitSpec,
  x0: number, y0: number, isEast: boolean, hasS: boolean, belowGateV: boolean,
): void {
  const dy = belowGateV ? y0 + kit.belowGateVOffset : y0;
  const dh = (belowGateV ? TILE - kit.belowGateVOffset : TILE) + (hasS ? 0.5 : 0);
  const v0 = belowGateV ? kit.belowGateVFrac : 0;
  if (!drawModularKitSprite(ctx, genre, isEast ? kit.wallE : kit.wallW, x0, dy, TILE, dh, v0) && kit.legacyWallV) {
    drawModularKitSprite(ctx, genre, kit.legacyWallV, x0 + 4, dy, 24, dh, v0, isEast);
  }
  if (belowGateV) {
    ctx.save();
    ctx.fillStyle = "rgba(14, 16, 22, 0.34)";
    ctx.fillRect(x0 + 4, dy, 23.5, 1.5);
    ctx.fillStyle = "rgba(14, 16, 22, 0.14)";
    ctx.fillRect(x0 + 4.5, dy + 1.5, 22.5, 1.5);
    ctx.restore();
  }
}

function pickModularCornerSlug(kit: ModularWallKitSpec, cell: ModularWallCell): string {
  const southArm = cell.hasS ? true : !cell.hasN && cell.isNorth;
  const eastArm = cell.hasE && !cell.hasW ? true : cell.hasW && !cell.hasE ? false : !cell.isEast;
  if (southArm) return eastArm ? kit.cornerNW : kit.cornerNE;
  return eastArm ? kit.cornerSW : kit.cornerSE;
}

function drawModularCorner(
  ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, kit: ModularWallKitSpec,
  atlas: NonNullable<ReturnType<typeof ensureGenreLoaded>>, cell: ModularWallCell,
): void {
  const x0 = cell.c * TILE, y0 = cell.r * TILE;
  const slug = pickModularCornerSlug(kit, cell);
  const rect = atlas.bySlug.get(slug);
  if (rect && rect.w > 0) {
    if (!cell.hasS) drawWallBottomAO(ctx, x0, y0 + TILE, TILE);
    const dh = TILE * (rect.h / rect.w);
    drawModularKitSprite(ctx, genre, slug, x0, (cell.r + 1) * TILE - dh, TILE, dh);
    return;
  }
  // Fallback ONLY when a mock/legacy atlas lacks the 8-sprite modular corner kit
  if (cell.hasE || cell.hasW) drawModularHorizWall(ctx, genre, kit, x0, y0, cell.isNorth, cell.hasE);
  if (cell.hasN || cell.hasS) drawModularVertWall(ctx, genre, kit, x0, y0, cell.isEast, cell.hasS, false);
  if (kit.legacyCornerTower) {
    const t = kit.legacyCornerTower;
    drawPixelAtlasSprite(ctx, genre, t.slug, x0 + TILE * 0.5, (cell.r + 1) * TILE - t.halfH, t.size);
  }
}

type WallDrawItem = {
  y: number;
  order: number;
  draw: (ctx: CanvasRenderingContext2D) => void;
};

function findWallBounds(grid: TileCell[][]): { minC: number; maxC: number; minR: number; maxR: number } {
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
  return { minC, maxC, minR, maxR };
}

function resolveModularGateSlug(
  atlas: NonNullable<ReturnType<typeof ensureGenreLoaded>>, primary: string, alt?: string,
): string {
  if (atlas.bySlug.has(primary) || !alt) return primary;
  return atlas.bySlug.has(alt) ? alt : primary;
}

function collectModularWallDrawItems(
  grid: TileCell[][], genre: PixelAtlasGenre, kit: ModularWallKitSpec,
): WallDrawItem[] | null {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) {
    return kit.legacyWallH ? [] : null;
  }
  const hasKit = atlas.bySlug.has(kit.wallN) || atlas.bySlug.has(kit.wallS);
  if (!hasKit && !kit.legacyWallH) return null;

  const { minC, maxC, minR, maxR } = findWallBounds(grid);
  if (maxC < 0) return [];
  const midC = (minC + maxC) * 0.5, midR = (minR + maxR) * 0.5;

  const byRow: ModularWallCell[][] = Array.from({ length: ROWS }, () => []);
  const cellKind: Array<Array<ModularWallKind | null>> = Array.from({ length: ROWS }, () =>
    new Array<ModularWallKind | null>(COLS).fill(null),
  );
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].wall || grid[r][c].water) continue;
      const m = mask4(grid, c, r, (n) => n.wall, false);
      const hasN = (m & BIT_N) !== 0, hasE = (m & BIT_E) !== 0, hasS = (m & BIT_S) !== 0, hasW = (m & BIT_W) !== 0;
      const kind: ModularWallKind = grid[r][c].road
        ? ((hasN || hasS) && !(hasE && hasW) ? "gateV" : "gateH")
        : (hasN || hasS) && (hasE || hasW) ? "corner" : hasN || hasS ? "straightV" : "straightH";
      cellKind[r][c] = kind;
      byRow[r].push({ c, r, hasN, hasE, hasS, hasW, kind, isEast: maxC > minC && c > midC, isNorth: maxR > minR && r <= midR });
    }
  }

  // True 3/4 Painter's Y-Order items per row (North -> South): order 0 = straight walls, order 1 = corners & gates
  const items: WallDrawItem[] = [];
  for (let r = 0; r < ROWS; r++) {
    const rowCells = byRow[r];
    if (rowCells.length === 0) continue;
    const y0 = r * TILE;
    const sortY = (r + 1) * TILE;

    for (const cell of rowCells) {
      const x0 = cell.c * TILE;
      const belowGateV = r > 0 && cellKind[r - 1][cell.c] === "gateV";
      if (cell.kind === "straightH") {
        items.push({ y: sortY, order: 0, draw: (ctx) => drawModularHorizWall(ctx, genre, kit, x0, y0, cell.isNorth, cell.hasE) });
      } else if (cell.kind === "straightV") {
        items.push({ y: sortY, order: 0, draw: (ctx) => drawModularVertWall(ctx, genre, kit, x0, y0, cell.isEast, cell.hasS, belowGateV) });
      } else if (cell.kind === "corner") {
        items.push({
          y: sortY,
          order: 0,
          draw: (ctx) => {
            if (cell.hasE && cell.hasW) drawModularHorizWall(ctx, genre, kit, x0, y0, cell.isNorth, true);
            if (cell.hasN && cell.hasS && !belowGateV) drawModularVertWall(ctx, genre, kit, x0, y0, cell.isEast, false, false);
          },
        });
      }
    }

    for (const cell of rowCells) {
      const cx = cell.c * TILE + TILE * 0.5;
      if (cell.kind === "corner") {
        items.push({ y: sortY, order: 1, draw: (ctx) => drawModularCorner(ctx, genre, kit, atlas, cell) });
      } else if (cell.kind === "gateH") {
        const primary = cell.isNorth ? kit.gateN : kit.gateS;
        const alt = kit.gateAlt ? (cell.isNorth ? kit.gateAlt.n : kit.gateAlt.s) : undefined;
        const slug = resolveModularGateSlug(atlas, primary, alt);
        const halfH = cell.isNorth && kit.gateNHalfH !== undefined ? kit.gateNHalfH : kit.gateHHalfH;
        const gy = (r + 1) * TILE - halfH;
        items.push({ y: sortY, order: 1, draw: (ctx) => { drawPixelAtlasSprite(ctx, genre, slug, cx, gy, kit.gateHSize); } });
      } else if (cell.kind === "gateV") {
        const primary = cell.isEast ? kit.gateE : kit.gateW;
        const alt = kit.gateAlt ? (cell.isEast ? kit.gateAlt.e : kit.gateAlt.w) : undefined;
        const slug = resolveModularGateSlug(atlas, primary, alt);
        const gy = y0 + TILE * 0.5;
        items.push({ y: sortY, order: 1, draw: (ctx) => { drawPixelAtlasSprite(ctx, genre, slug, cx, gy, kit.gateVSize); } });
      }
    }
  }
  return items;
}

const PA_GATE_H_SIZE = Math.ceil(119 * SPRITE_SCALE) / 1.15;
const PA_GATE_H_HALF_H = Math.round(86 * SPRITE_SCALE) * 0.5;
const PA_GATE_V_SIZE = Math.ceil(136 * SPRITE_SCALE) / 1.15;
const SF_GATE_H_SIZE = Math.ceil(124 * SPRITE_SCALE) / 1.15;
const SF_GATE_H_HALF_H = Math.round(82 * SPRITE_SCALE) * 0.5;
const SF_GATE_V_SIZE = Math.ceil(145 * SPRITE_SCALE) / 1.15;

function collectLegacyWallDrawItems(grid: TileCell[][], genre: PixelAtlasGenre): WallDrawItem[] {
  const { minC, maxC, minR, maxR } = findWallBounds(grid);
  if (maxC < 0) return [];
  const midC = (minC + maxC) * 0.5, midR = (minR + maxR) * 0.5;
  const isPostApoc = genre === "postApoc";
  const isSciFi = genre === "scifi";
  const items: WallDrawItem[] = [];

  for (let r = 0; r < ROWS; r++) {
    const sortY = (r + 1) * TILE;
    for (let c = 0; c < COLS; c++) {
      if (!grid[r][c].wall || grid[r][c].water) continue;
      const m = mask4(grid, c, r, (n) => n.wall, false);
      const hasN = (m & BIT_N) !== 0, hasE = (m & BIT_E) !== 0, hasS = (m & BIT_S) !== 0, hasW = (m & BIT_W) !== 0;

      if (grid[r][c].road) {
        const isGateV = (hasN || hasS) && !(hasE && hasW);
        const isEast = maxC > minC && c > midC;
        const isNorth = maxR > minR && r <= midR;
        const cx = c * TILE + TILE * 0.5;
        if (genre === "historical") {
          const slug = isGateV ? (isEast ? "14-gate-e" : "14-gate-w") : (isNorth ? "14-gate-n" : "14-gate");
          const size = isGateV ? TILE * 1.55 : TILE * 1.45;
          const gy = r * TILE + TILE * 0.5;
          items.push({ y: sortY, order: 1, draw: (ctx) => { drawPixelAtlasSprite(ctx, "historical", slug, cx, gy, size); } });
        } else if (isSciFi) {
          const slug = isGateV
            ? (isEast ? "13-airlock-gate-e" : "13-airlock-gate-w")
            : (isNorth ? "13-airlock-gate-n" : "13-airlock-gate");
          const size = isGateV ? SF_GATE_V_SIZE : SF_GATE_H_SIZE;
          const gy = isGateV ? r * TILE + TILE * 0.5 : sortY - SF_GATE_H_HALF_H;
          items.push({ y: sortY, order: 1, draw: (ctx) => { drawPixelAtlasSprite(ctx, "scifi", slug, cx, gy, size); } });
        } else if (isPostApoc) {
          const slug = isGateV
            ? (isEast ? "p93-barbed-gatehouse-e" : "p93-barbed-gatehouse-w")
            : (isNorth ? "p93-barbed-gatehouse-n" : "p93-barbed-gatehouse");
          const size = isGateV ? PA_GATE_V_SIZE : PA_GATE_H_SIZE;
          const gy = isGateV ? r * TILE + TILE * 0.5 : sortY - PA_GATE_H_HALF_H;
          items.push({ y: sortY, order: 1, draw: (ctx) => { drawPixelAtlasSprite(ctx, "postApoc", slug, cx, gy, size); } });
        } else {
          items.push({ y: sortY, order: 1, draw: (ctx) => { drawGridTile(ctx, genre, "36-fence-gate", c, r); } });
        }
        continue;
      }

      if (isPostApoc) {
        const slug = hasN || hasS ? "34-fence-v" : "33-fence-h";
        items.push({ y: sortY, order: 0, draw: (ctx) => { drawGridTile(ctx, "postApoc", slug, c, r); } });
      } else if (isSciFi) {
        if ((hasN || hasS) && (hasE || hasW)) {
          const cx = c * TILE + TILE * 0.5;
          items.push({ y: sortY, order: 1, draw: (ctx) => { drawPixelAtlasSprite(ctx, "scifi", "s47-energy-pylon", cx, sortY - 16, TILE * 1.15); } });
        } else {
          const slug = hasN || hasS ? "s46-energy-wall-v" : "s45-energy-wall-h";
          items.push({ y: sortY, order: 0, draw: (ctx) => { drawGridTile(ctx, "scifi", slug, c, r); } });
        }
      } else if ((hasN || hasS) && (hasE || hasW)) {
        items.push({
          y: sortY,
          order: 0,
          draw: (ctx) => {
            drawGridTile(ctx, genre, "39-stonewall-c", c, r);
            if (genre === "historical") drawGridTile(ctx, "historical", "32-castle-bastion", c, r);
          },
        });
      } else {
        const slug = hasN || hasS ? "38-stonewall-v" : "37-stonewall-h";
        items.push({ y: sortY, order: 0, draw: (ctx) => { drawGridTile(ctx, genre, slug, c, r); } });
      }
    }
  }
  return items;
}

function collectAutoTiledWallDrawItems(grid: TileCell[][], genre: PixelAtlasGenre): WallDrawItem[] {
  const kit = MODULAR_WALL_KITS[genre];
  if (kit) {
    const modularItems = collectModularWallDrawItems(grid, genre, kit);
    if (modularItems !== null) return modularItems;
  }
  return collectLegacyWallDrawItems(grid, genre);
}

export function renderAutoTiledWalls(ctx: CanvasRenderingContext2D, grid: TileCell[][], genre: PixelAtlasGenre): void {
  const items = collectAutoTiledWallDrawItems(grid, genre);
  items.sort((a, b) => a.y - b.y || a.order - b.order);
  for (const item of items) item.draw(ctx);
}

/** Interleaves city walls, gatehouses, buildings, trees, and vehicles into one Y-sorted painter's draw list. */
export function renderYSortedSpritesAndWalls(
  ctx: CanvasRenderingContext2D,
  sprites: readonly PlacedSprite[],
  grid: TileCell[][],
  genre: PixelAtlasGenre,
): void {
  const drawList: WallDrawItem[] = [
    ...sprites.map((sp) => ({
      y: sp.y,
      order: 0,
      draw: (c: CanvasRenderingContext2D) => {
        drawTrueScaleSprite(c, sp.genre, sp.slug, sp.x, sp.y, sp.scaleMul, sp.rotRad ?? 0, sp.flipX ?? false);
      },
    })),
    ...collectAutoTiledWallDrawItems(grid, genre),
  ];
  drawList.sort((a, b) => a.y - b.y || a.order - b.order);
  for (const item of drawList) item.draw(ctx);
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

export function buildingSupportsDir(
  genre: PixelAtlasGenre,
  slug: string,
  dir: PixelAtlasCompassDir,
  assumeDirectional = false,
): boolean {
  if (dir === "s" || RADIAL_BUILDING_SLUGS.has(slug)) return true;
  if (assumeDirectional) return dir === "n" || dir === "e" || dir === "w";
  if (hasAtlasSprite(genre, `${slug}-${dir}`)) return true;
  if (dir === "w" && hasAtlasSprite(genre, `${slug}-e`)) return true;
  return false;
}
