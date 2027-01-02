import type { LightingMood } from "./mapModel";

/* ============================================================================
   HearthWrite Atlas — Level 4 Shared WebGL2 Lighting & 2D Raycast Shadow Engine
   - Per-pixel normal-mapped diffuse + Blinn-Phong specular lighting
   - 3-sample soft 2D raycast shadows against up to 24 wall/pillar segments
   - Up to 12 colored point lights + directional sun (day/golden/dusk/night)
   - Filmic ACES tone mapping + additive emissive bloom
   - Automatic zero-crash fallback in headless/Node/non-WebGL environments
============================================================================ */

export type ShadowSegment2D = readonly [number, number, number, number]; // [x1, y1, x2, y2]

export type WebGL2PointLight = {
  x: number;
  y: number;
  z?: number;
  radius: number;
  /** RGB in 0..1 */
  color: readonly [number, number, number];
  intensity: number;
};

export type WebGL2LightingOptions = {
  mood: LightingMood;
  lights: readonly WebGL2PointLight[];
  shadowSegments?: readonly ShadowSegment2D[];
  /** Optional custom normal map canvas (defaults to flat upward normal if omitted or blank) */
  normalCanvas?: HTMLCanvasElement | null;
  /** Optional emissive bloom canvas composited additively after lighting */
  emissiveCanvas?: HTMLCanvasElement | null;
  /** Shadow floor (0.14 = dramatic indoor/cavern shadows, 0.35 = softer outdoor shadows) */
  shadowFloor?: number;
  /** Preserve razor-sharp pixel art using gl.NEAREST, no blit smoothing, and up to 3840px backing */
  pixelCrisp?: boolean;
};

export type MoodLightingParams = {
  ambient: readonly [number, number, number];
  sunCol: readonly [number, number, number];
  sunDir: readonly [number, number, number];
};

export type WebGL2LightingStatus = "uninitialized" | "ready" | "lost" | "unavailable";

const MAX_LIGHTS = 16;
const MAX_SEGS = 24;
const MAX_GL_WIDTH_SMOOTH = 1920;
const MAX_GL_WIDTH_CRISP = 3840;

type CachedGL = {
  canvas: HTMLCanvasElement;
  gl: WebGL2RenderingContext;
  prog: WebGLProgram;
  texAlbedo: WebGLTexture;
  texNormal: WebGLTexture;
  flatNormalCanvas: HTMLCanvasElement;
  bloomCanvas: HTMLCanvasElement;
  bloomHalfCanvas: HTMLCanvasElement;
  lPosArr: Float32Array;
  lColArr: Float32Array;
  segArr: Float32Array;
  uRes: WebGLUniformLocation | null;
  uAmbient: WebGLUniformLocation | null;
  uSunDir: WebGLUniformLocation | null;
  uSunCol: WebGLUniformLocation | null;
  uLightCount: WebGLUniformLocation | null;
  uSegCount: WebGLUniformLocation | null;
  uShadowFloor: WebGLUniformLocation | null;
  uHasNormals: WebGLUniformLocation | null;
  uLPos: WebGLUniformLocation | null;
  uLCol: WebGLUniformLocation | null;
  uSegs: WebGLUniformLocation | null;
};

let glStatus: WebGL2LightingStatus = "uninitialized";
let cached: CachedGL | null = null;

/** Reset cached WebGL2 state (used on context restoration and in unit tests). */
export function resetWebGL2LightingState(): void {
  cached = null;
  glStatus = "uninitialized";
}

/** Inspect current WebGL2 lighting engine lifecycle state (for diagnostics/tests). */
export function getWebGL2LightingState(): {
  status: WebGL2LightingStatus;
  canvas: HTMLCanvasElement | null;
} {
  return {
    status: glStatus,
    canvas: cached?.canvas ?? null,
  };
}

const VS_SRC = `#version 300 es
in vec2 aPos;
out vec2 vUv;
void main() {
  vUv = vec2(aPos.x * 0.5 + 0.5, 0.5 - aPos.y * 0.5);
  gl_Position = vec4(aPos, 0.0, 1.0);
}`;

