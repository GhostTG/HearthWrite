import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import {
  CRISP_PIXEL_SCALE_THRESHOLD,
  ensureGenreLoaded,
  resolveSpriteSourceRect,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
export { createPixelGroundPattern } from "./atlasTerrainPatterns";

const TILE_CANVAS_CACHE_MAX = 512;
const TILE_CANVAS_CACHE = new Map<string, HTMLCanvasElement>();

function getLruTileCanvas(key: string): HTMLCanvasElement | undefined {
  const hit = TILE_CANVAS_CACHE.get(key);
  if (hit !== undefined) {
    TILE_CANVAS_CACHE.delete(key);
    TILE_CANVAS_CACHE.set(key, hit);
  }
  return hit;
}

function setLruTileCanvas(key: string, canvas: HTMLCanvasElement): void {
  if (TILE_CANVAS_CACHE.has(key)) {
    TILE_CANVAS_CACHE.delete(key);
  } else if (TILE_CANVAS_CACHE.size >= TILE_CANVAS_CACHE_MAX) {
    const oldestKey = TILE_CANVAS_CACHE.keys().next().value;
    if (oldestKey !== undefined) TILE_CANVAS_CACHE.delete(oldestKey);
  }
  TILE_CANVAS_CACHE.set(key, canvas);
}

export type GenreRoadPalette = {
  base: string;
  alt: string;
  mortar: string;
  curb: string;
  curbDark: string;
  lane?: string;
};

const ROAD_PALETTES: Record<PixelAtlasGenre, GenreRoadPalette> = {
  fantasy:      { base: AP.c101, alt: AP.c102, mortar: AP.c103, curb: AP.c104, curbDark: AP.c105 },
  historical:   { base: AP.c106, alt: AP.c107, mortar: AP.c108, curb: AP.c109, curbDark: AP.c110 },
  contemporary: { base: AP.c111, alt: AP.c112, mortar: AP.c113, curb: AP.c114, curbDark: AP.c115, lane: AP.c116 },
  scifi:        { base: AP.c117, alt: AP.c118, mortar: AP.c119, curb: AP.c120, curbDark: AP.c121, lane: AP.c122 },
  postApoc:     { base: AP.c123, alt: AP.c124, mortar: AP.c125, curb: AP.c126, curbDark: AP.c127 },
  interiors:    { base: AP.c101, alt: AP.c102, mortar: AP.c103, curb: AP.c104, curbDark: AP.c105 },
  dungeon:      { base: AP.c128, alt: AP.c129, mortar: AP.c130, curb: AP.c131, curbDark: AP.c132 },
  cavern:       { base: AP.c133, alt: AP.c134, mortar: AP.c135, curb: AP.c136, curbDark: AP.c137 },
};

export type SidewalkSlabSpec = {
  slabW: number;
  slabH: number;
  stagger: boolean;
  base: string;
  alt: string;
  hi: string;
  mortar: string;
  border: string;
};

/**
 * Canonical sidewalk & walkway slab geometry shared identically by road tiles
 * (`atlasPixelAtlasTiles.ts`) and building connection paths (`atlasPathDecals.ts`)
 * so stone/slab sizes and mortar joints match seamlessly across every genre.
 */
export function getGenreSidewalkSpec(genre: PixelAtlasGenre): SidewalkSlabSpec {
  const st = getGenreRoadPalette(genre);
  if (genre === "contemporary") {
    return { slabW: 8, slabH: 6, stagger: false, base: st.curb, alt: "rgba(154, 160, 168, 1)", hi: "rgba(206, 212, 220, 0.55)", mortar: st.mortar, border: st.curbDark };
  }
  if (genre === "scifi") {
    return { slabW: 8, slabH: 6, stagger: false, base: st.curb, alt: st.alt, hi: "rgba(196, 232, 248, 0.35)", mortar: st.mortar, border: st.curbDark };
  }
  if (genre === "postApoc") {
    return { slabW: 8, slabH: 6, stagger: true, base: st.curb, alt: st.alt, hi: "rgba(186, 174, 152, 0.25)", mortar: st.mortar, border: st.curbDark };
  }
  return {
    slabW: 7, slabH: 5, stagger: true, base: st.curb, alt: st.base,
    hi: genre === "historical" ? "rgba(235, 240, 248, 0.22)" : "rgba(255, 248, 228, 0.24)",
    mortar: st.mortar, border: st.curbDark,
  };
}

export function getGenreRoadPalette(genre: PixelAtlasGenre): GenreRoadPalette {
  return ROAD_PALETTES[genre] ?? ROAD_PALETTES.fantasy;
}

function tileHash(ix: number, iy: number, salt: number): number {
  let h = Math.imul(ix, 374761393) + Math.imul(iy, 668265263) + Math.imul(salt, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0);
}

/**
 * Draws a richly textured, Moire-free native pixel-art road or plaza tile at
 * exact `(x, y, size)` for any 4-bit cardinal mask (`N=1, E=2, S=4, W=8`).
 * Shares its exact material palette with `atlasPathDecals.ts` so building-to-road
 * walkways match fronting streets seamlessly across every genre.
 */
function renderCrispPixelRoadTileToCtx(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  mask: number,
  isPlaza: boolean,
  variant = 0,
): void {
  const hasN = (mask & 1) !== 0;
  const hasE = (mask & 2) !== 0;
  const hasS = (mask & 4) !== 0;
  const hasW = (mask & 8) !== 0;
  const st = getGenreRoadPalette(genre);
  const swSpec = getGenreSidewalkSpec(genre);
  const vSalt = (variant & 3) * 37;
  // Widen roads slightly (`m = 1`, 5px apparent sidewalk apron on each terrain-facing edge)
  const m = isPlaza ? 0 : 1;
  const swW = isPlaza ? 0 : 5;
  const hLeft = hasW ? 0 : m;
  const hRight = hasE ? size : size - m;
  const vTop = hasN ? 0 : m;
  const vBot = hasS ? size : size - m;
  const horiz = (hasE || hasW) && !(hasN || hasS);
  const vert = (hasN || hasS) && !(hasE || hasW);
  const armCount = (hasN ? 1 : 0) + (hasE ? 1 : 0) + (hasS ? 1 : 0) + (hasW ? 1 : 0);

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  ctx.beginPath();
  if (isPlaza) {
    ctx.rect(x, y, size, size);
  } else {
    ctx.rect(x + hLeft, y + m, hRight - hLeft, size - m * 2);
    ctx.rect(x + m, y + vTop, size - m * 2, vBot - vTop);
  }
  ctx.clip();

  // 1) Base fill
  ctx.fillStyle = st.base;
  ctx.fillRect(x, y, size, size);

  // 2) Tactile genre-authentic road & plaza surfacing (world-hashed across 4 variants)
  if (genre === "fantasy" || genre === "historical" || genre === "interiors" || genre === "dungeon" || genre === "cavern") {
    const bh = genre === "historical" ? 5 : 6;
    const bw = genre === "historical" ? 7 : 8;
    for (let ry = 0; ry < size; ry += bh) {
      const rowIdx = Math.floor((y + ry) / bh);
      const xOff = ((rowIdx + (variant & 1)) & 1) * (bw >> 1);
      for (let rx = -xOff; rx < size; rx += bw) {
        const h = tileHash(Math.floor((x + rx) / bw) + variant * 5, rowIdx + variant * 3, 41 + vSalt);
        const wJitter = ((h & 3) === 0 ? -1 : (h & 3) === 3 ? 1 : 0);
        const bx = Math.max(0, rx);
        const ex = Math.min(size, rx + bw + wJitter);
        const by = ry;
        const ey = Math.min(size, ry + bh);
        if (ex - bx < 2 || ey - by < 2) continue;

        const tone = (h >>> 2) & 7;
        ctx.fillStyle = tone < 3 ? st.base : tone < 6 ? st.alt : st.curb;
        ctx.fillRect(x + bx, y + by, ex - bx, ey - by);

        ctx.fillStyle = genre === "historical" ? "rgba(235, 240, 248, 0.14)" : "rgba(255, 248, 228, 0.16)";
        ctx.fillRect(x + bx, y + by, Math.max(1, ex - bx - 1), 1);

        ctx.fillStyle = st.mortar;
        ctx.fillRect(x + bx, y + ey - 1, ex - bx, 1);
        ctx.fillRect(x + ex - 1, y + by, 1, ey - by);

        if (genre === "fantasy" && ((h >>> 6) & 15) === 0) {
          ctx.fillStyle = "rgba(74, 110, 54, 0.42)";
          ctx.fillRect(x + bx, y + ey - 1, 2, 1);
        }
      }
    }
    if (!isPlaza && (horiz || vert)) {
      ctx.fillStyle = "rgba(255, 246, 224, 0.08)";
      if (horiz) {
        ctx.fillRect(x, y + Math.floor(size * 0.34), size, 3);
        ctx.fillRect(x, y + Math.floor(size * 0.62), size, 3);
      } else {
        ctx.fillRect(x + Math.floor(size * 0.34), y, 3, size);
        ctx.fillRect(x + Math.floor(size * 0.62), y, 3, size);
      }
    }
    if (isPlaza) {
      ctx.strokeStyle = "rgba(255, 248, 228, 0.14)";
      ctx.lineWidth = 1;
      ctx.strokeRect(x + 2.5, y + 2.5, size - 5, size - 5);
    }
  } else if (genre === "contemporary") {
    for (let ry = 0; ry < size; ry += 2) {
      for (let rx = 0; rx < size; rx += 2) {
        const h = tileHash(((x + rx) >> 1) + variant * 13, ((y + ry) >> 1) + variant * 19, 83 + vSalt) & 15;
        if (h < 4) {
          ctx.fillStyle = st.alt;
          ctx.fillRect(x + rx, y + ry, 2, 2);
        } else if (h === 12) {
          ctx.fillStyle = st.mortar;
          ctx.fillRect(x + rx, y + ry, 2, 2);
        } else if (h === 15) {
          ctx.fillStyle = "rgba(182, 192, 206, 0.14)";
          ctx.fillRect(x + rx, y + ry, 2, 2);
        }
      }
    }
    if (!isPlaza && (horiz || vert)) {
      ctx.fillStyle = "rgba(20, 24, 30, 0.18)";
      if (horiz) {
        ctx.fillRect(x, y + 9, size, 3);
        ctx.fillRect(x, y + size - 12, size, 3);
      } else {
        ctx.fillRect(x + 9, y, 3, size);
        ctx.fillRect(x + size - 12, y, 3, size);
      }
    }
    const seamH = tileHash(Math.floor(x / size) + variant * 7, Math.floor(y / size) + variant * 11, 127 + vSalt) & 7;
    if (!isPlaza && seamH === 0) {
      ctx.fillStyle = "rgba(24, 28, 34, 0.45)";
      const sx = x + 6 + (variant & 3);
      const sy = y + 12 + ((variant * 3) & 5);
      ctx.fillRect(sx, sy, 10, 1);
      ctx.fillRect(sx + 9, sy + 1, 7, 1);
    }
    if (!isPlaza && st.lane) {
      if (horiz) {
        ctx.fillStyle = st.lane;
        ctx.fillRect(x + 4, y + Math.floor(size * 0.5) - 1, 8, 2);
        ctx.fillRect(x + 20, y + Math.floor(size * 0.5) - 1, 8, 2);
      } else if (vert) {
        ctx.fillStyle = st.lane;
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 4, 2, 8);
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 20, 2, 8);
      } else if (armCount >= 3) {
        ctx.fillStyle = "rgba(220, 226, 234, 0.34)";
        if (hasN) for (let cx = 8; cx <= size - 10; cx += 4) ctx.fillRect(x + cx, y + 1, 2, 3);
        if (hasS) for (let cx = 8; cx <= size - 10; cx += 4) ctx.fillRect(x + cx, y + size - 4, 2, 3);
        if (hasW) for (let cy = 8; cy <= size - 10; cy += 4) ctx.fillRect(x + 1, y + cy, 3, 2);
        if (hasE) for (let cy = 8; cy <= size - 10; cy += 4) ctx.fillRect(x + size - 4, y + cy, 3, 2);
      }
    }
  } else if (genre === "scifi") {
    const half = size >> 1;
    for (let qy = 0; qy < 2; qy++) {
      for (let qx = 0; qx < 2; qx++) {
        const px = x + qx * half;
        const py = y + qy * half;
        const h = tileHash((x >> 4) + qx + variant * 3, (y >> 4) + qy + variant * 5, 151 + vSalt) & 3;
        ctx.fillStyle = h === 0 ? st.alt : st.base;
        ctx.fillRect(px, py, half, half);
        ctx.fillStyle = "rgba(196, 228, 246, 0.12)";
        ctx.fillRect(px + 1, py + 1, half - 2, 1);
        ctx.fillStyle = st.mortar;
        ctx.fillRect(px, py + half - 1, half, 1);
        ctx.fillRect(px + half - 1, py, 1, half);
        ctx.fillStyle = "rgba(164, 198, 218, 0.34)";
        ctx.fillRect(px + 2, py + 2, 1, 1);
        ctx.fillRect(px + half - 3, py + half - 3, 1, 1);
      }
    }
    if (!isPlaza && st.lane) {
      ctx.fillStyle = st.lane;
      if (horiz) {
        ctx.fillRect(x + 3, y + Math.floor(size * 0.5) - 1, 9, 2);
        ctx.fillRect(x + 19, y + Math.floor(size * 0.5) - 1, 9, 2);
      } else if (vert) {
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 3, 2, 9);
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 19, 2, 9);
      } else if (armCount >= 3) {
        ctx.fillStyle = "rgba(98, 212, 232, 0.38)";
        ctx.fillRect(x + half - 2, y + half - 2, 4, 4);
      }
    }
  } else {
    for (let ry = 0; ry < size; ry += 2) {
      for (let rx = 0; rx < size; rx += 2) {
        const h = tileHash(((x + rx) >> 1) + variant * 11, ((y + ry) >> 1) + variant * 17, 193 + vSalt) & 15;
        if (h < 5) {
          ctx.fillStyle = st.alt;
          ctx.fillRect(x + rx, y + ry, 2, 2);
        } else if (h === 13) {
          ctx.fillStyle = "rgba(156, 144, 122, 0.24)";
          ctx.fillRect(x + rx, y + ry, 2, 2);
        }
      }
    }
    const th = tileHash(Math.floor(x / size) + variant * 5, Math.floor(y / size) + variant * 9, 211 + vSalt);
    ctx.fillStyle = st.mortar;
    ctx.fillRect(x + m + 2, y + (size >> 1), size - m * 2 - 4, 1);
    ctx.fillRect(x + (size >> 1), y + m + 2, 1, size - m * 2 - 4);
    const cx = x + 8 + (th & 7);
    const cy = y + 8 + ((th >>> 3) & 7);
    ctx.fillRect(cx, cy, 5, 1);
    ctx.fillRect(cx + 4, cy + 1, 4, 1);
    ctx.fillRect(cx + 7, cy + 2, 3, 1);
    if (((th >>> 6) & 3) === 0) {
      ctx.fillStyle = "rgba(88, 102, 54, 0.65)";
      ctx.fillRect(x + m + 2 + (variant & 1) * 3, y + m + 2, 3, 2);
    }
  }

  // 3) Apparent 5px textured sidewalks + non-overlapping corner aprons (zero cross-drawn curb lines!)
  if (!isPlaza) {
    const drawHSidewalk = (cx: number, cy: number, cw: number, topSide: boolean) => {
      if (cw <= 0) return;
      ctx.fillStyle = swSpec.base;
      ctx.fillRect(cx, cy, cw, swW);
      const step = swSpec.slabW;
      for (let gx = Math.floor(cx / step) * step; gx < cx + cw; gx += step) {
        const sx = Math.max(cx, gx);
        const ex = Math.min(cx + cw, gx + step);
        if (ex - sx < 1) continue;
        const h = tileHash(Math.floor(gx / step) + variant * 3, topSide ? 1 : 2, 97 + vSalt) & 3;
        if (h === 0) {
          ctx.fillStyle = swSpec.alt;
          ctx.fillRect(sx, cy + 1, ex - sx, swW - 2);
        }
        if (gx > cx && gx < cx + cw) {
          ctx.fillStyle = swSpec.mortar;
          ctx.fillRect(gx, cy + (topSide ? 1 : 0), 1, swW - 1);
        }
      }
      ctx.fillStyle = swSpec.hi;
      ctx.fillRect(cx, cy + 1, cw, 1);
      ctx.fillStyle = st.mortar;
      ctx.fillRect(cx, topSide ? cy + swW - 1 : cy, cw, 1);
      ctx.fillStyle = swSpec.border;
      ctx.fillRect(cx, topSide ? cy : cy + swW - 1, cw, 1);
    };

    const drawVSidewalk = (cx: number, cy: number, ch: number, leftSide: boolean) => {
      if (ch <= 0) return;
      ctx.fillStyle = swSpec.base;
      ctx.fillRect(cx, cy, swW, ch);
      const step = swSpec.slabW;
      for (let gy = Math.floor(cy / step) * step; gy < cy + ch; gy += step) {
        const sy = Math.max(cy, gy);
        const ey = Math.min(cy + ch, gy + step);
        if (ey - sy < 1) continue;
        const h = tileHash(leftSide ? 3 : 4, Math.floor(gy / step) + variant * 3, 103 + vSalt) & 3;
        if (h === 0) {
          ctx.fillStyle = swSpec.alt;
          ctx.fillRect(cx + 1, sy, swW - 2, ey - sy);
        }
        if (gy > cy && gy < cy + ch) {
          ctx.fillStyle = swSpec.mortar;
          ctx.fillRect(cx + (leftSide ? 1 : 0), gy, swW - 1, 1);
        }
      }
      ctx.fillStyle = swSpec.hi;
      ctx.fillRect(cx + 1, cy, 1, ch);
      ctx.fillStyle = st.mortar;
      ctx.fillRect(leftSide ? cx + swW - 1 : cx, cy, 1, ch);
      ctx.fillStyle = swSpec.border;
      ctx.fillRect(leftSide ? cx : cx + swW - 1, cy, 1, ch);
    };

    // Clean corner apron renderer: draws outer bend corners and inner intersection aprons ONCE with zero cross-curb overdraw
    const drawCornerApron = (topSide: boolean, leftSide: boolean, isInner: boolean) => {
      const box = isInner ? m + swW : swW;
      const cx = leftSide ? (isInner ? x : x + m) : x + size - box - (isInner ? 0 : m);
      const cy = topSide ? (isInner ? y : y + m) : y + size - box - (isInner ? 0 : m);
      ctx.fillStyle = swSpec.base;
      ctx.fillRect(cx, cy, box, box);
      ctx.fillStyle = swSpec.hi;
      ctx.fillRect(cx + 1, cy + 1, Math.max(1, box - 2), 1);
      if (isInner) {
        // Road-facing L-curb strictly along the two inner roadway edges
        ctx.fillStyle = st.mortar;
        ctx.fillRect(cx, topSide ? cy + box - 1 : cy, box, 1);
        ctx.fillRect(leftSide ? cx + box - 1 : cx, cy, 1, box);
        // Outer grass-facing verge stubs along the clipped 1px exterior corner
        ctx.fillStyle = swSpec.border;
        ctx.fillRect(leftSide ? cx : cx + box - m - 1, topSide ? cy + m : cy + box - m - 1, m + 1, 1);
        ctx.fillRect(leftSide ? cx + m : cx + box - m - 1, topSide ? cy : cy + box - m - 1, 1, m + 1);
      } else {
        // Outer bend/dead-end corner: outer verge border on exterior L-edges, single 1px inner curb dot
        ctx.fillStyle = swSpec.border;
        ctx.fillRect(cx, topSide ? cy : cy + box - 1, box, 1);
        ctx.fillRect(leftSide ? cx : cx + box - 1, cy, 1, box);
        ctx.fillStyle = st.mortar;
        ctx.fillRect(leftSide ? cx + box - 1 : cx, topSide ? cy + box - 1 : cy, 1, 1);
      }
    };

    const hSpanStart = x + (hasW ? 0 : m + swW);
    const hSpanEnd = x + (hasE ? size : size - m - swW);
    const vSpanStart = y + (hasN ? 0 : m + swW);
    const vSpanEnd = y + (hasS ? size : size - m - swW);

    if (!hasN) drawHSidewalk(hSpanStart, y + m, hSpanEnd - hSpanStart, true);
    if (!hasS) drawHSidewalk(hSpanStart, y + size - m - swW, hSpanEnd - hSpanStart, false);
    if (!hasW) drawVSidewalk(x + m, vSpanStart, vSpanEnd - vSpanStart, true);
    if (!hasE) drawVSidewalk(x + size - m - swW, vSpanStart, vSpanEnd - vSpanStart, false);

    // 4 corners: draw outer bend apron when both adjacent arms absent; inner intersection apron when both present
    if (!hasN && !hasW) drawCornerApron(true, true, false);
    else if (hasN && hasW) drawCornerApron(true, true, true);
    if (!hasN && !hasE) drawCornerApron(true, false, false);
    else if (hasN && hasE) drawCornerApron(true, false, true);
    if (!hasS && !hasW) drawCornerApron(false, true, false);
    else if (hasS && hasW) drawCornerApron(false, true, true);
    if (!hasS && !hasE) drawCornerApron(false, false, false);
    else if (hasS && hasE) drawCornerApron(false, false, true);
  }
  ctx.restore();
}

