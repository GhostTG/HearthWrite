import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import type { PixelAtlasGenre } from "./atlasPixelAtlasLoader";

const GROUND_CACHE = new Map<string, HTMLCanvasElement>();
const DIRT_TRAIL_CACHE_MAX = 512;
const DIRT_TRAIL_CACHE = new Map<string, HTMLCanvasElement>();

function getLruDirtTile(key: string): HTMLCanvasElement | undefined {
  const hit = DIRT_TRAIL_CACHE.get(key);
  if (hit !== undefined) {
    DIRT_TRAIL_CACHE.delete(key);
    DIRT_TRAIL_CACHE.set(key, hit);
  }
  return hit;
}

function setLruDirtTile(key: string, canvas: HTMLCanvasElement): void {
  if (DIRT_TRAIL_CACHE.has(key)) {
    DIRT_TRAIL_CACHE.delete(key);
  } else if (DIRT_TRAIL_CACHE.size >= DIRT_TRAIL_CACHE_MAX) {
    const oldestKey = DIRT_TRAIL_CACHE.keys().next().value;
    if (oldestKey !== undefined) DIRT_TRAIL_CACHE.delete(oldestKey);
  }
  DIRT_TRAIL_CACHE.set(key, canvas);
}

function hashWrap(ix: number, iy: number, period: number, salt: number): number {
  const wx = ((ix % period) + period) % period;
  const wy = ((iy % period) + period) % period;
  let h = Math.imul(wx, 374761393) + Math.imul(wy, 668265263) + Math.imul(salt, 1442695041);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}

function wrapNoise(x: number, y: number, period: number, salt: number): number {
  const ix = Math.floor(x);
  const iy = Math.floor(y);
  const fx = x - ix;
  const fy = y - iy;
  const ux = fx * fx * (3 - 2 * fx);
  const uy = fy * fy * (3 - 2 * fy);
  const a = hashWrap(ix, iy, period, salt);
  const b = hashWrap(ix + 1, iy, period, salt);
  const c = hashWrap(ix, iy + 1, period, salt);
  const d = hashWrap(ix + 1, iy + 1, period, salt);
  return a + (b - a) * ux + (c - a) * uy + (a - b - c + d) * ux * uy;
}

function tileFbm(px: number, py: number, size: number, salt: number): number {
  const u = px / size;
  const v = py / size;
  return (
    0.52 * wrapNoise(u * 4, v * 4, 4, salt) +
    0.31 * wrapNoise(u * 8, v * 8, 8, salt + 37) +
    0.17 * wrapNoise(u * 16, v * 16, 16, salt + 91)
  );
}

export type DirtTrailStyle = {
  trailBase: string;
  trailAlt: string;
  trailEdge: string;
  trailPebble: string;
};

/**
 * Draws a rich, organic 32px pixel-art dirt footpath tile (textured packed earth,
 * worn ruts, scattered pebbles & broken earthy verge) for wilderness maps.
 */