const FS_SRC = `#version 300 es
precision highp float;
in vec2 vUv;
out vec4 fragColor;

uniform sampler2D uAlbedo;
uniform sampler2D uNormal;
uniform vec2 uRes;
uniform vec3 uAmbient;
uniform vec3 uSunDir;
uniform vec3 uSunCol;
uniform int uLightCount;
uniform int uSegCount;
uniform float uShadowFloor;
uniform float uHasNormals;
uniform vec4 uLPos[${MAX_LIGHTS}];
uniform vec4 uLCol[${MAX_LIGHTS}];
uniform vec4 uSegs[${MAX_SEGS}];

float segHit(vec2 ro, vec2 rd, vec2 a, vec2 b) {
  vec2 v1 = ro - a;
  vec2 v2 = b - a;
  vec2 v3 = vec2(-rd.y, rd.x);
  float d = dot(v2, v3);
  if (abs(d) < 1e-5) return 2.0;
  float t1 = (v2.x * v1.y - v2.y * v1.x) / d;
  float t2 = dot(v1, v3) / d;
  return (t1 > 0.018 && t1 < 0.982 && t2 >= 0.0 && t2 <= 1.0) ? t1 : 2.0;
}

float shadowVis(vec2 p, vec2 lp) {
  if (uSegCount <= 0) return 1.0;
  vec2 dir = p - lp;
  float len = length(dir);
  if (len < 1.0) return 1.0;
  vec2 perp = vec2(-dir.y, dir.x) * (5.0 / len);
  float vis = 0.0;
  for (int s = -1; s <= 1; s++) {
    vec2 lo = lp + perp * float(s);
    vec2 rd = p - lo;
    bool hit = false;
    for (int i = 0; i < ${MAX_SEGS}; i++) {
      if (i >= uSegCount) break;
      if (segHit(lo, rd, uSegs[i].xy, uSegs[i].zw) < 1.0) {
        hit = true;
        break;
      }
    }
    vis += hit ? uShadowFloor : 1.0;
  }
  return vis / 3.0;
}

void main() {
  vec2 px = vUv * uRes;
  // Linearize Canvas2D sRGB albedo before physical lighting & ACES tone mapping
  vec3 alb = pow(max(texture(uAlbedo, vUv).rgb, vec3(0.0)), vec3(2.2));
  // Guard zeroed / omitted normal map so blank pixels use flat upward normal (0, 0, 1)
  vec4 normTex = texture(uNormal, vUv);
  float useN = uHasNormals * step(0.01, normTex.a) * step(0.01, dot(normTex.rgb, vec3(1.0)));
  vec3 nRaw = normTex.rgb * 2.0 - 1.0;
  float nLen = length(nRaw);
  vec3 safeN = nLen > 0.001 ? (nRaw / nLen) : vec3(0.0, 0.0, 1.0);
  vec3 N = mix(vec3(0.0, 0.0, 1.0), safeN, useN);
  vec3 V = vec3(0.0, 0.0, 1.0);

  // Ambient + Directional Sun (Day / Golden Hour / Dusk / Night) in linear space
  float sunDiff = max(dot(N, uSunDir), 0.0);
  vec3 Hsun = normalize(uSunDir + V);
  float sunSpec = pow(max(dot(N, Hsun), 0.0), 22.0) * 0.08 * useN;
  vec3 lit = alb * uAmbient + (alb * sunDiff + vec3(sunSpec)) * uSunCol;

  // Localized Point Lights with Soft 2D Raycast Shadows
  for (int i = 0; i < ${MAX_LIGHTS}; i++) {
    if (i >= uLightCount) break;
    vec3 lp = uLPos[i].xyz;
    float rad = uLPos[i].w;
    vec3 toL = lp - vec3(px, 0.0);
    float dist = length(toL);
    if (dist > rad) continue;
    float att = clamp(1.0 - dist / rad, 0.0, 1.0);
    att = att * att * (3.0 - 2.0 * att);
    vec3 L = toL / max(dist, 0.001);
    float diff = max(dot(N, L), 0.14);
    vec3 H = normalize(L + V);
    float spec = pow(max(dot(N, H), 0.0), 22.0) * 0.14 * useN;
    float vis = shadowVis(px, lp.xy);
    float coreHalo = pow(att, 4.0) * 0.055;
    lit += (alb * diff + vec3(spec + coreHalo)) * uLCol[i].rgb * uLCol[i].a * att * vis;
  }

  // ACES-inspired filmic tone mapping (linear) -> encode back linear to sRGB
  lit = (lit * (2.51 * lit + 0.03)) / (lit * (2.43 * lit + 0.59) + 0.14);
  vec3 outSrgb = pow(clamp(lit, 0.0, 1.0), vec3(1.0 / 2.2));
  fragColor = vec4(outSrgb, 1.0);
}`;

