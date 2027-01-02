import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { H, W } from "./engine";
import type { PixelAtlasGenre, PixelAtlasSpriteRect } from "./atlasPixelAtlasLoader";
import {
  ATLAS_WEBGL2_FRAGMENT_SHADER,
  acesFilmic,
  applyWebGL2LightingPass,
  evaluatePixelLightingSrgb,
  getMoodLightingParams,
  getWebGL2LightingState,
  hasPopulatedNormalCanvas,
  linearToSrgb,
  resetWebGL2LightingState,
  srgbToLinear,
  type WebGL2PointLight,
} from "./atlasWebGL2Lighting";
import { applyPixelMapLighting, moodPointLightScale, pushPixelLight } from "./atlasLighting2d";
import { renderPixelCityMap, renderPixelEnvironmentMap } from "./pixelTileMapGenerator";
import { renderPixelCavernMap } from "./pixelTileMapCavern";

vi.mock("./atlasPixelAtlasLoader", async (importOriginal) => {
  const actual = await importOriginal<typeof import("./atlasPixelAtlasLoader")>();
  const fakeRect = (slug: string): PixelAtlasSpriteRect => ({
    slug,
    category: "heroes",
    shadowKind: "none",
    x: 0,
    y: 0,
    w: 64,
    h: 64,
    anchorX: 0.5,
    anchorY: 0.85,
  });
  return {
    ...actual,
    createPixelGroundPattern: vi.fn(() => "mock-ground-pattern" as unknown as CanvasPattern),
    getPixelAtlasTileCanvas: vi.fn((_genre: PixelAtlasGenre, _slug: string, size: number) => ({
      width: size,
      height: size,
    }) as HTMLCanvasElement),
    drawPixelAtlasSprite: vi.fn(() => true),
    drawBuildingTransitionDecals: vi.fn(),
    drawCrispPixelRoadTile: vi.fn(() => true),
    ensureGenreLoaded: vi.fn((genre: PixelAtlasGenre) => {
      const bySlug = new Map<string, PixelAtlasSpriteRect>();
      // Provide rich default lookup so city/env/cavern generators place directional buildings & props
      const proxyMap = new Proxy(bySlug, {
        get(target, prop) {
          if (prop === "has") return () => true;
          if (prop === "get") return (k: string) => target.get(k) ?? fakeRect(k);
          const v = Reflect.get(target, prop);
          return typeof v === "function" ? v.bind(target) : v;
        },
      });
      const fakeImg = { naturalWidth: 4096, naturalHeight: 4096 } as HTMLImageElement;
      return {
        status: "ready" as const,
        quality: "full" as const,
        genre,
        manifestWidth: 4096,
        manifestHeight: 4096,
        pageFiles: [`${genre}_atlas.webp`],
        img: fakeImg,
        pages: [fakeImg],
        bySlug: proxyMap,
      };
    }),
  };
});

type RecordedBlit = {
  imageSmoothingEnabled: boolean;
  compositeOp: string;
  w: number;
  h: number;
};