/**
 * Draws a richly textured, Moire-free native pixel-art road or plaza tile at
 * exact `(x, y, size)` for any 4-bit cardinal mask (`N=1, E=2, S=4, W=8`).
 * Pre-bakes and LRU-caches 4 world-hashed variants `(col ^ row) & 3` per mask
 * to eliminate repeating 32px stamp patterns while keeping rendering fast.
 */
export function drawCrispPixelRoadTile(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  mask: number,
  isPlaza = false,
): void {
  const variant = size > 0 ? ((Math.floor(x / size) ^ Math.floor(y / size)) & 3) : 0;
  if (typeof document !== "undefined" && size > 0) {
    const key = `road:${genre}:${mask}:${isPlaza ? 1 : 0}:${size}:v${variant}`;
    let tile = getLruTileCanvas(key);
    if (!tile) {
      const c = document.createElement("canvas");
      c.width = size;
      c.height = size;
      const tctx = c.getContext("2d");
      if (tctx) {
        renderCrispPixelRoadTileToCtx(tctx, genre, 0, 0, size, mask, isPlaza, variant);
        setLruTileCanvas(key, c);
        tile = c;
      }
    }
    if (tile) {
      const prevSmooth = ctx.imageSmoothingEnabled;
      ctx.imageSmoothingEnabled = false;
      ctx.drawImage(tile, x, y, size, size);
      ctx.imageSmoothingEnabled = prevSmooth;
      return;
    }
  }
  renderCrispPixelRoadTileToCtx(ctx, genre, x, y, size, mask, isPlaza, variant);
}

