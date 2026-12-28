import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import type { PixelAtlasCompassDir, PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import {
  getGenreRoadPalette,
  getGenreSidewalkSpec,
  type GenreRoadPalette,
  type SidewalkSlabSpec,
} from "./atlasPixelAtlasTiles";

export type ExtendedPathVariant =
  | "paved_runner"
  | "flared_stoop"
  | "stepping_stones"
  | "bordered_drive"
  | "curved_spur";

export type DirtTrailPalette = {
  base: string;
  alt: string;
  edge: string;
  pebble: string;
};

export interface BuildingTransitionOptions {
  roadSurface?: "road" | "dirt" | "plaza";
  variant?: ExtendedPathVariant;
  reachMul?: number;
  dirtPalette?: DirtTrailPalette;
  /** Exact world-space road sidewalk edge to snap the walkway flush against (optional). */
  snapEdgeX?: number;
  snapEdgeY?: number;
}

/**
 * 3/4-isometric doorway outward vectors for all 8 compass headings.
 * Diagonals use the exact 3/4 building doorway projection (~0.56, 0.83) so walkways
 * align squarely with diagonal building facades and terminate cleanly at sidewalks.
 */
const DOORWAY_VECTORS: Record<PixelAtlasCompassDir, readonly [number, number]> = {
  s:  [0, 1],
  se: [0.58, 0.815],
  e:  [1, 0],
  ne: [0.58, -0.815],
  n:  [0, -1],
  nw: [-0.58, -0.815],
  w:  [-1, 0],
  sw: [-0.58, 0.815],
};

function cellHash(ix: number, iy: number, salt: number): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(salt, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0);
}

const DEFAULT_DIRT_PALETTE: DirtTrailPalette = {
  base: AP.c175,
  alt: AP.c176,
  edge: AP.c177,
  pebble: AP.c178,
};

/**
 * Subtle organic terrain-hugging foundation skirt beneath the building footprint.
 */
function drawFoundationSkirt(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  st: GenreRoadPalette,
  roadSurface: "road" | "dirt" | "plaza",
): void {
  const rx = Math.max(12, Math.round(size * 0.44));
  const ry = Math.max(8, Math.round(size * 0.27));
  const sy = Math.round(y + size * 0.22);

  ctx.save();
  const skirtCol =
    roadSurface === "dirt"
      ? "rgba(62, 52, 34, 0.24)"
      : genre === "contemporary"
        ? "rgba(52, 62, 56, 0.20)"
        : genre === "scifi"
          ? "rgba(28, 42, 52, 0.28)"
          : genre === "postApoc"
            ? "rgba(64, 54, 42, 0.26)"
            : "rgba(42, 46, 30, 0.24)";
  ctx.fillStyle = skirtCol;
  ctx.beginPath();
  ctx.ellipse(x, sy, rx, ry, 0, 0, Math.PI * 2);
  ctx.fill();

  const salt = Math.round(x * 7 + y * 13);
  for (let i = 0; i < 6; i++) {
    const h = cellHash(i, salt, 91);
    const a = (i / 6) * Math.PI * 2 + ((h & 15) / 15) * 0.35;
    const px = Math.round(x + Math.cos(a) * rx * (0.80 + ((h >>> 4) & 7) * 0.025));
    const py = Math.round(sy + Math.sin(a) * ry * (0.80 + ((h >>> 7) & 7) * 0.025));
    ctx.fillStyle = (h & 1) === 0 ? st.mortar : st.alt;
    ctx.globalAlpha = 0.36;
    ctx.fillRect(px, py, 2, 2);
  }
  ctx.restore();
}

/**
 * Fills a local-space walkway rectangle (local +Y = away from doorway toward road,
 * local X = across doorway width) using the EXACT same slab dimensions (`sw × sh`)
 * and material palette as the genre's sidewalk (`getGenreSidewalkSpec`).
 * Because slabs are laid in the house's local `(across, along)` frame, diagonal
 * and E/W walkways orient their pavers along the house's doorway direction!
 */
