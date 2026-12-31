import { ATLAS_EXPORT_COLORS } from "../../../../tokens/palettes/atlas";
import type { SketchShape } from "../mapMarkers";
import {
  compositeAtlasMarks,
  computeExportMapRect,
  drawCompassRose,
  resolveExportSwatchColor,
  type AtlasExportMarker,
  type ExportMapRect,
} from "./atlasExportOverlay";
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
  computeExportMapRect,
  resolveExportSwatchColor,
  type AtlasExportMarker,
  type ExportMapRect,
};

export interface AtlasExportSceneSpec {
  preset: AtlasBase;
  seed: string;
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
  bookGutter: boolean;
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
 * Exports any HearthWrite Atlas map at true high-DPI offscreen 4K resolution (3840x2160)
 * independent of viewport zoom, compositing all SVG pins, regions, routes, labels,
 * compass rose, scale bar, optional title cartouche, KDP grayscale ink preset,
 * and optional two-page book gutter safe-zone guide.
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

  let baseCanvas: HTMLCanvasElement | null;
  if (opts.sceneSpec) {
    try {
      baseCanvas = await renderOffscreenBaseCanvas(opts.sceneSpec, mapRect.w, mapRect.h);
    } catch {
      baseCanvas = opts.sourceCanvas ?? null;
    }
  } else {
    baseCanvas = opts.sourceCanvas ?? null;
  }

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
  ctx.strokeStyle = opts.grayscale ? "rgba(24, 24, 24, 0.85)" : "rgba(232, 206, 170, 0.48)";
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
    const fontPx = Math.round(58 * unit);
    ctx.font = `600 ${fontPx}px "Cormorant Garamond", Georgia, serif`;
    const measured = ctx.measureText(opts.title.trim()).width;
    const boxW = Math.min(
      Math.round(mapRect.w * 0.56),
      Math.max(Math.round(420 * unit), Math.round(measured + 110 * unit)),
    );
    const boxH = Math.round(122 * unit);
    const cx = mapRect.x + Math.round(38 * unit);
    const cy = mapRect.y + Math.round(36 * unit);
    ctx.fillStyle = opts.grayscale ? "rgba(246, 244, 240, 0.94)" : "rgba(33, 18, 13, 0.88)";
    ctx.strokeStyle = opts.grayscale ? "rgba(30, 30, 30, 0.85)" : "rgba(210, 154, 91, 0.72)";
    ctx.lineWidth = Math.max(1.5, 3 * unit);
    ctx.beginPath();
    ctx.roundRect(cx, cy, boxW, boxH, Math.round(14 * unit));
    ctx.fill();
    ctx.stroke();

    ctx.fillStyle = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleFrame : ATLAS_EXPORT_COLORS.creamInk;
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.fillText(opts.title.trim(), cx + Math.round(44 * unit), cy + boxH * 0.52);
    ctx.restore();
  }

  ctx.save();
  const barW = Math.round(320 * unit);
  const barH = Math.max(5, Math.round(12 * unit));
  const bx = mapRect.x + Math.round(52 * unit);
  const by = mapRect.y + mapRect.h - Math.round(64 * unit);
  const labelKm = Math.max(10, Math.round(opts.mapWidthKm * 0.1));
  ctx.fillStyle = opts.grayscale ? "rgba(246, 244, 240, 0.92)" : "rgba(33, 18, 13, 0.84)";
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
  ctx.fillText(`${labelKm} km`, bx + barW, by - Math.round(12 * unit));
  ctx.restore();

  if (opts.watermark) {
    ctx.save();
    ctx.font = `600 ${Math.max(11, Math.round(28 * unit))}px "DM Sans", sans-serif`;
    ctx.fillStyle = opts.grayscale ? "rgba(24, 24, 24, 0.65)" : "rgba(255, 244, 230, 0.68)";
    ctx.textAlign = "right";
    ctx.textBaseline = "bottom";
    ctx.fillText(
      "HearthWrite Atlas",
      mapRect.x + mapRect.w - Math.round(28 * unit),
      mapRect.y + mapRect.h - Math.round(24 * unit),
    );
    ctx.restore();
  }

  if (opts.bookGutter) {
    ctx.save();
    const gutterHalf = Math.round(88 * unit);
    ctx.fillStyle = "rgba(184, 92, 58, 0.14)";
    ctx.fillRect(outW * 0.5 - gutterHalf, 0, gutterHalf * 2, outH);
    ctx.setLineDash([Math.round(18 * unit), Math.round(12 * unit)]);
    ctx.strokeStyle = "rgba(184, 92, 58, 0.85)";
    ctx.lineWidth = Math.max(2, 3 * unit);
    ctx.beginPath();
    ctx.moveTo(outW * 0.5, 0);
    ctx.lineTo(outW * 0.5, outH);
    ctx.stroke();
    ctx.restore();
  }

  const dataUrl = canvas.toDataURL("image/png");
  if (opts.download !== false) {
    const slug = (opts.title || "hearthwrite-atlas")
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-|-$/g, "");
    const link = document.createElement("a");
    link.href = dataUrl;
    link.download = `${slug || "atlas"}-${opts.filenameSuffix ?? "4k-print"}.png`;
    link.click();
  }
  return dataUrl;
}

/**
 * Free 1200px Web-Share PNG export (1200x750, native 8:5) with full composited
 * pins, regions, routes, labels, compass rose, and scale bar for social sharing.
 */
export async function exportAtlasWebSharePng(
  opts: Omit<AtlasPrintOptions, "width" | "height" | "grayscale" | "bookGutter" | "filenameSuffix" | "watermark">,
): Promise<string> {
  return exportAtlasPrintPng({
    ...opts,
    width: 1200,
    height: 750,
    grayscale: false,
    bookGutter: false,
    cartouche: opts.cartouche,
    filenameSuffix: "web-1200px",
    watermark: true,
  });
}
