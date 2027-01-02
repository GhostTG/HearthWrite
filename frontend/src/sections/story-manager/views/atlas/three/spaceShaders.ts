import * as THREE from "three";

export type Disposable = { dispose: () => void };


export type ProceduralPlanetKind =
  | "terran"
  | "volcanic"
  | "gas"
  | "ice"
  | "arid"
  | "rock"
  | "ecumenopolis"
  | "oceanic";


export type ProceduralPlanetOptions = {
  radius: number;
  kind: ProceduralPlanetKind;
  seed: number;
  sunDir?: THREE.Vector3;
  sunPos?: THREE.Vector3 | null;
  hasRing?: boolean;
  ringInner?: number;
  ringOuter?: number;
  ringTiltX?: number;
  ringTiltZ?: number;
  ringTintA?: THREE.Color;
  ringTintB?: THREE.Color;
  atmoColor: THREE.Color;
  sunsetColor?: THREE.Color;
  cloudCoverage?: number;
  axialTilt?: number;
  segments?: number;
};


export type ProceduralPlanetAssembly = {
  root: THREE.Group;
  planetMesh: THREE.Mesh;
  cloudMesh: THREE.Mesh | null;
  setSunDir: (dir: THREE.Vector3) => void;
  update: (timeSec: number, spinSpeed?: number) => void;
  dispose: () => void;
};


export type StarAssembly = {
  group: THREE.Group;
  update: (timeSec: number) => void;
  dispose: () => void;
};


/* ============================================================================
   Shared GLSL Noise Library (3D Simplex + FBM + Ridged + Fast Cellular)
   - ZERO triple-nested Voronoi loops (prevents NVIDIA GLSL compiler RAM spikes!)
   - Safe math helpers (sq, spow) guarantee ZERO NaN on NVIDIA/AMD hardware
   ============================================================================ */
export const GLSL_NOISE = /* glsl */ `
float sq(float x) { return x * x; }
float spow(float x, float y) { return pow(max(x, 1e-4), y); }

float hash31(vec3 p) {
  p = fract(p * 0.1031);
  p += dot(p, p.yzx + 33.33);
  return fract((p.x + p.y) * p.z);
}

// Fast C1 cubic 3D noise in [-1, 1] — ~4x fewer HLSL instructions than simplex
// so ANGLE/D3D11 compiles every space shader in milliseconds instead of stalling.
float snoise(vec3 p) {
  vec3 i = floor(p);
  vec3 f = fract(p);
  f = f * f * (3.0 - 2.0 * f);
  float nx00 = mix(hash31(i), hash31(i + vec3(1.0, 0.0, 0.0)), f.x);
  float nx10 = mix(hash31(i + vec3(0.0, 1.0, 0.0)), hash31(i + vec3(1.0, 1.0, 0.0)), f.x);
  float nx01 = mix(hash31(i + vec3(0.0, 0.0, 1.0)), hash31(i + vec3(1.0, 0.0, 1.0)), f.x);
  float nx11 = mix(hash31(i + vec3(0.0, 1.0, 1.0)), hash31(i + vec3(1.0, 1.0, 1.0)), f.x);
  return mix(mix(nx00, nx10, f.y), mix(nx01, nx11, f.y), f.z) * 2.0 - 1.0;
}

float fbm2(vec3 p) {
  return 0.50 * snoise(p) + 0.245 * snoise(p * 2.06);
}

float fbm3(vec3 p) {
  return 0.50 * snoise(p) + 0.245 * snoise(p * 2.06) + 0.12005 * snoise(p * 4.2436);
}

float fbm4(vec3 p) {
  return 0.50 * snoise(p) + 0.245 * snoise(p * 2.06) + 0.12005 * snoise(p * 4.2436) + 0.05882 * snoise(p * 8.7418);
}

float ridged2(vec3 p) {
  float n0 = 1.0 - abs(snoise(p));
  n0 = n0 * n0;
  float w1 = clamp(n0 * 1.8, 0.15, 1.0);
  float n1 = 1.0 - abs(snoise(p * 2.12));
  n1 = n1 * n1 * w1;
  return n0 * 0.52 + n1 * 0.2496;
}

float ridged3(vec3 p) {
  float n0 = 1.0 - abs(snoise(p));
  n0 = n0 * n0;
  float w1 = clamp(n0 * 1.8, 0.15, 1.0);
  float n1 = 1.0 - abs(snoise(p * 2.12));
  n1 = n1 * n1 * w1;
  float w2 = clamp(n1 * 1.8, 0.15, 1.0);
  float n2 = 1.0 - abs(snoise(p * 4.4944));
  n2 = n2 * n2 * w2;
  return n0 * 0.52 + n1 * 0.2496 + n2 * 0.1198;
}

vec3 hash33(vec3 p3) {
  p3 = fract(p3 * vec3(0.1031, 0.1030, 0.0973));
  p3 += dot(p3, p3.yxz + 33.33);
  return fract((p3.xxy + p3.yxx) * p3.zyx);
}

// Fast loop-free tectonic crack / crater field (replaces 27-tap triple-nested Voronoi loop
// so NVIDIA/ANGLE shader compilers never spike RAM or stall during compilation!)
vec2 fastCell3D(vec3 x) {
  float a = abs(snoise(x));
  float b = abs(snoise(x * 1.63 + vec3(5.2, 1.3, 8.7)));
  float seam = min(a, b);
  float basin = clamp(0.5 + 0.5 * snoise(x * 0.85 + vec3(2.4, 7.1, 3.3)), 0.0, 1.0);
  return vec2(basin, basin + seam);
}
`;


