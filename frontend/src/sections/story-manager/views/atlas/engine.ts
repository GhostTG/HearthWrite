import type { GeneratedFeatures, Layer, Layers, WorldClimate, WorldSeaLevel, WorldTheme } from "./presets";
import type { LightingMood, WorldSetting } from "./mapModel";
import type { SculptOp } from "./worldSculpt";

export const W = 960;
export const H = 600;
export type Point = [number, number];
export type RGB = [number, number, number];

const tokens = {
  ground: ["--hw-rp-bg", "--well"], paper: ["--surface"], ink: ["--hw-rp-text", "--text"], muted: ["--hw-rp-muted", "--muted"],
  water: ["--info"], green: ["--ok"], gold: ["--gold"], ember: ["--hw-rp-accent", "--cbtn"], rose: ["--bad"],
} as const;
export type Palette = Record<keyof typeof tokens, RGB>;

export function readPalette(ctx: CanvasRenderingContext2D, element: HTMLElement): Palette {
  const style = getComputedStyle(element);
  return Object.fromEntries(Object.entries(tokens).map(([key, candidates]) => {
    ctx.clearRect(0, 0, 1, 1);
    ctx.fillStyle = candidates.map((token) => style.getPropertyValue(token).trim()).find(Boolean) || style.color;
    ctx.fillRect(0, 0, 1, 1);
    return [key, Array.from(ctx.getImageData(0, 0, 1, 1).data.slice(0, 3))];
  })) as Palette;
}

export function mix(a: RGB, b: RGB, amount: number): RGB {
  return a.map((value, index) => value + (b[index] - value) * amount) as RGB;
}

export function color(rgb: RGB, alpha = 1) {
  return `rgb(${rgb.join(" ")} / ${alpha})`;
}

export function random(seed: string) {
  let hash = 2166136261;
  for (const letter of seed) hash = Math.imul(hash ^ letter.charCodeAt(0), 16777619);
  return () => {
    hash = (hash + 0x6d2b79f5) | 0;
    let n = Math.imul(hash ^ (hash >>> 15), hash | 1);
    n ^= n + Math.imul(n ^ (n >>> 7), n | 61);
    return ((n ^ (n >>> 14)) >>> 0) / 4294967296;
  };
}

export function noise2D(seed: string) {
  const rand = random(seed);
  const table = Float32Array.from({ length: 4096 }, () => rand() * 2 - 1);
  const fade = (n: number) => n * n * (3 - 2 * n);
  const lerp = (a: number, b: number, t: number) => a + (b - a) * t;
  const value = (x: number, y: number) => table[(x & 63) + (y & 63) * 64];
  return (x: number, y: number, octaves = 5) => {
    let sum = 0;
    let amp = 0.5;
    for (let i = 0; i < octaves; i++) {
      const ix = Math.floor(x), iy = Math.floor(y);
      const u = fade(x - ix), v = fade(y - iy);
      sum += amp * lerp(lerp(value(ix, iy), value(ix + 1, iy), u), lerp(value(ix, iy + 1), value(ix + 1, iy + 1), u), v);
      amp *= 0.5;
      x *= 2.03;
      y *= 2.03;
    }
    return sum;
  };
}

export type Scene = {
  ctx: CanvasRenderingContext2D;
  palette: Palette;
  layers: Layers;
  features: GeneratedFeatures;
  seed: string;
  style?: string;
  setting?: WorldSetting;
  lighting?: LightingMood;
  theme?: WorldTheme;
  climate?: WorldClimate;
  seaLevel?: WorldSeaLevel;
  scaleKm?: number;
  floor: number;
  preview: boolean;
  interactive?: boolean;
  albedo3D?: boolean;
  sculptOps?: SculptOp[];
};

export function layer(scene: Scene, id: Layer, draw: () => void) {
  const { ctx, layers } = scene;
  if (!layers[id].visible || !layers[id].opacity) return;
  ctx.save();
  ctx.globalAlpha *= layers[id].opacity;
  draw();
  ctx.restore();
}

export function path(ctx: CanvasRenderingContext2D, points: Point[], close = false) {
  ctx.beginPath();
  points.forEach(([x, y], i) => { if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y); });
  if (close) ctx.closePath();
}

export function dot(ctx: CanvasRenderingContext2D, x: number, y: number, radius: number) {
  ctx.beginPath();
  ctx.arc(x, y, radius, 0, Math.PI * 2);
  ctx.fill();
}

export function grid(ctx: CanvasRenderingContext2D, ink: RGB, step: number) {
  for (const [spacing, opacity] of [[step, 0.12], [step * 5, 0.27]]) {
    ctx.beginPath();
    for (let x = 0; x <= W; x += spacing) { ctx.moveTo(x, 0); ctx.lineTo(x, H); }
    for (let y = 0; y <= H; y += spacing) { ctx.moveTo(0, y); ctx.lineTo(W, y); }
    ctx.lineWidth = 1;
    ctx.strokeStyle = color(ink, opacity);
    ctx.stroke();
  }
}
