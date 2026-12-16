import { useCallback, useEffect, useEffectEvent, useMemo, useRef, useState } from "react";
import { color, H, readPalette, W, type Scene } from "./engine";
import { readFeatures, readLayers, type AtlasBase, type CityStyle, type WorldClimate, type WorldSeaLevel, type WorldStyle, type WorldTheme } from "./presets";
import { applySculptOps, type SculptOp } from "./worldSculpt";
import { renderWorld } from "./renderWorld";
import { renderCity } from "./renderCity";
import { renderFloorplan } from "./renderFloorplan";
import { renderDungeon, renderOrbital } from "./renderGenres";
import { getCachedHiResWorld, requestHiResWorld } from "./worldWorkerClient";
import { simulateWorld } from "./worldSim";
import { simulateCity } from "./citySim";
import { simulateFloorplan, type FloorplanStyle } from "./floorplanSim";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough,
  lookAt, multiplyMat4, perspective, projectPoint, type Camera3D, type Vec3,
} from "./atlas3dMath";
import { buildCity3DMesh, buildFloorplan3DMesh, buildOrbital3DMesh, buildWorldGridMesh, smoothTerrainHeights, type MeshBuffer } from "./atlas3dGeometry";

export type Atlas3DPin = {
  id: number;
  name: string;
  x: number; // [0..100]
  y: number; // [0..100]
  selected?: boolean;
};

export type Atlas3DCanvasProps = {
  viewMode: "3d" | "street";
  preset: AtlasBase;
  seed: string;
  style?: string;
  theme?: WorldTheme;
  climate?: WorldClimate;
  seaLevel?: WorldSeaLevel;
  floor?: number;
  layers?: string;
  features?: string;
  sculptOps?: SculptOp[];
  imageUrl?: string;
  pins: Atlas3DPin[];
  onSelectPin: (id: number) => void;
};

const TERRAIN_VS = `#version 300 es
precision highp float;
layout(location = 0) in vec2 aUv;
uniform mat4 uVP;
uniform sampler2D uHeight;
uniform float uExaggeration;
uniform float uIsWorld;
out vec2 vUv;
out vec3 vWorldPos;
out float vHeight;

void main() {
  vUv = aUv;
  float rawH = uIsWorld > 0.5 ? (texture(uHeight, aUv).r * 1.5 - 0.5) : 0.0;
  vHeight = rawH;
  float landH = max(0.0, rawH);
  // Gentle coastal rise + natural majestic mountain relief (zero spiky cliffs or warping)
  float coastalEase = smoothstep(0.0, 0.055, landH);
  float y = uIsWorld > 0.5 ? coastalEase * pow(landH, 1.12) * 0.135 * uExaggeration : 0.0;
  vec3 pos = vec3((aUv.x - 0.5) * 2.0, y, (aUv.y - 0.5) * 1.25);
  vWorldPos = pos;
  gl_Position = uVP * vec4(pos, 1.0);
}`;

const TERRAIN_FS = `#version 300 es
precision highp float;
in vec2 vUv;
in vec3 vWorldPos;
in float vHeight;
uniform sampler2D uAlbedo;
uniform sampler2D uHeight;
uniform vec3 uSunDir;
uniform vec3 uCamPos;
uniform float uExaggeration;
uniform float uHaze;
uniform float uIsWorld;
uniform vec3 uFogCol;
out vec4 outColor;

void main() {
  vec3 albedo = texture(uAlbedo, vUv).rgb;
  vec3 sunDir = normalize(uSunDir);
  vec3 viewDir = normalize(uCamPos - vWorldPos);

  vec3 col = albedo;
  float alpha = 1.0;

  if (uIsWorld > 0.5) {
    // Smooth wider-kernel Sobel normal from smoothed 960x600 heightfield
    vec2 texel = vec2(2.5 / 960.0, 2.5 / 600.0);
    float hL = max(0.0, texture(uHeight, vUv - vec2(texel.x, 0.0)).r * 1.5 - 0.5);
    float hR = max(0.0, texture(uHeight, vUv + vec2(texel.x, 0.0)).r * 1.5 - 0.5);
    float hD = max(0.0, texture(uHeight, vUv - vec2(0.0, texel.y)).r * 1.5 - 0.5);
    float hU = max(0.0, texture(uHeight, vUv + vec2(0.0, texel.y)).r * 1.5 - 0.5);
    float scale = 7.5 * uExaggeration;
    vec3 n = normalize(vec3((hL - hR) * scale, 1.0, (hD - hU) * scale));

    float ndotl = max(0.0, dot(n, sunDir));
    if (vHeight <= 0.002) {
      // Deep ocean with subtle golden sun glint & seamless outer fade
      vec3 halfVec = normalize(sunDir + viewDir);
      float spec = pow(max(0.0, dot(vec3(0.0, 1.0, 0.0), halfVec)), 48.0) * 0.22;
      col = mix(albedo, uFogCol, 0.36) + vec3(0.90, 0.62, 0.42) * spec;
      float edgeX = smoothstep(0.0, 0.12, vUv.x) * smoothstep(1.0, 0.88, vUv.x);
      float edgeY = smoothstep(0.0, 0.12, vUv.y) * smoothstep(1.0, 0.88, vUv.y);
      alpha = edgeX * edgeY;
    } else {
      // Blend crisp rocky scree on steeper slopes so mountain flanks never look texture-smeared
      float slope = clamp(1.0 - n.y, 0.0, 1.0);
      vec3 rockCol = mix(vec3(0.46, 0.42, 0.38), vec3(0.84, 0.83, 0.81), smoothstep(0.48, 0.72, vHeight));
      vec3 surfCol = mix(albedo, rockCol, smoothstep(0.18, 0.55, slope) * 0.48);
      float shade = 0.58 + ndotl * 0.56;
      vec3 warmRim = vec3(0.94, 0.62, 0.42) * ndotl * 0.10;
      col = surfCol * shade + warmRim;
    }
  } else {
    float ndotl = max(0.0, dot(vec3(0.0, 1.0, 0.0), sunDir));
    col = albedo * (0.74 + ndotl * 0.32);
  }

  float dist = length(uCamPos - vWorldPos);
  float fog = clamp((dist - 1.65) * 0.34 * uHaze, 0.0, 0.52);
  col = mix(col, uFogCol, fog);
  outColor = vec4(col, alpha);
}`;