function createMock2DContext(width = W, height = H) {
  const fillRects: Array<{ fillStyle: unknown; compositeOp: string; w: number; h: number }> = [];
  const radialGradients: Array<{ x: number; y: number; r1: number }> = [];
  const blits: RecordedBlit[] = [];
  const canvas = { width, height } as HTMLCanvasElement;
  const ctx = {
    canvas,
    fillStyle: "" as unknown,
    strokeStyle: "" as unknown,
    lineWidth: 1,
    lineCap: "butt",
    lineJoin: "miter",
    globalCompositeOperation: "source-over",
    globalAlpha: 1,
    imageSmoothingEnabled: true,
    imageSmoothingQuality: "high",
    save: vi.fn(),
    restore: vi.fn(),
    setTransform: vi.fn(),
    translate: vi.fn(),
    rotate: vi.fn(),
    scale: vi.fn(),
    beginPath: vi.fn(),
    closePath: vi.fn(),
    moveTo: vi.fn(),
    lineTo: vi.fn(),
    arc: vi.fn(),
    ellipse: vi.fn(),
    rect: vi.fn(),
    clip: vi.fn(),
    fill: vi.fn(),
    stroke: vi.fn(),
    clearRect: vi.fn(),
    fillRect: vi.fn((_x: number, _y: number, w: number, h: number) => {
      fillRects.push({ fillStyle: ctx.fillStyle, compositeOp: ctx.globalCompositeOperation, w, h });
    }),
    drawImage: vi.fn((_img: unknown, _x: number, _y: number, w?: number, h?: number) => {
      blits.push({
        imageSmoothingEnabled: ctx.imageSmoothingEnabled,
        compositeOp: ctx.globalCompositeOperation,
        w: w ?? width,
        h: h ?? height,
      });
    }),
    createRadialGradient: vi.fn((x: number, y: number, _r0: number, _x1: number, _y1: number, r1: number) => {
      radialGradients.push({ x, y, r1 });
      return { addColorStop: vi.fn() };
    }),
    createLinearGradient: vi.fn(() => ({ addColorStop: vi.fn() })),
  };
  return { ctx: ctx as unknown as CanvasRenderingContext2D, fillRects, radialGradients, blits };
}

function createFakeWebGL2Environment() {
  const listeners = new Map<string, Array<(e: Event) => void>>();
  const texParams: Array<{ unit: number; pname: number; param: number }> = [];
  const uniform1fCalls = new Map<string, number>();
  const createdCanvases: Array<{ width: number; height: number; kind: string }> = [];
  let activeUnit = 0;
  let contextLost = false;
  let glCreateCount = 0;

  const makeMockGL = () => {
    glCreateCount++;
    const gl = {
      VERTEX_SHADER: 0x8b31,
      FRAGMENT_SHADER: 0x8b30,
      COMPILE_STATUS: 0x8b81,
      LINK_STATUS: 0x8b82,
      ARRAY_BUFFER: 0x8892,
      STATIC_DRAW: 0x88e4,
      FLOAT: 0x1406,
      TEXTURE0: 0x84c0,
      TEXTURE1: 0x84c1,
      TEXTURE_2D: 0x0de1,
      TEXTURE_MIN_FILTER: 0x2801,
      TEXTURE_MAG_FILTER: 0x2800,
      TEXTURE_WRAP_S: 0x2802,
      TEXTURE_WRAP_T: 0x2803,
      LINEAR: 0x2601,
      NEAREST: 0x2600,
      CLAMP_TO_EDGE: 0x812f,
      RGBA: 0x1908,
      UNSIGNED_BYTE: 0x1401,
      TRIANGLE_STRIP: 0x0005,
      isContextLost: vi.fn(() => contextLost),
      createShader: vi.fn(() => ({})),
      shaderSource: vi.fn(),
      compileShader: vi.fn(),
      getShaderParameter: vi.fn(() => true),
      deleteShader: vi.fn(),
      createProgram: vi.fn(() => ({})),
      attachShader: vi.fn(),
      linkProgram: vi.fn(),
      getProgramParameter: vi.fn(() => true),
      useProgram: vi.fn(),
      createBuffer: vi.fn(() => ({})),
      bindBuffer: vi.fn(),
      bufferData: vi.fn(),
      getAttribLocation: vi.fn(() => 0),
      enableVertexAttribArray: vi.fn(),
      vertexAttribPointer: vi.fn(),
      createTexture: vi.fn(() => ({})),
      activeTexture: vi.fn((unit: number) => {
        activeUnit = unit - 0x84c0;
      }),
      bindTexture: vi.fn(),
      texParameteri: vi.fn((_target: number, pname: number, param: number) => {
        texParams.push({ unit: activeUnit, pname, param });
      }),
      texImage2D: vi.fn(),
      getUniformLocation: vi.fn((_prog: unknown, name: string) => ({ name })),
      uniform1i: vi.fn(),
      uniform1f: vi.fn((loc: { name: string } | null, v: number) => {
        if (loc?.name) uniform1fCalls.set(loc.name, v);
      }),
      uniform2f: vi.fn(),
      uniform3f: vi.fn(),
      uniform4fv: vi.fn(),
      viewport: vi.fn(),
      drawArrays: vi.fn(),
    };
    return gl;
  };

  const doc = {
    createElement: vi.fn((tag: string) => {
      if (tag !== "canvas") return {};
      const entry = { width: 0, height: 0, kind: "2d" };
      createdCanvases.push(entry);
      const el = {
        get width() {
          return entry.width;
        },
        set width(v: number) {
          entry.width = v;
        },
        get height() {
          return entry.height;
        },
        set height(v: number) {
          entry.height = v;
        },
        addEventListener: vi.fn((ev: string, cb: (e: Event) => void) => {
          const list = listeners.get(ev) ?? [];
          list.push(cb);
          listeners.set(ev, list);
        }),
        getContext: vi.fn((type: string) => {
          if (type === "webgl2") {
            entry.kind = "webgl2";
            return makeMockGL();
          }
          return createMock2DContext(entry.width || 4, entry.height || 4).ctx;
        }),
      };
      return el;
    }),
  };

  const dispatch = (evName: string) => {
    let prevented = false;
    const ev = { preventDefault: () => { prevented = true; } } as Event;
    for (const cb of listeners.get(evName) ?? []) cb(ev);
    return prevented;
  };

  return {
    doc,
    texParams,
    uniform1fCalls,
    createdCanvases,
    dispatch,
    setContextLost: (v: boolean) => { contextLost = v; },
    getGLCreateCount: () => glCreateCount,
  };
}

