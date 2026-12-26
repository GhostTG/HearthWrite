import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { ensureGenreLoaded, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";

const TILE_CANVAS_CACHE = new Map<string, HTMLCanvasElement>();

/**
 * Draws a crisp, Moire-free native pixel-art road tile at exact `(x, y, size)`
 * for any 4-bit cardinal mask (`N=1, E=2, S=4, W=8`) so cobblestones, curbs,
 * asphalt lane dashes, and sci-fi deck panels stay razor-sharp at 32px!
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
  const hasN = (mask & 1) !== 0;
  const hasE = (mask & 2) !== 0;
  const hasS = (mask & 4) !== 0;
  const hasW = (mask & 8) !== 0;

  const styles: Record<PixelAtlasGenre, {
    base: string; alt: string; mortar: string; curb: string; curbDark: string; lane?: string;
  }> = {
    fantasy:      { base: AP.c101, alt: AP.c102, mortar: AP.c103, curb: AP.c104, curbDark: AP.c105 },
    historical:   { base: AP.c106, alt: AP.c107, mortar: AP.c108, curb: AP.c109, curbDark: AP.c110 },
    contemporary: { base: AP.c111, alt: AP.c112, mortar: AP.c113, curb: AP.c114, curbDark: AP.c115, lane: AP.c116 },
    scifi:        { base: AP.c117, alt: AP.c118, mortar: AP.c119, curb: AP.c120, curbDark: AP.c121, lane: AP.c122 },
    postApoc:     { base: AP.c123, alt: AP.c124, mortar: AP.c125, curb: AP.c126, curbDark: AP.c127 },
    interiors:    { base: AP.c101, alt: AP.c102, mortar: AP.c103, curb: AP.c104, curbDark: AP.c105 },
    dungeon:      { base: AP.c128, alt: AP.c129, mortar: AP.c130, curb: AP.c131, curbDark: AP.c132 },
    cavern:       { base: AP.c133, alt: AP.c134, mortar: AP.c135, curb: AP.c136, curbDark: AP.c137 },
  };
  const st = styles[genre];
  const m = isPlaza ? 0 : 3; // 3px verge inset -> 26px road width everywhere (including junctions!)
  const hLeft = hasW ? 0 : m;
  const hRight = hasE ? size : size - m;
  const vTop = hasN ? 0 : m;
  const vBot = hasS ? size : size - m;

  ctx.save();
  ctx.imageSmoothingEnabled = false;

  // Clip strictly to the exact union of connected road arms (keeping 3x3 corner grass notches intact!)
  ctx.beginPath();
  if (isPlaza) {
    ctx.rect(x, y, size, size);
  } else {
    // Center core (always 26x26) + horizontal arm + vertical arm
    ctx.rect(x + hLeft, y + m, hRight - hLeft, size - m * 2);
    ctx.rect(x + m, y + vTop, size - m * 2, vBot - vTop);
  }
  ctx.clip();

  // 1) Crisp stone/asphalt base fill
  ctx.fillStyle = st.base;
  ctx.fillRect(x, y, size, size);

  // 2) Genre-authentic pixel texture (zero Moire!)
  if (genre === "fantasy" || genre === "historical" || genre === "interiors" || genre === "dungeon") {
    // Staggered 8x6 cobblestone ashlar pattern at crisp 2px pixel scale
    const bw = 8;
    const bh = 6;
    for (let ry = 0; ry < size; ry += bh) {
      const rowIdx = Math.floor(ry / bh);
      const xOff = (rowIdx & 1) * 4;
      for (let rx = -xOff; rx < size; rx += bw) {
        const bx = Math.max(0, rx);
        const ex = Math.min(size, rx + bw);
        const by = ry;
        const ey = Math.min(size, ry + bh);
        if (ex - bx < 2 || ey - by < 2) continue;
        const hash = ((Math.floor((x + rx) / bw) * 37 + Math.floor((y + ry) / bh) * 17) & 3);
        ctx.fillStyle = hash === 0 ? st.alt : st.base;
        ctx.fillRect(x + bx, y + by, ex - bx, ey - by);
        // Subtle 1px mortar joint on right & bottom
        ctx.fillStyle = st.mortar;
        ctx.fillRect(x + bx, y + ey - 1, ex - bx, 1);
        ctx.fillRect(x + ex - 1, y + by, 1, ey - by);
      }
    }
  } else if (genre === "contemporary" || genre === "scifi") {
    // Crisp asphalt / deck seams + dashed centerline on straight runs
    if (!isPlaza && st.lane) {
      ctx.fillStyle = st.lane;
      const horiz = (hasE || hasW) && !(hasN || hasS);
      const vert = (hasN || hasS) && !(hasE || hasW);
      if (horiz) {
        ctx.fillRect(x + 4, y + Math.floor(size * 0.5) - 1, 8, 2);
        ctx.fillRect(x + 20, y + Math.floor(size * 0.5) - 1, 8, 2);
      } else if (vert) {
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 4, 2, 8);
        ctx.fillRect(x + Math.floor(size * 0.5) - 1, y + 20, 2, 8);
      }
    }
  } else {
    // Post-apoc cracked weathered concrete slabs
    ctx.fillStyle = st.alt;
    ctx.fillRect(x + m + 2, y + m + 2, size - m * 2 - 4, Math.floor((size - m * 2) * 0.45));
    ctx.fillStyle = st.mortar;
    ctx.fillRect(x + m + 4, y + Math.floor(size * 0.5), size - m * 2 - 8, 1);
    ctx.fillRect(x + Math.floor(size * 0.5), y + m + 4, 1, size - m * 2 - 8);
  }

  // 3) Crisp 2px curbs along EVERY grass-facing edge (including the 4 inner junction corners!)
  if (!isPlaza) {
    // Top edge of horizontal arms
    if (!hasN) {
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + hLeft, y + m, hRight - hLeft, 1);
      ctx.fillStyle = st.curb;     ctx.fillRect(x + hLeft, y + m + 1, hRight - hLeft, 2);
    } else {
      if (hasW) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x, y + m, m + 1, 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x, y + m + 1, m + 2, 2);
      }
      if (hasE) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + m, m + 1, 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 2, y + m + 1, m + 2, 2);
      }
    }
    // Bottom edge of horizontal arms
    if (!hasS) {
      ctx.fillStyle = st.curb;     ctx.fillRect(x + hLeft, y + size - m - 3, hRight - hLeft, 2);
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + hLeft, y + size - m - 1, hRight - hLeft, 1);
    } else {
      if (hasW) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x, y + size - m - 3, m + 2, 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x, y + size - m - 1, m + 1, 1);
      }
      if (hasE) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 2, y + size - m - 3, m + 2, 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + size - m - 1, m + 1, 1);
      }
    }
    // Left edge of vertical arms
    if (!hasW) {
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + m, y + vTop, 1, vBot - vTop);
      ctx.fillStyle = st.curb;     ctx.fillRect(x + m + 1, y + vTop, 2, vBot - vTop);
    } else {
      if (hasN) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + m, y, 1, m + 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x + m + 1, y, 2, m + 2);
      }
      if (hasS) {
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + m, y + size - m - 1, 1, m + 1);
        ctx.fillStyle = st.curb;     ctx.fillRect(x + m + 1, y + size - m - 2, 2, m + 2);
      }
    }
    // Right edge of vertical arms
    if (!hasE) {
      ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 3, y + vTop, 2, vBot - vTop);
      ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + vTop, 1, vBot - vTop);
    } else {
      if (hasN) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 3, y, 2, m + 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y, 1, m + 1);
      }
      if (hasS) {
        ctx.fillStyle = st.curb;     ctx.fillRect(x + size - m - 3, y + size - m - 2, 2, m + 2);
        ctx.fillStyle = st.curbDark; ctx.fillRect(x + size - m - 1, y + size - m - 1, 1, m + 1);
      }
    }
  }
  ctx.restore();
}

/**
 * Extracts a single sprite from a loaded v2 pixel atlas into a crisp offscreen
 * tile canvas so callers can create `CanvasPattern` fills for floors, plazas,
 * walls, and water with `imageSmoothingEnabled = false`.
 */
export function getPixelAtlasTileCanvas(
  genre: PixelAtlasGenre,
  slug: string,
  tileSize = 40,
): HTMLCanvasElement | null {
  if (typeof document === "undefined") return null;
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return null;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return null;
  const key = `${genre}:${slug}:${tileSize}`;
  const cached = TILE_CANVAS_CACHE.get(key);
  if (cached) return cached;

  const c = document.createElement("canvas");
  c.width = tileSize;
  c.height = tileSize;
  const tctx = c.getContext("2d");
  if (!tctx) return null;
  tctx.imageSmoothingEnabled = false;
  tctx.drawImage(atlas.img, rect.x, rect.y, rect.w, rect.h, 0, 0, tileSize, tileSize);
  TILE_CANVAS_CACHE.set(key, c);
  return c;
}

/**
 * Returns a crisp native pixel-art Sci-Fi metallic starship deck plate pattern
 * or reinforced Bunker concrete floor pattern (zero medieval flagstones in spaceships!).
 */
export function createPixelInteriorTechPattern(
  ctx: CanvasRenderingContext2D,
  variant: "starship" | "bunker",
  tileSize = 32,
): CanvasPattern | null {
  if (typeof document === "undefined") return null;
  const key = `techfloor:${variant}:${tileSize}`;
  let c = TILE_CANVAS_CACHE.get(key);
  if (!c) {
    c = document.createElement("canvas");
    c.width = tileSize;
    c.height = tileSize;
    const g = c.getContext("2d");
    if (!g) return null;
    if (variant === "starship") {
      // Ribbed dark titanium-slate deck plating with subtle cyan seam rivets
      g.fillStyle = AP.c138;
      g.fillRect(0, 0, tileSize, tileSize);
      g.fillStyle = AP.c139;
      g.fillRect(2, 2, tileSize - 4, tileSize - 4);
      // Deck plate panel border & center rib
      g.fillStyle = AP.c140;
      g.fillRect(0, tileSize - 2, tileSize, 2);
      g.fillRect(tileSize - 2, 0, 2, tileSize);
      g.fillStyle = AP.c141;
      g.fillRect(2, Math.floor(tileSize * 0.5), tileSize - 4, 2);
      // Corner bolts & subtle highlight
      g.fillStyle = AP.c142;
      g.fillRect(4, 4, 2, 2);
      g.fillRect(tileSize - 6, 4, 2, 2);
      g.fillRect(4, tileSize - 6, 2, 2);
      g.fillRect(tileSize - 6, tileSize - 6, 2, 2);
    } else {
      // Reinforced subterranean concrete bunker slabs
      g.fillStyle = AP.c143;
      g.fillRect(0, 0, tileSize, tileSize);
      g.fillStyle = AP.c144;
      g.fillRect(1, 1, tileSize - 3, tileSize - 3);
      g.fillStyle = AP.c145;
      g.fillRect(0, tileSize - 2, tileSize, 2);
      g.fillRect(tileSize - 2, 0, 2, tileSize);
      g.fillStyle = AP.c146;
      g.fillRect(3, 3, 2, 2);
      g.fillRect(tileSize - 6, tileSize - 6, 2, 2);
    }
    TILE_CANVAS_CACHE.set(key, c);
  }
  return ctx.createPattern(c, "repeat");
}

/** Returns a crisp pixel-art CanvasPattern backed by a v2 atlas tile sprite. */
export function createPixelAtlasPattern(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  tileSize = 40,
): CanvasPattern | null {
  const tile = getPixelAtlasTileCanvas(genre, slug, tileSize);
  if (!tile) return null;
  return ctx.createPattern(tile, "repeat");
}

/**
 * Returns a crisp genre-matched pixel-art grass/ground tile pattern (matching
 * the v2 Pixor pixel-art palette with subtle 2px pixel grass tufts & dither).
 */
export function createPixelGroundPattern(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  tileSize = 64,
): CanvasPattern | null {
  if (typeof document === "undefined") return null;
  const key = `ground:${genre}:${tileSize}`;
  let c = TILE_CANVAS_CACHE.get(key);
  if (!c) {
    c = document.createElement("canvas");
    c.width = tileSize;
    c.height = tileSize;
    const gctx = c.getContext("2d");
    if (!gctx) return null;
    const palettes: Record<PixelAtlasGenre, [string, string, string, string]> = {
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
    gctx.fillStyle = base;
    gctx.fillRect(0, 0, tileSize, tileSize);
    const px = 2;
    for (let y = 0; y < tileSize; y += px) {
      for (let x = 0; x < tileSize; x += px) {
        const h = Math.imul((x * 374761393 + y * 668265263) ^ 0x5bf03635, 1274126177) >>> 0;
        const r = (h & 0xff) / 255;
        if (r < 0.08) {
          gctx.fillStyle = dark;
          gctx.fillRect(x, y, px, px);
        } else if (r < 0.14) {
          gctx.fillStyle = light;
          gctx.fillRect(x, y, px, px);
        } else if (r < 0.165) {
          // 2-pixel grass tuft pair
          gctx.fillStyle = accent;
          gctx.fillRect(x, y, px, px);
          gctx.fillRect((x + px) % tileSize, y, px, px);
        }
      }
    }
    TILE_CANVAS_CACHE.set(key, c);
  }
  return ctx.createPattern(c, "repeat");
}

/**
 * Stamps a repeatable pixel sprite (such as `23-road-h` or `37-stonewall-h`)
 * seamlessly along a straight segment from `(x1, y1)` to `(x2, y2)`.
 */
export function drawPixelTiledSegment(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  x1: number,
  y1: number,
  x2: number,
  y2: number,
  thickness: number,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const rect = atlas.bySlug.get(slug);
  if (!rect) return false;

  const dx = x2 - x1;
  const dy = y2 - y1;
  const len = Math.hypot(dx, dy);
  if (len < 2) return true;
  const ang = Math.atan2(dy, dx);
  const step = Math.max(12, thickness);
  const count = Math.max(1, Math.ceil(len / step));
  const segLen = len / count;

  ctx.save();
  ctx.translate(x1, y1);
  ctx.rotate(ang);
  ctx.imageSmoothingEnabled = false;
  for (let i = 0; i < count; i++) {
    ctx.drawImage(
      atlas.img,
      rect.x,
      rect.y,
      rect.w,
      rect.h,
      Math.floor(i * segLen) - 1,
      Math.round(-thickness * 0.5),
      Math.ceil(segLen) + 2,
      Math.round(thickness),
    );
  }
  ctx.restore();
  return true;
}

/**
 * Draws a crisp v2 pixel-art road polyline using the genre's `23-road-h` tile
 * along every segment plus `30-road-x` at polyline vertices/joints.
 */
export function drawPixelRoadPolyline(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  pts: ReadonlyArray<readonly [number, number]>,
  width: number,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  if (pts.length < 2) return true;
  const tileW = Math.max(18, Math.round(width * 1.15));
  for (let i = 1; i < pts.length; i++) {
    drawPixelTiledSegment(ctx, genre, "23-road-h", pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1], tileW);
  }
  const jRect = atlas.bySlug.get("30-road-x");
  if (jRect && pts.length > 2) {
    ctx.save();
    ctx.imageSmoothingEnabled = false;
    for (let i = 1; i < pts.length - 1; i++) {
      ctx.drawImage(
        atlas.img,
        jRect.x,
        jRect.y,
        jRect.w,
        jRect.h,
        Math.round(pts[i][0] - tileW * 0.5),
        Math.round(pts[i][1] - tileW * 0.5),
        tileW,
        tileW,
      );
    }
    ctx.restore();
  }
  return true;
}

/**
 * Draws a 3-piece pixel-art bridge (`20-bridge-v-top` / `21-bridge-v-span` /
 * `22-bridge-v-bot`) oriented along any river crossing.
 */
export function drawPixelBridge(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  cx: number,
  cy: number,
  span: number,
  width: number,
  angle: number,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const topR = atlas.bySlug.get("20-bridge-v-top");
  const midR = atlas.bySlug.get("21-bridge-v-span");
  const botR = atlas.bySlug.get("22-bridge-v-bot");
  if (!topR || !midR || !botR) return false;

  const w = Math.max(24, Math.round(width * 1.45));
  const totalLen = Math.max(42, Math.round(span));
  const endLen = Math.min(w, Math.round(totalLen * 0.32));
  const midLen = Math.max(8, totalLen - endLen * 2);

  ctx.save();
  ctx.translate(cx, cy);
  // 20/21/22 bridge sprites are vertical (N-S), so rotate by angle - PI/2 to align with crossing
  ctx.rotate(angle - Math.PI * 0.5);
  ctx.imageSmoothingEnabled = false;
  const x0 = Math.round(-w * 0.5);
  const y0 = Math.round(-totalLen * 0.5);
  ctx.drawImage(atlas.img, topR.x, topR.y, topR.w, topR.h, x0, y0, w, endLen + 1);
  ctx.drawImage(atlas.img, midR.x, midR.y, midR.w, midR.h, x0, y0 + endLen, w, midLen + 1);
  ctx.drawImage(atlas.img, botR.x, botR.y, botR.w, botR.h, x0, y0 + endLen + midLen, w, endLen);
  ctx.restore();
  return true;
}