function getCtxDeviceScale(ctx: CanvasRenderingContext2D): number {
  if (typeof ctx.getTransform === "function") {
    const m = ctx.getTransform();
    return Math.max(0.25, Math.hypot(m.a, m.b));
  }
  return 1;
}

/**
 * Determines the offscreen tile canvas dimensions and smoothing mode for a tile sprite.
 * For full-res atlases, preserves exact native pixel dimensions (up to 128px) with
 * `imageSmoothingEnabled = false` so 2x/4x backing canvases draw 1:1 native pixel art
 * instead of crushing 64px tiles to 32px and upscaling blurry mush back up.
 */
export function computeTileBakeSize(
  quality: "mobile" | "full",
  tileSize: number,
  srcWidth: number,
  srcHeight: number,
): { bakeW: number; bakeH: number; smooth: boolean } {
  if (quality === "full") {
    const maxNative = Math.max(1, srcWidth, srcHeight);
    const capScale = maxNative > 128 ? 128 / maxNative : 1;
    const bakeW = Math.max(1, Math.round(srcWidth * capScale));
    const bakeH = Math.max(1, Math.round(srcHeight * capScale));
    return { bakeW, bakeH, smooth: false };
  }
  const s = Math.max(1, Math.round(tileSize));
  return { bakeW: s, bakeH: s, smooth: true };
}