describe("atlasWebGL2Lighting — sRGB/Linear & ACES tone mapping", () => {
  it("treats sRGB <-> linear conversion as a strict round-trip identity", () => {
    for (const v of [0, 0.1, 0.25, 0.5, 0.75, 0.9, 1]) {
      expect(linearToSrgb(srgbToLinear(v))).toBeCloseTo(v, 5);
    }
  });

  it("includes linearize -> ACES -> sRGB encode and uHasNormals guard in the fragment shader", () => {
    expect(ATLAS_WEBGL2_FRAGMENT_SHADER).toContain("pow(max(texture(uAlbedo, vUv).rgb, vec3(0.0)), vec3(2.2))");
    expect(ATLAS_WEBGL2_FRAGMENT_SHADER).toContain("pow(clamp(lit, 0.0, 1.0), vec3(1.0 / 2.2))");
    expect(ATLAS_WEBGL2_FRAGMENT_SHADER).toContain("uniform float uHasNormals;");
  });

  it("preserves crisp neutral midtones and vibrant pixel-art hues in day mode without midtone crush", () => {
    const mid = evaluatePixelLightingSrgb([0.5, 0.5, 0.5], "day");
    expect(mid[0]).toBeGreaterThanOrEqual(0.49);
    expect(mid[0]).toBeLessThanOrEqual(0.56);
    expect(Math.abs(mid[0] - mid[1])).toBeLessThan(0.015);
    expect(Math.abs(mid[1] - mid[2])).toBeLessThan(0.015);

    // Grass stays green-dominant, terracotta stays red-dominant, water stays blue-dominant
    const grass = evaluatePixelLightingSrgb([0.30, 0.58, 0.24], "day");
    expect(grass[1]).toBeGreaterThan(grass[0] + 0.25);
    expect(grass[1]).toBeGreaterThan(grass[2] + 0.30);

    const roof = evaluatePixelLightingSrgb([0.72, 0.36, 0.24], "day");
    expect(roof[0]).toBeGreaterThan(roof[1] + 0.30);
    expect(roof[1]).toBeGreaterThan(roof[2] + 0.10);

    const water = evaluatePixelLightingSrgb([0.22, 0.46, 0.66], "day");
    expect(water[2]).toBeGreaterThan(water[1] + 0.15);
    expect(water[1]).toBeGreaterThan(water[0] + 0.20);
  });

  it("maintains clear mood progression (day > golden > dusk > night) and HDR-safe point light boost", () => {
    const luma = (rgb: readonly [number, number, number]) => rgb[0] * 0.299 + rgb[1] * 0.587 + rgb[2] * 0.114;
    const dayMid = evaluatePixelLightingSrgb([0.5, 0.5, 0.5], "day");
    const goldenMid = evaluatePixelLightingSrgb([0.5, 0.5, 0.5], "golden");
    const duskMid = evaluatePixelLightingSrgb([0.5, 0.5, 0.5], "dusk");
    const nightMid = evaluatePixelLightingSrgb([0.5, 0.5, 0.5], "night");

    expect(luma(dayMid)).toBeGreaterThan(luma(goldenMid));
    expect(luma(goldenMid)).toBeGreaterThan(luma(duskMid));
    expect(luma(duskMid)).toBeGreaterThan(luma(nightMid));

    // Golden warms toward amber; night cools toward moonlight indigo
    expect(goldenMid[0]).toBeGreaterThan(goldenMid[2] + 0.10);
    expect(nightMid[2]).toBeGreaterThan(nightMid[0] + 0.08);

    // Night point light dramatically lifts local illumination while ACES keeps HDR bounded in [0, 1]
    const nightLit = evaluatePixelLightingSrgb([0.5, 0.5, 0.5], "night", [1.4, 0.85, 0.32]);
    expect(luma(nightLit)).toBeGreaterThan(luma(nightMid) * 2.5);
    expect(acesFilmic(10)).toBeLessThanOrEqual(1);
    expect(getMoodLightingParams("day").sunDir[2]).toBeGreaterThan(0.5);
  });
});

