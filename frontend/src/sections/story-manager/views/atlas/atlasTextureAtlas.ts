import { mix, random, type RGB } from "./engine";

/* ============================================================================
   HearthWrite Hybrid Material Tile Atlas (Nano Banana Seamless Textures +
   Procedural Fallbacks)
   Loads hand-inked seamless .jpg textures from /app/atlas-textures/<file>.jpg
   non-blockingly with automatic procedural CanvasPattern fallback on frame 0.
============================================================================ */

export type MaterialTileKind =
  | "cobblestone"
  | "timber_plank"
  | "stone_flag"
  | "marble_checker"
  | "cavern_floor"
  | "deckplate"
  | "grass_meadow"
  | "forest_floor"
  | "desert_sand"
  | "snow_tundra"
  | "swamp_mud"
  | "volcanic_basalt"
  | "beach_shore"
  | "dirt_road"
  | "battlefield_mud"
  | "terracotta_tile"
  | "asphalt"
  | "plaza_sandstone"
  | "cracked_concrete"
  | "carpet_ornate"
  | "lunar_regolith";

export const TEXTURE_FILE_MAP: Record<MaterialTileKind, string> = {
  cobblestone: "city_cobble.jpg",
  timber_plank: "arch_wood.jpg",
  stone_flag: "arch_stone_flag.jpg",
  marble_checker: "arch_marble.jpg",
  cavern_floor: "env_cavern_stone.jpg",
  deckplate: "scifi_deck.jpg",
  grass_meadow: "env_grass_meadow.jpg",
  forest_floor: "env_forest_floor.jpg",
  desert_sand: "env_desert_sand.jpg",
  snow_tundra: "env_snow_tundra.jpg",
  swamp_mud: "env_swamp_mud.jpg",
  volcanic_basalt: "env_volcanic_basalt.jpg",
  beach_shore: "env_beach_shore.jpg",
  dirt_road: "env_dirt_road.jpg",
  battlefield_mud: "env_battlefield_mud.jpg",
  terracotta_tile: "arch_terracotta_tile.jpg",
  asphalt: "city_asphalt.jpg",
  plaza_sandstone: "city_plaza_sandstone.jpg",
  cracked_concrete: "postapoc_cracked_concrete.jpg",
  carpet_ornate: "arch_carpet_ornate.jpg",
  lunar_regolith: "scifi_lunar.jpg",
};

type LoadedTexture = {
  status: "loading" | "ready" | "missing";
  img: HTMLImageElement;
  scaled?: HTMLCanvasElement;
};

const PATTERN_CACHE = new Map<string, CanvasPattern | null>();
const TILE_CANVAS_CACHE = new Map<string, HTMLCanvasElement>();
const TEXTURE_CACHE = new Map<MaterialTileKind, LoadedTexture>();
const LISTENERS = new Set<() => void>();

export function textureBaseUrl(): string {
  const win = typeof window !== "undefined" ? (window as unknown as Record<string, unknown>) : null;
  if (typeof win?.HW_THEME_URL === "string" && win.HW_THEME_URL.trim() !== "") {
    return `${win.HW_THEME_URL.replace(/\/$/, "")}/app/atlas-textures`;
  }
  try {
    const resolved = new URL("../atlas-textures", import.meta.url).href.replace(/\/$/, "");
    if (/^https?:\/\//i.test(resolved) && resolved.includes("/app/atlas-textures")) {
      return resolved;
    }
  } catch {
    // Non-browser / unit-test fallback
  }
  return "/wp-content/themes/kadence-child/app/atlas-textures";
}

export function onAtlasTextureReady(cb: () => void): () => void {
  LISTENERS.add(cb);
  return () => LISTENERS.delete(cb);
}

function getLoadedTextureTile(kind: MaterialTileKind): HTMLCanvasElement | null {
  if (typeof Image === "undefined") return null;
  const existing = TEXTURE_CACHE.get(kind);
  if (existing) {
    return existing.status === "ready" ? (existing.scaled ?? null) : null;
  }
  const file = TEXTURE_FILE_MAP[kind];
  if (!file) return null;
  const img = new Image();
  img.decoding = "async";
  const entry: LoadedTexture = { status: "loading", img };
  TEXTURE_CACHE.set(kind, entry);
  img.onload = () => {
    const tileSize = 192;
    const c = document.createElement("canvas");
    c.width = tileSize;
    c.height = tileSize;
    const cctx = c.getContext("2d");
    if (cctx) {
      cctx.drawImage(img, 0, 0, tileSize, tileSize);
    }
    entry.scaled = c;
    entry.status = "ready";
    // Invalidate procedural fallback patterns for this kind
    for (const k of PATTERN_CACHE.keys()) {
      if (k.startsWith(`${kind}:`)) PATTERN_CACHE.delete(k);
    }
    for (const cb of LISTENERS) cb();
  };
  img.onerror = () => {
    entry.status = "missing";
  };
  img.src = `${textureBaseUrl()}/${file}`;
  return null;
}

function rgbStr(c: RGB, alpha = 1): string {
  return `rgba(${Math.round(c[0])}, ${Math.round(c[1])}, ${Math.round(c[2])}, ${alpha})`;
}