/**
 * Extracts a single sprite from a loaded v2 pixel atlas into a crisp offscreen
 * tile canvas so callers can create `CanvasPattern` fills or grid tiles. Full-res
 * atlases preserve native pixel-art sharpness without bilinear downsampling blur.
 */
export function getPixelAtlasTileCanvas(
  genre: PixelAtlasGenre,
  slug: string,
  tileSize = 64,
): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return null;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return null;
  const pageImg = atlas.pages[rect.page ?? 0] ?? atlas.img;
  if (!pageImg) return null;

  const src = resolveSpriteSourceRect(atlas, rect, pageImg);
  const { bakeW, bakeH, smooth } = computeTileBakeSize(atlas.quality, tileSize, src.sw, src.sh);
  const key = `${genre}:${atlas.quality}:${slug}:${bakeW}x${bakeH}`;
  const cached = getLruTileCanvas(key);
  if (cached) return cached;

  const c = document.createElement("canvas");
  c.width = bakeW;
  c.height = bakeH;
  const tctx = c.getContext("2d");
  if (!tctx) return null;
  tctx.imageSmoothingEnabled = smooth;
  if (smooth) tctx.imageSmoothingQuality = "high";
  tctx.drawImage(pageImg, src.sx, src.sy, src.sw, src.sh, 0, 0, bakeW, bakeH);
  setLruTileCanvas(key, c);
  return c;
}