describe("atlasWebGL2Lighting — crisp pixel mode, normal guard & context-loss recovery", () => {
  const originalDoc = globalThis.document;

  beforeEach(() => {
    resetWebGL2LightingState();
  });

  afterEach(() => {
    resetWebGL2LightingState();
    Object.defineProperty(globalThis, "document", { value: originalDoc, configurable: true, writable: true });
  });

  it("uses gl.NEAREST, disables blit smoothing, and allows 3840px backing in pixelCrisp mode", () => {
    const env = createFakeWebGL2Environment();
    Object.defineProperty(globalThis, "document", { value: env.doc, configurable: true, writable: true });

    const { ctx, blits } = createMock2DContext(2880, 1800);
    const ok = applyWebGL2LightingPass(ctx, W, H, {
      mood: "night",
      lights: [{ x: 300, y: 200, radius: 120, color: [1, 0.7, 0.3], intensity: 1.0 }],
      pixelCrisp: true,
    });

    expect(ok).toBe(true);
    expect(blits[0]?.imageSmoothingEnabled).toBe(false);
    const glCanvas = env.createdCanvases.find((c) => c.kind === "webgl2");
    expect(glCanvas?.width).toBe(2880);
    expect(glCanvas?.height).toBe(1800);
    // Last texParameteri calls on unit 0 should use gl.NEAREST (0x2600)
    const albedoFilters = env.texParams.filter((p) => p.unit === 0 && (p.pname === 0x2801 || p.pname === 0x2800));
    expect(albedoFilters.slice(-2).every((p) => p.param === 0x2600)).toBe(true);
    expect(env.uniform1fCalls.get("uHasNormals")).toBe(0);
  });

  it("clamps non-crisp smooth mode to 1920px and detects zeroed vs populated normal maps", () => {
    const env = createFakeWebGL2Environment();
    Object.defineProperty(globalThis, "document", { value: env.doc, configurable: true, writable: true });

    const { ctx, blits } = createMock2DContext(2880, 1800);
    const blankNormal = {
      width: W,
      height: H,
      getContext: () => ({ getImageData: () => ({ data: new Uint8ClampedArray([0, 0, 0, 0]) }) }),
    } as unknown as HTMLCanvasElement;
    const populatedNormal = {
      width: W,
      height: H,
      getContext: () => ({ getImageData: () => ({ data: new Uint8ClampedArray([128, 128, 255, 255]) }) }),
    } as unknown as HTMLCanvasElement;

    expect(hasPopulatedNormalCanvas(null)).toBe(false);
    expect(hasPopulatedNormalCanvas(blankNormal)).toBe(false);
    expect(hasPopulatedNormalCanvas(populatedNormal)).toBe(true);

    expect(applyWebGL2LightingPass(ctx, W, H, { mood: "day", lights: [], normalCanvas: blankNormal })).toBe(true);
    expect(blits[0]?.imageSmoothingEnabled).toBe(true);
    expect(env.uniform1fCalls.get("uHasNormals")).toBe(0);
    const glCanvas = env.createdCanvases.find((c) => c.kind === "webgl2");
    expect(glCanvas?.width).toBe(1920);

    expect(applyWebGL2LightingPass(ctx, W, H, { mood: "day", lights: [], normalCanvas: populatedNormal })).toBe(true);
    expect(env.uniform1fCalls.get("uHasNormals")).toBe(1);
  });

  it("recovers cleanly after webglcontextlost -> webglcontextrestored instead of permanently disabling WebGL2", () => {
    const env = createFakeWebGL2Environment();
    Object.defineProperty(globalThis, "document", { value: env.doc, configurable: true, writable: true });

    const { ctx } = createMock2DContext(W, H);
    expect(applyWebGL2LightingPass(ctx, W, H, { mood: "dusk", lights: [], pixelCrisp: true })).toBe(true);
    expect(getWebGL2LightingState().status).toBe("ready");
    expect(env.getGLCreateCount()).toBe(1);

    // Context lost: prevents default, marks lost, returns false so 2D fallback runs
    env.setContextLost(true);
    const prevented = env.dispatch("webglcontextlost");
    expect(prevented).toBe(true);
    expect(getWebGL2LightingState().status).toBe("lost");
    expect(applyWebGL2LightingPass(ctx, W, H, { mood: "dusk", lights: [], pixelCrisp: true })).toBe(false);

    // Context restored: resets cache so next render cleanly reinitializes WebGL2
    env.setContextLost(false);
    env.dispatch("webglcontextrestored");
    expect(getWebGL2LightingState().status).toBe("uninitialized");
    expect(getWebGL2LightingState().canvas).toBeNull();

    expect(applyWebGL2LightingPass(ctx, W, H, { mood: "night", lights: [], pixelCrisp: true })).toBe(true);
    expect(getWebGL2LightingState().status).toBe("ready");
    expect(env.getGLCreateCount()).toBe(2);
  });
});

