import { memo, useEffect, useRef, useState } from "react";
import { color, grid, H, readPalette, W, type Scene } from "./engine";
import type { LightingMood, WorldSetting } from "./mapModel";
import { readFeatures, readLayers, type AtlasBase, type WorldClimate, type WorldSeaLevel, type WorldStyle, type WorldTheme } from "./presets";
import type { SculptOp } from "./worldSculpt";
import { hasBlankOp } from "./worldSculpt";
import { renderBlankBase2D, renderBuilderOps2D, renderBuilderSelection2D, renderSingleBuilderOp2D } from "./atlasBuilderOps";
import {
  computeAtlasBackingSize,
  getPixelAtlasRevision,
  onPixelAtlasReady,
  preloadPixelAtlasGenres,
  requiredPixelGenresFor,
  upgradePixelAtlasToFull,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import { getCachedHiResWorld, requestHiResWorld } from "./worldWorkerClient";

type ProceduralPreset = "world" | "city" | "floorplan" | "dungeon" | "orbital" | "planet";
type WorldRendererFn = typeof import("./renderWorld").renderWorld;
type BasicRendererFn = (scene: Scene) => void;

const loadedRenderers: Partial<{
  world: WorldRendererFn;
  city: BasicRendererFn;
  floorplan: BasicRendererFn;
  dungeon: BasicRendererFn;
  orbital: BasicRendererFn;
  planet: BasicRendererFn;
}> = {};

const rendererLoads: Partial<Record<ProceduralPreset, Promise<void>>> = {};

function isProceduralPreset(preset: AtlasBase): preset is ProceduralPreset {
  return preset !== "image" && preset !== "sketch";
}

function loadProceduralRenderer(preset: ProceduralPreset): Promise<void> {
  if (loadedRenderers[preset]) return Promise.resolve();
  if (!rendererLoads[preset]) {
    rendererLoads[preset] = (async () => {
      switch (preset) {
        case "world":
          loadedRenderers.world = (await import("./renderWorld")).renderWorld;
          break;
        case "city":
          loadedRenderers.city = (await import("./renderCity")).renderCity;
          break;
        case "floorplan":
          loadedRenderers.floorplan = (await import("./renderFloorplan")).renderFloorplan;
          break;
        case "dungeon":
          loadedRenderers.dungeon = (await import("./renderEnvironment")).renderEnvironment;
          break;
        case "orbital":
          loadedRenderers.orbital = (await import("./renderGenres")).renderOrbital;
          break;
        case "planet":
          loadedRenderers.planet = (await import("./renderPlanet")).renderPlanet;
          break;
      }
    })();
  }
  return rendererLoads[preset]!;
}

function imagePreview({ ctx, palette }: Scene) {
  ctx.strokeStyle = color(palette.gold, .67);
  ctx.lineWidth = 4; ctx.setLineDash([15, 10]);
  ctx.strokeRect(165, 105, 630, 390);
  ctx.setLineDash([]);
  ctx.strokeStyle = color(palette.ember); ctx.lineWidth = 8; ctx.lineCap = "round"; ctx.lineJoin = "round";
  ctx.beginPath(); ctx.moveTo(480, 365); ctx.lineTo(480, 225);
  ctx.lineTo(425, 280); ctx.moveTo(480, 225); ctx.lineTo(535, 280); ctx.stroke();
}

const WORLD_BASE_OP_KINDS = new Set([
  "raise", "lower", "smooth", "water", "biome", "stamp", "blank", "clear_zone",
]);

function baseOpsSignature(preset: AtlasBase, ops?: SculptOp[], interactive = false): string {
  if (!ops?.length) return "";
  const parts: string[] = [];
  // During active drag/sculpt on procedural maps, skip re-baking user ops into the base canvas
  // so moving/placing objects stays 60fps; full pre-lighting bake runs once on pointerUp.
  const bakesOpsIntoBase = !interactive && (preset === "city" || preset === "floorplan" || preset === "dungeon");
  for (let i = 0; i < ops.length; i++) {
    const o = ops[i];
    if (preset === "world") {
      if (!WORLD_BASE_OP_KINDS.has(o.k)) continue;
    } else if (!bakesOpsIntoBase && o.k !== "blank" && o.k !== "clear_zone") {
      continue;
    }
    const ptsKey = o.pts ? o.pts.map(([x, y]) => `${x.toFixed(3)},${y.toFixed(3)}`).join(";") : "";
    parts.push(`${o.id ?? i}:${o.k}:${o.x.toFixed(4)},${o.y.toFixed(4)}:${o.r.toFixed(4)}:${o.s}:${o.rot ?? 0}:${o.w ?? ""}:${o.h ?? ""}:${o.a ?? ""}:${o.b ?? ""}:${o.st ?? ""}:${ptsKey}`);
  }
  return parts.join("|");
}

function paletteSignature(palette: ReturnType<typeof readPalette>): string {
  const keys = Object.keys(palette) as Array<keyof typeof palette>;
  return keys.map((k) => `${k}:${palette[k].join(",")}`).join("|");
}

export const AtlasCanvas = memo(function AtlasCanvas({ preset, seed, style, setting, lighting, theme, climate, seaLevel, scaleKm, floor, layers, features, sculptOps, selectedOpId, hoveredOpId, previewOp, zoomScale = 1, preview, interactive }: {
  preset: AtlasBase; seed: string; style?: string; setting?: WorldSetting; lighting?: LightingMood; theme?: WorldTheme; climate?: WorldClimate; seaLevel?: WorldSeaLevel; scaleKm?: number; floor?: number; layers?: string; features?: string; sculptOps?: SculptOp[]; selectedOpId?: string | null; hoveredOpId?: string | null; previewOp?: SculptOp | null; zoomScale?: number; preview?: boolean; interactive?: boolean;
}) {
  const ref = useRef<HTMLCanvasElement>(null);
  const overlayRef = useRef<HTMLCanvasElement>(null);
  const baseCacheRef = useRef<{ key: string; canvas: HTMLCanvasElement } | null>(null);
  const samplerRef = useRef<CanvasRenderingContext2D | null>(null);
  const sizeRef = useRef({ w: 0, h: 0 });
  const [upscalingBacking, setUpscalingBacking] = useState(false);
  const propsRef = useRef({ preset, seed, style, setting, lighting, theme, climate, seaLevel, scaleKm, floor, layers, features, sculptOps, selectedOpId, hoveredOpId, previewOp, zoomScale, preview, interactive });
  propsRef.current = { preset, seed, style, setting, lighting, theme, climate, seaLevel, scaleKm, floor, layers, features, sculptOps, selectedOpId, hoveredOpId, previewOp, zoomScale, preview, interactive };

  const paintRef = useRef<(force?: boolean) => void>(() => {});
  paintRef.current = (force = false) => {
    const canvas = ref.current;
    const ctx = canvas?.getContext("2d");
    if (!samplerRef.current) {
      samplerRef.current = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
    }
    const sampler = samplerRef.current;
    if (!canvas || !ctx || !sampler || !canvas.clientWidth || !canvas.clientHeight) return;

    const p = propsRef.current;
    // During active sculpting/dragging, render at fast 1x interactive resolution (up to 16x fewer pixels)
    // and automatically sharpen back to full hi-DPI zoom resolution the moment the stroke ends.
    const isMobileViewport =
      typeof window !== "undefined" &&
      typeof window.matchMedia === "function" &&
      (window.matchMedia("(max-width: 900px)").matches || window.matchMedia("(pointer: coarse)").matches);
    const backing = computeAtlasBackingSize({
      preset: p.preset,
      clientWidth: canvas.clientWidth,
      clientHeight: canvas.clientHeight,
      devicePixelRatio: window.devicePixelRatio || 1,
      zoomScale: p.zoomScale || 1,
      preview: p.preview,
      interactive: p.interactive,
      isMobileViewport,
      logicalWidth: W,
    });
    setUpscalingBacking((prev) => (prev === backing.usePixelatedCss ? prev : backing.usePixelatedCss));
    const nextW = backing.width;
    const nextH = backing.height;
    const resized = nextW !== sizeRef.current.w || nextH !== sizeRef.current.h;
    if (!force && !resized) return;
    if (resized) {
      sizeRef.current = { w: nextW, h: nextH };
      canvas.width = nextW;
      canvas.height = nextH;
    }

    const palette = readPalette(sampler, canvas);
    const ws = (p.style || "continents") as WorldStyle;
    const wc = (p.climate || "temperate") as WorldClimate;
    const wsl = (p.seaLevel || "balanced") as WorldSeaLevel;
    const hiRes = p.preset === "world" && !p.preview ? getCachedHiResWorld(p.seed, ws, wc, wsl) : undefined;
    const cacheKey = [
      canvas.width,
      canvas.height,
      p.preset,
      p.seed,
      p.style ?? "",
      p.setting ?? "fantasy",
      p.lighting ?? "day",
      p.theme ?? "",
      p.climate ?? "",
      p.seaLevel ?? "",
      p.scaleKm ?? 0,
      p.floor ?? 0,
      p.layers ?? "",
      p.features ?? "",
      p.preview ? "1" : "0",
      p.interactive ? "1" : "0",
      hiRes ? "hi" : "lo",
      `px:${getPixelAtlasRevision()}`,
      paletteSignature(palette),
      baseOpsSignature(p.preset, p.sculptOps, Boolean(p.interactive)),
    ].join("||");

    let baseCanvas = baseCacheRef.current?.key === cacheKey ? baseCacheRef.current.canvas : null;
    if (!baseCanvas) {
      baseCanvas = baseCacheRef.current?.canvas ?? document.createElement("canvas");
      if (baseCanvas.width !== canvas.width || baseCanvas.height !== canvas.height) {
        baseCanvas.width = canvas.width;
        baseCanvas.height = canvas.height;
      }
      const bctx = baseCanvas.getContext("2d");
      if (bctx) {
        bctx.setTransform(1, 0, 0, 1, 0, 0);
        bctx.clearRect(0, 0, baseCanvas.width, baseCanvas.height);
        bctx.setTransform(baseCanvas.width / W, 0, 0, baseCanvas.height / H, 0, 0);
        const scene: Scene = {
          ctx: bctx,
          palette,
          seed: p.seed,
          style: p.style,
          setting: p.setting,
          lighting: p.lighting,
          theme: p.theme,
          climate: p.climate,
          seaLevel: p.seaLevel,
          scaleKm: p.scaleKm,
          floor: p.floor ?? 0,
          layers: readLayers(p.layers, p.preset),
          features: readFeatures(p.features),
          sculptOps: p.sculptOps,
          preview: Boolean(p.preview),
          interactive: Boolean(p.interactive),
        };
        if (scene.preview || p.preset !== "image") {
          bctx.fillStyle = color(palette.ground);
          bctx.fillRect(0, 0, W, H);
        }
        let rendererReady = true;
        if (p.preset === "image") {
          if (scene.preview) imagePreview(scene);
        } else if (p.preset === "sketch") {
          if (scene.layers.grid.visible) {
            bctx.globalAlpha = scene.layers.grid.opacity;
            grid(bctx, palette.ink, 48);
          }
        } else if (p.preset === "world") {
          const fn = loadedRenderers.world;
          if (fn) {
            fn(scene, hiRes);
          } else {
            rendererReady = false;
          }
        } else if (hasBlankOp(p.sculptOps)) {
          renderBlankBase2D(bctx, p.preset);
        } else {
          const baseScene = p.interactive && (p.preset === "city" || p.preset === "floorplan" || p.preset === "dungeon")
            ? { ...scene, sculptOps: p.sculptOps?.filter((o) => o.k === "blank" || o.k === "clear_zone") }
            : scene;
          const fn = loadedRenderers[p.preset];
          if (fn) {
            fn(baseScene);
          } else {
            rendererReady = false;
          }
        }
        if (rendererReady) {
          baseCacheRef.current = { key: cacheKey, canvas: baseCanvas };
        }
      }
    }

    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    if (baseCanvas) {
      ctx.drawImage(baseCanvas, 0, 0);
    }
    ctx.setTransform(canvas.width / W, 0, 0, canvas.height / H, 0, 0);
    if (p.preset !== "image" && p.preset !== "sketch") {
      const bakedPreLighting =
        !p.interactive &&
        !hasBlankOp(p.sculptOps) &&
        (p.preset === "city" || p.preset === "floorplan" || p.preset === "dungeon");
      if (bakedPreLighting) {
        renderBuilderSelection2D(ctx, p.sculptOps, p.selectedOpId);
      } else {
        renderBuilderOps2D(ctx, p.preset, p.sculptOps, p.selectedOpId, {
          sceneCtx: { setting: p.setting, lighting: p.lighting, seed: p.seed },
        });
      }
    }
  };

  // Observers mount ONCE per canvas lifecycle (never torn down during sculpting!)
  useEffect(() => {
    const canvas = ref.current;
    if (!canvas) return;
    let pending = 0;
    const schedule = (force = false) => {
      cancelAnimationFrame(pending);
      pending = requestAnimationFrame(() => paintRef.current(force));
    };
    const size = new ResizeObserver(() => schedule(false));
    size.observe(canvas);
    const themeObserver = new MutationObserver(() => schedule(true));
    const options = { attributes: true, attributeFilter: ["class", "style", "data-theme", "data-hw-palette", "data-hw-scheme", "data-hw-reader-scheme"] };
    themeObserver.observe(document.documentElement, options);
    themeObserver.observe(document.body, options);
    const onResize = () => schedule(false);
    window.addEventListener("resize", onResize);
    const invalidateAndSchedule = (genre: PixelAtlasGenre) => {
      const p = propsRef.current;
      if (requiredPixelGenresFor(p.preset, p.setting).includes(genre)) {
        baseCacheRef.current = null;
        schedule(true);
      }
    };
    const offPixelAtlases = onPixelAtlasReady(invalidateAndSchedule);
    schedule(true);
    return () => {
      cancelAnimationFrame(pending);
      size.disconnect();
      themeObserver.disconnect();
      window.removeEventListener("resize", onResize);
      offPixelAtlases();
    };
  }, []);

  // Fast single-rAF repaint whenever scene props or sculptOps change + lazy renderer + async 50k-droplet Worker upgrade
  useEffect(() => {
    const id = requestAnimationFrame(() => paintRef.current(true));
    let cancelled = false;
    if (isProceduralPreset(preset)) {
      const neededGenres = requiredPixelGenresFor(preset, setting);
      if (neededGenres.length > 0) preloadPixelAtlasGenres(neededGenres);
      if (!loadedRenderers[preset]) {
        void loadProceduralRenderer(preset).then(() => {
          if (!cancelled) {
            baseCacheRef.current = null;
            requestAnimationFrame(() => paintRef.current(true));
          }
        });
      }
    }
    if (preset === "world" && !preview) {
      const ws = (style || "continents") as WorldStyle;
      const wc = (climate || "temperate") as WorldClimate;
      const wsl = (seaLevel || "balanced") as WorldSeaLevel;
      if (!getCachedHiResWorld(seed, ws, wc, wsl)) {
        void requestHiResWorld(seed, ws, wc, wsl).then((sim) => {
          if (!cancelled && sim) {
            requestAnimationFrame(() => paintRef.current(true));
          }
        });
      }
    }
    return () => {
      cancelled = true;
      cancelAnimationFrame(id);
    };
  }, [preset, seed, style, setting, lighting, theme, climate, seaLevel, scaleKm, floor, layers, features, sculptOps, selectedOpId, preview, interactive]);

  // Re-rasterize crisply across discrete zoom tiers (1.25x, 2.0x, 3.0x -> up to 3840px) without thrashing on every wheel tick
  const zoomTier = pZoomTier(preview, interactive, zoomScale);
  useEffect(() => {
    if (preview) return;
    if (zoomScale >= 2.25 && isProceduralPreset(preset) && typeof window !== "undefined" && !window.matchMedia?.("(pointer: coarse)").matches) {
      const needed = requiredPixelGenresFor(preset, setting);
      if (needed.length > 0) upgradePixelAtlasToFull(needed);
    }
    const t = window.setTimeout(() => paintRef.current(false), 110);
    return () => window.clearTimeout(t);
  }, [zoomTier, preview, zoomScale, preset, setting]);

  // 60fps lightweight overlay canvas for cursor ghost preview, hover highlight, live dragging road/wall, and drag-to-size room
  useEffect(() => {
    const ov = overlayRef.current;
    const base = ref.current;
    if (!ov || !base) return;
    const cachedW = sizeRef.current.w;
    const cachedH = sizeRef.current.h;
    const w = cachedW > 0 ? Math.min(1920, cachedW) : W;
    const h = cachedH > 0 ? Math.min(1200, cachedH) : H;
    if (ov.width !== w || ov.height !== h) {
      ov.width = w;
      ov.height = h;
    }
    const octx = ov.getContext("2d");
    if (!octx) return;
    octx.setTransform(1, 0, 0, 1, 0, 0);
    octx.clearRect(0, 0, ov.width, ov.height);
    if (!previewOp && !(hoveredOpId && hoveredOpId !== selectedOpId)) return;
    octx.setTransform(ov.width / W, 0, 0, ov.height / H, 0, 0);
    const sceneCtx = { setting, lighting, seed };
    if (hoveredOpId && hoveredOpId !== selectedOpId && sculptOps?.length) {
      const hov = sculptOps.find((o) => o.id === hoveredOpId);
      if (hov) renderSingleBuilderOp2D(octx, hov, { ghost: true, selected: true, sceneCtx });
    }
    if (previewOp) {
      renderSingleBuilderOp2D(octx, previewOp, { ghost: true, sceneCtx });
    }
  }, [previewOp, hoveredOpId, selectedOpId, sculptOps, zoomScale, setting, lighting, seed]);

  const isPixelPreset = preset === "city" || preset === "dungeon" || preset === "floorplan";
  const rasterStyle = isPixelPreset && !preview && (zoomScale > 1.05 || upscalingBacking)
    ? ({ imageRendering: "pixelated" } as const)
    : undefined;

  return (
    <>
      <canvas className="atlas-raster" ref={ref} style={rasterStyle} aria-hidden="true" />
      {!preview ? <canvas className="atlas-raster atlas-overlay" ref={overlayRef} aria-hidden="true" /> : null}
    </>
  );
});

function pZoomTier(preview: boolean | undefined, interactive: boolean | undefined, zoomScale: number): number {
  if (preview || interactive) return 0;
  if (zoomScale >= 3.0) return 3;
  if (zoomScale >= 2.0) return 2;
  if (zoomScale >= 1.25) return 1;
  return 0;
}