/** Exposed fragment shader source for verification tests. */
export const ATLAS_WEBGL2_FRAGMENT_SHADER = FS_SRC;

/** Exact CPU mirror of shader sRGB -> linear decode (`pow(c, 2.2)`). */
export function srgbToLinear(c: number): number {
  return Math.pow(Math.max(0, c), 2.2);
}

/** Exact CPU mirror of shader linear -> sRGB encode (`pow(clamp(c,0,1), 1/2.2)`). */
export function linearToSrgb(c: number): number {
  return Math.pow(Math.max(0, Math.min(1, c)), 1 / 2.2);
}

/** Exact CPU mirror of shader Narkowicz ACES filmic tone mapping curve. */
export function acesFilmic(x: number): number {
  const v = Math.max(0, x);
  return Math.max(0, Math.min(1, (v * (2.51 * v + 0.03)) / (v * (2.43 * v + 0.59) + 0.14)));
}

/** Calibrated linear-space ambient + directional sun parameters for each lighting mood. */
export function getMoodLightingParams(mood: LightingMood): MoodLightingParams {
  if (mood === "night") {
    return {
      ambient: [0.065, 0.088, 0.165],
      sunCol: [0.045, 0.072, 0.145],
      sunDir: [-0.45, -0.45, 0.77],
    };
  }
  if (mood === "dusk") {
    return {
      ambient: [0.12, 0.13, 0.24],
      sunCol: [0.36, 0.20, 0.18],
      sunDir: [-0.62, -0.48, 0.62],
    };
  }
  if (mood === "golden") {
    return {
      ambient: [0.22, 0.20, 0.22],
      sunCol: [0.98, 0.68, 0.38],
      sunDir: [-0.60, -0.50, 0.62],
    };
  }
  // Crisp, vibrant daylight calibrated in linear space so midtones & hues stay faithful
  return {
    ambient: [0.28, 0.29, 0.30],
    sunCol: [0.66, 0.65, 0.62],
    sunDir: [-0.48, -0.48, 0.73],
  };
}

/**
 * Deterministic CPU mirror of the flat-normal fragment shader pipeline:
 * sRGB -> linear -> mood ambient+sun + optional linear point-light term -> ACES -> sRGB.
 */
export function evaluatePixelLightingSrgb(
  srgbAlbedo: readonly [number, number, number],
  mood: LightingMood,
  pointLightLinear: readonly [number, number, number] = [0, 0, 0],
): [number, number, number] {
  const mp = getMoodLightingParams(mood);
  const sunDiff = Math.max(0, mp.sunDir[2]);
  const out: [number, number, number] = [0, 0, 0];
  for (let i = 0; i < 3; i++) {
    const alb = srgbToLinear(srgbAlbedo[i]);
    const lit = alb * mp.ambient[i] + alb * sunDiff * mp.sunCol[i] + alb * pointLightLinear[i];
    out[i] = linearToSrgb(acesFilmic(lit));
  }
  return out;
}

