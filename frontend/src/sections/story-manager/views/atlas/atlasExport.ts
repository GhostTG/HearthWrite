import { ATLAS_EXPORT_COLORS } from "../../../../tokens/palettes/atlas";
import type { SketchShape } from "../mapMarkers";
import type { AtlasViewMode } from "./atlas3dMath";
import {
  compositeAtlasMarks,
  computeCalibratedScaleBar,
  computeExportMapRect,
  drawCompassRose,
  resolveExportSwatchColor,
  truncateTextToWidth,
  type AtlasExportMarker,
  type CalibratedScaleBar,
  type ExportMapRect,
} from "./atlasExportOverlay";
import {
  ensureGenreLoaded,
  getPixelAtlasQualityMode,
  onPixelAtlasReady,
  requiredPixelGenresFor,
  setPixelAtlasQualityMode,
  upgradePixelAtlasToFull,
} from "./atlasPixelAtlasLoader";
import { color, grid, H, readPalette, W, type Scene } from "./engine";
import type { LightingMood, WorldSetting } from "./mapModel";
import {
  readFeatures,
  readLayers,
  type AtlasBase,
  type Layers,
  type WorldClimate,
  type WorldSeaLevel,
  type WorldStyle,
  type WorldTheme,
} from "./presets";
import { hasBlankOp, type SculptOp } from "./worldSculpt";
import { getCachedHiResWorld, requestHiResWorld } from "./worldWorkerClient";

export {
  compositeAtlasMarks,
  computeCalibratedScaleBar,
  computeExportMapRect,
  resolveExportSwatchColor,
  truncateTextToWidth,
  type AtlasExportMarker,
  type CalibratedScaleBar,
  type ExportMapRect,
};

type Capture3DCanvas = HTMLCanvasElement & {
  __hwCapture3D?: (w?: number, h?: number) => HTMLCanvasElement | null;
};

export interface AtlasExportSceneSpec {
  preset: AtlasBase;
  seed: string;
  viewMode?: AtlasViewMode;
  style?: string;
  setting?: WorldSetting;
  lighting?: LightingMood;
  theme?: WorldTheme;
  climate?: WorldClimate;
  seaLevel?: WorldSeaLevel;
  scaleKm?: number;
  floor?: number;
  layersJson?: string;
  featuresJson?: string;
  sculptOps?: SculptOp[];
  imageUrl?: string;
  hostElement?: HTMLElement | null;
}

export interface AtlasPrintOptions {
  /** Fallback canvas if sceneSpec is omitted (e.g. unit tests). */
  sourceCanvas?: HTMLCanvasElement | null;
  /** Scene specification for true zoom-independent offscreen high-DPI rendering. */
  sceneSpec?: AtlasExportSceneSpec;
  title: string;
  mapWidthKm: number;
  grayscale: boolean;
  cartouche: boolean;
  /**
   * Preview-only flag kept for API compatibility.
   * Book gutter safe-zone guides are rendered exclusively on the live canvas
   * and are intentionally never burned into downloaded print PNG/SVG files.
   */
  bookGutter?: boolean;
  markers?: AtlasExportMarker[];
  sketches?: SketchShape[];
  layers?: Layers;
  /** Output pixel width (default 3840 for 4K Print PNG). */
  width?: number;
  /** Output pixel height (default 2160 for 4K Print PNG). */
  height?: number;
  /** File suffix for download (default "4k-print"). */
  filenameSuffix?: string;
  /** Whether to trigger a browser file download (default true). */
  download?: boolean;
  /** Show subtle HearthWrite watermark (used on free 1200px web-share exports). */
  watermark?: boolean;
}

export function buildExportFilename(title: string, suffix: string, ext: "png" | "svg"): string {
  const slug = (title || "hearthwrite-atlas")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "");
  return `${slug || "atlas"}-${suffix}.${ext}`;
}

export function downloadBlobFile(blob: Blob, filename: string): string {
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  link.click();
  setTimeout(() => {
    URL.revokeObjectURL(url);
  }, 1000);
  return url;
}

