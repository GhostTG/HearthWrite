import { useEffect, useLayoutEffect, useRef } from "react";
import { color, grid, H, readPalette, W, type Scene } from "./engine";
import { readFeatures, readLayers, type AtlasBase, type WorldClimate, type WorldSeaLevel, type WorldStyle, type WorldTheme } from "./presets";
import type { SculptOp } from "./worldSculpt";
import { hasBlankOp } from "./worldSculpt";
import { renderBlankBase2D, renderBuilderOps2D, renderSingleBuilderOp2D } from "./atlasBuilderOps";
import { renderCity } from "./renderCity";
import { renderFloorplan } from "./renderFloorplan";
import { renderDungeon, renderOrbital } from "./renderGenres";
import { renderWorld } from "./renderWorld";
import { getCachedHiResWorld, requestHiResWorld } from "./worldWorkerClient";

const renderers = {
  world: renderWorld,
  city: renderCity,
  floorplan: renderFloorplan,
  dungeon: renderDungeon,
  orbital: renderOrbital,
};

function imagePreview({ ctx, palette }: Scene) {
  ctx.strokeStyle = color(palette.gold, .67);
  ctx.lineWidth = 4; ctx.setLineDash([15, 10]);
  ctx.strokeRect(165, 105, 630, 390);
  ctx.setLineDash([]);
  ctx.strokeStyle = color(palette.ember); ctx.lineWidth = 8; ctx.lineCap = "round"; ctx.lineJoin = "round";
  ctx.beginPath(); ctx.moveTo(480, 365); ctx.lineTo(480, 225);
  ctx.lineTo(425, 280); ctx.moveTo(480, 225); ctx.lineTo(535, 280); ctx.stroke();
}

