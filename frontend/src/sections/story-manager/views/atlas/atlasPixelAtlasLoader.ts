/* ============================================================================
   HearthWrite v2 Multi-Genre Pixel Sprite Atlas Loader
   Loads tightly-packed 4-channel G-buffer PNG sprite atlases + JSON manifests
   from /wp-content/themes/kadence-child/app/atlas-pixel-atlases/<genre>_atlas.{png,json}
   non-blockingly with true directional/silhouette ground shadows and instant
   fallback to procedural Level 4 stamps while loading or in non-DOM runtimes.
============================================================================ */

export type PixelAtlasGenre =
  | "fantasy"
  | "scifi"
  | "contemporary"
  | "historical"
  | "postApoc"
  | "interiors"
  | "dungeon"
  | "cavern";

export type PixelAtlasShadowKind = "building" | "vehicle" | "silhouette" | "none";

export type PixelAtlasCompassDir = "s" | "se" | "e" | "ne" | "n" | "nw" | "w" | "sw";

export interface PixelAtlasSpriteRect {
  slug: string;
  category: string;
  shadowKind: PixelAtlasShadowKind;
  x: number;
  y: number;
  w: number;
  h: number;
  anchorX: number;
  anchorY: number;
  page?: number;
}

export interface PixelAtlasManifest {
  version: number;
  pipeline?: string;
  genre: PixelAtlasGenre;
  title: string;
  atlasImage: string;
  pages?: string[];
  width: number;
  height: number;
  pxPerTile: number;
  count: number;
  sprites: PixelAtlasSpriteRect[];
}

export interface PixelAtlasMapping {
  genre: PixelAtlasGenre;
  slug: string;
}

type LoadedAtlas = {
  status: "loading" | "ready" | "missing";
  img: HTMLImageElement | null;
  pages: Array<HTMLImageElement | null>;
  bySlug: Map<string, PixelAtlasSpriteRect>;
};

const ATLAS_CACHE = new Map<PixelAtlasGenre, LoadedAtlas>();
const LISTENERS = new Set<(genre: PixelAtlasGenre) => void>();
let ATLAS_REVISION = 0;
const ATLAS_ASSET_VERSION = "20261227d";

const ALL_GENRES: readonly PixelAtlasGenre[] = [
  "fantasy",
  "scifi",
  "contemporary",
  "historical",
  "postApoc",
  "interiors",
  "dungeon",
  "cavern",
];

/** Slugs present in all 5 exterior genre atlases (shared reskinned core). */
const SHARED_EXTERIOR_SLUGS = new Set([
  "40-oak-tree",
  "41-pine-tree",
  "42-dead-tree",
  "43-rock-mossy",
  "44-bush",
  "46-crate",
]);

/** Maps HearthWrite WorldSetting strings to a PixelAtlasGenre key. */
export function settingToPixelGenre(setting?: string): PixelAtlasGenre {
  if (setting === "scifi") return "scifi";
  if (setting === "contemporary") return "contemporary";
  if (setting === "historical") return "historical";
  if (setting === "post_apoc" || setting === "postApoc") return "postApoc";
  if (setting === "dungeon") return "dungeon";
  if (setting === "cavern" || setting === "cave") return "cavern";
  return "fantasy";
}

/**
 * Returns the deduplicated list of pixel atlas genres required for a given
 * map preset and world setting so non-pixel presets load zero atlas sheets.
 */
export function requiredPixelGenresFor(preset: string, setting?: string): PixelAtlasGenre[] {
  if (
    preset === "world" ||
    preset === "orbital" ||
    preset === "planet" ||
    preset === "image" ||
    preset === "sketch"
  ) {
    return [];
  }
  const primary = settingToPixelGenre(setting);
  if (preset === "city") return [primary];
  if (preset === "floorplan") {
    return primary === "interiors" ? ["interiors"] : ["interiors", primary];
  }
  if (preset === "dungeon") {
    const out: PixelAtlasGenre[] = ["dungeon", "cavern"];
    if (!out.includes(primary)) out.push(primary);
    return out;
  }
  return [];
}