export function createPixelInteriorTechPattern(ctx: CanvasRenderingContext2D, variant: "starship" | "bunker", tileSize = 32): CanvasPattern | null {
  if (typeof document === "undefined") return null;
  const key = `techfloor:${variant}:${tileSize}`;
  let c = getLruTileCanvas(key);
  if (!c) {
    c = document.createElement("canvas");
    c.width = tileSize;
    c.height = tileSize;
    const g = c.getContext("2d");
    if (!g) return null;
    if (variant === "starship") {
      g.fillStyle = AP.c138; g.fillRect(0, 0, tileSize, tileSize);
      g.fillStyle = AP.c139; g.fillRect(2, 2, tileSize - 4, tileSize - 4);
      g.fillStyle = AP.c140; g.fillRect(0, tileSize - 2, tileSize, 2); g.fillRect(tileSize - 2, 0, 2, tileSize);
      g.fillStyle = AP.c141; g.fillRect(2, Math.floor(tileSize * 0.5), tileSize - 4, 2);
      g.fillStyle = AP.c142;
      g.fillRect(4, 4, 2, 2); g.fillRect(tileSize - 6, 4, 2, 2); g.fillRect(4, tileSize - 6, 2, 2); g.fillRect(tileSize - 6, tileSize - 6, 2, 2);
    } else {
      g.fillStyle = AP.c143; g.fillRect(0, 0, tileSize, tileSize);
      g.fillStyle = AP.c144; g.fillRect(1, 1, tileSize - 3, tileSize - 3);
      g.fillStyle = AP.c145; g.fillRect(0, tileSize - 2, tileSize, 2); g.fillRect(tileSize - 2, 0, 2, tileSize);
      g.fillStyle = AP.c146; g.fillRect(3, 3, 2, 2); g.fillRect(tileSize - 6, tileSize - 6, 2, 2);
    }
    setLruTileCanvas(key, c);
  }
  return ctx.createPattern(c, "repeat");
}