function buildTileCanvas(kind: MaterialTileKind, tint: RGB): HTMLCanvasElement {
  const size = 128;
  const canvas = document.createElement("canvas");
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext("2d");
  if (!ctx) return canvas;

  const rand = random(`hw-tile-v1:${kind}:${tint.join(",")}`);

  if (kind === "cobblestone" || kind === "plaza_sandstone") {
    ctx.fillStyle = rgbStr(mix(tint, [16, 14, 12], 0.65));
    ctx.fillRect(0, 0, size, size);
    const rows = 8;
    const rowH = size / rows;
    for (let r = 0; r < rows; r++) {
      const y = r * rowH;
      const offset = (r % 2) * 8 + (rand() - 0.5) * 3;
      let x = -16 + offset;
      while (x < size + 16) {
        const w = 13 + rand() * 9;
        const h = rowH - 2.4;
        const stoneCol = mix(tint, rand() < 0.5 ? [210, 200, 186] : [36, 32, 28], (rand() - 0.5) * 0.28);
        ctx.fillStyle = rgbStr(stoneCol);
        ctx.beginPath();
        ctx.roundRect(x + 1.2, y + 1.2, w - 2.2, h, 2.6);
        ctx.fill();
        x += w;
      }
    }
    return canvas;
  }

  if (kind === "timber_plank") {
    ctx.fillStyle = rgbStr(mix(tint, [24, 16, 10], 0.55));
    ctx.fillRect(0, 0, size, size);
    const planks = 8;
    const ph = size / planks;
    for (let p = 0; p < planks; p++) {
      const y = p * ph;
      const base = mix(tint, [220, 186, 146], (rand() - 0.5) * 0.22);
      ctx.fillStyle = rgbStr(base);
      ctx.fillRect(0, y + 0.8, size, ph - 1.4);
    }
    return canvas;
  }

  if (kind === "marble_checker" || kind === "terracotta_tile" || kind === "carpet_ornate") {
    const light = mix(tint, [238, 232, 220], 0.42);
    const dark = mix(tint, [58, 56, 54], 0.35);
    const cell = 32;
    for (let r = 0; r < 4; r++) {
      for (let c = 0; c < 4; c++) {
        ctx.fillStyle = rgbStr((r + c) % 2 === 0 ? light : dark);
        ctx.fillRect(c * cell, r * cell, cell, cell);
      }
    }
    return canvas;
  }

  if (kind === "stone_flag" || kind === "cracked_concrete" || kind === "asphalt") {
    ctx.fillStyle = rgbStr(mix(tint, [18, 16, 14], 0.62));
    ctx.fillRect(0, 0, size, size);
    const step = 32;
    for (let r = 0; r < 4; r++) {
      const off = (r % 2) * 16;
      for (let c = -1; c <= 4; c++) {
        const x = c * step + off;
        const y = r * step;
        const col = mix(tint, rand() < 0.5 ? [210, 202, 188] : [34, 30, 26], (rand() - 0.5) * 0.2);
        ctx.fillStyle = rgbStr(col);
        ctx.fillRect(x + 1.2, y + 1.2, step - 2.4, step - 2.4);
      }
    }
    return canvas;
  }

  if (kind === "deckplate") {
    ctx.fillStyle = rgbStr(tint);
    ctx.fillRect(0, 0, size, size);
    ctx.strokeStyle = rgbStr(mix(tint, [16, 22, 28], 0.65), 0.72);
    ctx.lineWidth = 1.4;
    ctx.strokeRect(1, 1, 62, 62);
    ctx.strokeRect(65, 1, 62, 62);
    ctx.strokeRect(1, 65, 62, 62);
    ctx.strokeRect(65, 65, 62, 62);
    return canvas;
  }

  // Organic ground fallback (meadow, forest, sand, snow, swamp, cavern, basalt, beach, dirt, mud, lunar)
  ctx.fillStyle = rgbStr(tint);
  ctx.fillRect(0, 0, size, size);
  for (let i = 0; i < 80; i++) {
    const x = rand() * size;
    const y = rand() * size;
    const col = mix(tint, rand() < 0.55 ? [160, 160, 140] : [22, 26, 24], 0.16 + rand() * 0.16);
    ctx.fillStyle = rgbStr(col, 0.24);
    ctx.beginPath();
    ctx.arc(x, y, 2 + rand() * 7, 0, Math.PI * 2);
    ctx.fill();
  }
  return canvas;
}

export function getMaterialTileCanvas(kind: MaterialTileKind, tint: RGB): HTMLCanvasElement {
  const loaded = getLoadedTextureTile(kind);
  if (loaded) return loaded;
  const key = `${kind}:${tint.map((n) => Math.round(n)).join(",")}`;
  let tile = TILE_CANVAS_CACHE.get(key);
  if (!tile) {
    tile = buildTileCanvas(kind, tint);
    TILE_CANVAS_CACHE.set(key, tile);
  }
  return tile;
}

export function getMaterialPattern(
  ctx: CanvasRenderingContext2D,
  kind: MaterialTileKind,
  tint: RGB,
): CanvasPattern | null {
  const loaded = getLoadedTextureTile(kind);
  const key = `${kind}:${loaded ? "img" : tint.map((n) => Math.round(n)).join(",")}`;
  if (PATTERN_CACHE.has(key)) {
    return PATTERN_CACHE.get(key) ?? null;
  }
  const tile = loaded ?? getMaterialTileCanvas(kind, tint);
  const pat = ctx.createPattern(tile, "repeat");
  PATTERN_CACHE.set(key, pat);
  return pat;
}