/**
 * O(1), zero-allocation check for whether a sprite slug exists in an already
 * loaded and ready pixel atlas for `genre`.
 */
export function hasLoadedAtlasSprite(genre: PixelAtlasGenre, slug: string): boolean {
  const atlas = ATLAS_CACHE.get(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  return atlas.bySlug.has(slug);
}

/** Monotonic counter incremented whenever any pixel atlas finishes loading. */
export function getPixelAtlasRevision(): number {
  return ATLAS_REVISION;
}

/** Kick off non-blocking background fetches for the v2 pixel sprite atlases. */
export function preloadPixelAtlasGenres(genres: readonly PixelAtlasGenre[] = ALL_GENRES): void {
  for (const g of genres) ensureGenreLoaded(g);
}

/**
 * Maps HearthWrite Tier 3 Asset IDs across all 7 categories (nature, fantasy,
 * scifi, contemporary, historical, post_apoc, interiors) to their v2 pixel
 * sprite atlas entry. Unmapped IDs fall back seamlessly to procedural stamps.
 */
import { TIER3_TO_PIXEL_ATLAS } from "./atlasPixelAtlasMappings";
import { drawExtendedBuildingPath, type BuildingTransitionOptions } from "./atlasPathDecals";
export { TIER3_TO_PIXEL_ATLAS };
export type { BuildingTransitionOptions, ExtendedPathVariant } from "./atlasPathDecals";
export function pixelAtlasBaseUrl(): string {
  const win = typeof window !== "undefined" ? (window as unknown as Record<string, unknown>) : null;
  if (typeof win?.HW_THEME_URL === "string" && win.HW_THEME_URL.trim() !== "") {
    return `${win.HW_THEME_URL.replace(/\/$/, "")}/app/atlas-pixel-atlases`;
  }
  try {
    const resolved = new URL("../atlas-pixel-atlases", import.meta.url).href.replace(/\/$/, "");
    if (/^https?:\/\//i.test(resolved) && resolved.includes("/app/atlas-pixel-atlases")) {
      return resolved;
    }
  } catch {
    // Non-browser / unit-test fallback
  }
  return "/wp-content/themes/kadence-child/app/atlas-pixel-atlases";
}

export function onPixelAtlasReady(cb: (genre: PixelAtlasGenre) => void): () => void {
  LISTENERS.add(cb);
  return () => {
    LISTENERS.delete(cb);
  };
}

function notifyReady(genre: PixelAtlasGenre): void {
  ATLAS_REVISION += 1;
  for (const cb of LISTENERS) cb(genre);
}

export function ensureGenreLoaded(genre: PixelAtlasGenre): LoadedAtlas | null {
  if (typeof window === "undefined" || typeof Image === "undefined" || typeof fetch === "undefined") {
    return null;
  }
  const cached = ATLAS_CACHE.get(genre);
  if (cached) return cached;

  const entry: LoadedAtlas = { status: "loading", img: null, pages: [], bySlug: new Map() };
  ATLAS_CACHE.set(genre, entry);

  const base = pixelAtlasBaseUrl();
  const ver = `?v=${ATLAS_ASSET_VERSION}`;
  fetch(`${base}/${genre}_atlas.json${ver}`)
    .then((res) => (res.ok ? (res.json() as Promise<PixelAtlasManifest>) : Promise.reject(new Error("404"))))
    .then((manifest) => {
      for (const s of manifest.sprites) entry.bySlug.set(s.slug, s);
      const pageFiles = Array.isArray(manifest.pages) && manifest.pages.length > 0
        ? manifest.pages
        : [manifest.atlasImage];
      entry.pages = new Array(pageFiles.length).fill(null);
      let loadedCount = 0;
      let failed = false;
      pageFiles.forEach((fname, idx) => {
        const img = new Image();
        const finishPage = () => {
          if (failed) return;
          if (!img.naturalWidth || !img.naturalHeight) {
            failed = true;
            entry.status = "missing";
            return;
          }
          entry.pages[idx] = img;
          if (idx === 0) entry.img = img;
          loadedCount += 1;
          if (loadedCount === pageFiles.length) {
            entry.status = "ready";
            notifyReady(genre);
          }
        };
        img.onload = () => {
          if (typeof img.decode === "function") {
            img.decode().then(finishPage, finishPage);
          } else {
            finishPage();
          }
        };
        img.onerror = () => {
          failed = true;
          entry.status = "missing";
        };
        img.src = `${base}/${fname}${ver}`;
      });
    })
    .catch(() => {
      entry.status = "missing";
    });

  return entry;
}

function drawDirectionalShadow(
  ctx: CanvasRenderingContext2D,
  dx: number,
  dy: number,
  dw: number,
  dh: number,
  shadowKind: PixelAtlasShadowKind,
): void {
  if (shadowKind === "none") return;
  const bottomY = dy + dh;
  if (shadowKind === "building") {
    // Soft grounded ambient-occlusion edge + subtle right-side sun cast (no thick pedestal platform!)
    ctx.fillStyle = "rgba(12, 18, 22, 0.20)";
    ctx.fillRect(dx + 3, bottomY - 2, Math.max(4, dw - 5), 3);
    const castX = Math.round(Math.min(10, dw * 0.12));
    const castY = Math.round(Math.min(6, dh * 0.06));
    const wallH = Math.round(dh * 0.42);
    ctx.fillStyle = "rgba(14, 20, 26, 0.14)";
    ctx.beginPath();
    ctx.moveTo(dx + dw - 2, bottomY - wallH);
    ctx.lineTo(dx + dw - 2 + castX, bottomY - wallH + castY);
    ctx.lineTo(dx + dw - 2 + castX, bottomY - 1 + castY);
    ctx.lineTo(dx + dw - 2, bottomY - 1);
    ctx.closePath();
    ctx.fill();
  } else if (shadowKind === "vehicle") {
    ctx.fillStyle = "rgba(10, 14, 18, 0.28)";
    ctx.fillRect(dx + 2, dy + Math.round(dh * 0.14), Math.max(4, dw - 3), Math.max(4, Math.round(dh * 0.80)));
  } else {
    // Grounded directional shadow offset down-right from base
    ctx.fillStyle = "rgba(12, 18, 22, 0.22)";
    ctx.beginPath();
    ctx.ellipse(dx + dw * 0.58, bottomY - 2, Math.max(4, dw * 0.38), Math.max(3, dh * 0.14), 0.1, 0, Math.PI * 2);
    ctx.fill();
  }
}

const FALLBACK_POOLS: Record<string, { genre: PixelAtlasGenre; slugs: readonly string[] }> = {
  nat_:  { genre: "fantasy",      slugs: ["40-oak-tree", "41-pine-tree", "43-rock-mossy", "44-bush", "f20-stump"] },
  fan_:  { genre: "fantasy",      slugs: ["f02-cottage", "f01-tavern", "f03-blacksmith", "f06-bakery", "f07-chapel", "f09-keep"] },
  sci_:  { genre: "scifi",        slugs: ["05-hab-dome", "06-biodome", "08-outpost", "09-mech-bay", "07-comms-tower", "11-solar-array"] },
  con_:  { genre: "contemporary", slugs: ["05-suburban", "06-apartment", "07-cafe", "09-office", "10-warehouse", "08-gas-station"] },
  hist_: { genre: "historical",   slugs: ["06-townhouse", "07-foundry", "08-station", "05-clocktower", "09-lighthouse", "15-newsstand"] },
  pa_:   { genre: "postApoc",     slugs: ["05-bunker", "06-watchtower", "07-gas-ruin", "09-container", "10-tent", "12-watertower"] },
  int_:  { genre: "interiors",    slugs: ["i82-tavern-booth", "i80-enchanting-table", "i86-royal-velvet-divan", "i87-potion-apothecary-cabinet", "i88-mead-keg-stand", "i91-wizard-book-pile"] },
};

function hashString(str: string): number {
  let h = 2166136261;
  for (let i = 0; i < str.length; i++) {
    h ^= str.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return h >>> 0;
}

const VALID_PIXEL_GENRES: ReadonlySet<string> = new Set<PixelAtlasGenre>([
  "fantasy",
  "contemporary",
  "scifi",
  "historical",
  "postApoc",
  "interiors",
  "dungeon",
  "cavern",
]);

/**
 * Resolves ANY HearthWrite Tier 3 Asset ID or direct `px:<genre>:<slug>` ID to a
 * guaranteed v2 pixel atlas sprite (direct `px:` first, explicit 1:1 mapping second,
 * deterministic genre pool fallback third).
 */
export function resolvePixelAtlasMapping(assetId: string): PixelAtlasMapping | null {
  if (assetId.startsWith("px:")) {
    const parts = assetId.split(":");
    if (parts.length === 3 && VALID_PIXEL_GENRES.has(parts[1]) && parts[2]) {
      return { genre: parts[1] as PixelAtlasGenre, slug: parts[2] };
    }
  }
  const direct = TIER3_TO_PIXEL_ATLAS[assetId];
  if (direct) return direct;
  for (const [prefix, pool] of Object.entries(FALLBACK_POOLS)) {
    if (assetId.startsWith(prefix)) {
      const slug = pool.slugs[hashString(assetId) % pool.slugs.length];
      return { genre: pool.genre, slug };
    }
  }
  return null;
}

const COMPASS_DIRS_8: readonly PixelAtlasCompassDir[] = ["s", "se", "e", "ne", "n", "nw", "w", "sw"];

/** Quantizes any rotation angle (radians) to one of the 8 compass headings (0° = S, 45° = SE, 90° = E, ...). */
export function quantizeCompassDir(rotRad: number): PixelAtlasCompassDir {
  const deg = ((((rotRad * 180) / Math.PI) % 360) + 360) % 360;
  const idx = Math.round(deg / 45) % 8;
  return COMPASS_DIRS_8[idx];
}

const DIR_FALLBACK_ORDER: Record<PixelAtlasCompassDir, readonly PixelAtlasCompassDir[]> = {
  s:  ["s"],
  se: ["se", "e", "s"],
  e:  ["e", "se", "ne", "s"],
  ne: ["ne", "e", "n", "s"],
  n:  ["n", "ne", "nw", "s"],
  nw: ["nw", "w", "n", "s"],
  w:  ["w", "nw", "sw", "e", "s"],
  sw: ["sw", "w", "s"],
};

/**
 * Resolves a sprite slug + rotation angle against a loaded atlas's directional variants.
 * When true 3D-rendered directional variants (`-se`, `-e`, `-ne`, `-n`, `-nw`, `-w`, `-sw`)
 * exist, picks the upright directional sprite so buildings/vehicles NEVER tilt sideways in 2D!
 */
export function resolveDirectionalSprite(
  bySlug: ReadonlyMap<string, PixelAtlasSpriteRect>,
  slug: string,
  rotRad: number,
): { rect: PixelAtlasSpriteRect; use2DRotate: boolean } | null {
  const direct = bySlug.get(slug);
  if (Math.abs(rotRad) < 1e-4) {
    return direct ? { rect: direct, use2DRotate: false } : null;
  }

  // Strip any existing directional suffix only if caller passed a base slug + nonzero rotRad
  const base = slug.replace(/-(s|se|e|ne|n|nw|w|sw)$/i, "");
  const hasAnyDirVariant =
    bySlug.has(`${base}-e`) ||
    bySlug.has(`${base}-se`) ||
    bySlug.has(`${base}-n`) ||
    bySlug.has(`${base}-w`) ||
    bySlug.has(`${base}-ew`);

  if (hasAnyDirVariant) {
    const targetDir = quantizeCompassDir(rotRad);
    for (const cand of DIR_FALLBACK_ORDER[targetDir]) {
      const candSlug = cand === "s" ? base : `${base}-${cand}`;
      const hit = bySlug.get(candSlug);
      if (hit) return { rect: hit, use2DRotate: false };
      if ((cand === "e" || cand === "w") && bySlug.has(`${base}-ew`)) {
        return { rect: bySlug.get(`${base}-ew`)!, use2DRotate: false };
      }
    }
  }

  if (!direct) return null;
  // Flat decals / ground markings rotate cleanly in 2D; 3/4 buildings & towers stay upright!
  const allow2D = direct.shadowKind === "none";
  return { rect: direct, use2DRotate: allow2D };
}

const HALF_SPRITE_CACHE_MAX = 256;
const HALF_SPRITE_CACHE = new Map<string, HTMLCanvasElement>();

/**
 * Returns a bleed-free 0.5x pre-filtered mipmap canvas for a single sprite rect
 * so downscaling large v4.5 sprites (>1.6x shrink) stays silky-clean with zero
 * nearest-neighbor scratchiness and zero texture bleed from adjacent atlas rects.
 */
function getHalfResSpriteCanvas(
  genre: PixelAtlasGenre,
  pageImg: HTMLImageElement,
  rect: PixelAtlasSpriteRect,
): HTMLCanvasElement | null {
  if (typeof document === "undefined" || rect.w < 16 || rect.h < 16) return null;
  const key = `${genre}:${rect.slug}`;
  const cached = HALF_SPRITE_CACHE.get(key);
  if (cached) {
    HALF_SPRITE_CACHE.delete(key);
    HALF_SPRITE_CACHE.set(key, cached);
    return cached;
  }
  const hw = Math.max(4, Math.round(rect.w * 0.5));
  const hh = Math.max(4, Math.round(rect.h * 0.5));
  const c = document.createElement("canvas");
  c.width = hw;
  c.height = hh;
  const g = c.getContext("2d");
  if (!g) return null;
  g.imageSmoothingEnabled = true;
  g.imageSmoothingQuality = "high";
  g.drawImage(pageImg, rect.x, rect.y, rect.w, rect.h, 0, 0, hw, hh);
  if (HALF_SPRITE_CACHE.size >= HALF_SPRITE_CACHE_MAX) {
    const oldestKey = HALF_SPRITE_CACHE.keys().next().value;
    if (oldestKey !== undefined) HALF_SPRITE_CACHE.delete(oldestKey);
  }
  HALF_SPRITE_CACHE.set(key, c);
  return c;
}

/**
 * Draws a specific sprite directly by `(genre, slug)` from the v2/v4.5 pixel atlas.
 * Automatically picks true 8-way 3D directional sprites when rotated, supports multi-page
 * atlases, and uses bleed-free mipmap + high-quality smoothing whenever downscaling so
 * detailed v4.5 sprites never look grainy, muddy, or scratchy.
 */
export function drawPixelAtlasSprite(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  slug: string,
  x: number,
  y: number,
  size: number,
  rotRad = 0,
  flipX = false,
): boolean {
  const atlas = ensureGenreLoaded(genre);
  if (!atlas || atlas.status !== "ready" || !atlas.img) return false;
  const resolved = resolveDirectionalSprite(atlas.bySlug, slug, rotRad);
  if (!resolved) return false;
  const { rect, use2DRotate } = resolved;
  const pageImg = atlas.pages[rect.page ?? 0] ?? atlas.img;
  if (!pageImg) return false;

  const maxDim = Math.max(rect.w, rect.h);
  const scale = maxDim > 0 ? (size * 1.15) / maxDim : 1;
  const dw = Math.max(4, Math.round(rect.w * scale));
  const dh = Math.max(4, Math.round(rect.h * scale));
  const dx = Math.round(-dw * 0.5);
  const dy = Math.round(-dh * 0.5);

  // Unified crispness rule: keep pixel-art crisp (`imageSmoothingEnabled = false`) across all
  // normal & zoomed views (`effectiveScale >= 0.78`) so adjacent sprites never randomly alternate
  // between sharp and blurry based on minor rect.w differences; smooth only on heavy shrink.
  let deviceScale = 1;
  if (typeof ctx.getTransform === "function") {
    const m = ctx.getTransform();
    deviceScale = Math.max(0.25, Math.hypot(m.a, m.b));
  }
  const effectiveScale = (dw / Math.max(1, rect.w)) * deviceScale;
  const useCrispPixelSampling = effectiveScale >= 0.78;

  ctx.save();
  ctx.translate(x, y);
  if (use2DRotate && rotRad !== 0) ctx.rotate(rotRad);
  // Draw cast shadow BEFORE flipX so global sun direction stays 100% consistent!
  drawDirectionalShadow(ctx, dx, dy, dw, dh, rect.shadowKind);
  if (flipX) ctx.scale(-1, 1);

  if (useCrispPixelSampling) {
    ctx.imageSmoothingEnabled = false;
    ctx.drawImage(pageImg, rect.x, rect.y, rect.w, rect.h, dx, dy, dw, dh);
  } else {
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    const halfMip = effectiveScale < 0.48 ? getHalfResSpriteCanvas(genre, pageImg, rect) : null;
    if (halfMip) {
      ctx.drawImage(halfMip, 0, 0, halfMip.width, halfMip.height, dx, dy, dw, dh);
    } else {
      ctx.drawImage(pageImg, rect.x, rect.y, rect.w, rect.h, dx, dy, dw, dh);
    }
  }
  ctx.restore();
  return true;
}

/**
 * Stamps road-matched foundation transition skirts & multi-variant extended building-to-road
 * paths beneath a structure in any of the 8 compass headings so doorways seamlessly merge
 * into fronting roads, plazas, or wilderness dirt trails.
 */
export function drawBuildingTransitionDecals(
  ctx: CanvasRenderingContext2D,
  genre: PixelAtlasGenre,
  x: number,
  y: number,
  size: number,
  facingDir: PixelAtlasCompassDir = "s",
  opts?: BuildingTransitionOptions,
): boolean {
  return drawExtendedBuildingPath(ctx, genre, x, y, size, facingDir, opts);
}

/**
 * Attempts to draw a HearthWrite Tier 3 asset from the loaded v2 pixel sprite
 * atlas. Returns `true` if drawn, or `false` if still loading / non-DOM.
 */
export function drawPixelAtlasAsset(
  ctx: CanvasRenderingContext2D,
  assetId: string,
  x: number,
  y: number,
  size: number,
  rotRad = 0,
  preferredGenre?: PixelAtlasGenre,
): boolean {
  const mapping = resolvePixelAtlasMapping(assetId);
  if (!mapping) return false;
  const genre =
    preferredGenre &&
    preferredGenre !== "interiors" &&
    mapping.genre === "fantasy" &&
    SHARED_EXTERIOR_SLUGS.has(mapping.slug)
      ? preferredGenre
      : mapping.genre;
  return drawPixelAtlasSprite(ctx, genre, mapping.slug, x, y, size, rotRad);
}

export {
  createPixelAtlasPattern,
  createPixelGroundPattern,
  createPixelInteriorTechPattern,
  drawCrispPixelRoadTile,
  drawPixelBridge,
  drawPixelRoadPolyline,
  drawPixelTiledSegment,
  getPixelAtlasTileCanvas,
} from "./atlasPixelAtlasTiles";