/** Detects omitted, zero-sized, or blank (all-zero) normal canvases so shader uses flat (0,0,1). */
export function hasPopulatedNormalCanvas(normalCanvas?: HTMLCanvasElement | null): boolean {
  if (!normalCanvas || normalCanvas.width <= 0 || normalCanvas.height <= 0) return false;
  try {
    const nCtx = normalCanvas.getContext("2d");
    if (!nCtx || typeof nCtx.getImageData !== "function") return true;
    const w = normalCanvas.width;
    const h = normalCanvas.height;
    const probes: ReadonlyArray<readonly [number, number]> = [
      [Math.floor(w * 0.5), Math.floor(h * 0.5)],
      [Math.floor(w * 0.25), Math.floor(h * 0.25)],
      [Math.floor(w * 0.75), Math.floor(h * 0.25)],
      [Math.floor(w * 0.25), Math.floor(h * 0.75)],
      [Math.floor(w * 0.75), Math.floor(h * 0.75)],
    ];
    for (const [px, py] of probes) {
      const data = nCtx.getImageData(px, py, 1, 1).data;
      if (data[3] > 2 && (data[0] > 2 || data[1] > 2 || data[2] > 2)) {
        return true;
      }
    }
    return false;
  } catch {
    return true;
  }
}

function initGL(w: number, h: number): CachedGL | null {
  if (typeof document === "undefined") return null;
  if (glStatus === "unavailable" || glStatus === "lost") return null;
  if (glStatus === "ready" && cached) {
    if (cached.gl.isContextLost()) {
      glStatus = "lost";
      return null;
    }
    if (cached.canvas.width !== w || cached.canvas.height !== h) {
      cached.canvas.width = w;
      cached.canvas.height = h;
    }
    return cached;
  }

  const canvas = document.createElement("canvas");
  canvas.width = w;
  canvas.height = h;
  canvas.addEventListener("webglcontextlost", (e) => {
    e.preventDefault();
    glStatus = "lost";
  });
  canvas.addEventListener("webglcontextrestored", () => {
    cached = null;
    glStatus = "uninitialized";
  });

  const gl = canvas.getContext("webgl2", { preserveDrawingBuffer: true, premultipliedAlpha: false });
  if (!gl) {
    glStatus = "unavailable";
    cached = null;
    return null;
  }
  const compile = (type: number, src: string) => {
    const sh = gl.createShader(type);
    if (!sh) return null;
    gl.shaderSource(sh, src);
    gl.compileShader(sh);
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) {
      gl.deleteShader(sh);
      return null;
    }
    return sh;
  };
  const vs = compile(gl.VERTEX_SHADER, VS_SRC);
  const fs = compile(gl.FRAGMENT_SHADER, FS_SRC);
  if (!vs || !fs) {
    glStatus = "unavailable";
    cached = null;
    return null;
  }
  const prog = gl.createProgram();
  if (!prog) {
    glStatus = "unavailable";
    cached = null;
    return null;
  }
  gl.attachShader(prog, vs);
  gl.attachShader(prog, fs);
  gl.linkProgram(prog);
  if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
    glStatus = "unavailable";
    cached = null;
    return null;
  }
  gl.useProgram(prog);

  const buf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, buf);
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);
  const loc = gl.getAttribLocation(prog, "aPos");
  gl.enableVertexAttribArray(loc);
  gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);

  const mkTex = (unit: number) => {
    const t = gl.createTexture()!;
    gl.activeTexture(gl.TEXTURE0 + unit);
    gl.bindTexture(gl.TEXTURE_2D, t);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    return t;
  };
  const texAlbedo = mkTex(0);
  const texNormal = mkTex(1);
  gl.uniform1i(gl.getUniformLocation(prog, "uAlbedo"), 0);
  gl.uniform1i(gl.getUniformLocation(prog, "uNormal"), 1);

  const flatNormalCanvas = document.createElement("canvas");
  flatNormalCanvas.width = 4;
  flatNormalCanvas.height = 4;
  const fCtx = flatNormalCanvas.getContext("2d");
  if (fCtx) {
    fCtx.fillStyle = "rgb(128, 128, 255)";
    fCtx.fillRect(0, 0, 4, 4);
  }
  gl.activeTexture(gl.TEXTURE1);
  gl.bindTexture(gl.TEXTURE_2D, texNormal);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, flatNormalCanvas);

  const bloomCanvas = document.createElement("canvas");
  const bloomHalfCanvas = document.createElement("canvas");

  cached = {
    canvas,
    gl,
    prog,
    texAlbedo,
    texNormal,
    flatNormalCanvas,
    bloomCanvas,
    bloomHalfCanvas,
    lPosArr: new Float32Array(MAX_LIGHTS * 4),
    lColArr: new Float32Array(MAX_LIGHTS * 4),
    segArr: new Float32Array(MAX_SEGS * 4),
    uRes: gl.getUniformLocation(prog, "uRes"),
    uAmbient: gl.getUniformLocation(prog, "uAmbient"),
    uSunDir: gl.getUniformLocation(prog, "uSunDir"),
    uSunCol: gl.getUniformLocation(prog, "uSunCol"),
    uLightCount: gl.getUniformLocation(prog, "uLightCount"),
    uSegCount: gl.getUniformLocation(prog, "uSegCount"),
    uShadowFloor: gl.getUniformLocation(prog, "uShadowFloor"),
    uHasNormals: gl.getUniformLocation(prog, "uHasNormals"),
    uLPos: gl.getUniformLocation(prog, "uLPos"),
    uLCol: gl.getUniformLocation(prog, "uLCol"),
    uSegs: gl.getUniformLocation(prog, "uSegs"),
  };
  glStatus = "ready";
  return cached;
}