function renderPixelDirtTrailTileToCtx(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  size: number,
  mask: number,
  palette: DirtTrailStyle,
  isClearing: boolean,
  variant = 0,
): void {
  const hasN = (mask & 1) !== 0;
  const hasE = (mask & 2) !== 0;
  const hasS = (mask & 4) !== 0;
  const hasW = (mask & 8) !== 0;
  const m = isClearing ? 0 : 6;
  const horiz = (hasE || hasW) && !(hasN || hasS);
  const vert = (hasN || hasS) && !(hasE || hasW);

  const hLeft = hasW ? 0 : m;
  const hRight = hasE ? size : size - m;
  const vTop = hasN ? 0 : m;
  const vBot = hasS ? size : size - m;

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  ctx.beginPath();
  if (isClearing) {
    ctx.rect(x, y, size, size);
  } else {
    ctx.rect(x + hLeft, y + m, hRight - hLeft, size - m * 2);
    ctx.rect(x + m, y + vTop, size - m * 2, vBot - vTop);
  }
  ctx.clip();

  ctx.fillStyle = palette.trailBase;
  ctx.fillRect(x, y, size, size);

  const step = 2;
  const vOffX = (variant & 3) * 19;
  const vOffY = (variant & 3) * 29;
  for (let ry = 0; ry < size; ry += step) {
    for (let rx = 0; rx < size; rx += step) {
      const gx = ((x + rx) >> 1) + vOffX;
      const gy = ((y + ry) >> 1) + vOffY;
      let h = Math.imul(gx, 374761393) + Math.imul(gy, 668265263);
      h = Math.imul(h ^ (h >>> 13), 1274126177) >>> 0;
      const v = h & 31;
      if (v < 7) {
        ctx.fillStyle = palette.trailAlt;
        ctx.fillRect(x + rx, y + ry, step, step);
      } else if (v === 29) {
        ctx.fillStyle = palette.trailPebble;
        ctx.fillRect(x + rx, y + ry, step, step);
      } else if (v === 30) {
        ctx.fillStyle = "rgba(42, 30, 18, 0.22)";
        ctx.fillRect(x + rx, y + ry, step, step);
      }
    }
  }

  if (!isClearing) {
    ctx.fillStyle = "rgba(246, 228, 192, 0.14)";
    if (horiz) {
      ctx.fillRect(x, y + 12, size, 8);
      ctx.fillStyle = "rgba(74, 54, 34, 0.16)";
      ctx.fillRect(x, y + 10, size, 2);
      ctx.fillRect(x, y + 20, size, 2);
    } else if (vert) {
      ctx.fillRect(x + 12, y, 8, size);
      ctx.fillStyle = "rgba(74, 54, 34, 0.16)";
      ctx.fillRect(x + 10, y, 2, size);
      ctx.fillRect(x + 20, y, 2, size);
    }

    const drawBrokenVergeH = (lx: number, vy: number, len: number, topSide: boolean) => {
      ctx.fillStyle = palette.trailEdge;
      ctx.fillRect(lx, vy, len, 2);
      for (let ox = 0; ox < len; ox += 4) {
        const hh = ((Math.floor((lx + ox) / 4) * 31 + Math.floor(vy / 4) * 17 + variant * 7) & 7);
        if (hh < 3) {
          ctx.fillStyle = palette.trailEdge;
          ctx.fillRect(lx + ox, topSide ? vy + 2 : vy - 1, 2, 1);
        } else if (hh === 6) {
          ctx.fillStyle = palette.trailPebble;
          ctx.fillRect(lx + ox, topSide ? vy + 1 : vy, 2, 2);
        }
      }
    };
    const drawBrokenVergeV = (vx: number, ly: number, len: number, leftSide: boolean) => {
      ctx.fillStyle = palette.trailEdge;
      ctx.fillRect(vx, ly, 2, len);
      for (let oy = 0; oy < len; oy += 4) {
        const hh = ((Math.floor(vx / 4) * 29 + Math.floor((ly + oy) / 4) * 19 + variant * 5) & 7);
        if (hh < 3) {
          ctx.fillStyle = palette.trailEdge;
          ctx.fillRect(leftSide ? vx + 2 : vx - 1, ly + oy, 1, 2);
        } else if (hh === 6) {
          ctx.fillStyle = palette.trailPebble;
          ctx.fillRect(leftSide ? vx + 1 : vx, ly + oy, 2, 2);
        }
      }
    };
    if (!hasN) drawBrokenVergeH(x + hLeft, y + m, hRight - hLeft, true);
    if (!hasS) drawBrokenVergeH(x + hLeft, y + size - m - 2, hRight - hLeft, false);
    if (!hasW) drawBrokenVergeV(x + m, y + vTop, vBot - vTop, true);
    if (!hasE) drawBrokenVergeV(x + size - m - 2, y + vTop, vBot - vTop, false);
  }

  ctx.restore();
}