const ARCH_VS = `#version 300 es
precision highp float;
layout(location = 0) in vec3 aPos;
layout(location = 1) in vec3 aNorm;
layout(location = 2) in vec3 aCol;
layout(location = 3) in float aMat;
uniform mat4 uVP;
out vec3 vWorldPos;
out vec3 vNorm;
out vec3 vCol;
out float vMat;

void main() {
  vWorldPos = aPos;
  vNorm = aNorm;
  vCol = aCol;
  vMat = aMat;
  gl_Position = uVP * vec4(aPos, 1.0);
}`;

const ARCH_FS = `#version 300 es
precision highp float;
in vec3 vWorldPos;
in vec3 vNorm;
in vec3 vCol;
in float vMat;
uniform vec3 uSunDir;
uniform vec3 uCamPos;
uniform float uHaze;
uniform vec3 uFogCol;
uniform float uIsOrbital;
out vec4 outColor;

void main() {
  vec3 n = normalize(vNorm);
  vec3 sun = uIsOrbital > 0.5 ? normalize(vec3(0.0, 0.04, 0.0) - vWorldPos) : normalize(uSunDir);
  float ndotl = max(0.0, dot(n, sun));
  float hemi = 0.5 + 0.5 * n.y;
  float ao = uIsOrbital > 0.5 ? 1.0 : mix(0.76, 1.0, smoothstep(0.0, 0.022, vWorldPos.y));

  vec3 baseCol = vCol;
  vec3 emissive = vec3(0.0);
  int mat = int(vMat + 0.5);

  if (mat == 5) {
    // Self-luminous 3D star core / solar corona
    outColor = vec4(baseCol, 1.0);
    return;
  }

  if (mat == 1) {
    // Procedural stone masonry courses on walls, keeps & cathedrals
    float courseY = fract(vWorldPos.y * 140.0);
    float rowIdx = floor(vWorldPos.y * 140.0);
    float horiz = abs(n.x) > abs(n.z) ? vWorldPos.z : vWorldPos.x;
    float jointX = fract(horiz * 72.0 + mod(rowIdx, 2.0) * 0.5);
    float mortar = (courseY < 0.11 || jointX < 0.07) ? 0.84 : 1.0;
    float blockVar = 0.94 + 0.10 * fract(sin(floor(horiz * 72.0) * 12.9898 + rowIdx * 78.233) * 43758.5453);
    baseCol *= mortar * blockVar;
  } else if (mat == 2 && abs(n.y) < 0.45) {
    // Medieval timber-framed plaster walls + warm candlelit / recessed architectural windows
    float horiz = abs(n.x) > abs(n.z) ? vWorldPos.z : vWorldPos.x;
    float wx = fract(horiz * 88.0);
    float wy = fract(vWorldPos.y * 74.0);
    // Dark oak timber beams (vertical posts & horizontal sill beam)
    bool isBeam = (wx < 0.08 || wx > 0.92 || wy < 0.09);
    if (isBeam) {
      baseCol = vec3(0.24, 0.17, 0.13);
    } else if (wx > 0.30 && wx < 0.70 && wy > 0.30 && wy < 0.76 && vWorldPos.y > 0.008) {
      // Recessed windowpane with subtle warm interior hearth glow on ~55% of panes
      float cellHash = fract(sin(floor(horiz * 88.0) * 91.7 + floor(vWorldPos.y * 74.0) * 37.3) * 43758.5453);
      if (cellHash > 0.42) {
        baseCol = vec3(0.88, 0.62, 0.34);
        emissive = vec3(0.38, 0.22, 0.08);
      } else {
        baseCol = vec3(0.16, 0.18, 0.22);
      }
    }
  } else if (mat == 3) {
    // Shingled tile roof rows
    float row = fract(vWorldPos.y * 190.0);
    float shadeTile = row < 0.18 ? 0.80 : 1.0;
    baseCol *= shadeTile;
  }

  vec3 lit = baseCol * (0.38 + hemi * 0.22 + ndotl * 0.62) * ao + emissive;
  lit += vec3(0.92, 0.58, 0.36) * ndotl * 0.09;

  float dist = length(uCamPos - vWorldPos);
  float fog = clamp((dist - 1.50) * 0.34 * uHaze, 0.0, 0.52);
  vec3 col = mix(lit, uFogCol, fog);
  outColor = vec4(col, 1.0);
}`;