function fillHouseOrientedSidewalkSlabs(
  ctx: CanvasRenderingContext2D,
  swSpec: SidewalkSlabSpec,
  x0: number,
  y0: number,
  w: number,
  h: number,
  salt: number,
): void {
  const sw = swSpec.slabW;
  const sh = swSpec.slabH;

  // Base mortar fill
  ctx.fillStyle = swSpec.mortar;
  ctx.fillRect(x0, y0, w, h);

  let row = 0;
  for (let py = y0; py < y0 + h; py += sh) {
    const stag = swSpec.stagger && (row & 1) !== 0 ? Math.floor(sw * 0.5) : 0;
    for (let px = x0 - stag; px < x0 + w; px += sw) {
      const sx = Math.max(x0, px);
      const ex = Math.min(x0 + w, px + sw - 1);
      const sy = py;
      const ey = Math.min(y0 + h, py + sh - 1);
      if (ex - sx < 1 || ey - sy < 1) continue;
      const hh = cellHash(Math.floor(px), Math.floor(py), salt + row * 17) & 3;
      ctx.fillStyle = hh === 0 ? swSpec.alt : swSpec.base;
      ctx.fillRect(sx, sy, ex - sx, ey - sy);
      // Crisp sunlit top bevel on each paver/slab
      if (ey - sy >= 2) {
        ctx.fillStyle = swSpec.hi;
        ctx.fillRect(sx, sy, ex - sx, 1);
      }
    }
    row++;
  }
}

function fillDirtThreshold(
  ctx: CanvasRenderingContext2D,
  dirtPal: DirtTrailPalette,
  x0: number,
  y0: number,
  w: number,
  h: number,
  salt: number,
): void {
  ctx.fillStyle = dirtPal.base;
  ctx.fillRect(x0, y0, w, h);
  for (let py = Math.floor(y0); py < y0 + h; py += 2) {
    for (let px = Math.floor(x0); px < x0 + w; px += 2) {
      const hh = cellHash(px, py, salt + 19) & 15;
      if (hh < 4) {
        ctx.fillStyle = dirtPal.alt;
        ctx.fillRect(px, py, 2, 2);
      } else if (hh === 14) {
        ctx.fillStyle = dirtPal.pebble;
        ctx.fillRect(px, py, 2, 2);
      }
    }
  }
  ctx.fillStyle = "rgba(232, 214, 178, 0.14)";
  ctx.fillRect(x0 + w * 0.28, y0, w * 0.44, h);
}

/**
 * Draws a cohesive, sidewalk-matched building-to-road walkway in any of the 8 compass
 * headings:
 *  - Uses the EXACT same slab dimensions (`getGenreSidewalkSpec`) as the fronting road sidewalk.
 *  - Orients pavers/concrete slabs along the building's doorway direction (even on diagonals!).
 *  - Snaps pixel-exact to the fronting sidewalk edge when `snapEdgeX` / `snapEdgeY` is provided,
 *    bridging the 1px dark outer sidewalk border cleanly (curb-cut!) with crisp side edging
 *    that terminates flush at the sidewalk line.
 */