/**
 * Shared 3D WebGL snapshot contract (with Atlas3DCanvas).
 * Calls `glCanvas.__hwCapture3D(w, h)` when present for a crisp high-res frame,
 * falling back to the raw `canvas.atlas-3d-gl` element when available.
 */
export function capture3DCanvasSnapshot(
  hostElement: HTMLElement | null | undefined,
  width: number,
  height: number,
): HTMLCanvasElement | null {
  const glCanvas =
    (hostElement?.querySelector("canvas.atlas-3d-gl") as Capture3DCanvas | null) ??
    (typeof document !== "undefined"
      ? (document.querySelector("canvas.atlas-3d-gl") as Capture3DCanvas | null)
      : null);
  if (!glCanvas) return null;
  if (typeof glCanvas.__hwCapture3D === "function") {
    try {
      const captured = glCanvas.__hwCapture3D(width, height);
      if (captured) return captured;
    } catch {
      // Fall back to raw WebGL canvas below.
    }
  }
  return glCanvas;
}

/**
 * Ensure full-resolution pixel sprite atlases for `city`, `dungeon`, and
 * `floorplan` presets are loaded before offscreen export rasterization so
 * exported PNG/SVG base plates never miss sprites or ship half-res sheets.
 */
export async function awaitFullResPixelAtlases(
  preset: AtlasBase,
  setting?: WorldSetting,
  timeoutMs = 4500,
): Promise<void> {
  if (preset !== "city" && preset !== "dungeon" && preset !== "floorplan") return;
  const needed = requiredPixelGenresFor(preset, setting);
  if (needed.length === 0) return;
  if (typeof window === "undefined" || typeof Image === "undefined" || typeof fetch === "undefined") {
    return;
  }

  const prevMode = getPixelAtlasQualityMode();
  setPixelAtlasQualityMode("full");
  try {
    const isSettled = (): boolean => {
      for (const genre of needed) {
        const entry = ensureGenreLoaded(genre);
        if (!entry) continue;
        if (entry.status === "missing") continue;
        if (entry.status === "loading") return false;
        if (entry.status === "ready" && entry.quality !== "full") {
          if (!entry.upgradingFull && entry.pageFiles.length > 0) {
            upgradePixelAtlasToFull([genre]);
          }
          if (entry.upgradingFull) return false;
        }
      }
      return true;
    };

    if (isSettled()) return;

    await new Promise<void>((resolve) => {
      let done = false;
      const finish = () => {
        if (done) return;
        done = true;
        off();
        clearInterval(pollId);
        clearTimeout(timerId);
        resolve();
      };
      const check = () => {
        if (isSettled()) finish();
      };
      const off = onPixelAtlasReady(check);
      const pollId = setInterval(check, 120);
      const timerId = setTimeout(finish, timeoutMs);
      check();
    });
  } finally {
    setPixelAtlasQualityMode(prevMode);
  }
}