function compileShader(gl: WebGL2RenderingContext, type: number, src: string): WebGLShader | null {
  const s = gl.createShader(type);
  if (!s) return null;
  gl.shaderSource(s, src);
  gl.compileShader(s);
  if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) {
    gl.deleteShader(s);
    return null;
  }
  return s;
}

function linkProgram(gl: WebGL2RenderingContext, vsSrc: string, fsSrc: string): WebGLProgram | null {
  const vs = compileShader(gl, gl.VERTEX_SHADER, vsSrc);
  const fs = compileShader(gl, gl.FRAGMENT_SHADER, fsSrc);
  if (!vs || !fs) return null;
  const prog = gl.createProgram();
  if (!prog) return null;
  gl.attachShader(prog, vs);
  gl.attachShader(prog, fs);
  gl.linkProgram(prog);
  gl.deleteShader(vs);
  gl.deleteShader(fs);
  if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
    gl.deleteProgram(prog);
    return null;
  }
  return prog;
}

export default function Atlas3DCanvas({
  viewMode, preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl, pins, onSelectPin,
}: Atlas3DCanvasProps) {
  const glCanvasRef = useRef<HTMLCanvasElement>(null);
  const hudCanvasRef = useRef<HTMLCanvasElement>(null);
  const containerRef = useRef<HTMLDivElement>(null);

  const [exaggeration, setExaggeration] = useState(1.1);
  const [sunElevation, setSunElevation] = useState(32); // degrees
  const [haze, setHaze] = useState(0.35);
  const [controlsOpen, setControlsOpen] = useState(false);
  const [flythroughKey, setFlythroughKey] = useState<string | null>(null);
  const currentFlyKey = `${viewMode}:${preset}`;
  const flythroughActive = flythroughKey === currentFlyKey;
  const setFlythroughActive = (next: boolean) => setFlythroughKey(next ? currentFlyKey : null);
  const [webglError, setWebglError] = useState(false);
  const [hudAngles, setHudAngles] = useState({ pitch: 44, yaw: 318 });

  const camRef = useRef<Camera3D>(createDefaultCamera(viewMode, preset));
  const targetCamRef = useRef<Camera3D>(createDefaultCamera(viewMode, preset));
  const dragRef = useRef<{ mode: "orbit" | "pan"; x: number; y: number } | null>(null);
  const flyStartRef = useRef<number>(0);
  const projectedPinsRef = useRef<Array<{ id: number; x: number; y: number; r: number }>>([]);
  const heightFieldRef = useRef<{ cols: number; rows: number; heights: Float32Array } | null>(null);

  // Smoothly transition camera whenever viewMode (3D <-> Street) or preset changes
  useEffect(() => {
    targetCamRef.current = createDefaultCamera(viewMode, preset);
  }, [viewMode, preset]);

  // Sample terrain elevation at normalized percent [0..100] for 3D pin anchoring
  const samplePinY = useCallback((px: number, py: number): number => {
    if (preset === "world" && heightFieldRef.current) {
      const hf = heightFieldRef.current;
      const col = Math.min(hf.cols - 1, Math.max(0, Math.round((px / 100) * (hf.cols - 1))));
      const row = Math.min(hf.rows - 1, Math.max(0, Math.round((py / 100) * (hf.rows - 1))));
      const h = Math.max(0, hf.heights[row * hf.cols + col] ?? 0);
      const coastalEase = Math.min(1, h / 0.055);
      return coastalEase * Math.pow(h, 1.12) * 0.135 * exaggeration;
    }
    if (preset === "city") return 0.045 * exaggeration * 0.65;
    if (preset === "floorplan") return 0.06 * exaggeration * 0.65;
    return 0.01;
  }, [preset, exaggeration]);

  // Build deterministic 3D mesh for City, Floorplan, or Solar System Orrery
  const archMesh = useMemo<MeshBuffer | null>(() => {
    if (preset === "city") {
      const sim = simulateCity(seed, (style || "walled") as CityStyle, false);
      return buildCity3DMesh(sim, exaggeration * 0.88);
    }
    if (preset === "floorplan") {
      const layout = simulateFloorplan(seed, (style || "tavern") as FloorplanStyle, floor ?? 0);
      return buildFloorplan3DMesh(layout, exaggeration * 0.90);
    }
    if (preset === "orbital") {
      return buildOrbital3DMesh(seed, exaggeration * 0.95);
    }
    return null;
  }, [preset, seed, style, floor, exaggeration]);

  // WebGL2 resource refs
  const glStateRef = useRef<{
    gl: WebGL2RenderingContext;
    terrainProg: WebGLProgram;
    archProg: WebGLProgram;
    terrainVao: WebGLVertexArrayObject;
    terrainIndexCount: number;
    archVao: WebGLVertexArrayObject;
    archVbo: WebGLBuffer;
    archVertexCount: number;
    albedoTex: WebGLTexture;
    heightTex: WebGLTexture;
  } | null>(null);

  // Initialize WebGL2 context & programs once
  useEffect(() => {
    const canvas = glCanvasRef.current;
    if (!canvas) return;
    const gl = canvas.getContext("webgl2", { antialias: true, alpha: false, preserveDrawingBuffer: true });
    if (!gl) {
      setWebglError(true);
      return;
    }

    const terrainProg = linkProgram(gl, TERRAIN_VS, TERRAIN_FS);
    const archProg = linkProgram(gl, ARCH_VS, ARCH_FS);
    if (!terrainProg || !archProg) {
      setWebglError(true);
      return;
    }

    // Build terrain grid VAO
    const grid = buildWorldGridMesh(240, 150);
    const terrainVao = gl.createVertexArray()!;
    gl.bindVertexArray(terrainVao);
    const uvVbo = gl.createBuffer()!;
    gl.bindBuffer(gl.ARRAY_BUFFER, uvVbo);
    gl.bufferData(gl.ARRAY_BUFFER, grid.uvs, gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
    const idxBuf = gl.createBuffer()!;
    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, idxBuf);
    gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, grid.indices, gl.STATIC_DRAW);

    // Build architectural mesh VAO (stride = 10 floats: pos3, norm3, col3, mat1)
    const archVao = gl.createVertexArray()!;
    gl.bindVertexArray(archVao);
    const archVbo = gl.createBuffer()!;
    gl.bindBuffer(gl.ARRAY_BUFFER, archVbo);
    const stride = 10 * 4;
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 3, gl.FLOAT, false, stride, 0);
    gl.enableVertexAttribArray(1);
    gl.vertexAttribPointer(1, 3, gl.FLOAT, false, stride, 3 * 4);
    gl.enableVertexAttribArray(2);
    gl.vertexAttribPointer(2, 3, gl.FLOAT, false, stride, 6 * 4);
    gl.enableVertexAttribArray(3);
    gl.vertexAttribPointer(3, 1, gl.FLOAT, false, stride, 9 * 4);
    gl.bindVertexArray(null);

    const makeTex = () => {
      const tex = gl.createTexture()!;
      gl.bindTexture(gl.TEXTURE_2D, tex);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
      return tex;
    };

    const albedoTex = makeTex();
    const heightTex = makeTex();
    // Initialize 1x1 fallback textures
    const px = new Uint8Array([32, 42, 52, 255]);
    gl.bindTexture(gl.TEXTURE_2D, albedoTex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, px);
    gl.bindTexture(gl.TEXTURE_2D, heightTex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([85, 85, 85, 255]));

    glStateRef.current = {
      gl,
      terrainProg,
      archProg,
      terrainVao,
      terrainIndexCount: grid.indexCount,
      archVao,
      archVbo,
      archVertexCount: 0,
      albedoTex,
      heightTex,
    };

    return () => {
      gl.deleteProgram(terrainProg);
      gl.deleteProgram(archProg);
      gl.deleteVertexArray(terrainVao);
      gl.deleteVertexArray(archVao);
      gl.deleteBuffer(uvVbo);
      gl.deleteBuffer(idxBuf);
      gl.deleteBuffer(archVbo);
      gl.deleteTexture(albedoTex);
      gl.deleteTexture(heightTex);
      glStateRef.current = null;
    };
  }, []);

  // Upload architectural mesh whenever city/floorplan/exaggeration changes
  useEffect(() => {
    const st = glStateRef.current;
    if (!st) return;
    const { gl, archVbo } = st;
    if (archMesh && archMesh.vertexCount > 0) {
      gl.bindBuffer(gl.ARRAY_BUFFER, archVbo);
      gl.bufferData(gl.ARRAY_BUFFER, archMesh.data, gl.STATIC_DRAW);
      st.archVertexCount = archMesh.vertexCount;
    } else {
      st.archVertexCount = 0;
    }
  }, [archMesh]);

  // Render the 2D offscreen map texture + heightmap texture for WebGL2
  useEffect(() => {
    const st = glStateRef.current;
    const hostCanvas = glCanvasRef.current;
    if (!st || !hostCanvas) return;

    let cancelled = false;
    const uploadTextures = () => {
      if (cancelled || !glStateRef.current) return;
      const { gl, albedoTex, heightTex } = glStateRef.current;

      const off = document.createElement("canvas");
      off.width = W;
      off.height = H;
      const ctx = off.getContext("2d");
      const sampler = document.createElement("canvas").getContext("2d", { willReadFrequently: true });
      if (!ctx || !sampler) return;

      const palette = readPalette(sampler, hostCanvas);
      const scene: Scene = {
        ctx,
        palette,
        seed,
        style,
        theme,
        climate,
        seaLevel,
        floor: floor ?? 0,
        layers: readLayers(layers, preset),
        features: readFeatures(features),
        sculptOps,
        preview: false,
        // Skip flat 2D mountain sticker icons on 3D World terrain so pure 3D sculpted relief shines cleanly
        interactive: preset === "world",
      };

      ctx.fillStyle = color(palette.ground);
      ctx.fillRect(0, 0, W, H);

      if (preset === "world") {
        const ws = (style || "continents") as WorldStyle;
        const wc = (climate || "temperate") as WorldClimate;
        const wsl = (seaLevel || "balanced") as WorldSeaLevel;
        const cached = getCachedHiResWorld(seed, ws, wc, wsl);
        renderWorld(scene, cached);

        const baseSim = cached ?? simulateWorld(seed, ws, 320, 200, W, H, wc, wsl);
        const finalSim = sculptOps?.length ? applySculptOps(baseSim, sculptOps) : baseSim;
        const smoothed = smoothTerrainHeights(finalSim.heights, finalSim.cols, finalSim.rows, 6);
        heightFieldRef.current = { cols: finalSim.cols, rows: finalSim.rows, heights: smoothed };

        const hBytes = new Uint8Array(finalSim.cols * finalSim.rows * 4);
        for (let i = 0; i < smoothed.length; i++) {
          const norm = Math.max(0, Math.min(1, (smoothed[i] + 0.5) / 1.5));
          const b = Math.round(norm * 255);
          hBytes[i * 4] = b;
          hBytes[i * 4 + 1] = b;
          hBytes[i * 4 + 2] = b;
          hBytes[i * 4 + 3] = 255;
        }
        gl.bindTexture(gl.TEXTURE_2D, heightTex);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, finalSim.cols, finalSim.rows, 0, gl.RGBA, gl.UNSIGNED_BYTE, hBytes);
      } else if (preset === "city") {
        heightFieldRef.current = null;
        renderCity(scene);
      } else if (preset === "floorplan") {
        heightFieldRef.current = null;
        renderFloorplan(scene);
      } else if (preset === "dungeon") {
        heightFieldRef.current = null;
        renderDungeon(scene);
      } else if (preset === "orbital") {
        heightFieldRef.current = null;
        renderOrbital(scene);
      } else if (preset === "image" && imageUrl) {
        heightFieldRef.current = null;
        const img = new Image();
        img.crossOrigin = "anonymous";
        img.onload = () => {
          if (cancelled || !glStateRef.current) return;
          ctx.drawImage(img, 0, 0, W, H);
          gl.bindTexture(gl.TEXTURE_2D, albedoTex);
          gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, off);
        };
        img.src = imageUrl;
      }

      gl.bindTexture(gl.TEXTURE_2D, albedoTex);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, off);
    };

    uploadTextures();
    if (preset === "world") {
      const ws = (style || "continents") as WorldStyle;
      const wc = (climate || "temperate") as WorldClimate;
      const wsl = (seaLevel || "balanced") as WorldSeaLevel;
      if (!getCachedHiResWorld(seed, ws, wc, wsl)) {
        void requestHiResWorld(seed, ws, wc, wsl).then((sim) => {
          if (!cancelled && sim) uploadTextures();
        });
      }
    }

    return () => { cancelled = true; };
  }, [preset, seed, style, theme, climate, seaLevel, floor, layers, features, sculptOps, imageUrl]);

  // Main render loop (smooth camera damping + flythrough + WebGL2 + 2D pin HUD)
  const renderFrame = useEffectEvent(() => {
    const st = glStateRef.current;
    const glCanvas = glCanvasRef.current;
    const hudCanvas = hudCanvasRef.current;
    if (!st || !glCanvas || !hudCanvas) return;

    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const cw = Math.max(1, Math.round(glCanvas.clientWidth * dpr));
    const ch = Math.max(1, Math.round(glCanvas.clientHeight * dpr));
    if (glCanvas.width !== cw || glCanvas.height !== ch) {
      glCanvas.width = cw;
      glCanvas.height = ch;
      hudCanvas.width = cw;
      hudCanvas.height = ch;
    }

    // Update flythrough or damped orbit camera
    if (flythroughActive && pins.length >= 2) {
      const elapsed = (performance.now() - flyStartRef.current) / 1000;
      const duration = Math.max(6, pins.length * 3.5);
      const progress = (elapsed % duration) / duration;
      const waypoints = pins.map((p) => ({
        pos: atlasPercentToWorld(p.x, p.y, samplePinY(p.x, p.y)),
        label: p.name,
      }));
      const flyCam = interpolateFlythrough(waypoints, progress, viewMode === "street");
      if (flyCam) targetCamRef.current = flyCam;
    }

    const cam = camRef.current;
    const tgt = targetCamRef.current;
    const damp = 0.14;
    cam.target[0] += (tgt.target[0] - cam.target[0]) * damp;
    cam.target[1] += (tgt.target[1] - cam.target[1]) * damp;
    cam.target[2] += (tgt.target[2] - cam.target[2]) * damp;
    cam.yaw += (tgt.yaw - cam.yaw) * damp;
    cam.pitch += (tgt.pitch - cam.pitch) * damp;
    cam.distance += (tgt.distance - cam.distance) * damp;
    cam.fov += (tgt.fov - cam.fov) * damp;

    const eye = cameraPosition(cam);
    // Keep camera smoothly above terrain/buildings in 3D and Street views (never clip inside a mountain)
    if (preset === "world") {
      const eyeU = (eye[0] / 2.0 + 0.5) * 100;
      const eyeV = (eye[2] / 1.25 + 0.5) * 100;
      const groundY = samplePinY(eyeU, eyeV);
      if (eye[1] < groundY + 0.09) eye[1] = groundY + 0.09;
    } else if (eye[1] < 0.04) {
      eye[1] = 0.04;
    }
    const proj = perspective(cam.fov, cw / ch, 0.02, 18.0);
    const view = lookAt(eye, cam.target);
    const vp = multiplyMat4(proj, view);

    const sunRad = (sunElevation * Math.PI) / 180;
    const sunDir: Vec3 = [Math.cos(sunRad) * 0.78, Math.sin(sunRad), -Math.cos(sunRad) * 0.62];
    const isWorld = preset === "world";
    const isOrbital = preset === "orbital";
    const fogCol: Vec3 = isOrbital ? [0.035, 0.042, 0.068] : isWorld ? [0.075, 0.115, 0.155] : [0.095, 0.085, 0.082];

    const { gl } = st;
    gl.viewport(0, 0, cw, ch);
    gl.clearColor(fogCol[0], fogCol[1], fogCol[2], 1.0);
    gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    gl.enable(gl.DEPTH_TEST);
    gl.enable(gl.BLEND);
    gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);

    // Pass 1: Terrain / Ground plane (skipped for 3D Solar System so planets float freely in cosmos!)
    if (!isOrbital) {
      gl.useProgram(st.terrainProg);
      gl.bindVertexArray(st.terrainVao);
      gl.uniformMatrix4fv(gl.getUniformLocation(st.terrainProg, "uVP"), false, vp);
      gl.uniform3fv(gl.getUniformLocation(st.terrainProg, "uSunDir"), sunDir);
      gl.uniform3fv(gl.getUniformLocation(st.terrainProg, "uCamPos"), eye);
      gl.uniform3fv(gl.getUniformLocation(st.terrainProg, "uFogCol"), fogCol);
      gl.uniform1f(gl.getUniformLocation(st.terrainProg, "uExaggeration"), exaggeration);
      gl.uniform1f(gl.getUniformLocation(st.terrainProg, "uHaze"), haze);
      gl.uniform1f(gl.getUniformLocation(st.terrainProg, "uIsWorld"), isWorld ? 1.0 : 0.0);

      gl.activeTexture(gl.TEXTURE0);
      gl.bindTexture(gl.TEXTURE_2D, st.albedoTex);
      gl.uniform1i(gl.getUniformLocation(st.terrainProg, "uAlbedo"), 0);
      gl.activeTexture(gl.TEXTURE1);
      gl.bindTexture(gl.TEXTURE_2D, st.heightTex);
      gl.uniform1i(gl.getUniformLocation(st.terrainProg, "uHeight"), 1);

      gl.drawElements(gl.TRIANGLES, st.terrainIndexCount, gl.UNSIGNED_INT, 0);
    }

    // Pass 2: Extruded 3D City / Floorplan Architecture / Solar System Orrery
    if (st.archVertexCount > 0) {
      gl.useProgram(st.archProg);
      gl.bindVertexArray(st.archVao);
      gl.uniformMatrix4fv(gl.getUniformLocation(st.archProg, "uVP"), false, vp);
      gl.uniform3fv(gl.getUniformLocation(st.archProg, "uSunDir"), sunDir);
      gl.uniform3fv(gl.getUniformLocation(st.archProg, "uCamPos"), eye);
      gl.uniform3fv(gl.getUniformLocation(st.archProg, "uFogCol"), fogCol);
      gl.uniform1f(gl.getUniformLocation(st.archProg, "uHaze"), isOrbital ? haze * 0.25 : haze);
      gl.uniform1f(gl.getUniformLocation(st.archProg, "uIsOrbital"), isOrbital ? 1.0 : 0.0);
      gl.drawArrays(gl.TRIANGLES, 0, st.archVertexCount);
    }
    gl.bindVertexArray(null);

    // Pass 3: Aligned 2D HUD Canvas for 3D Story Journey Arc & Floating Serif Pins
    const hctx = hudCanvas.getContext("2d");
    if (hctx) {
      hctx.clearRect(0, 0, cw, ch);

      // Subtle warm golden-hour horizon glow (or starfield + central star corona for Solar System!)
      if (isOrbital) {
        const starProj = projectPoint([0, 0.04, 0], vp, cw, ch);
        if (starProj.visible) {
          const corona = hctx.createRadialGradient(starProj.x, starProj.y, 4 * dpr, starProj.x, starProj.y, 130 * dpr);
          corona.addColorStop(0, "rgba(255, 240, 200, 0.36)");
          corona.addColorStop(0.35, "rgba(232, 146, 78, 0.16)");
          corona.addColorStop(1, "rgba(0, 0, 0, 0)");
          hctx.fillStyle = corona;
          hctx.fillRect(0, 0, cw, ch);
        }
        // Subtle parallax cosmic starfield dots
        hctx.fillStyle = "rgba(243, 232, 220, 0.32)";
        for (let sIdx = 0; sIdx < 95; sIdx++) {
          const sx = (((Math.sin(sIdx * 127.1) * 43758.5453) % 1 + 1) % 1) * cw;
          const sy = (((Math.sin(sIdx * 311.7) * 43758.5453) % 1 + 1) % 1) * ch;
          const sr = (sIdx % 3 === 0 ? 1.5 : 0.9) * dpr;
          hctx.fillRect(sx, sy, sr, sr);
        }
      } else {
        const glow = hctx.createRadialGradient(cw * 0.78, ch * 0.14, 10, cw * 0.78, ch * 0.14, cw * 0.48);
        glow.addColorStop(0, "rgba(226, 138, 86, 0.16)");
        glow.addColorStop(0.5, "rgba(184, 92, 58, 0.05)");
        glow.addColorStop(1, "rgba(0, 0, 0, 0)");
        hctx.fillStyle = glow;
        hctx.fillRect(0, 0, cw, ch);
      }

      // Elevated 3D chapter journey route ribbon connecting pins
      if (pins.length >= 2) {
        hctx.save();
        hctx.strokeStyle = "rgba(205, 138, 110, 0.88)";
        hctx.lineWidth = 2.4 * dpr;
        hctx.setLineDash([8 * dpr, 6 * dpr]);
        hctx.beginPath();
        let started = false;
        for (let s = 0; s < pins.length - 1; s++) {
          const a = pins[s];
          const b = pins[s + 1];
          for (let step = 0; step <= 18; step++) {
            const f = step / 18;
            const px = a.x + (b.x - a.x) * f;
            const py = a.y + (b.y - a.y) * f;
            const elev = samplePinY(px, py) + 0.04 + Math.sin(f * Math.PI) * 0.11;
            const p3 = atlasPercentToWorld(px, py, elev);
            const projPt = projectPoint(p3, vp, cw, ch);
            if (!projPt.visible) { started = false; continue; }
            if (!started) { hctx.moveTo(projPt.x, projPt.y); started = true; }
            else hctx.lineTo(projPt.x, projPt.y);
          }
        }
        hctx.stroke();
        hctx.restore();
      }

      // Floating 3D pins with vertical copper anchor stems
      const hitList: Array<{ id: number; x: number; y: number; r: number }> = [];
      for (const pin of pins) {
        const baseY = samplePinY(pin.x, pin.y);
        const baseP = projectPoint(atlasPercentToWorld(pin.x, pin.y, baseY), vp, cw, ch);
        const headP = projectPoint(atlasPercentToWorld(pin.x, pin.y, baseY + 0.13), vp, cw, ch);
        if (!headP.visible) continue;

        if (baseP.visible) {
          hctx.strokeStyle = "rgba(243, 232, 220, 0.65)";
          hctx.lineWidth = 1.5 * dpr;
          hctx.beginPath();
          hctx.moveTo(baseP.x, baseP.y);
          hctx.lineTo(headP.x, headP.y);
          hctx.stroke();
        }

        const radius = (pin.selected ? 8 : 6.5) * dpr;
        hctx.fillStyle = pin.selected ? "#cd8a6e" : "#b85c3a";
        hctx.strokeStyle = "#f3e8dc";
        hctx.lineWidth = 2 * dpr;
        hctx.beginPath();
        hctx.arc(headP.x, headP.y, radius, 0, Math.PI * 2);
        hctx.fill();
        hctx.stroke();

        // Serif label pill
        hctx.font = `600 ${Math.round(13.5 * dpr)}px "Cormorant Garamond", Georgia, serif`;
        const tw = hctx.measureText(pin.name).width;
        const padX = 10 * dpr;
        const pillH = 22 * dpr;
        const pillY = headP.y - radius - pillH - 6 * dpr;
        hctx.fillStyle = "rgba(29, 21, 17, 0.88)";
        hctx.strokeStyle = pin.selected ? "rgba(205, 138, 110, 0.78)" : "rgba(196, 162, 128, 0.34)";
        hctx.lineWidth = 1 * dpr;
        hctx.beginPath();
        hctx.roundRect(headP.x - tw / 2 - padX, pillY, tw + padX * 2, pillH, 6 * dpr);
        hctx.fill();
        hctx.stroke();
        hctx.fillStyle = "#f3e8dc";
        hctx.textAlign = "center";
        hctx.textBaseline = "middle";
        hctx.fillText(pin.name, headP.x, pillY + pillH / 2);

        hitList.push({ id: pin.id, x: headP.x / dpr, y: headP.y / dpr, r: 22 });
      }
      projectedPinsRef.current = hitList;
    }
  });

  // Continuous animation loop + throttled HUD angle display
  useEffect(() => {
    let raf = 0;
    let tick = 0;
    const loop = () => {
      renderFrame();
      tick++;
      if (tick % 12 === 0) {
        const p = Math.round((camRef.current.pitch * 180) / Math.PI);
        const y = ((Math.round((camRef.current.yaw * 180) / Math.PI) % 360) + 360) % 360;
        setHudAngles((prev) => (prev.pitch === p && prev.yaw === y ? prev : { pitch: p, yaw: y }));
      }
      raf = requestAnimationFrame(loop);
    };
    raf = requestAnimationFrame(loop);
    return () => cancelAnimationFrame(raf);
  }, []);

  // Pointer orbit / pan / zoom & keyboard Street walk
  const onPointerDown = (e: React.PointerEvent<HTMLDivElement>) => {
    const rect = e.currentTarget.getBoundingClientRect();
    const lx = e.clientX - rect.left;
    const ly = e.clientY - rect.top;
    // Check pin hit first
    const hit = projectedPinsRef.current.find((p) => Math.hypot(p.x - lx, p.y - ly) <= p.r);
    if (hit) {
      onSelectPin(hit.id);
      return;
    }
    setFlythroughActive(false);
    e.currentTarget.setPointerCapture(e.pointerId);
    dragRef.current = { mode: e.button === 2 || e.shiftKey ? "pan" : "orbit", x: e.clientX, y: e.clientY };
  };

  const onPointerMove = (e: React.PointerEvent<HTMLDivElement>) => {
    if (!dragRef.current) return;
    const dx = e.clientX - dragRef.current.x;
    const dy = e.clientY - dragRef.current.y;
    dragRef.current.x = e.clientX;
    dragRef.current.y = e.clientY;

    const tgt = targetCamRef.current;
    if (dragRef.current.mode === "orbit") {
      tgt.yaw -= dx * 0.0065;
      const minPitch = viewMode === "street" ? 0.06 : 0.22;
      const maxPitch = viewMode === "street" ? 0.55 : 1.42;
      tgt.pitch = Math.max(minPitch, Math.min(maxPitch, tgt.pitch + dy * 0.0055));
    } else {
      const panScale = tgt.distance * 0.0014;
      const cosY = Math.cos(tgt.yaw);
      const sinY = Math.sin(tgt.yaw);
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - (dx * cosY + dy * sinY) * panScale));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + (dx * sinY - dy * cosY) * panScale));
    }
  };

  const onPointerUp = (e: React.PointerEvent<HTMLDivElement>) => {
    if (dragRef.current) {
      try { e.currentTarget.releasePointerCapture(e.pointerId); } catch { /* noop */ }
      dragRef.current = null;
    }
  };

  const onWheel = (e: React.WheelEvent<HTMLDivElement>) => {
    e.preventDefault();
    setFlythroughActive(false);
    const tgt = targetCamRef.current;
    const minDist = viewMode === "street" ? 0.14 : 0.65;
    const maxDist = viewMode === "street" ? 0.95 : 3.4;
    tgt.distance = Math.max(minDist, Math.min(maxDist, tgt.distance * (1 + Math.sign(e.deltaY) * 0.10)));
  };

  const onKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
    const step = viewMode === "street" ? 0.045 : 0.08;
    const tgt = targetCamRef.current;
    const fwdX = -Math.sin(tgt.yaw);
    const fwdZ = -Math.cos(tgt.yaw);
    const rightX = Math.cos(tgt.yaw);
    const rightZ = -Math.sin(tgt.yaw);
    if (e.key === "ArrowUp" || e.key === "w" || e.key === "W") {
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] + fwdX * step));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + fwdZ * step));
    } else if (e.key === "ArrowDown" || e.key === "s" || e.key === "S") {
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - fwdX * step));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] - fwdZ * step));
    } else if (e.key === "ArrowRight" || e.key === "d" || e.key === "D") {
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] + rightX * step));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] + rightZ * step));
    } else if (e.key === "ArrowLeft" || e.key === "a" || e.key === "A") {
      tgt.target[0] = Math.max(-0.95, Math.min(0.95, tgt.target[0] - rightX * step));
      tgt.target[2] = Math.max(-0.62, Math.min(0.62, tgt.target[2] - rightZ * step));
    }
  };

  if (webglError) {
    return (
      <div className="atlas-3d-fallback">
        <p>3D WebGL2 view is unavailable in this browser context.</p>
      </div>
    );
  }

  return (
    <div
      ref={containerRef}
      className="atlas-3d-viewport"
      tabIndex={0}
      aria-label={viewMode === "street" ? "Street 3D map view" : "3D map view"}
      onPointerDown={onPointerDown}
      onPointerMove={onPointerMove}
      onPointerUp={onPointerUp}
      onPointerCancel={onPointerUp}
      onWheel={onWheel}
      onKeyDown={onKeyDown}
      onContextMenu={(e) => e.preventDefault()}
    >
      <canvas ref={glCanvasRef} className="atlas-3d-gl" />
      <canvas ref={hudCanvasRef} className="atlas-3d-hud" />

      <div className="atlas-3d-bottom-left">
        <strong>{viewMode === "street" ? "Street" : "3D"}</strong>
        <span>Pitch {hudAngles.pitch}°</span>
        <span>Azimuth {hudAngles.yaw}°</span>
      </div>

      <div className="atlas-3d-bottom-right">
        {pins.length >= 2 ? (
          <button
            type="button"
            className={`btn sm${flythroughActive ? " pri" : ""}`}
            aria-pressed={flythroughActive}
            onClick={(e) => {
              e.stopPropagation();
              if (!flythroughActive) flyStartRef.current = performance.now();
              setFlythroughActive(!flythroughActive);
            }}
          >
            {flythroughActive ? "Stop Flythrough" : "Flythrough"}
          </button>
        ) : null}
        <button
          type="button"
          className={`btn sm${controlsOpen ? " pri" : ""}`}
          aria-pressed={controlsOpen}
          onClick={(e) => {
            e.stopPropagation();
            setControlsOpen(!controlsOpen);
          }}
        >
          Lighting
        </button>
        <button
          type="button"
          className="btn sm"
          onClick={(e) => {
            e.stopPropagation();
            setFlythroughActive(false);
            targetCamRef.current = createDefaultCamera(viewMode, preset);
          }}
        >
          Reset
        </button>
      </div>

      {controlsOpen ? (
        <div
          className="atlas-3d-popover"
          role="dialog"
          aria-label="3D Camera and Lighting"
          onPointerDown={(e) => e.stopPropagation()}
        >
          <label className="atlas-3d-slider">
            <span>{preset === "world" ? "Vertical Relief" : "Extrusion Height"}</span>
            <strong>{exaggeration.toFixed(1)}×</strong>
            <input
              type="range"
              min={6}
              max={30}
              value={Math.round(exaggeration * 10)}
              onChange={(e) => setExaggeration(Number(e.target.value) / 10)}
            />
          </label>
          <label className="atlas-3d-slider">
            <span>Sun Elevation</span>
            <strong>{sunElevation}°</strong>
            <input
              type="range"
              min={10}
              max={75}
              value={sunElevation}
              onChange={(e) => setSunElevation(Number(e.target.value))}
            />
          </label>
          <label className="atlas-3d-slider">
            <span>Atmospheric Haze</span>
            <strong>{Math.round(haze * 100)}%</strong>
            <input
              type="range"
              min={0}
              max={100}
              value={Math.round(haze * 100)}
              onChange={(e) => setHaze(Number(e.target.value) / 100)}
            />
          </label>
        </div>
      ) : null}
    </div>
  );
}