const NEBULA_PALETTES = [
  { deep: 0x02040a, nebA: 0x10284a, nebB: 0x3a1c42, band: 0x523a2c },
  { deep: 0x03050a, nebA: 0x142b44, nebB: 0x42211c, band: 0x5a402c },
  { deep: 0x050204, nebA: 0x4a1912, nebB: 0x28142b, band: 0x6e3b1e },
  { deep: 0x020308, nebA: 0x122642, nebB: 0x462216, band: 0x543624 },
] as const;


/* ============================================================================
   1. Procedural 3D Deep-Space Nebula + Milky Way + Multi-Spectral Star Skybox
   ============================================================================ */
export function createDeepSpaceSkybox(
  paletteIndex: number,
  seedOffset = 0,
): { mesh: THREE.Mesh; dispose: () => void } {
  const pal = NEBULA_PALETTES[Math.abs(paletteIndex) % NEBULA_PALETTES.length];
  const geo = new THREE.SphereGeometry(14, 32, 20);
  const mat = new THREE.ShaderMaterial({
    side: THREE.BackSide,
    depthWrite: false,
    uniforms: {
      uDeep: { value: new THREE.Color(pal.deep) },
      uNebA: { value: new THREE.Color(pal.nebA) },
      uNebB: { value: new THREE.Color(pal.nebB) },
      uBand: { value: new THREE.Color(pal.band) },
      uSeed: { value: seedOffset },
    },
    vertexShader: /* glsl */ `
      varying vec3 vDir;
      void main() {
        vDir = normalize(position);
        gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
      }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uDeep;
      uniform vec3 uNebA;
      uniform vec3 uNebB;
      uniform vec3 uBand;
      uniform float uSeed;
      varying vec3 vDir;
      ${GLSL_NOISE}

      void main() {
        vec3 d = normalize(vDir);
        vec3 galAxis = normalize(vec3(0.32, 0.88, 0.35));
        float galLat = dot(d, galAxis);
        float galBand = exp(-galLat * galLat * 14.0);

        vec3 q = d * 2.2 + vec3(uSeed, uSeed * 0.7, -uSeed * 0.4);
        float w1 = fbm3(q);
        float w2 = fbm3(q * 1.9 + vec3(w1 * 0.8, -w1 * 0.6, 1.3));
        float dustRift = smoothstep(-0.15, 0.45, fbm2(d * 5.2 + vec3(2.1)));

        vec3 col = uDeep;
        col += uNebA * smoothstep(-0.1, 0.75, w1) * (0.45 + galBand * 0.95);
        col += uNebB * smoothstep(0.05, 0.85, w2) * (0.38 + galBand * 0.70);
        col += uBand * galBand * smoothstep(-0.2, 0.6, w2) * 0.55;
        col *= 1.0 - galBand * dustRift * 0.58;

        vec3 starCol = vec3(0.0);
        {
          vec3 p = d * 155.0;
          vec3 cell = floor(p);
          vec3 f = fract(p);
          vec3 rnd = hash33(cell + 17.3);
          float dist = length(f - (0.2 + 0.6 * rnd));
          float hasStar = step(0.84 - galBand * 0.14, rnd.z);
          float core = smoothstep(0.045 + rnd.x * 0.055, 0.0, dist) * hasStar;
          vec3 tint = mix(vec3(0.75, 0.86, 1.0), vec3(1.0, 0.86, 0.70), rnd.y);
          starCol += tint * core * (0.28 + rnd.x * 0.55);
        }
        {
          vec3 p = d * 68.0;
          vec3 cell = floor(p);
          vec3 f = fract(p);
          vec3 rnd = hash33(cell + 91.7);
          float dist = length(f - (0.22 + 0.56 * rnd));
          float hasStar = step(0.925 - galBand * 0.05, rnd.z);
          float core = exp(-dist * dist * 520.0) * hasStar;
          float halo = exp(-dist * 24.0) * 0.28 * hasStar;
          vec3 tint = rnd.y < 0.3 ? vec3(0.68, 0.85, 1.0)
                    : rnd.y < 0.65 ? vec3(1.0, 0.96, 0.90)
                    : vec3(1.0, 0.76, 0.55);
          starCol += tint * (core * 1.65 + halo * 0.65);
        }

        gl_FragColor = vec4(col + starCol, 1.0);
      }
    `,
  });
  const mesh = new THREE.Mesh(geo, mat);
  return {
    mesh,
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}

/**
 * Bakes the procedural deep-space FBM nebula + starfield skybox once into a
 * 512x512-per-face WebGLCubeRenderTarget so static skybox FBM noise is never
 * re-evaluated at 60fps. Assign the returned `texture` to `scene.background`.
 */
export function bakeDeepSpaceSkybox(
  renderer: THREE.WebGLRenderer,
  paletteIndex: number,
  seedOffset = 0,
  resolution = 512,
): { texture: THREE.CubeTexture; dispose: () => void } {
  const skybox = createDeepSpaceSkybox(paletteIndex, seedOffset);
  const tempScene = new THREE.Scene();
  tempScene.add(skybox.mesh);

  const isWebGL2 = renderer.capabilities.isWebGL2;
  const gl = renderer.getContext();
  const hasHalfFloat = isWebGL2
    ? Boolean(gl.getExtension("EXT_color_buffer_float") || gl.getExtension("EXT_color_buffer_half_float"))
    : Boolean(gl.getExtension("OES_texture_half_float"));

  const cubeRT = new THREE.WebGLCubeRenderTarget(resolution, {
    generateMipmaps: false,
    minFilter: THREE.LinearFilter,
    magFilter: THREE.LinearFilter,
    type: hasHalfFloat ? THREE.HalfFloatType : THREE.UnsignedByteType,
  });

  const prevTarget = renderer.getRenderTarget();
  const prevToneMapping = renderer.toneMapping;
  const prevShadowAuto = renderer.shadowMap.autoUpdate;
  renderer.toneMapping = THREE.NoToneMapping;
  renderer.shadowMap.autoUpdate = false;

  const cubeCamera = new THREE.CubeCamera(0.1, 30, cubeRT);
  cubeCamera.update(renderer, tempScene);

  renderer.toneMapping = prevToneMapping;
  renderer.shadowMap.autoUpdate = prevShadowAuto;
  renderer.setRenderTarget(prevTarget);
  skybox.dispose();

  return {
    texture: cubeRT.texture,
    dispose: () => {
      cubeRT.dispose();
    },
  };
}


/* ============================================================================
   2. High-Intensity GPU Procedural Planet Assembly (All 8 Archetypes)
   ============================================================================ */
export const PLANET_KIND_ID: Record<ProceduralPlanetKind, number> = {
  terran: 0,
  volcanic: 1,
  gas: 2,
  ice: 3,
  arid: 4,
  rock: 5,
  ecumenopolis: 6,
  oceanic: 7,
};

export { createProceduralPlanet } from "./spaceShadersBodies";
export { createCrateredMoon, createOrbitalStation, createFantasyAstrolabe, createCinematicStar, createBinaryPlasmaBridge, createRelativisticBlackHole } from "./spaceShadersEffects";
export { createEclipticDustDisk, createHabitableZoneMist, createFadingOrbitTrail, createRichAsteroidBelt, createJumpGate, createSpaceComet, createPulsarNode } from "./spaceShadersStructures";