/** Returns a crisp pixel-art CanvasPattern backed by a v2 atlas tile sprite. */
export function createPixelAtlasPattern(ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, slug: string, tileSize = 40): CanvasPattern | null {
  const tile = getPixelAtlasTileCanvas(genre, slug, tileSize);
  if (!tile) return null;
  const pattern = ctx.createPattern(tile, "repeat");
  if (pattern && (tile.width !== tileSize || tile.height !== tileSize) && typeof pattern.setTransform === "function") {
    pattern.setTransform({ a: tileSize / tile.width, b: 0, c: 0, d: tileSize / tile.height, e: 0, f: 0 });
  }
  return pattern;
}

/** Stamps a repeatable pixel sprite seamlessly along a straight segment from `(x1, y1)` to `(x2, y2)`. */
export function drawPixelTiledSegment(ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, slug: string, x1: number, y1: number, x2: number, y2: number, thickness: number): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return false;
  const pageImg = atlas.pages[rect.page ?? 0] ?? atlas.img;
  if (!pageImg) return false;
  const dx = x2 - x1;
  const dy = y2 - y1;
  const len = Math.hypot(dx, dy);
  if (len < 2) return true;
  const count = Math.max(1, Math.ceil(len / Math.max(12, thickness)));
  const segLen = len / count;
  const src = resolveSpriteSourceRect(atlas, rect, pageImg);
  const effectiveScale = (thickness / Math.max(1, src.sh)) * getCtxDeviceScale(ctx);
  ctx.save();
  ctx.translate(x1, y1);
  ctx.rotate(Math.atan2(dy, dx));
  ctx.imageSmoothingEnabled = atlas.quality === "mobile" || effectiveScale < CRISP_PIXEL_SCALE_THRESHOLD;
  if (ctx.imageSmoothingEnabled) ctx.imageSmoothingQuality = "high";
  for (let i = 0; i < count; i++) {
    ctx.drawImage(pageImg, src.sx, src.sy, src.sw, src.sh, Math.floor(i * segLen) - 1, Math.round(-thickness * 0.5), Math.ceil(segLen) + 2, Math.round(thickness));
  }
  ctx.restore();
  return true;
}