describe("Pixel map point-light emitter collection & 2D fallback lighting", () => {
  beforeEach(() => {
    resetWebGL2LightingState();
  });

  it("deduplicates crowded emitters and enforces valid bounds in pushPixelLight", () => {
    const out: WebGL2PointLight[] = [];
    expect(pushPixelLight(out, { x: 100, y: 100, radius: 110, color: [1, 0.7, 0.3], intensity: 1 }, 60)).toBe(true);
    expect(pushPixelLight(out, { x: 120, y: 110, radius: 110, color: [1, 0.7, 0.3], intensity: 1 }, 60)).toBe(false);
    expect(pushPixelLight(out, { x: 240, y: 110, radius: 110, color: [1, 0.7, 0.3], intensity: 1 }, 60)).toBe(true);
    expect(pushPixelLight(out, { x: Number.NaN, y: 100, radius: 110, color: [1, 0.7, 0.3], intensity: 1 }, 60)).toBe(false);
    expect(out).toHaveLength(2);
  });

  it("collects streetlamps, plaza beacons & lit building windows across pixel city genres", () => {
    for (const genre of ["fantasy", "scifi", "contemporary", "historical", "postApoc"] as const) {
      const { ctx } = createMock2DContext(W, H);
      const lights: WebGL2PointLight[] = [];
      const rendered = renderPixelCityMap(ctx, genre, "river_port", `city-light-seed-${genre}`, lights);
      expect(rendered).toBe(true);
      expect(lights.length).toBeGreaterThanOrEqual(4);
      for (const lt of lights) {
        expect(lt.x).toBeGreaterThanOrEqual(0);
        expect(lt.x).toBeLessThanOrEqual(W);
        expect(lt.y).toBeGreaterThanOrEqual(0);
        expect(lt.y).toBeLessThanOrEqual(H);
        expect(lt.radius).toBeGreaterThan(40);
        expect(lt.intensity).toBeGreaterThan(0);
      }
      if (genre === "scifi") {
        // Sci-fi cities emit cool cyan/neon beacons
        expect(lights.some((lt) => lt.color[2] > 0.85)).toBe(true);
      } else {
        // Fantasy / historical / contemporary / postApoc emit warm amber/gold lamps & windows
        expect(lights.some((lt) => lt.color[0] > 0.9 && lt.color[1] > 0.4)).toBe(true);
      }
    }
  });

  it("collects campfires, shrines, and bridge lanterns in pixel environments", () => {
    for (const style of ["forest_clearing", "mountain_pass", "desert_oasis"] as const) {
      const { ctx } = createMock2DContext(W, H);
      const lights: WebGL2PointLight[] = [];
      const rendered = renderPixelEnvironmentMap(ctx, "fantasy", style, `env-light-seed-${style}`, lights);
      expect(rendered).toBe(true);
      expect(lights.length).toBeGreaterThanOrEqual(1);
      expect(lights.every((lt) => Number.isFinite(lt.x) && Number.isFinite(lt.y) && lt.radius > 60)).toBe(true);
    }
  });

  it("collects torches, glowing crystals, and bioluminescent/magma emitters in pixel caverns", () => {
    for (const style of ["crystal_grotto", "mine_network"] as const) {
      const { ctx } = createMock2DContext(W, H);
      const lights: WebGL2PointLight[] = [];
      const rendered = renderPixelCavernMap(ctx, style, `cavern-light-seed-${style}`, lights);
      expect(rendered).toBe(true);
      expect(lights.length).toBeGreaterThanOrEqual(3);
      expect(lights.every((lt) => lt.radius >= 80 && lt.intensity > 0.5)).toBe(true);
    }
  });

  it("falls back cleanly to 2D radial light pools across all 4 moods when WebGL2 is unavailable", () => {
    const lights: WebGL2PointLight[] = [
      { x: 240, y: 200, radius: 130, color: [1, 0.65, 0.24], intensity: 1.0 },
      { x: 640, y: 380, radius: 120, color: [0.24, 0.88, 1.0], intensity: 0.95 },
    ];
    for (const mood of ["day", "golden", "dusk", "night"] as const) {
      const { ctx, fillRects, radialGradients } = createMock2DContext(W, H);
      const usedWebGL = applyPixelMapLighting(ctx, W, H, mood, lights);
      expect(usedWebGL).toBe(false);
      // Day applies zero darkening multiply wash; golden/dusk/night apply mood multiply wash
      const multiplyWashes = fillRects.filter((f) => f.compositeOp === "multiply");
      expect(multiplyWashes.length).toBe(mood === "day" ? 0 : 1);
      // Localized radial light pools are rendered via screen gradients
      expect(radialGradients.length).toBe(lights.length);
    }
    expect(moodPointLightScale("night", false)).toBeGreaterThan(moodPointLightScale("dusk", false));
    expect(moodPointLightScale("dusk", false)).toBeGreaterThan(moodPointLightScale("golden", false));
    expect(moodPointLightScale("golden", false)).toBeGreaterThan(moodPointLightScale("day", false));
    expect(moodPointLightScale("day", true)).toBeGreaterThan(moodPointLightScale("day", false));
  });
});