export function drawExtendedBuildingPath(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  facingDir: PixelAtlasCompassDir = "s",
  opts?: BuildingTransitionOptions,
): boolean {
  const roadSurface = opts?.roadSurface ?? "road";
  const st = getGenreRoadPalette(genre);
  const swSpec = getGenreSidewalkSpec(genre);
  const dirtPal = opts?.dirtPalette ?? DEFAULT_DIRT_PALETTE;
  const reachMul = opts?.reachMul ?? 1.0;

  // 1. Grounded foundation skirt beneath building
  drawFoundationSkirt(ctx, genre, x, y, size, st, roadSurface);

  // 2. Consistent doorway-proportional walkway width (eliminates random thin/thick mismatch!)
  const [vx, vy] = DOORWAY_VECTORS[facingDir];
  const isDiag = facingDir.length === 2;
  const isNorth = facingDir === "n" || facingDir === "ne" || facingDir === "nw";
  const clampedSz = Math.min(64, Math.max(38, size));
  const pathW = Math.min(16, Math.max(12, Math.round(clampedSz * 0.25)));
  const halfW = pathW * 0.5;
  const startDist = clampedSz * (isNorth ? 0.20 : isDiag ? 0.20 : 0.19);
  const anchorYOffset = isNorth ? -clampedSz * 0.04 : clampedSz * 0.12;
  const startX = Math.round(x + vx * startDist);
  const startY = Math.round(y + anchorYOffset + vy * startDist);
  const salt = Math.round(x * 13 + y * 29);

  // Default fallback reach when no explicit road edge snap is provided
  const defaultLen = Math.min(isDiag ? 30 : 24, Math.max(12, Math.round(clampedSz * (isDiag ? 0.44 : 0.36) * reachMul)));

  // 3. Wilderness dirt trails use organic packed-earth threshold spur
  if (roadSurface === "dirt") {
    const angle = Math.atan2(vy, vx) - Math.PI * 0.5;
    ctx.save();
    ctx.translate(startX, startY);
    ctx.rotate(angle);
    ctx.imageSmoothingEnabled = false;
    ctx.fillStyle = dirtPal.edge;
    ctx.fillRect(-halfW - 1, 0, pathW + 2, defaultLen);
    fillDirtThreshold(ctx, dirtPal, -halfW, 0, pathW, defaultLen, salt);
    ctx.restore();
    return true;
  }

  // 4. CARDINAL WALKWAYS (N / S / E / W) — pixel-exact axis-aligned with clean curb-cut!
  if (!isDiag) {
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    const isVert = facingDir === "s" || facingDir === "n";

    if (isVert) {
      const sign = facingDir === "s" ? 1 : -1;
      const targetY =
        typeof opts?.snapEdgeY === "number"
          ? opts.snapEdgeY
          : Math.round(startY + sign * defaultLen);
      const dist = (targetY - startY) * sign;
      if (dist <= 1 || dist > 48) {
        ctx.restore();
        return true;
      }
      const left = Math.round(startX - halfW);
      const top = sign > 0 ? startY : targetY;
      const len = Math.round(dist);
      // Extend 2px INTO the sidewalk to cleanly erase its 1px outer verge border (curb-cut!)
      const fillTop = sign > 0 ? top : top - 2;
      const fillH = len + 2;

      fillHouseOrientedSidewalkSlabs(ctx, swSpec, left, fillTop, pathW, fillH, salt);

      // Crisp 1px grass-facing side borders stopping PIXEL-EXACT at targetY (zero border inside sidewalk!)
      ctx.fillStyle = swSpec.border;
      ctx.fillRect(left - 1, top, 1, len);
      ctx.fillRect(left + pathW, top, 1, len);
      // Subtle flush mortar joint right along targetY
      ctx.fillStyle = swSpec.mortar;
      ctx.fillRect(left, targetY, pathW, 1);
    } else {
      // Horizontal E / W walkway — slabs rotated 90° so they run perpendicular to the house doorway!
      const sign = facingDir === "e" ? 1 : -1;
      const targetX =
        typeof opts?.snapEdgeX === "number"
          ? opts.snapEdgeX
          : Math.round(startX + sign * defaultLen);
      const dist = (targetX - startX) * sign;
      if (dist <= 1 || dist > 48) {
        ctx.restore();
        return true;
      }
      const top = Math.round(startY - halfW);
      const left = sign > 0 ? startX : targetX;
      const len = Math.round(dist);
      const fillLeft = sign > 0 ? left : left - 2;
      const fillW = len + 2;

      // Orient slabs perpendicular to E/W doorway using local 90° transform
      ctx.save();
      ctx.beginPath();
      ctx.rect(fillLeft, top, fillW, pathW);
      ctx.clip();
      ctx.translate(startX, startY);
      ctx.rotate(sign > 0 ? -Math.PI * 0.5 : Math.PI * 0.5);
      fillHouseOrientedSidewalkSlabs(ctx, swSpec, -halfW, 0, pathW, len + 3, salt);
      ctx.restore();

      // Crisp 1px grass-facing side borders stopping PIXEL-EXACT at targetX!
      ctx.fillStyle = swSpec.border;
      ctx.fillRect(left, top - 1, len, 1);
      ctx.fillRect(left, top + pathW, len, 1);
      ctx.fillStyle = swSpec.mortar;
      ctx.fillRect(targetX, top, 1, pathW);
    }
    ctx.restore();
    return true;
  }

  // 5. DIAGONAL WALKWAYS (SE / SW / NE / NW)
  // Projects cleanly along the 3/4 isometric doorway vector, snaps flush against the fronting
  // horizontal or vertical sidewalk edge, lays pavers/slabs in the HOUSE'S local `(across, along)`
  // frame at the EXACT same `sw × sh` slab dimensions, and bridges the sidewalk border cleanly!
  const nxP = -vy;
  const nyP = vx;
  const tlX = startX - nxP * halfW;
  const tlY = startY - nyP * halfW;
  const trX = startX + nxP * halfW;
  const trY = startY + nyP * halfW;

  // Determine exact intersection with fronting sidewalk edge (prefer closer of snapEdgeY or snapEdgeX)
  let blX: number, blY: number, brX: number, brY: number;
  let cutX0: number, cutY0: number, cutX1: number, cutY1: number;
  let snapAxis: "h" | "v" | "none" = "none";

  const tH = typeof opts?.snapEdgeY === "number" && Math.abs(vy) > 0.1
    ? (opts.snapEdgeY - startY) / vy
    : Infinity;
  const tV = typeof opts?.snapEdgeX === "number" && Math.abs(vx) > 0.1
    ? (opts.snapEdgeX - startX) / vx
    : Infinity;

  if (tH > 2 && tH < 48 && tH <= tV) {
    snapAxis = "h";
    const edgeY = opts!.snapEdgeY!;
    const extendY = vy > 0 ? edgeY + 2 : edgeY - 2;
    const tL = (extendY - tlY) / vy;
    const tR = (extendY - trY) / vy;
    blX = tlX + vx * tL;
    blY = extendY;
    brX = trX + vx * tR;
    brY = extendY;
    const tLc = (edgeY - tlY) / vy;
    const tRc = (edgeY - trY) / vy;
    cutX0 = tlX + vx * tLc;
    cutY0 = edgeY;
    cutX1 = trX + vx * tRc;
    cutY1 = edgeY;
  } else if (tV > 2 && tV < 48) {
    snapAxis = "v";
    const edgeX = opts!.snapEdgeX!;
    const extendX = vx > 0 ? edgeX + 2 : edgeX - 2;
    const tL = (extendX - tlX) / vx;
    const tR = (extendX - trX) / vx;
    blX = extendX;
    blY = tlY + vy * tL;
    brX = extendX;
    brY = trY + vy * tR;
    const tLc = (edgeX - tlX) / vx;
    const tRc = (edgeX - trX) / vx;
    cutX0 = edgeX;
    cutY0 = tlY + vy * tLc;
    cutX1 = edgeX;
    cutY1 = trY + vy * tRc;
  } else {
    blX = tlX + vx * defaultLen;
    blY = tlY + vy * defaultLen;
    brX = trX + vx * defaultLen;
    brY = trY + vy * defaultLen;
    cutX0 = blX; cutY0 = blY; cutX1 = brX; cutY1 = brY;
  }

  const maxAlong = Math.max(
    defaultLen,
    Math.hypot(blX - tlX, blY - tlY),
    Math.hypot(brX - trX, brY - trY),
  ) + 4;

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  // Clip to exact parallelogram terminating flush inside the sidewalk curb-cut!
  ctx.beginPath();
  ctx.moveTo(tlX, tlY);
  ctx.lineTo(trX, trY);
  ctx.lineTo(brX, brY);
  ctx.lineTo(blX, blY);
  ctx.closePath();
  ctx.save();
  ctx.clip();

  // Fill with house-oriented slabs at the EXACT same `sw × sh` sidewalk slab dimensions!
  const angle = Math.atan2(vy, vx) - Math.PI * 0.5;
  ctx.translate(startX, startY);
  ctx.rotate(angle);
  fillHouseOrientedSidewalkSlabs(ctx, swSpec, -halfW - 1, -2, pathW + 2, Math.ceil(maxAlong) + 4, salt);
  ctx.restore();

  // Draw crisp 1px outer borders strictly along the two grass-facing diagonal edges,
  // stopping PIXEL-EXACT at the sidewalk edge `(cutX0, cutY0)` and `(cutX1, cutY1)`!
  ctx.strokeStyle = swSpec.border;
  ctx.lineWidth = 1.25;
  ctx.beginPath();
  ctx.moveTo(tlX, tlY);
  ctx.lineTo(cutX0, cutY0);
  ctx.moveTo(trX, trY);
  ctx.lineTo(cutX1, cutY1);
  ctx.stroke();

  // Subtle flush mortar seam right along the sidewalk join
  if (snapAxis !== "none") {
    ctx.strokeStyle = swSpec.mortar;
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(cutX0, cutY0);
    ctx.lineTo(cutX1, cutY1);
    ctx.stroke();
  }

  ctx.restore();
  return true;
}