export function AtlasCanvas({ preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, selectedOpId, hoveredOpId, previewOp, zoomScale = 1, preview, interactive }: {
  preset: AtlasBase; seed: string; style?: string; theme?: WorldTheme; climate?: WorldClimate; seaLevel?: WorldSeaLevel; floor?: number; layers?: string; features?: string; sculptOps?: SculptOp[]; selectedOpId?: string | null; hoveredOpId?: string | null; previewOp?: SculptOp | null; zoomScale?: number; preview?: boolean; interactive?: boolean;
}) {
  const ref = useRef<HTMLCanvasElement>(null);
  const overlayRef = useRef<HTMLCanvasElement>(null);
  const samplerRef = useRef<CanvasRenderingContext2D | null>(null);
  const sizeRef = useRef({ w: 0, h: 0 });
  const propsRef = useRef({ preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, selectedOpId, hoveredOpId, previewOp, zoomScale, preview, interactive });

  const paintRef = useRef<(force?: boolean) => void>(() => {});
  const paint = (force = false) => {
    const canvas = ref.current;
    const ctx = canvas?.getContext("2d");
    if (!samplerRef.current) {
      samplerRef.current = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
    }
    const sampler = samplerRef.current;
    if (!canvas || !ctx || !sampler || !canvas.clientWidth || !canvas.clientHeight) return;

    const p = propsRef.current;
    const baseDpr = Math.min(2, window.devicePixelRatio || 1);
    // Scale backing buffer dynamically with 2D zoom so zooming in 2x-4x stays razor-sharp!
    const zoomBoost = p.preview ? 1 : Math.min(2.6, Math.max(1, p.zoomScale || 1));
    const maxW = 3840;
    const rawW = Math.round(canvas.clientWidth * baseDpr * zoomBoost);
    const scaleClamp = rawW > maxW ? maxW / rawW : 1;
    const nextW = Math.max(1, Math.round(rawW * scaleClamp));
    const nextH = Math.max(1, Math.round(canvas.clientHeight * baseDpr * zoomBoost * scaleClamp));
    const resized = nextW !== sizeRef.current.w || nextH !== sizeRef.current.h;
    if (!force && !resized) return;
    if (resized) {
      sizeRef.current = { w: nextW, h: nextH };
      canvas.width = nextW;
      canvas.height = nextH;
    }

    const palette = readPalette(sampler, canvas);
    ctx.setTransform(canvas.width / W, 0, 0, canvas.height / H, 0, 0);
    const scene: Scene = {
      ctx,
      palette,
      seed: p.seed,
      style: p.style,
      theme: p.theme,
      climate: p.climate,
      seaLevel: p.seaLevel,
      floor: p.floor ?? 0,
      layers: readLayers(p.layers, p.preset),
      features: readFeatures(p.features),
      sculptOps: p.sculptOps,
      preview: Boolean(p.preview),
      interactive: Boolean(p.interactive),
    };
    if (scene.preview || p.preset !== "image") {
      ctx.fillStyle = color(palette.ground);
      ctx.fillRect(0, 0, W, H);
    }
    if (p.preset === "image") {
      if (scene.preview) imagePreview(scene);
    } else if (p.preset === "sketch") {
      if (scene.layers.grid.visible) {
        ctx.globalAlpha = scene.layers.grid.opacity;
        grid(ctx, palette.ink, 48);
      }
    } else if (p.preset === "world") {
      const ws = (p.style || "continents") as WorldStyle;
      const wc = (p.climate || "temperate") as WorldClimate;
      const wsl = (p.seaLevel || "balanced") as WorldSeaLevel;
      const hiRes = !p.preview ? getCachedHiResWorld(p.seed, ws, wc, wsl) : undefined;
      renderWorld(scene, hiRes);
      renderBuilderOps2D(ctx, p.preset, p.sculptOps, p.selectedOpId);
    } else {
      if (hasBlankOp(p.sculptOps)) {
        renderBlankBase2D(ctx, p.preset);
      } else {
        renderers[p.preset](scene);
      }
      renderBuilderOps2D(ctx, p.preset, p.sculptOps, p.selectedOpId);
    }
  };

  useLayoutEffect(() => {
    propsRef.current = { preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, selectedOpId, hoveredOpId, previewOp, zoomScale, preview, interactive };
    paintRef.current = paint;
  });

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
    schedule(true);
    return () => {
      cancelAnimationFrame(pending);
      size.disconnect();
      themeObserver.disconnect();
      window.removeEventListener("resize", onResize);
    };
  }, []);

  // Fast single-rAF repaint whenever scene props or sculptOps change + async 50k-droplet Worker upgrade
  useEffect(() => {
    const id = requestAnimationFrame(() => paintRef.current(true));
    let cancelled = false;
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
  }, [preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, selectedOpId, preview, interactive]);

  // Re-rasterize crisply when zoom settles (debounced 90ms so wheel zoom stays butter-smooth)
  useEffect(() => {
    if (preview) return;
    const t = window.setTimeout(() => paintRef.current(false), 90);
    return () => window.clearTimeout(t);
  }, [zoomScale, preview]);

  // 60fps lightweight overlay canvas for cursor ghost preview, hover highlight, live dragging road/wall, and drag-to-size room
  useEffect(() => {
    const ov = overlayRef.current;
    const base = ref.current;
    if (!ov || !base) return;
    const baseDpr = Math.min(2, window.devicePixelRatio || 1);
    const zoomBoost = Math.min(2.2, Math.max(1, zoomScale || 1));
    const w = Math.min(3200, Math.round(base.clientWidth * baseDpr * zoomBoost) || W);
    const h = Math.min(2000, Math.round(base.clientHeight * baseDpr * zoomBoost) || H);
    if (ov.width !== w || ov.height !== h) {
      ov.width = w;
      ov.height = h;
    }
    const octx = ov.getContext("2d");
    if (!octx) return;
    octx.setTransform(1, 0, 0, 1, 0, 0);
    octx.clearRect(0, 0, ov.width, ov.height);
    octx.setTransform(ov.width / W, 0, 0, ov.height / H, 0, 0);
    if (hoveredOpId && hoveredOpId !== selectedOpId && sculptOps?.length) {
      const hov = sculptOps.find((o) => o.id === hoveredOpId);
      if (hov) renderSingleBuilderOp2D(octx, hov, { ghost: true, selected: true });
    }
    if (previewOp) {
      renderSingleBuilderOp2D(octx, previewOp, { ghost: true });
    }
  }, [previewOp, hoveredOpId, selectedOpId, sculptOps, zoomScale]);

  return (
    <>
      <canvas className="atlas-raster" ref={ref} aria-hidden="true" />
      {!preview ? <canvas className="atlas-raster atlas-overlay" ref={overlayRef} aria-hidden="true" /> : null}
    </>
  );
}