async function renderOffscreenBaseCanvas(
  spec: AtlasExportSceneSpec,
  width: number,
  height: number,
): Promise<HTMLCanvasElement> {
  const off = document.createElement("canvas");
  off.width = width;
  off.height = height;
  const ctx = off.getContext("2d");
  if (!ctx) throw new Error("Offscreen export canvas unavailable");

  if (spec.preset === "image" && spec.imageUrl) {
    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
      const el = new Image();
      el.crossOrigin = "anonymous";
      el.onload = () => resolve(el);
      el.onerror = () => reject(new Error("Could not load map image for export."));
      el.src = spec.imageUrl!;
    });
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    ctx.drawImage(img, 0, 0, width, height);
    return off;
  }

  if (spec.preset === "city" || spec.preset === "floorplan" || spec.preset === "dungeon") {
    await awaitFullResPixelAtlases(spec.preset, spec.setting);
  }

  const sampler = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
  const host = spec.hostElement ?? document.documentElement;
  const palette = sampler ? readPalette(sampler, host) : readPalette(ctx, host);
  ctx.setTransform(width / W, 0, 0, height / H, 0, 0);
  ctx.fillStyle = color(palette.ground);
  ctx.fillRect(0, 0, W, H);

  const scene: Scene = {
    ctx,
    palette,
    seed: spec.seed,
    style: spec.style,
    setting: spec.setting,
    lighting: spec.lighting,
    theme: spec.theme,
    climate: spec.climate,
    seaLevel: spec.seaLevel,
    scaleKm: spec.scaleKm,
    floor: spec.floor ?? 0,
    layers: readLayers(spec.layersJson, spec.preset),
    features: readFeatures(spec.featuresJson),
    sculptOps: spec.sculptOps,
    preview: false,
    interactive: false,
  };

  if (spec.preset === "sketch") {
    if (scene.layers.grid.visible) {
      ctx.globalAlpha = scene.layers.grid.opacity;
      grid(ctx, palette.ink, 48);
      ctx.globalAlpha = 1;
    }
    return off;
  }

  const { renderBlankBase2D, renderBuilderOps2D } = await import("./atlasBuilderOps");
  if (hasBlankOp(spec.sculptOps)) {
    renderBlankBase2D(ctx, spec.preset);
  } else if (spec.preset === "world") {
    const { renderWorld } = await import("./renderWorld");
    const ws = (spec.style || "continents") as WorldStyle;
    const wc = (spec.climate || "temperate") as WorldClimate;
    const wsl = (spec.seaLevel || "balanced") as WorldSeaLevel;
    const hiRes =
      getCachedHiResWorld(spec.seed, ws, wc, wsl) ??
      (await requestHiResWorld(spec.seed, ws, wc, wsl)) ??
      undefined;
    renderWorld(scene, hiRes);
  } else if (spec.preset === "city") {
    const { renderCity } = await import("./renderCity");
    renderCity(scene);
  } else if (spec.preset === "floorplan") {
    const { renderFloorplan } = await import("./renderFloorplan");
    renderFloorplan(scene);
  } else if (spec.preset === "dungeon") {
    const { renderEnvironment } = await import("./renderEnvironment");
    renderEnvironment(scene);
  } else if (spec.preset === "orbital") {
    const { renderOrbital } = await import("./renderGenres");
    renderOrbital(scene);
  } else if (spec.preset === "planet") {
    const { renderPlanet } = await import("./renderPlanet");
    renderPlanet(scene);
  }

  const bakedPreLighting =
    !hasBlankOp(spec.sculptOps) &&
    (spec.preset === "city" || spec.preset === "floorplan" || spec.preset === "dungeon");
  if (!bakedPreLighting && spec.sculptOps?.length) {
    renderBuilderOps2D(ctx, spec.preset, spec.sculptOps, null, {
      sceneCtx: { setting: spec.setting, lighting: spec.lighting, seed: spec.seed },
    });
  }

  return off;
}

/**
 * Resolve the base raster plate for PNG or SVG export.
 * Uses the shared `__hwCapture3D` WebGL snapshot contract when in 3D view mode,
 * otherwise renders a fresh zoom-independent offscreen 2D canvas.
 */
export async function renderExportBaseCanvas(
  sceneSpec: AtlasExportSceneSpec | undefined,
  sourceCanvas: HTMLCanvasElement | null | undefined,
  width: number,
  height: number,
): Promise<HTMLCanvasElement | null> {
  if (sceneSpec?.viewMode === "3d") {
    const snap3D = capture3DCanvasSnapshot(sceneSpec.hostElement, width, height);
    if (snap3D) return snap3D;
  }
  if (sceneSpec) {
    try {
      return await renderOffscreenBaseCanvas(sceneSpec, width, height);
    } catch {
      return sourceCanvas ?? null;
    }
  }
  return sourceCanvas ?? null;
}

async function canvasToPngBlob(canvas: HTMLCanvasElement): Promise<Blob | null> {
  if (typeof canvas.toBlob !== "function") return null;
  return new Promise<Blob | null>((resolve) => {
    canvas.toBlob((blob) => resolve(blob), "image/png");
  });
}

