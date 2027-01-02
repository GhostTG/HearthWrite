import { mix, type RGB } from "./engine";
import type { LightingMood } from "./mapModel";
import { applyWebGL2LightingPass, type WebGL2PointLight } from "./atlasWebGL2Lighting";

/* ============================================================================
   HearthWrite Atlas — 2D Lighting Fallback & Pixel-Art Dynamic Lighting Bridge
   - Multi-pass ambient mood lighting (Day, Golden Hour, Dusk, Torchlit Night)
   - Additive warm sconce / torch / campfire + cyan / violet / magma blooms
   - Shared crisp pixel-art dynamic lighting pass (WebGL2 primary + 2D fallback)
   - Spatial point-light emitter deduplication for pixel cities, envs & caverns
============================================================================ */

export type PointLight2D = {
  x: number;
  y: number;
  radius: number;
  color: RGB;
  intensity: number;
};

export type PixelMapLightingOptions = {
  isSubterranean?: boolean;
};

function rgba(c: RGB, a: number): string {
  return `rgba(${Math.round(c[0])}, ${Math.round(c[1])}, ${Math.round(c[2])}, ${a.toFixed(3)})`;
}

/**
 * Adds a point-light emitter to `target` if it stays spatially separated from
 * existing lights (`minDist`) and within `maxLights`. Keeps lights distributed
 * harmoniously across pixel cities, environments, and caverns.
 */
export function pushPixelLight(
  target: WebGL2PointLight[],
  light: WebGL2PointLight,
  minDist = 56,
  maxLights = 16,
): boolean {
  if (target.length >= maxLights) return false;
  if (!Number.isFinite(light.x) || !Number.isFinite(light.y) || light.radius <= 0 || light.intensity <= 0) {
    return false;
  }
  for (const existing of target) {
    if (Math.hypot(existing.x - light.x, existing.y - light.y) < minDist) {
      return false;
    }
  }
  target.push(light);
  return true;
}

/** Mood-dependent point-light intensity multiplier for outdoor & cavern maps. */
export function moodPointLightScale(mood: LightingMood, isSubterranean = false): number {
  if (isSubterranean) {
    if (mood === "night") return 1.38;
    if (mood === "dusk") return 1.15;
    if (mood === "golden") return 0.92;
    return 0.72;
  }
  if (mood === "night") return 1.32;
  if (mood === "dusk") return 0.96;
  if (mood === "golden") return 0.50;
  return 0.18;
}

/**
 * Dungeondraft-style multi-pass 2D lighting fallback:
 * 1) Multiply ambient shadow/mood wash (crisp/unwashed on day, warm golden, twilight dusk, moonlight night)
 * 2) Screen additive radial pools for streetlamps, windows, torches, campfires, and crystals
 */
export function applyLightingPass2D(
  ctx: CanvasRenderingContext2D,
  w: number,
  h: number,
  mood: LightingMood,
  lights: PointLight2D[],
): void {
  ctx.save();

  // 1. Ambient atmospheric wash (day stays completely crisp & un-darkened!)
  if (mood === "golden") {
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "rgba(255, 214, 162, 0.24)";
    ctx.fillRect(0, 0, w, h);
  } else if (mood === "dusk") {
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "rgba(78, 88, 140, 0.48)";
    ctx.fillRect(0, 0, w, h);
  } else if (mood === "night") {
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "rgba(30, 40, 74, 0.66)";
    ctx.fillRect(0, 0, w, h);
  }

  // 2. Additive localized light pools (streetlamps, windows, campfires, torches, crystals)
  const boost = mood === "night" ? 1.05 : mood === "dusk" ? 0.84 : mood === "golden" ? 0.46 : 0.16;
  ctx.globalCompositeOperation = "screen";
  for (const lt of lights) {
    const strength = Math.min(1, lt.intensity * boost);
    if (strength <= 0.03) continue;
    const g = ctx.createRadialGradient(lt.x, lt.y, lt.radius * 0.05, lt.x, lt.y, lt.radius);
    g.addColorStop(0, rgba(mix(lt.color, [255, 252, 240], 0.42), strength * 0.86));
    g.addColorStop(0.32, rgba(lt.color, strength * 0.48));
    g.addColorStop(0.7, rgba(lt.color, strength * 0.14));
    g.addColorStop(1, rgba(lt.color, 0));
    ctx.fillStyle = g;
    ctx.beginPath();
    ctx.arc(lt.x, lt.y, lt.radius, 0, Math.PI * 2);
    ctx.fill();
  }

  ctx.restore();
}

/**
 * Applies crisp dynamic lighting onto 2D pixel-art cities, environments, and caverns:
 * uses the WebGL2 linear-space lighting pass with `pixelCrisp: true` when available,
 * and falls back gracefully to 2D radial light pools when WebGL2 is unavailable.
 * Returns `true` when WebGL2 handled the pass, `false` when 2D fallback ran.
 */
export function applyPixelMapLighting(
  ctx: CanvasRenderingContext2D,
  w: number,
  h: number,
  mood: LightingMood,
  lights: readonly WebGL2PointLight[],
  opts?: PixelMapLightingOptions,
): boolean {
  const isSubterranean = Boolean(opts?.isSubterranean);
  const scale = moodPointLightScale(mood, isSubterranean);
  const glLights: WebGL2PointLight[] = lights.map((lt) => ({
    ...lt,
    z: lt.z ?? 44,
    intensity: lt.intensity * scale,
  }));

  const usedWebGL = applyWebGL2LightingPass(ctx, w, h, {
    mood,
    lights: glLights,
    normalCanvas: null,
    shadowFloor: isSubterranean ? 0.16 : 0.35,
    pixelCrisp: true,
  });

  if (!usedWebGL) {
    const fallbackLights: PointLight2D[] = lights.map((lt) => ({
      x: lt.x,
      y: lt.y,
      radius: lt.radius * 0.88,
      color: [
        Math.min(255, Math.max(0, Math.round(lt.color[0] * 255))),
        Math.min(255, Math.max(0, Math.round(lt.color[1] * 255))),
        Math.min(255, Math.max(0, Math.round(lt.color[2] * 255))),
      ],
      intensity: Math.min(1.2, lt.intensity * (isSubterranean ? 1.1 : 0.92)),
    }));
    applyLightingPass2D(ctx, w, h, mood, fallbackLights);
  }
  return usedWebGL;
}