/** Draws a crisp v2 pixel-art road polyline using `23-road-h` segments plus `30-road-x` joints. */
export function drawPixelRoadPolyline(ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, pts: ReadonlyArray<readonly [number, number]>, width: number): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  if (pts.length < 2) return true;
  const tileW = Math.max(18, Math.round(width * 1.15));
  for (let i = 1; i < pts.length; i++) {
    drawPixelTiledSegment(ctx, genre, "23-road-h", pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1], tileW);
  }
  const jRect = atlas.bySlug.get("30-road-x");
  if (jRect && pts.length > 2) {
    const pageImg = atlas.pages[jRect.page ?? 0] ?? atlas.img;
    if (!pageImg) return true;
    const jSrc = resolveSpriteSourceRect(atlas, jRect, pageImg);
    const effectiveScale = (tileW / Math.max(1, jSrc.sw)) * getCtxDeviceScale(ctx);
    ctx.save();
    ctx.imageSmoothingEnabled = atlas.quality === "mobile" || effectiveScale < CRISP_PIXEL_SCALE_THRESHOLD;
    if (ctx.imageSmoothingEnabled) ctx.imageSmoothingQuality = "high";
    for (let i = 1; i < pts.length - 1; i++) {
      ctx.drawImage(pageImg, jSrc.sx, jSrc.sy, jSrc.sw, jSrc.sh, Math.round(pts[i][0] - tileW * 0.5), Math.round(pts[i][1] - tileW * 0.5), tileW, tileW);
    }
    ctx.restore();
  }
  return true;
}

/** Draws a 3-piece pixel-art bridge oriented along any river crossing. */
export function drawPixelBridge(ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, cx: number, cy: number, span: number, width: number, angle: number): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const topR = atlas.bySlug.get("20-bridge-v-top");
  const midR = atlas.bySlug.get("21-bridge-v-span");
  const botR = atlas.bySlug.get("22-bridge-v-bot");
  if (!topR || !midR || !botR) return false;
  const pageImg = atlas.pages[topR.page ?? 0] ?? atlas.img;
  if (!pageImg) return false;
  const w = Math.max(24, Math.round(width * 1.45));
  const totalLen = Math.max(42, Math.round(span));
  const endLen = Math.min(w, Math.round(totalLen * 0.32));
  const midLen = Math.max(8, totalLen - endLen * 2);
  const topSrc = resolveSpriteSourceRect(atlas, topR, pageImg);
  const midSrc = resolveSpriteSourceRect(atlas, midR, pageImg);
  const botSrc = resolveSpriteSourceRect(atlas, botR, pageImg);
  const effectiveScale = (w / Math.max(1, topSrc.sw)) * getCtxDeviceScale(ctx);
  ctx.save();
  ctx.translate(cx, cy);
  ctx.rotate(angle - Math.PI * 0.5);
  ctx.imageSmoothingEnabled = atlas.quality === "mobile" || effectiveScale < CRISP_PIXEL_SCALE_THRESHOLD;
  if (ctx.imageSmoothingEnabled) ctx.imageSmoothingQuality = "high";
  const x0 = Math.round(-w * 0.5);
  const y0 = Math.round(-totalLen * 0.5);
  ctx.drawImage(pageImg, topSrc.sx, topSrc.sy, topSrc.sw, topSrc.sh, x0, y0, w, endLen + 1);
  ctx.drawImage(pageImg, midSrc.sx, midSrc.sy, midSrc.sw, midSrc.sh, x0, y0 + endLen, w, midLen + 1);
  ctx.drawImage(pageImg, botSrc.sx, botSrc.sy, botSrc.sw, botSrc.sh, x0, y0 + endLen + midLen, w, endLen);
  ctx.restore();
  return true;
}

/**
 * Draws a crisp, native pixel-art genre-authentic bridge tile over water:
 * contemporary = dark asphalt deck + dashed yellow centerline + concrete railings;
 * scifi = titanium alloy deck + glowing cyan guardrails;
 * postApoc = riveted rusted steel plates + salvaged timber planks;
 * fantasy / historical = arched dressed-stone masonry bridge with parapets & piers.
 */