/**
 * Exports any HearthWrite Atlas map at true high-DPI offscreen 4K resolution (3840x2160)
 * independent of viewport zoom, compositing all SVG pins, regions, routes, labels,
 * compass rose, calibrated scale bar, optional title cartouche, and KDP grayscale ink preset.
 * Book gutter safe-zone guides are preview-only and never burned into downloaded print files.
 */
export async function exportAtlasPrintPng(opts: AtlasPrintOptions): Promise<string> {
  const outW = opts.width ?? 3840;
  const outH = opts.height ?? 2160;
  const unit = outW / 3840;
  const inset = Math.round(52 * unit);
  const mapRect = computeExportMapRect(outW, outH, inset);

  const canvas = document.createElement("canvas");
  canvas.width = outW;
  canvas.height = outH;
  const ctx = canvas.getContext("2d");
  if (!ctx) throw new Error("Print export canvas unavailable");

  ctx.fillStyle = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscalePaper : ATLAS_EXPORT_COLORS.archivalMat;
  ctx.fillRect(0, 0, outW, outH);

  const baseCanvas = await renderExportBaseCanvas(
    opts.sceneSpec,
    opts.sourceCanvas,
    mapRect.w,
    mapRect.h,
  );

  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = "high";
  if (opts.grayscale) {
    ctx.filter = "grayscale(100%) contrast(116%) brightness(104%)";
  }
  if (baseCanvas) {
    ctx.drawImage(baseCanvas, mapRect.x, mapRect.y, mapRect.w, mapRect.h);
  }
  ctx.filter = "none";

  compositeAtlasMarks(
    ctx,
    mapRect,
    opts.markers ?? [],
    opts.sketches ?? [],
    opts.layers,
    opts.grayscale,
  );

  const outer = Math.round(30 * unit);
  const inner = Math.round(42 * unit);
  ctx.strokeStyle = opts.grayscale
    ? ATLAS_EXPORT_COLORS.frameBorderGrayscale
    : ATLAS_EXPORT_COLORS.frameBorderColor;
  ctx.lineWidth = Math.max(2, 4 * unit);
  ctx.strokeRect(outer, outer, outW - outer * 2, outH - outer * 2);
  ctx.lineWidth = Math.max(1, 1.5 * unit);
  ctx.strokeRect(inner, inner, outW - inner * 2, outH - inner * 2);

  const compassR = Math.round(72 * unit);
  drawCompassRose(
    ctx,
    mapRect.x + mapRect.w - compassR - Math.round(46 * unit),
    mapRect.y + compassR + Math.round(46 * unit),
    compassR,
    opts.grayscale,
  );

  if (opts.cartouche && opts.title.trim()) {
    ctx.save();
    const rawTitle = opts.title.trim();
    const fontPx = Math.round(58 * unit);
    ctx.font = `600 ${fontPx}px "Cormorant Garamond", Georgia, serif`;
    const measured = ctx.measureText(rawTitle).width;
    const padX = Math.round(44 * unit);
    const boxW = Math.min(
      Math.round(mapRect.w * 0.56),
      Math.max(Math.round(420 * unit), Math.round(measured + padX * 2 + 22 * unit)),
    );
    const boxH = Math.round(122 * unit);
    const cx = mapRect.x + Math.round(38 * unit);
    const cy = mapRect.y + Math.round(36 * unit);
    const maxTextW = Math.max(40, boxW - padX * 2);
    const fittedTitle = truncateTextToWidth(rawTitle, maxTextW, (s) => ctx.measureText(s).width);

    ctx.fillStyle = opts.grayscale
      ? ATLAS_EXPORT_COLORS.cartoucheBgGrayscale
      : ATLAS_EXPORT_COLORS.cartoucheBgColor;
    ctx.strokeStyle = opts.grayscale
      ? ATLAS_EXPORT_COLORS.cartoucheBorderGrayscale
      : ATLAS_EXPORT_COLORS.cartoucheBorderColor;
    ctx.lineWidth = Math.max(1.5, 3 * unit);
    ctx.beginPath();
    ctx.roundRect(cx, cy, boxW, boxH, Math.round(14 * unit));
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleFrame : ATLAS_EXPORT_COLORS.creamInk;
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.fillText(fittedTitle, cx + padX, cy + boxH * 0.52, maxTextW);
    ctx.restore();
  }

  ctx.save();
  const scaleBar = computeCalibratedScaleBar(opts.mapWidthKm, mapRect.w, Math.round(320 * unit));
  const barW = scaleBar.barPx;
  const barH = Math.max(5, Math.round(12 * unit));
  const bx = mapRect.x + Math.round(52 * unit);
  const by = mapRect.y + mapRect.h - Math.round(64 * unit);
  ctx.fillStyle = opts.grayscale
    ? ATLAS_EXPORT_COLORS.scaleBgGrayscale
    : ATLAS_EXPORT_COLORS.scaleBgColor;
  ctx.beginPath();
  ctx.roundRect(
    bx - Math.round(20 * unit),
    by - Math.round(42 * unit),
    barW + Math.round(44 * unit),
    Math.round(70 * unit),
    Math.round(10 * unit),
  );
  ctx.fill();
  const barInk = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
  ctx.fillStyle = barInk;
  ctx.fillRect(bx, by, barW * 0.25, barH);
  ctx.fillRect(bx + barW * 0.5, by, barW * 0.25, barH);
  ctx.strokeStyle = barInk;
  ctx.lineWidth = Math.max(1.2, 2 * unit);
  ctx.strokeRect(bx, by, barW, barH);
  ctx.font = `700 ${Math.round(24 * unit)}px "DM Sans", sans-serif`;
  ctx.textAlign = "left";
  ctx.fillText("0", bx, by - Math.round(12 * unit));
  ctx.textAlign = "right";
  ctx.fillText(scaleBar.label, bx + barW, by - Math.round(12 * unit));
  ctx.restore();

  if (opts.watermark) {
    ctx.save();
    ctx.font = `600 ${Math.max(11, Math.round(28 * unit))}px "DM Sans", sans-serif`;
    ctx.fillStyle = opts.grayscale
      ? ATLAS_EXPORT_COLORS.watermarkGrayscale
      : ATLAS_EXPORT_COLORS.watermarkColor;
    ctx.textAlign = "right";
    ctx.textBaseline = "bottom";
    ctx.fillText(
      "HearthWrite Atlas",
      mapRect.x + mapRect.w - Math.round(28 * unit),
      mapRect.y + mapRect.h - Math.round(24 * unit),
    );
    ctx.restore();
  }

  const blob = await canvasToPngBlob(canvas);
  const filename = buildExportFilename(opts.title, opts.filenameSuffix ?? "4k-print", "png");
  if (blob && typeof URL !== "undefined" && typeof URL.createObjectURL === "function") {
    if (opts.download !== false) {
      return downloadBlobFile(blob, filename);
    }
    return URL.createObjectURL(blob);
  }

  const dataUrl = canvas.toDataURL("image/png");
  if (opts.download !== false) {
    const link = document.createElement("a");
    link.href = dataUrl;
    link.download = filename;
    link.click();
  }
  return dataUrl;
}

/**
 * Free 1200px Web-Share PNG export (1200x750, native 8:5) with full composited
 * pins, regions, routes, labels, compass rose, and calibrated scale bar for social sharing.
 */
export async function exportAtlasWebSharePng(
  opts: Omit<AtlasPrintOptions, "width" | "height" | "grayscale" | "bookGutter" | "filenameSuffix" | "watermark">,
): Promise<string> {
  return exportAtlasPrintPng({
    ...opts,
    width: 1200,
    height: 750,
    grayscale: false,
    cartouche: opts.cartouche,
    filenameSuffix: "web-1200px",
    watermark: true,
  });
}
