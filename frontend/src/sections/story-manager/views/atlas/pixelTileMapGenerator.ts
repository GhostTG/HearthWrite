import { H, W } from "./engine";
import { drawCrispPixelRoadTile, drawPixelAtlasSprite, getPixelAtlasTileCanvas, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";

export const TILE = 32;

export const COLS = Math.ceil(W / TILE);
 // 30
export const ROWS = Math.ceil(H / TILE);
 // 19
export const SPRITE_SCALE = TILE / 64;
   // 0.5x -> true 64px-per-tile architectural scale!

// 4-bit cardinal bitmasks
export const BIT_N = 1;

export const BIT_E = 2;

export const BIT_S = 4;

export const BIT_W = 8;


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


export type PlacedSprite = {
  genre: PixelAtlasGenre;
  slug: string;
  x: number;
  y: number; // ground-base Y for painter's Y-sort
  scaleMul: number;
  rotRad?: number;
  flipX?: boolean;
  layer: "ground" | "prop" | "building";
};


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
  const probe = getPixelAtlasTileCanvas(genre, slug, 64);
  if (!probe) return false;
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


type RoadSide = "south" | "east" | "west";


/**
 * Returns the valid doorway-facing road/plaza side (`south`, `east`, or `west`).
 * Intentionally NEVER returns `north`, so South-facing 3/4 buildings never spawn
 * with their front doors facing away from a northern road into empty grass!
 */
export function frontingRoadSide(grid: TileCell[][], c: number, r: number, w: number, h: number): RoadSide | null {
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
export function buildingFlipForSide(side: RoadSide, c: number, r: number): boolean {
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


export const GENRE_URBAN_KITS: Record<PixelAtlasGenre, GenreUrbanKit> = {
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

export { renderPixelCityMap } from "./pixelTileMapGeneratorLayers";
export { renderPixelEnvironmentMap } from "./pixelTileMapGeneratorDetails";