/**
 * Draws a rich, organic 32px pixel-art dirt footpath tile (textured packed earth,
 * worn ruts, scattered pebbles & broken earthy verge) for wilderness maps.
 * Pre-bakes and LRU-caches 4 world-hashed variants `(col ^ row) & 3` per mask.
 */
export function drawPixelDirtTrailTile(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  size: number,
  mask: number,
  palette: DirtTrailStyle,
  isClearing = false,
): void {
  const variant = size > 0 ? ((Math.floor(x / size) ^ Math.floor(y / size)) & 3) : 0;
  if (typeof document !== "undefined" && size > 0) {
    const key = `${palette.trailBase}:${palette.trailAlt}:${palette.trailEdge}:${palette.trailPebble}:${mask}:${isClearing ? 1 : 0}:${size}:v${variant}`;
    let tile = getLruDirtTile(key);
    if (!tile) {
      const c = document.createElement("canvas");
      c.width = size;
      c.height = size;
      const tctx = c.getContext("2d");
      if (tctx) {
        renderPixelDirtTrailTileToCtx(tctx, 0, 0, size, mask, palette, isClearing, variant);
        setLruDirtTile(key, c);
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
  renderPixelDirtTrailTileToCtx(ctx, x, y, size, mask, palette, isClearing, variant);
}

/**
 * Synthesizes a rich, seamless 512x512 pixel-art terrain tile per genre
 * (4-octave organic biome swells with subtle pixel dither transitions, varied
 * grass/clover clusters, wildflowers/pebbles, alien regolith ridges, or
 * wasteland earth fissures) so ground planes never show obvious tiling repetition.
 */
export function createPixelGroundPattern(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  _tileSize = 64,
): CanvasPattern | null {
  void _tileSize;
  if (typeof document === "undefined") return null;
  const size = 512;
  const key = `ground-v3:${genre}:${size}`;
  let c = GROUND_CACHE.get(key);
  if (!c) {
    c = document.createElement("canvas");
    c.width = size;
    c.height = size;
    const g = c.getContext("2d");
    if (!g) return null;

    const palettes: Record<PixelAtlasGenre, readonly [string, string, string, string]> = {
      fantasy:      [AP.c147, AP.c148, AP.c149, AP.c150],
      contemporary: [AP.c151, AP.c152, AP.c153, AP.c154],
      scifi:        [AP.c155, AP.c156, AP.c157, AP.c158],
      historical:   [AP.c159, AP.c160, AP.c161, AP.c162],
      postApoc:     [AP.c163, AP.c164, AP.c165, AP.c166],
      interiors:    [AP.c147, AP.c148, AP.c149, AP.c150],
      dungeon:      [AP.c167, AP.c168, AP.c169, AP.c170],
      cavern:       [AP.c171, AP.c172, AP.c173, AP.c174],
    };
    const [base, dark, light, accent] = palettes[genre];
    const salt = genre.charCodeAt(0) * 131 + genre.length * 17;

    // 1. Base fill
    g.fillStyle = base;
    g.fillRect(0, 0, size, size);

    // 2. Seamless 4-octave 2px organic biome tonal patches with Bayer-dithered transitions
    const step = 2;
    const bayer = [[0, 2], [3, 1]];
    for (let y = 0; y < size; y += step) {
      for (let x = 0; x < size; x += step) {
        const n = tileFbm(x, y, size, salt) * 0.82 + wrapNoise((x / size) * 32, (y / size) * 32, 32, salt + 173) * 0.18;
        const dither = (bayer[(y >> 1) & 1][(x >> 1) & 1] - 1.5) * 0.028;
        const nv = n + dither;
        const micro = hashWrap(x >> 1, y >> 1, size >> 1, salt + 211);
        if (genre === "scifi") {
          const band = Math.sin((y / size) * Math.PI * 16 + n * 5.0);
          if (nv < 0.37 || band < -0.60) {
            g.fillStyle = dark;
            g.fillRect(x, y, step, step);
          } else if (nv > 0.63 || (band > 0.66 && micro > 0.42)) {
            g.fillStyle = light;
            g.fillRect(x, y, step, step);
          } else if (micro < 0.065) {
            g.fillStyle = accent;
            g.fillRect(x, y, step, step);
          }
        } else if (genre === "postApoc") {
          if (nv < 0.36) {
            g.fillStyle = dark;
            g.fillRect(x, y, step, step);
          } else if (nv > 0.63) {
            g.fillStyle = light;
            g.fillRect(x, y, step, step);
          } else if (micro < 0.09) {
            g.fillStyle = accent;
            g.fillRect(x, y, step, step);
          }
        } else if (genre === "cavern" || genre === "dungeon") {
          if (nv < 0.39) {
            g.fillStyle = dark;
            g.fillRect(x, y, step, step);
          } else if (nv > 0.64) {
            g.fillStyle = light;
            g.fillRect(x, y, step, step);
          } else if (micro < 0.06) {
            g.fillStyle = accent;
            g.fillRect(x, y, step, step);
          }
        } else {
          // Lush sunlit meadow vs mossy shade patches (fantasy, contemporary, historical)
          if (nv < 0.36) {
            g.fillStyle = dark;
            g.fillRect(x, y, step, step);
          } else if (nv > 0.63) {
            g.fillStyle = light;
            g.fillRect(x, y, step, step);
          } else if (nv < 0.43 && micro < 0.24) {
            g.fillStyle = dark;
            g.fillRect(x, y, step, step);
          } else if (nv > 0.57 && micro < 0.24) {
            g.fillStyle = light;
            g.fillRect(x, y, step, step);
          }
        }
      }
    }

    // 3. Hand-crafted micro-details wrapped seamlessly across 512x512 tile edges
    const stampWrap = (px: number, py: number, w: number, h: number, fill: string) => {
      g.fillStyle = fill;
      const wx = ((px % size) + size) % size;
      const wy = ((py % size) + size) % size;
      g.fillRect(wx, wy, w, h);
    };

    const isGrass = genre === "fantasy" || genre === "contemporary" || genre === "historical" || genre === "interiors";
    if (isGrass) {
      // Subtle soft mossy/clover tonal clusters
      const clusterCount = genre === "contemporary" ? 42 : 76;
      for (let i = 0; i < clusterCount; i++) {
        const cx = Math.floor(hashWrap(i, 1, 512, salt + 199) * size);
        const cy = Math.floor(hashWrap(i, 7, 512, salt + 251) * size);
        const isDarkPatch = (i & 1) === 0;
        const col = isDarkPatch ? "rgba(26, 48, 22, 0.14)" : "rgba(182, 212, 114, 0.12)";
        stampWrap(cx - 4, cy - 2, 10, 6, col);
        stampWrap(cx - 2, cy - 4, 6, 10, col);
      }

      // Varied 2-, 3-, and 4-blade crisp pixel grass tufts with subtle base shadows
      const tuftCount = genre === "contemporary" ? 310 : 480;
      for (let i = 0; i < tuftCount; i++) {
        const tx = Math.floor(hashWrap(i, 3, 512, salt + 307) * size);
        const ty = Math.floor(hashWrap(i, 9, 512, salt + 419) * size);
        const kind = i % 4;
        if (kind === 0) {
          // Compact 2-blade turf tick
          stampWrap(tx, ty + 2, 4, 1, "rgba(18, 34, 14, 0.22)");
          stampWrap(tx, ty, 1, 2, accent);
          stampWrap(tx + 2, ty - 1, 1, 3, light);
        } else if (kind === 1 || kind === 2) {
          // Classic 3-blade grass tuft
          stampWrap(tx, ty + 2, 5, 1, "rgba(18, 34, 14, 0.24)");
          stampWrap(tx, ty, 1, 2, accent);
          stampWrap(tx + 2, ty - 2, 1, 4, light);
          stampWrap(tx + 4, ty, 1, 2, dark);
        } else {
          // Fuller 4-blade meadow clump
          stampWrap(tx - 1, ty + 2, 7, 2, "rgba(18, 34, 14, 0.22)");
          stampWrap(tx, ty, 2, 2, dark);
          stampWrap(tx + 2, ty - 2, 2, 4, light);
          stampWrap(tx + 4, ty - 1, 1, 3, accent);
        }
      }

      // Scattered wildflowers, clover buds & smooth field pebbles
      const floraCount = genre === "contemporary" ? 36 : 96;
      const flowerCols = [
        "rgba(246, 234, 166, 0.78)",
        "rgba(248, 244, 230, 0.72)",
        "rgba(224, 186, 222, 0.62)",
      ];
      for (let i = 0; i < floraCount; i++) {
        const fx = Math.floor(hashWrap(i, 21, 512, salt + 613) * size);
        const fy = Math.floor(hashWrap(i, 27, 512, salt + 701) * size);
        const isFlower = genre !== "contemporary" && i % 3 !== 0;
        if (isFlower) {
          stampWrap(fx, fy + 2, 2, 1, dark);
          stampWrap(fx, fy, 2, 2, flowerCols[i % flowerCols.length]);
          if (i % 5 === 0) {
            stampWrap(fx + 3, fy + 1, 2, 2, flowerCols[(i + 1) % flowerCols.length]);
          }
        } else {
          stampWrap(fx + 1, fy + 1, 3, 2, "rgba(24, 30, 18, 0.28)");
          stampWrap(fx, fy, 3, 2, "rgba(154, 148, 134, 0.56)");
          stampWrap(fx, fy, 2, 1, "rgba(196, 190, 176, 0.42)");
        }
      }
    } else if (genre === "postApoc") {
      for (let i = 0; i < 140; i++) {
        const cx = Math.floor(hashWrap(i, 5, 512, salt + 311) * size);
        const cy = Math.floor(hashWrap(i, 11, 512, salt + 409) * size);
        const horiz = (i & 1) === 0;
        const len = 6 + (i % 6) * 2;
        for (let s = 0; s < len; s += 2) {
          const ox = horiz ? s : ((s >> 1) & 1) * 2;
          const oy = horiz ? ((s >> 1) & 1) * 2 : s;
          stampWrap(cx + ox, cy + oy, 2, 1, "rgba(32, 26, 20, 0.36)");
        }
      }
      for (let i = 0; i < 240; i++) {
        const px = Math.floor(hashWrap(i, 17, 512, salt + 557) * size);
        const py = Math.floor(hashWrap(i, 23, 512, salt + 641) * size);
        stampWrap(px, py, 2, 2, i % 3 === 0 ? light : "rgba(72, 64, 52, 0.48)");
      }
    } else if (genre === "scifi") {
      for (let i = 0; i < 210; i++) {
        const rx = Math.floor(hashWrap(i, 7, 512, salt + 331) * size);
        const ry = Math.floor(hashWrap(i, 13, 512, salt + 449) * size);
        stampWrap(rx, ry, 7, 1, "rgba(210, 236, 232, 0.14)");
        stampWrap(rx + 1, ry + 1, 7, 1, "rgba(14, 24, 26, 0.24)");
      }
      for (let i = 0; i < 110; i++) {
        const px = Math.floor(hashWrap(i, 19, 512, salt + 587) * size);
        const py = Math.floor(hashWrap(i, 29, 512, salt + 677) * size);
        stampWrap(px, py, 2, 2, i % 5 === 0 ? "rgba(104, 214, 224, 0.28)" : light);
      }
    } else {
      for (let i = 0; i < 240; i++) {
        const px = Math.floor(hashWrap(i, 7, 512, salt + 389) * size);
        const py = Math.floor(hashWrap(i, 19, 512, salt + 491) * size);
        stampWrap(px + 1, py + 1, 3, 2, "rgba(10, 10, 14, 0.30)");
        stampWrap(px, py, 3, 2, i % 4 === 0 ? light : accent);
      }
    }

    GROUND_CACHE.set(key, c);
  }
  return ctx.createPattern(c, "repeat");
}

/**
 * Non-repeating world-space terrain micro-detail pass drawn over the base ground
 * pattern (and underneath roads/buildings/trees) so open meadows, yards, and
 * wasteland flats feel richly textured and never look copy-pasted.
 */
export function renderTerrainMicroDetails(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  width: number,
  height: number,
  seed: string,
): void {
  let salt = 2166136261;
  for (let i = 0; i < seed.length; i++) {
    salt ^= seed.charCodeAt(i);
    salt = Math.imul(salt, 16777619);
  }
  salt = (salt >>> 0) + genre.charCodeAt(0) * 97;

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  // 1. Broad non-repeating sunlit & shaded biome ground swells (breaks up any pattern periodicity!)
  const swellCount = 16;
  for (let i = 0; i < swellCount; i++) {
    const sx = hashWrap(i, 3, 1024, salt + 11) * width;
    const sy = hashWrap(i, 7, 1024, salt + 29) * height;
    const rx = 42 + hashWrap(i, 13, 1024, salt + 47) * 78;
    const ry = 28 + hashWrap(i, 19, 1024, salt + 61) * 52;
    const sunlit = (i & 1) === 0;
    ctx.fillStyle =
      genre === "scifi"
        ? sunlit ? "rgba(128, 194, 198, 0.05)" : "rgba(12, 22, 28, 0.08)"
        : genre === "postApoc"
          ? sunlit ? "rgba(176, 152, 114, 0.06)" : "rgba(44, 34, 22, 0.08)"
          : sunlit ? "rgba(196, 224, 126, 0.06)" : "rgba(22, 42, 18, 0.07)";
    ctx.beginPath();
    ctx.ellipse(sx, sy, rx, ry, 0, 0, Math.PI * 2);
    ctx.fill();
  }

  // 2. Intentional natural clusters (wildflower drifts, pebble beds, or scrub gravel patches)
  const patchCount = genre === "contemporary" ? 14 : 26;
  const isGrass = genre === "fantasy" || genre === "contemporary" || genre === "historical" || genre === "interiors";
  for (let p = 0; p < patchCount; p++) {
    const px0 = 24 + hashWrap(p, 5, 1024, salt + 101) * (width - 48);
    const py0 = 24 + hashWrap(p, 11, 1024, salt + 137) * (height - 48);
    const items = 5 + (p % 4);
    for (let j = 0; j < items; j++) {
      const ox = Math.round((hashWrap(p * 13 + j, 2, 1024, salt + 179) - 0.5) * 28);
      const oy = Math.round((hashWrap(p * 13 + j, 9, 1024, salt + 223) - 0.5) * 22);
      const x = Math.round(px0 + ox);
      const y = Math.round(py0 + oy);
      if (isGrass) {
        if (p % 3 === 0 && genre !== "contemporary") {
          ctx.fillStyle = "rgba(38, 66, 28, 0.65)";
          ctx.fillRect(x, y + 1, 2, 1);
          ctx.fillStyle = j % 2 === 0 ? "rgba(246, 232, 156, 0.80)" : "rgba(244, 240, 224, 0.74)";
          ctx.fillRect(x, y, 2, 1);
        } else {
          ctx.fillStyle = "rgba(28, 46, 22, 0.34)";
          ctx.fillRect(x, y + 2, 3, 1);
          ctx.fillStyle = "rgba(136, 174, 88, 0.55)";
          ctx.fillRect(x, y, 1, 2);
          ctx.fillRect(x + 2, y - 1, 1, 3);
        }
      } else if (genre === "postApoc") {
        ctx.fillStyle = j % 2 === 0 ? "rgba(68, 58, 46, 0.55)" : "rgba(154, 140, 116, 0.45)";
        ctx.fillRect(x, y, 2, 2);
      } else if (genre === "scifi") {
        ctx.fillStyle = j % 3 === 0 ? "rgba(104, 214, 224, 0.30)" : "rgba(148, 178, 184, 0.25)";
        ctx.fillRect(x, y, 2, 1);
      }
    }
  }
  ctx.restore();
}