/**
 * Applies the Level 4 WebGL2 normal-mapped lighting + 2D raycast shadow pass
 * in-place onto `targetCtx`. Returns `true` if WebGL2 ran, or `false` if unavailable
 * (callers can fall back to `applyLightingPass2D`).
 */
export function applyWebGL2LightingPass(
  targetCtx: CanvasRenderingContext2D,
  w: number,
  h: number,
  opts: WebGL2LightingOptions,
): boolean {
  const srcCanvas = targetCtx.canvas;
  if (!srcCanvas) return false;
  const srcW = Math.max(1, srcCanvas.width || w);
  const srcH = Math.max(1, srcCanvas.height || h);
  const crisp = Boolean(opts.pixelCrisp);
  const maxDim = crisp ? MAX_GL_WIDTH_CRISP : MAX_GL_WIDTH_SMOOTH;
  const maxSrc = Math.max(srcW, srcH);
  const clampScale = maxSrc > maxDim ? maxDim / maxSrc : 1;
  const glW = Math.max(1, Math.round(srcW * clampScale));
  const glH = Math.max(1, Math.round(srcH * clampScale));

  const ctx = initGL(glW, glH);
  if (!ctx) return false;
  const { gl } = ctx;
  if (gl.isContextLost()) {
    glStatus = "lost";
    return false;
  }

  gl.useProgram(ctx.prog);
  const texFilter = crisp ? gl.NEAREST : gl.LINEAR;

  gl.activeTexture(gl.TEXTURE0);
  gl.bindTexture(gl.TEXTURE_2D, ctx.texAlbedo);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, texFilter);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, texFilter);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, srcCanvas);

  const hasNormals = hasPopulatedNormalCanvas(opts.normalCanvas);
  gl.activeTexture(gl.TEXTURE1);
  gl.bindTexture(gl.TEXTURE_2D, ctx.texNormal);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, texFilter);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, texFilter);
  gl.texImage2D(
    gl.TEXTURE_2D,
    0,
    gl.RGBA,
    gl.RGBA,
    gl.UNSIGNED_BYTE,
    hasNormals && opts.normalCanvas ? opts.normalCanvas : ctx.flatNormalCanvas,
  );

  const mp = getMoodLightingParams(opts.mood);
  gl.uniform2f(ctx.uRes, w, h);
  gl.uniform3f(ctx.uAmbient, mp.ambient[0], mp.ambient[1], mp.ambient[2]);
  gl.uniform3f(ctx.uSunDir, mp.sunDir[0], mp.sunDir[1], mp.sunDir[2]);
  gl.uniform3f(ctx.uSunCol, mp.sunCol[0], mp.sunCol[1], mp.sunCol[2]);
  gl.uniform1f(ctx.uShadowFloor, opts.shadowFloor ?? 0.16);
  gl.uniform1f(ctx.uHasNormals, hasNormals ? 1.0 : 0.0);

  const lightCount = Math.min(MAX_LIGHTS, opts.lights.length);
  const segs = opts.shadowSegments ?? [];
  const segCount = Math.min(MAX_SEGS, segs.length);
  gl.uniform1i(ctx.uLightCount, lightCount);
  gl.uniform1i(ctx.uSegCount, segCount);

  const { lPosArr, lColArr, segArr } = ctx;
  for (let i = 0; i < lightCount; i++) {
    const l = opts.lights[i];
    lPosArr[i * 4] = l.x;
    lPosArr[i * 4 + 1] = l.y;
    lPosArr[i * 4 + 2] = l.z ?? 50;
    lPosArr[i * 4 + 3] = l.radius;
    lColArr[i * 4] = l.color[0];
    lColArr[i * 4 + 1] = l.color[1];
    lColArr[i * 4 + 2] = l.color[2];
    lColArr[i * 4 + 3] = l.intensity;
  }
  gl.uniform4fv(ctx.uLPos, lPosArr);
  gl.uniform4fv(ctx.uLCol, lColArr);

  for (let i = 0; i < segCount; i++) {
    segArr[i * 4] = segs[i][0];
    segArr[i * 4 + 1] = segs[i][1];
    segArr[i * 4 + 2] = segs[i][2];
    segArr[i * 4 + 3] = segs[i][3];
  }
  gl.uniform4fv(ctx.uSegs, segArr);

  gl.viewport(0, 0, glW, glH);
  gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);

  // Composite lit WebGL2 output back onto target Canvas 2D at full physical resolution
  targetCtx.save();
  targetCtx.setTransform(1, 0, 0, 1, 0, 0);
  targetCtx.globalCompositeOperation = "copy";
  targetCtx.imageSmoothingEnabled = !crisp;
  if (!crisp) {
    targetCtx.imageSmoothingQuality = "high";
  }
  targetCtx.drawImage(ctx.canvas, 0, 0, srcCanvas.width, srcCanvas.height);
  targetCtx.restore();

  // Optional additive emissive bloom pass using fast quarter-res downsampled blur
  if (opts.emissiveCanvas) {
    const bw = Math.max(1, Math.round(w * 0.25));
    const bh = Math.max(1, Math.round(h * 0.25));
    const hw = Math.max(1, Math.round(bw * 0.5));
    const hh = Math.max(1, Math.round(bh * 0.5));
    if (ctx.bloomCanvas.width !== bw || ctx.bloomCanvas.height !== bh) {
      ctx.bloomCanvas.width = bw;
      ctx.bloomCanvas.height = bh;
    }
    if (ctx.bloomHalfCanvas.width !== hw || ctx.bloomHalfCanvas.height !== hh) {
      ctx.bloomHalfCanvas.width = hw;
      ctx.bloomHalfCanvas.height = hh;
    }
    const bCtx = ctx.bloomCanvas.getContext("2d");
    const hCtx = ctx.bloomHalfCanvas.getContext("2d");
    if (bCtx && hCtx) {
      bCtx.clearRect(0, 0, bw, bh);
      bCtx.imageSmoothingEnabled = true;
      bCtx.imageSmoothingQuality = "high";
      bCtx.drawImage(opts.emissiveCanvas, 0, 0, bw, bh);

      hCtx.clearRect(0, 0, hw, hh);
      hCtx.imageSmoothingEnabled = true;
      hCtx.imageSmoothingQuality = "high";
      hCtx.drawImage(ctx.bloomCanvas, 0, 0, hw, hh);

      bCtx.clearRect(0, 0, bw, bh);
      bCtx.drawImage(ctx.bloomHalfCanvas, 0, 0, bw, bh);

      targetCtx.save();
      targetCtx.globalCompositeOperation = "screen";
      targetCtx.globalAlpha = 0.78;
      targetCtx.imageSmoothingEnabled = true;
      targetCtx.imageSmoothingQuality = "high";
      targetCtx.drawImage(ctx.bloomCanvas, 0, 0, w, h);
      targetCtx.restore();
    }
  }
  return true;
}