export function drawGenreBridgeTile(
  ctx: CanvasRenderingContext2D, genre: PixelAtlasGenre, x: number, y: number,
  size: number, horiz: boolean, isStart: boolean, isEnd: boolean,
): void {
  const half = size * 0.5;
  const st = getGenreRoadPalette(genre);
  ctx.save();
  ctx.imageSmoothingEnabled = false;
  ctx.translate(x + half, y + half);
  if (horiz) ctx.rotate(-Math.PI * 0.5);
  const bx = -half;
  const by = -half;
  ctx.fillStyle = "rgba(8, 16, 26, 0.34)";
  ctx.fillRect(bx + size - 2, by, 2, size);
  if (genre === "contemporary") {
    ctx.fillStyle = "#3c434d"; ctx.fillRect(bx + 1, by, size - 2, size);
    ctx.fillStyle = st.base; ctx.fillRect(bx + 6, by, size - 12, size);
    ctx.fillStyle = st.alt;
    for (let gy = 2; gy < size; gy += 6) {
      ctx.fillRect(bx + 8, by + gy, 2, 2);
      ctx.fillRect(bx + size - 10, by + gy + 2, 2, 2);
    }
    ctx.fillStyle = st.lane ?? "#e6b83a";
    ctx.fillRect(-1, by + 3, 2, 8); ctx.fillRect(-1, by + 19, 2, 8);
    for (const sideX of [bx + 1, bx + size - 6]) {
      ctx.fillStyle = "#b8c0ca"; ctx.fillRect(sideX, by, 5, size);
      ctx.fillStyle = "#dce2ea"; ctx.fillRect(sideX + 1, by, 1, size);
      ctx.fillStyle = "#565e69";
      for (let py = 3; py < size; py += 8) ctx.fillRect(sideX, by + py, 2, 2);
    }
    ctx.fillStyle = "#48505a";
    ctx.fillRect(bx + 1, by, 1, size); ctx.fillRect(bx + size - 2, by, 1, size);
    ctx.fillRect(bx + 5, by, 1, size); ctx.fillRect(bx + size - 6, by, 1, size);
    ctx.fillStyle = "#2b313a";
    if (isStart) ctx.fillRect(bx + 5, by, size - 10, 2);
    if (isEnd) ctx.fillRect(bx + 5, by + size - 2, size - 10, 2);
  } else if (genre === "scifi") {
    ctx.fillStyle = "#202b38"; ctx.fillRect(bx + 1, by, size - 2, size);
    ctx.fillStyle = st.base; ctx.fillRect(bx + 5, by, size - 10, size);
    for (let gy = 0; gy < size; gy += 8) {
      ctx.fillStyle = st.alt; ctx.fillRect(bx + 6, by + gy + 1, size - 12, 6);
      ctx.fillStyle = st.mortar; ctx.fillRect(bx + 5, by + gy + 7, size - 10, 1);
    }
    ctx.fillStyle = "#195c72"; ctx.fillRect(bx + 2, by, 3, size); ctx.fillRect(bx + size - 5, by, 3, size);
    ctx.fillStyle = "#4ce8f8";
    ctx.fillRect(bx + 3, by, 1, size); ctx.fillRect(bx + size - 4, by, 1, size);
    ctx.fillRect(-1, by + 4, 2, 7); ctx.fillRect(-1, by + 20, 2, 7);
    ctx.fillStyle = "#7a98b0";
    if (isStart) ctx.fillRect(bx + 2, by, size - 4, 2);
    if (isEnd) ctx.fillRect(bx + 2, by + size - 2, size - 4, 2);
  } else if (genre === "postApoc") {
    ctx.fillStyle = "#3c3229"; ctx.fillRect(bx + 1, by, size - 2, size);
    ctx.fillStyle = "#5d5044"; ctx.fillRect(bx + 5, by, size - 10, size);
    for (let py = 0; py < size; py += 4) {
      ctx.fillStyle = ((py >> 2) & 1) === 1 ? "#876946" : "#68584a";
      ctx.fillRect(bx + 6, by + py, size - 12, 3);
      ctx.fillStyle = "#2f261e";
      ctx.fillRect(bx + 6, by + py + 3, size - 12, 1);
      ctx.fillRect(bx + 7, by + py + 1, 1, 1); ctx.fillRect(bx + size - 8, by + py + 1, 1, 1);
    }
    ctx.fillStyle = "#755a44"; ctx.fillRect(bx + 2, by, 3, size); ctx.fillRect(bx + size - 5, by, 3, size);
    ctx.fillStyle = "#2c231c";
    for (let py = 2; py < size; py += 6) { ctx.fillRect(bx + 2, by + py, 3, 1); ctx.fillRect(bx + size - 5, by + py, 3, 1); }
  } else {
    ctx.fillStyle = st.curbDark; ctx.fillRect(bx + 1, by, size - 2, size);
    ctx.fillStyle = st.base; ctx.fillRect(bx + 6, by, size - 12, size);
    for (let py = 0; py < size; py += 5) {
      const off = ((py / 5) & 1) * 4;
      for (let px = 6 - off; px < size - 6; px += 8) {
        const sx = Math.max(6, px);
        const ex = Math.min(size - 6, px + 7);
        if (ex <= sx) continue;
        ctx.fillStyle = ((px + py) & 4) === 0 ? st.alt : st.base;
        ctx.fillRect(bx + sx, by + py, ex - sx, 4);
        ctx.fillStyle = st.mortar;
        ctx.fillRect(bx + sx, by + py + 4, ex - sx, 1);
      }
    }
    for (const sideX of [bx + 1, bx + size - 6]) {
      ctx.fillStyle = st.curb; ctx.fillRect(sideX, by, 5, size);
      ctx.fillStyle = "rgba(255, 248, 228, 0.24)"; ctx.fillRect(sideX + 1, by, 1, size);
      ctx.fillStyle = st.mortar;
      for (let py = 7; py < size; py += 8) ctx.fillRect(sideX, by + py, 5, 1);
      if (isStart) { ctx.fillStyle = st.curbDark; ctx.fillRect(sideX - 1, by, 7, 4); ctx.fillStyle = st.curb; ctx.fillRect(sideX, by + 1, 5, 2); }
      if (isEnd) { ctx.fillStyle = st.curbDark; ctx.fillRect(sideX - 1, by + size - 4, 7, 4); ctx.fillStyle = st.curb; ctx.fillRect(sideX, by + size - 3, 5, 2); }
    }
  }
  ctx.restore();
}
