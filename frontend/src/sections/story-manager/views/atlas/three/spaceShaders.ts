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

vec4 permute(vec4 x){ return mod(((x*34.0)+1.0)*x, 289.0); }
vec4 taylorInvSqrt(vec4 r){ return 1.79284291400159 - 0.85373472095314 * r; }

float snoise(vec3 v){
  const vec2 C = vec2(1.0/6.0, 1.0/3.0);
  const vec4 D = vec4(0.0, 0.5, 1.0, 2.0);
  vec3 i  = floor(v + dot(v, C.yyy));
  vec3 x0 = v - i + dot(i, C.xxx);
  vec3 g = step(x0.yzx, x0.xyz);
  vec3 l = 1.0 - g;
  vec3 i1 = min(g.xyz, l.zxy);
  vec3 i2 = max(g.xyz, l.zxy);
  vec3 x1 = x0 - i1 + C.xxx;
  vec3 x2 = x0 - i2 + C.yyy;
  vec3 x3 = x0 - D.yyy;
  i = mod(i, 289.0);
  vec4 p = permute(permute(permute(
             i.z + vec4(0.0, i1.z, i2.z, 1.0))
           + i.y + vec4(0.0, i1.y, i2.y, 1.0))
           + i.x + vec4(0.0, i1.x, i2.x, 1.0));
  float n_ = 1.0/7.0;
  vec3 ns = n_ * D.wyz - D.xzx;
  vec4 j = p - 49.0 * floor(p * ns.z * ns.z);
  vec4 x_ = floor(j * ns.z);
  vec4 y_ = floor(j - 7.0 * x_);
  vec4 x = x_ * ns.x + ns.yyyy;
  vec4 y = y_ * ns.x + ns.yyyy;
  vec4 h = 1.0 - abs(x) - abs(y);
  vec4 b0 = vec4(x.xy, y.xy);
  vec4 b1 = vec4(x.zw, y.zw);
  vec4 s0 = floor(b0)*2.0 + 1.0;
  vec4 s1 = floor(b1)*2.0 + 1.0;
  vec4 sh = -step(h, vec4(0.0));
  vec4 a0 = b0.xzyw + s0.xzyw*sh.xxyy;
  vec4 a1 = b1.xzyw + s1.xzyw*sh.zzww;
  vec3 p0 = vec3(a0.xy, h.x);
  vec3 p1 = vec3(a0.zw, h.y);
  vec3 p2 = vec3(a1.xy, h.z);
  vec3 p3 = vec3(a1.zw, h.w);
  vec4 norm = taylorInvSqrt(vec4(dot(p0,p0), dot(p1,p1), dot(p2,p2), dot(p3,p3)));
  p0 *= norm.x; p1 *= norm.y; p2 *= norm.z; p3 *= norm.w;
  vec4 m = max(0.6 - vec4(dot(x0,x0), dot(x1,x1), dot(x2,x2), dot(x3,x3)), 0.0);
  m = m * m;
  return 42.0 * dot(m*m, vec4(dot(p0,x0), dot(p1,x1), dot(p2,x2), dot(p3,x3)));
}

float fbm(vec3 p, int oct) {
  float sum = 0.0;
  float amp = 0.5;
  float freq = 1.0;
  for (int i = 0; i < 6; i++) {
    if (i >= oct) break;
    sum += amp * snoise(p * freq);
    freq *= 2.06;
    amp *= 0.49;
  }
  return sum;
}

float ridgedFbm(vec3 p, int oct) {
  float sum = 0.0;
  float amp = 0.52;
  float freq = 1.0;
  float weight = 1.0;
  for (int i = 0; i < 5; i++) {
    if (i >= oct) break;
    float n = 1.0 - abs(snoise(p * freq));
    n = n * n * weight;
    weight = clamp(n * 1.8, 0.15, 1.0);
    sum += n * amp;
    freq *= 2.12;
    amp *= 0.48;
  }
  return sum;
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
        float w1 = fbm(q, 4);
        float w2 = fbm(q * 1.9 + vec3(w1 * 0.8, -w1 * 0.6, 1.3), 4);
        float dustRift = smoothstep(-0.15, 0.45, fbm(d * 5.2 + vec3(2.1), 3));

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
