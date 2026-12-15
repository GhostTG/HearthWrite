import { useEffect, useRef } from "react";
import { color, grid, H, readPalette, W, type Scene } from "./engine";
import { readFeatures, readLayers, type AtlasBase, type WorldClimate, type WorldSeaLevel, type WorldTheme } from "./presets";
import type { SculptOp } from "./worldSculpt";
import { renderCity } from "./renderCity";
import { renderFloorplan } from "./renderFloorplan";
import { renderDungeon, renderOrbital, renderTactical, renderTransit } from "./renderGenres";
import { renderSector } from "./renderSector";
import { renderWorld } from "./renderWorld";

const renderers = {
  world: renderWorld,
  city: renderCity,
  floorplan: renderFloorplan,
  sector: renderSector,
  dungeon: renderDungeon,
  transit: renderTransit,
  orbital: renderOrbital,
  tactical: renderTactical,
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

export function AtlasCanvas({ preset, seed, style = "", theme = "biome", climate = "temperate", seaLevel = "balanced", floor = 0, layers, features, sculptOps, preview = false }: {
  preset: AtlasBase; seed: string; style?: string; theme?: WorldTheme; climate?: WorldClimate; seaLevel?: WorldSeaLevel; floor?: number; layers?: string; features?: string; sculptOps?: SculptOp[]; preview?: boolean;
}) {
  const ref = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    const canvas = ref.current;
    const ctx = canvas?.getContext("2d");
    const sampler = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
    if (!canvas || !ctx || !sampler) return;
    let pending = 0;
    let lastW = 0;
    let lastH = 0;
    function paint(force = false) {
      if (!canvas || !ctx || !sampler || !canvas.clientWidth || !canvas.clientHeight) return;
      const ratio = Math.min(2, window.devicePixelRatio || 1);
      const nextW = Math.round(canvas.clientWidth * ratio);
      const nextH = Math.round(canvas.clientHeight * ratio);
      if (!force && nextW === lastW && nextH === lastH) return;
      lastW = nextW;
      lastH = nextH;
      canvas.width = nextW;
      canvas.height = nextH;
      const palette = readPalette(sampler, canvas);
      ctx.setTransform(canvas.width / W, 0, 0, canvas.height / H, 0, 0);
      const scene = { ctx, palette, seed, style, theme, climate, seaLevel, floor, layers: readLayers(layers, preset), features: readFeatures(features), sculptOps, preview };
      if (preview || preset !== "image") {
        ctx.fillStyle = color(palette.ground);
        ctx.fillRect(0, 0, W, H);
      }
      if (preset === "image") {
        if (preview) imagePreview(scene);
      } else if (preset === "sketch") {
        if (scene.layers.grid.visible) {
          ctx.globalAlpha = scene.layers.grid.opacity;
          grid(ctx, palette.ink, 48);
        }
      } else renderers[preset](scene);
    }
    function schedule(force = false) {
      cancelAnimationFrame(pending);
      pending = requestAnimationFrame(() => paint(force));
    }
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
  }, [preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, preview]);
  return <canvas className="atlas-raster" ref={ref} aria-hidden="true" />;
}
