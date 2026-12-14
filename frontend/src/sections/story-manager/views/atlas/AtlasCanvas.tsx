import { useEffect, useRef } from "react";
import { color, grid, H, readPalette, W, type Scene } from "./engine";
import { readFeatures, readLayers, type AtlasBase } from "./presets";
import { renderCity } from "./renderCity";
import { renderFloorplan } from "./renderFloorplan";
import { renderSector } from "./renderSector";
import { renderWorld } from "./renderWorld";

const renderers = { world: renderWorld, city: renderCity, floorplan: renderFloorplan, sector: renderSector };

function imagePreview({ ctx, palette }: Scene) {
  ctx.strokeStyle = color(palette.gold, .67);
  ctx.lineWidth = 4; ctx.setLineDash([15, 10]);
  ctx.strokeRect(165, 105, 630, 390);
  ctx.setLineDash([]);
  ctx.strokeStyle = color(palette.ember); ctx.lineWidth = 8; ctx.lineCap = "round"; ctx.lineJoin = "round";
  ctx.beginPath(); ctx.moveTo(480, 365); ctx.lineTo(480, 225);
  ctx.lineTo(425, 280); ctx.moveTo(480, 225); ctx.lineTo(535, 280); ctx.stroke();
}

export function AtlasCanvas({ preset, seed, floor = 0, layers, features, preview = false }: {
  preset: AtlasBase; seed: string; floor?: number; layers?: string; features?: string; preview?: boolean;
}) {
  const ref = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    const canvas = ref.current;
    const ctx = canvas?.getContext("2d");
    const sampler = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
    if (!canvas || !ctx || !sampler) return;
    let pending = 0;
    function paint() {
      if (!canvas || !ctx || !sampler || !canvas.clientWidth || !canvas.clientHeight) return;
      const ratio = window.devicePixelRatio || 1;
      canvas.width = Math.round(canvas.clientWidth * ratio);
      canvas.height = Math.round(canvas.clientHeight * ratio);
      const palette = readPalette(sampler, canvas);
      ctx.setTransform(canvas.width / W, 0, 0, canvas.height / H, 0, 0);
      const scene = { ctx, palette, seed, floor, layers: readLayers(layers, preset), features: readFeatures(features), preview };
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
    function schedule() {
      cancelAnimationFrame(pending);
      pending = requestAnimationFrame(paint);
    }
    const size = new ResizeObserver(schedule);
    size.observe(canvas);
    const theme = new MutationObserver(schedule);
    const options = { attributes: true, attributeFilter: ["class", "style", "data-theme", "data-hw-palette", "data-hw-scheme", "data-hw-reader-scheme"] };
    theme.observe(document.documentElement, options);
    theme.observe(document.body, options);
    window.addEventListener("resize", schedule);
    schedule();
    return () => {
      cancelAnimationFrame(pending);
      size.disconnect();
      theme.disconnect();
      window.removeEventListener("resize", schedule);
    };
  }, [preset, seed, floor, layers, features, preview]);
  return <canvas className="atlas-raster" ref={ref} aria-hidden="true" />;
}
