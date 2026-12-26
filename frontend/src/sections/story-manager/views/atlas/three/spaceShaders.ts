import * as THREE from "three";
import { random } from "../engine";
import type { SolarStarSpec } from "../solarSim";

type Disposable = { dispose: () => void };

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
   Shared GLSL Noise Library (3D Simplex + FBM + Ridged + 3D Voronoi)
   Pure GLSL ES 1.00 compatible (works on WebGL1 and WebGL2 across all GPUs)
   ============================================================================ */
const GLSL_NOISE = /* glsl */ `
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

vec2 voronoi3D(vec3 x) {
  vec3 n = floor(x);
  vec3 f = fract(x);
  float md = 8.0;
  float md2 = 8.0;
  for (int k = -1; k <= 1; k++) {
    for (int j = -1; j <= 1; j++) {
      for (int i = -1; i <= 1; i++) {
        vec3 g = vec3(float(i), float(j), float(k));
        vec3 o = hash33(n + g);
        vec3 r = g + o - f;
        float d = dot(r, r);
        if (d < md) {
          md2 = md;
          md = d;
        } else if (d < md2) {
          md2 = d;
        }
      }
    }
  }
  return vec2(sqrt(md), sqrt(md2));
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
  const geo = new THREE.SphereGeometry(14, 44, 28);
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
const PLANET_KIND_ID: Record<ProceduralPlanetKind, number> = {
  terran: 0,
  volcanic: 1,
  gas: 2,
  ice: 3,
  arid: 4,
  rock: 5,
  ecumenopolis: 6,
  oceanic: 7,
};

export function createProceduralPlanet(opts: ProceduralPlanetOptions): ProceduralPlanetAssembly {
  const {
    radius,
    kind,
    seed,
    sunDir = new THREE.Vector3(0.76, 0.24, 0.42).normalize(),
    sunPos = null,
    hasRing = false,
    ringInner = 1.36,
    ringOuter = 2.24,
    ringTiltX = 0.28,
    ringTiltZ = 0.20,
    ringTintA = kind === "volcanic" ? new THREE.Color(0xc28a6c) : new THREE.Color(0xe6d4bc),
    ringTintB = kind === "volcanic" ? new THREE.Color(0x6b4538) : new THREE.Color(0x9a8874),
    atmoColor,
    sunsetColor = new THREE.Color(0xff6b2e),
    cloudCoverage = 0.42,
    axialTilt = 0.18,
    segments = 88,
  } = opts;

  const disposables: Disposable[] = [];
  const root = new THREE.Group();
  root.rotation.z = axialTilt;

  const kindId = PLANET_KIND_ID[kind];
  const hasClouds = cloudCoverage > 0.04 && (kind === "terran" || kind === "volcanic" || kind === "oceanic" || kind === "ecumenopolis");

  const ringQuat = new THREE.Quaternion().setFromEuler(new THREE.Euler(ringTiltX, 0, ringTiltZ));
  const ringNormalLocal = new THREE.Vector3(0, 1, 0).applyQuaternion(ringQuat).normalize();

  const sharedSunDir = sunDir.clone().normalize();
  const sharedSunPos = sunPos ? sunPos.clone() : new THREE.Vector3(0, 0, 0);
  const useSunPos = sunPos ? 1.0 : 0.0;

  const surfaceUniforms = {
    uKind: { value: kindId },
    uSeed: { value: seed },
    uTime: { value: 0 },
    uSunDir: { value: sharedSunDir.clone() },
    uSunPos: { value: sharedSunPos.clone() },
    uUseSunPos: { value: useSunPos },
    uAtmoCol: { value: atmoColor.clone() },
    uSunsetCol: { value: sunsetColor.clone() },
    uCloudCov: { value: hasClouds ? cloudCoverage : 0.0 },
    uCloudRot: { value: 0.22 },
    uHasRing: { value: hasRing ? 1.0 : 0.0 },
    uRingNormal: { value: ringNormalLocal.clone() },
    uRingInner: { value: radius * ringInner },
    uRingOuter: { value: radius * ringOuter },
  };

  const planetMat = new THREE.ShaderMaterial({
    uniforms: surfaceUniforms,
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;
      void main() {
        vLocalPos = position;
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        mat3 mm = mat3(modelMatrix);
        vMX = normalize(mm[0]);
        vMY = normalize(mm[1]);
        vMZ = normalize(mm[2]);
        vWorldNormal = normalize(mm * normal);
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform int uKind;
      uniform float uSeed;
      uniform float uTime;
      uniform vec3 uSunDir;
      uniform vec3 uSunPos;
      uniform float uUseSunPos;
      uniform vec3 uAtmoCol;
      uniform vec3 uSunsetCol;
      uniform float uCloudCov;
      uniform float uCloudRot;
      uniform float uHasRing;
      uniform vec3 uRingNormal;
      uniform float uRingInner;
      uniform float uRingOuter;

      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;

      ${GLSL_NOISE}

      mat2 rot2(float a) {
        float c = cos(a), s = sin(a);
        return mat2(c, -s, s, c);
      }

      float ringDensity(float t) {
        if (t < 0.0 || t > 1.0) return 0.0;
        float env = smoothstep(0.0, 0.08, t) * smoothstep(1.0, 0.90, t);
        float cRing = smoothstep(0.0, 0.22, t) * (1.0 - smoothstep(0.22, 0.26, t)) * 0.34;
        float bRing = smoothstep(0.22, 0.27, t) * (1.0 - smoothstep(0.60, 0.625, t)) * 0.96;
        float aRing = smoothstep(0.675, 0.70, t) * (1.0 - smoothstep(0.96, 1.0, t)) * 0.68;
        float encke = 1.0 - exp(-pow((t - 0.87) / 0.012, 2.0)) * 0.88;
        float bands = 0.74 + 0.16 * sin(t * 92.0) + 0.10 * sin(t * 235.0 + 1.4);
        return clamp((cRing + bRing + aRing) * encke * bands * env, 0.0, 1.0);
      }

      float sampleClouds(vec3 p) {
        vec3 q = p;
        q.xz = rot2(uCloudRot) * q.xz;
        float shear = sin(q.y * 4.2) * 0.22;
        q.xz = rot2(shear) * q.xz;
        vec3 warp = vec3(
          fbm(q * 2.4 + vec3(uSeed + 4.1, 1.2, 3.7), 3),
          fbm(q * 2.4 + vec3(8.3, uSeed + 2.4, 1.1), 3),
          fbm(q * 2.4 + vec3(2.9, 5.7, uSeed + 6.2), 3)
        );
        float c = fbm(q * 3.4 + warp * 0.56, 5);
        float thresh = 0.34 - uCloudCov * 0.44;
        return smoothstep(thresh, thresh + 0.38, c);
      }

      float planetHeight(vec3 p) {
        vec3 sp = p + vec3(uSeed * 1.37, -uSeed * 0.83, uSeed * 0.59);
        if (uKind == 0 || uKind == 7) {
          vec3 warp = vec3(fbm(sp * 1.55, 3), fbm(sp * 1.55 + 5.2, 3), fbm(sp * 1.55 + 9.4, 3));
          float cont = fbm(sp * 1.95 + warp * 0.48, 5);
          float ridges = ridgedFbm(sp * 5.8 + warp * 0.35, 5);
          float micro = fbm(sp * 16.0, 3) * 0.06;
          return cont + max(0.0, cont - 0.05) * ridges * 0.65 + micro;
        } else if (uKind == 1) {
          vec3 warp = vec3(fbm(sp * 2.0, 3), fbm(sp * 2.0 + 4.1, 3), fbm(sp * 2.0 + 7.7, 3));
          vec2 vor = voronoi3D(sp * 3.4 + warp * 0.62);
          float crack = vor.y - vor.x;
          float ridges = ridgedFbm(sp * 5.2, 5);
          return ridges * 0.68 + smoothstep(0.0, 0.10, crack) * 0.42;
        } else if (uKind == 2) {
          float lat = p.y * 5.8 + fbm(sp * 3.2, 4) * 0.55;
          return sin(lat * 2.4) * 0.35 + fbm(vec3(p.x * 3.0, lat * 1.6, p.z * 3.0), 4) * 0.4;
        } else if (uKind == 3) {
          vec2 vor = voronoi3D(sp * 4.2 + fbm(sp * 2.0, 3) * 0.45);
          return smoothstep(0.0, 0.12, vor.y - vor.x) * 0.6 + fbm(sp * 5.0, 4) * 0.35;
        } else if (uKind == 6) {
          // Ecumenopolis terraced megastructure superstructure sectors + trench grids
          float lon = atan(p.z, p.x);
          float lat = asin(clamp(p.y, -1.0, 1.0));
          float sector = step(0.14, abs(sin(lon * 16.0))) * step(0.14, abs(sin(lat * 14.0)));
          float tier = floor((fbm(sp * 3.2, 4) * 0.5 + 0.5) * 4.0) / 4.0;
          return tier * 0.55 + sector * 0.25 + fbm(sp * 12.0, 3) * 0.08;
        } else {
          float base = fbm(sp * 2.6, 5) * 0.55 + ridgedFbm(sp * 5.5, 4) * 0.35;
          vec2 v1 = voronoi3D(sp * 4.8);
          float crater = smoothstep(0.0, 0.32, v1.x) - exp(-pow((v1.x - 0.34) / 0.06, 2.0)) * 0.22;
          return base + (crater - 0.5) * 0.42;
        }
      }

      void main() {
        vec3 p = normalize(vLocalPos);
        vec3 V = normalize(cameraPosition - vWorldPos);
        vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
        vec3 geomN = normalize(vWorldNormal);

        vec3 up = abs(p.y) < 0.99 ? vec3(0.0, 1.0, 0.0) : vec3(1.0, 0.0, 0.0);
        vec3 T = normalize(cross(up, p));
        vec3 B = cross(p, T);
        float eps = 0.0045;
        float h0 = planetHeight(p);
        float hx = planetHeight(normalize(p + T * eps));
        float hy = planetHeight(normalize(p + B * eps));

        float seaLevel = uKind == 7 ? 0.28 : 0.02;
        bool isOcean = ((uKind == 0 || uKind == 7) && h0 < seaLevel);
        float bumpAmt = uKind == 2 ? 0.014 : (isOcean ? 0.003 : (uKind == 1 ? 0.072 : (uKind == 6 ? 0.052 : 0.036)));
        vec3 localN = normalize(p - ((hx - h0) / eps) * bumpAmt * T - ((hy - h0) / eps) * bumpAmt * B);
        mat3 rotM = mat3(vMX, vMY, vMZ);
        vec3 N = normalize(rotM * localN);

        float ndlGeom = dot(geomN, L);
        float ndl = dot(N, L);
        float dayLit = smoothstep(-0.12, 0.24, ndlGeom) * max(0.0, ndl);
        float twilight = exp(-pow((ndlGeom + 0.02) / 0.22, 2.0));
        float nightMask = smoothstep(0.10, -0.22, ndlGeom);

        vec3 albedo = vec3(0.5);
        vec3 emissive = vec3(0.0);
        float roughness = 0.85;
        float specMask = 0.0;
        vec3 sp = p + vec3(uSeed * 1.37, -uSeed * 0.83, uSeed * 0.59);
        float absLat = abs(p.y);

        if (uKind == 0 || uKind == 7) {
          float det = fbm(sp * 9.5, 4);
          float moisture = fbm(sp * 2.5 + vec3(11.3, 4.7, 2.2), 4);
          float iceLat = uKind == 7 ? 0.86 : 0.82;
          if (absLat > iceLat + det * 0.09) {
            albedo = mix(vec3(0.76, 0.84, 0.92), vec3(0.94, 0.97, 1.0), smoothstep(iceLat, 0.93, absLat));
            roughness = 0.42;
            specMask = 0.25;
          } else if (isOcean) {
            float depth = clamp((seaLevel - h0) * (uKind == 7 ? 2.4 : 3.4), 0.0, 1.0);
            vec3 shallow = uKind == 7 ? vec3(0.06, 0.56, 0.66) : vec3(0.07, 0.46, 0.58);
            vec3 midSea  = vec3(0.03, 0.17, 0.34);
            vec3 abyss   = vec3(0.012, 0.055, 0.14);
            albedo = depth < 0.28 ? mix(shallow, midSea, depth / 0.28) : mix(midSea, abyss, (depth - 0.28) / 0.72);
            roughness = 0.15;
            specMask = 0.95;
          } else {
            float landH = clamp((h0 - seaLevel) * 2.2, 0.0, 1.0);
            float aridBand = uKind == 7 ? 0.0 : exp(-pow((absLat - 0.26) / 0.16, 2.0)) * smoothstep(-0.25, 0.45, -moisture + 0.18);
            vec3 forest = mix(vec3(0.08, 0.24, 0.11), vec3(0.18, 0.34, 0.15), clamp(moisture + 0.5, 0.0, 1.0));
            vec3 desert = mix(vec3(0.54, 0.40, 0.24), vec3(0.68, 0.52, 0.32), clamp(det + 0.5, 0.0, 1.0));
            vec3 tundra = vec3(0.32, 0.33, 0.27);
            vec3 rock   = vec3(0.36, 0.33, 0.30);
            vec3 snow   = vec3(0.90, 0.93, 0.96);

            albedo = mix(forest, desert, clamp(aridBand * 1.25, 0.0, 1.0));
            albedo = mix(albedo, tundra, smoothstep(0.58, 0.80, absLat));
            albedo = mix(albedo, rock, smoothstep(0.36, 0.62, landH));
            albedo = mix(albedo, snow, smoothstep(0.68, 0.86, landH + det * 0.08));
            roughness = 0.88;

            if (nightMask > 0.01 && absLat < 0.72 && landH < 0.36) {
              float coastBias = smoothstep(0.32, 0.0, landH);
              float region = smoothstep(0.08, 0.52, fbm(sp * 5.8 + 3.1, 3) + coastBias * 0.32);
              float roads = 1.0 - smoothstep(0.0, 0.09, abs(snoise(sp * 24.0)));
              float hubs = pow(max(0.0, snoise(sp * 42.0 + 7.4)), 3.0);
              float micro = pow(max(0.0, snoise(sp * 95.0)), 4.0);
              float cityAmt = region * (hubs * 2.8 + roads * 0.55 + micro * 2.4);
              vec3 cityCol = mix(vec3(1.0, 0.58, 0.22), vec3(1.0, 0.86, 0.54), clamp(hubs * 1.5, 0.0, 1.0));
              emissive += cityCol * cityAmt * nightMask * 2.35;
            }
          }
        } else if (uKind == 1) {
          vec3 warp = vec3(fbm(sp * 2.0, 3), fbm(sp * 2.0 + 4.1, 3), fbm(sp * 2.0 + 7.7, 3));
          vec2 vor = voronoi3D(sp * 3.4 + warp * 0.62);
          float seam = vor.y - vor.x;
          float activity = smoothstep(-0.18, 0.42, fbm(sp * 1.45 + warp * 0.4, 4));
          float fineCrack = abs(snoise(sp * 14.0 + warp * 0.85));

          float majorRift = smoothstep(0.048 * (0.35 + activity * 1.25), 0.0, seam) * (0.28 + 0.92 * activity);
          float hairline  = smoothstep(0.036, 0.0, fineCrack) * smoothstep(0.24, 0.01, seam) * activity * 0.72;
          float caldera   = smoothstep(0.22, 0.03, vor.x) * smoothstep(0.22, 0.62, activity) * 1.05;
          float heat = clamp(majorRift + hairline + caldera, 0.0, 1.35);

          float rockVar = clamp(fbm(sp * 9.5, 4) * 0.5 + 0.5, 0.0, 1.0);
          vec3 obsidian = mix(vec3(0.018, 0.015, 0.020), vec3(0.065, 0.048, 0.044), rockVar);
          vec3 scorched = vec3(0.11, 0.068, 0.052);
          albedo = mix(obsidian, scorched, smoothstep(0.45, 0.90, h0));
          roughness = mix(0.86, 0.30, smoothstep(0.25, 0.78, rockVar));
          specMask = 0.24;

          if (heat > 0.02) {
            vec3 lavaDark = vec3(0.75, 0.06, 0.01);
            vec3 lavaMid  = vec3(1.65, 0.34, 0.03);
            vec3 lavaCore = vec3(2.95, 1.55, 0.42);
            vec3 lavaCol = heat < 0.62
              ? mix(lavaDark, lavaMid, heat / 0.62)
              : mix(lavaMid, lavaCore, clamp((heat - 0.62) / 0.58, 0.0, 1.0));
            float pulse = 0.92 + 0.08 * sin(uTime * 1.4 + sp.x * 8.0);
            emissive += lavaCol * smoothstep(0.02, 0.52, heat) * pulse * 1.08;
            albedo = mix(albedo, vec3(0.18, 0.03, 0.01), clamp(heat, 0.0, 1.0));
          }
        } else if (uKind == 2) {
          vec3 warp = vec3(fbm(sp * 2.5, 4), fbm(sp * 2.5 + 4.1, 4), fbm(sp * 2.5 + 8.2, 4));
          float bandCoord = p.y * 7.2 + warp.x * 0.48 + fbm(vec3(p.x * 4.5, p.y * 12.0, p.z * 4.5) + warp * 0.6, 5) * 0.42;
          float b1 = sin(bandCoord * 2.1) * 0.5 + 0.5;
          float b2 = sin(bandCoord * 4.8 + 1.3) * 0.5 + 0.5;
          vec3 cream = vec3(0.86, 0.76, 0.60);
          vec3 ochre = vec3(0.68, 0.44, 0.25);
          vec3 rust  = vec3(0.46, 0.22, 0.14);
          vec3 slate = vec3(0.32, 0.28, 0.26);
          albedo = mix(ochre, cream, smoothstep(0.2, 0.85, b1));
          albedo = mix(albedo, rust, smoothstep(0.55, 0.95, b2) * 0.65);
          albedo = mix(albedo, slate, smoothstep(0.65, 0.96, absLat) * 0.72);
          vec3 stormPos = normalize(vec3(0.76, -0.28, 0.58));
          vec3 sd = p - stormPos;
          float stormDist = length(vec2(dot(sd, normalize(vec3(-0.58, 0.0, 0.76))) * 0.62, sd.y * 1.35));
          float stormMask = smoothstep(0.22, 0.04, stormDist);
          float swirl = sin(stormDist * 45.0 + atan(sd.y, sd.x) * 2.0) * 0.5 + 0.5;
          albedo = mix(albedo, mix(vec3(0.72, 0.24, 0.13), vec3(0.95, 0.68, 0.46), swirl), stormMask * 0.88);
          roughness = 0.78;
        } else if (uKind == 3) {
          vec2 vor = voronoi3D(sp * 4.2 + fbm(sp * 2.0, 3) * 0.45);
          float fissure = smoothstep(0.09, 0.0, vor.y - vor.x);
          albedo = mix(vec3(0.48, 0.68, 0.84), vec3(0.86, 0.94, 1.0), clamp(h0 + 0.25, 0.0, 1.0));
          albedo = mix(albedo, vec3(0.14, 0.42, 0.66), fissure * 0.85);
          emissive += vec3(0.18, 0.78, 1.25) * fissure * (0.35 + nightMask * 0.75);
          roughness = 0.34;
          specMask = 0.48;
        } else if (uKind == 6) {
          // ---- ECUMENOPOLIS / PLANET-WIDE MEGACITY (Dark Armored Gunmetal + Glowing Transit Arteries) ----
          float lon = atan(p.z, p.x);
          float lat = asin(clamp(p.y, -1.0, 1.0));
          float plate = clamp(fbm(sp * 4.5, 4) * 0.5 + 0.5, 0.0, 1.0);
          albedo = mix(vec3(0.022, 0.028, 0.042), vec3(0.095, 0.11, 0.145), plate);
          roughness = mix(0.55, 0.24, plate);
          specMask = 0.52;

          float majorLon = 1.0 - smoothstep(0.0, 0.055, abs(sin(lon * 22.0)));
          float majorLat = 1.0 - smoothstep(0.0, 0.055, abs(sin(lat * 18.0)));
          float minorGrid = (1.0 - smoothstep(0.0, 0.20, abs(sin(lon * 68.0)))) * (1.0 - smoothstep(0.0, 0.20, abs(sin(lat * 56.0))));
          float density = smoothstep(-0.35, 0.40, fbm(sp * 4.8 + 2.3, 3));
          float micro = pow(max(0.0, snoise(sp * 92.0)), 2.6);
          float isHub = majorLon * majorLat * smoothstep(0.22, 0.65, density);
          float litMask = 0.24 + nightMask * 1.15;

          vec3 amberGrid = vec3(2.25, 1.24, 0.40) * (max(majorLon, majorLat) * 0.85 + minorGrid * 0.95 + micro * 1.85) * (0.35 + density * 0.85);
          vec3 cyanSpire = vec3(0.45, 2.20, 3.05) * isHub * 2.65;
          emissive += (amberGrid + cyanSpire) * litMask;
        } else {
          float t = clamp(h0 + 0.45, 0.0, 1.0);
          albedo = uKind == 4
            ? mix(vec3(0.42, 0.18, 0.10), vec3(0.82, 0.54, 0.32), t)
            : mix(vec3(0.20, 0.18, 0.17), vec3(0.54, 0.48, 0.44), t);
          roughness = 0.92;
        }

        float cloudShadow = 1.0;
        if (uCloudCov > 0.05) {
          vec3 sunLocal = normalize(L * rotM);
          vec3 tangentSun = sunLocal - p * dot(p, sunLocal);
          float cs = sampleClouds(normalize(p + tangentSun * 0.026));
          cloudShadow = 1.0 - cs * (uKind == 1 ? 0.42 : 0.60);
        }

        float ringShadow = 1.0;
        if (uHasRing > 0.5) {
          vec3 sunLocal = normalize(L * rotM);
          float denom = dot(sunLocal, uRingNormal);
          if (abs(denom) > 0.001) {
            float tHit = -dot(vLocalPos, uRingNormal) / denom;
            if (tHit > 0.0) {
              vec3 hitPos = vLocalPos + sunLocal * tHit;
              float rt = (length(hitPos) - uRingInner) / max(0.001, uRingOuter - uRingInner);
              ringShadow = 1.0 - ringDensity(rt) * 0.80;
            }
          }
        }

        float shadowFactor = cloudShadow * ringShadow;
        vec3 sunColor = mix(vec3(1.0, 0.96, 0.90), uSunsetCol * 1.15, twilight * 0.65);
        vec3 direct = albedo * sunColor * dayLit * shadowFactor * 2.25;

        vec3 H = normalize(L + V);
        float specPow = mix(96.0, 18.0, roughness);
        float spec = pow(max(0.0, dot(N, H)), specPow) * specMask * dayLit * shadowFactor;
        vec3 specular = sunColor * spec * (isOcean ? 1.65 : 0.55);

        vec3 ambient = albedo * vec3(0.018, 0.024, 0.036);
        if (uKind == 1) {
          ambient += vec3(0.06, 0.015, 0.005) * (1.0 - dayLit);
        }

        float ndv = max(0.0, dot(geomN, V));
        float fresnel = pow(1.0 - ndv, 3.1);
        float litRim = smoothstep(-0.32, 0.52, ndlGeom);
        vec3 atmoTint = mix(uAtmoCol, uSunsetCol, twilight * 0.65);
        vec3 atmoRim = atmoTint * fresnel * litRim * (uKind == 1 ? 1.35 : 1.15);

        gl_FragColor = vec4(ambient + direct + specular + atmoRim + emissive, 1.0);
      }
    `,
  });

  const planetGeo = new THREE.SphereGeometry(radius, segments, Math.round(segments * 0.72));
  const planetMesh = new THREE.Mesh(planetGeo, planetMat);
  root.add(planetMesh);
  disposables.push(planetGeo, planetMat);

  // Separate Swirling Cloud Deck
  let cloudMesh: THREE.Mesh | null = null;
  let cloudMat: THREE.ShaderMaterial | null = null;
  if (hasClouds) {
    const cloudGeo = new THREE.SphereGeometry(radius * 1.016, Math.max(40, Math.round(segments * 0.85)), Math.max(28, Math.round(segments * 0.6)));
    cloudMat = new THREE.ShaderMaterial({
      transparent: true,
      depthWrite: false,
      uniforms: {
        uSeed: { value: seed },
        uCloudCov: { value: cloudCoverage },
        uCloudRot: { value: 0.22 },
        uSunDir: { value: sharedSunDir.clone() },
        uSunPos: { value: sharedSunPos.clone() },
        uUseSunPos: { value: useSunPos },
        uSunsetCol: { value: sunsetColor.clone() },
        uIsVolcanic: { value: kind === "volcanic" ? 1.0 : 0.0 },
      },
      vertexShader: /* glsl */ `
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vWorldNormal;
        varying vec3 vMX;
        varying vec3 vMY;
        varying vec3 vMZ;
        void main() {
          vLocalPos = position;
          vec4 wp = modelMatrix * vec4(position, 1.0);
          vWorldPos = wp.xyz;
          mat3 mm = mat3(modelMatrix);
          vMX = normalize(mm[0]);
          vMY = normalize(mm[1]);
          vMZ = normalize(mm[2]);
          vWorldNormal = normalize(mm * normal);
          gl_Position = projectionMatrix * viewMatrix * wp;
        }
      `,
      fragmentShader: /* glsl */ `
        uniform float uSeed;
        uniform float uCloudCov;
        uniform float uCloudRot;
        uniform vec3 uSunDir;
        uniform vec3 uSunPos;
        uniform float uUseSunPos;
        uniform vec3 uSunsetCol;
        uniform float uIsVolcanic;
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vWorldNormal;
        varying vec3 vMX;
        varying vec3 vMY;
        varying vec3 vMZ;
        ${GLSL_NOISE}
        mat2 rot2(float a) { float c = cos(a), s = sin(a); return mat2(c, -s, s, c); }

        float cloudField(vec3 p) {
          vec3 q = p;
          q.xz = rot2(uCloudRot) * q.xz;
          float shear = sin(q.y * 4.2) * 0.22;
          q.xz = rot2(shear) * q.xz;
          vec3 warp = vec3(
            fbm(q * 2.4 + vec3(uSeed + 4.1, 1.2, 3.7), 3),
            fbm(q * 2.4 + vec3(8.3, uSeed + 2.4, 1.1), 3),
            fbm(q * 2.4 + vec3(2.9, 5.7, uSeed + 6.2), 3)
          );
          float c = fbm(q * 3.4 + warp * 0.56, 5);
          float thresh = 0.34 - uCloudCov * 0.44;
          return smoothstep(thresh, thresh + 0.38, c);
        }

        void main() {
          vec3 p = normalize(vLocalPos);
          vec3 N = normalize(vWorldNormal);
          vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
          float dens = cloudField(p);
          if (dens < 0.01) discard;

          mat3 rotM = mat3(vMX, vMY, vMZ);
          vec3 sunLocal = normalize(L * rotM);
          vec3 tSun = sunLocal - p * dot(p, sunLocal);
          float densSun = cloudField(normalize(p + tSun * 0.012));
          float selfLit = clamp(1.0 - max(0.0, densSun - dens) * 1.4, 0.35, 1.15);

          float ndl = dot(N, L);
          float day = smoothstep(-0.14, 0.32, ndl);
          float twi = exp(-pow((ndl + 0.02) / 0.20, 2.0));

          if (uIsVolcanic > 0.5) {
            vec3 ashLit = vec3(0.28, 0.20, 0.18) * day * 1.4;
            vec3 underGlow = vec3(1.45, 0.36, 0.06) * (0.28 + 0.55 * (1.0 - day)) * smoothstep(0.15, 0.75, dens);
            gl_FragColor = vec4(ashLit + underGlow, dens * 0.62);
          } else {
            vec3 base = mix(vec3(0.03, 0.04, 0.07), vec3(1.12, 1.13, 1.16) * selfLit, day);
            base += uSunsetCol * twi * 0.58;
            gl_FragColor = vec4(base, dens * 0.84);
          }
        }
      `,
    });
    cloudMesh = new THREE.Mesh(cloudGeo, cloudMat);
    root.add(cloudMesh);
    disposables.push(cloudGeo, cloudMat);
  }

  // Sun-Directional Outer Back-Side Atmospheric Halo
  const haloGeo = new THREE.SphereGeometry(radius * 1.135, 48, 36);
  const haloMat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.BackSide,
    uniforms: {
      uAtmoCol: { value: atmoColor.clone() },
      uSunsetCol: { value: sunsetColor.clone() },
      uSunDir: { value: sharedSunDir.clone() },
      uSunPos: { value: sharedSunPos.clone() },
      uUseSunPos: { value: useSunPos },
      uIntensity: { value: kind === "volcanic" ? 1.35 : 1.18 },
    },
    vertexShader: /* glsl */ `
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      void main() {
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        vWorldNormal = normalize(mat3(modelMatrix) * normal);
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uAtmoCol;
      uniform vec3 uSunsetCol;
      uniform vec3 uSunDir;
      uniform vec3 uSunPos;
      uniform float uUseSunPos;
      uniform float uIntensity;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      void main() {
        vec3 N = normalize(vWorldNormal);
        vec3 V = normalize(cameraPosition - vWorldPos);
        vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
        float rim = pow(clamp(dot(-N, V), 0.0, 1.0), 3.6);
        float ndl = dot(N, L);
        float sunMask = smoothstep(-0.35, 0.52, ndl);
        float twi = exp(-pow((ndl + 0.06) / 0.28, 2.0));
        vec3 col = mix(uAtmoCol, uSunsetCol, twi * 0.58);
        gl_FragColor = vec4(col * uIntensity * 1.45, rim * sunMask * 0.92);
      }
    `,
  });
  root.add(new THREE.Mesh(haloGeo, haloMat));
  disposables.push(haloGeo, haloMat);

  // Analytical Shadowed Multi-Band Planetary Rings
  let ringMat: THREE.ShaderMaterial | null = null;
  if (hasRing) {
    const rGeo = new THREE.RingGeometry(radius * ringInner, radius * ringOuter, 128, 1);
    rGeo.rotateX(-Math.PI / 2);
    ringMat = new THREE.ShaderMaterial({
      transparent: true,
      side: THREE.DoubleSide,
      depthWrite: false,
      uniforms: {
        uInner: { value: radius * ringInner },
        uOuter: { value: radius * ringOuter },
        uPlanetRadius: { value: radius * 1.005 },
        uSunDir: { value: sharedSunDir.clone() },
        uSunPos: { value: sharedSunPos.clone() },
        uUseSunPos: { value: useSunPos },
        uRingTintA: { value: ringTintA.clone() },
        uRingTintB: { value: ringTintB.clone() },
      },
      vertexShader: /* glsl */ `
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vPlanetCenter;
        void main() {
          vLocalPos = position;
          vec4 wp = modelMatrix * vec4(position, 1.0);
          vWorldPos = wp.xyz;
          vPlanetCenter = (modelMatrix * vec4(0.0, 0.0, 0.0, 1.0)).xyz;
          gl_Position = projectionMatrix * viewMatrix * wp;
        }
      `,
      fragmentShader: /* glsl */ `
        uniform float uInner;
        uniform float uOuter;
        uniform float uPlanetRadius;
        uniform vec3 uSunDir;
        uniform vec3 uSunPos;
        uniform float uUseSunPos;
        uniform vec3 uRingTintA;
        uniform vec3 uRingTintB;
        varying vec3 vLocalPos;
        varying vec3 vWorldPos;
        varying vec3 vPlanetCenter;

        float ringDensity(float t) {
          if (t < 0.0 || t > 1.0) return 0.0;
          float env = smoothstep(0.0, 0.08, t) * smoothstep(1.0, 0.90, t);
          float cRing = smoothstep(0.0, 0.22, t) * (1.0 - smoothstep(0.22, 0.26, t)) * 0.34;
          float bRing = smoothstep(0.22, 0.27, t) * (1.0 - smoothstep(0.60, 0.625, t)) * 0.96;
          float aRing = smoothstep(0.675, 0.70, t) * (1.0 - smoothstep(0.96, 1.0, t)) * 0.68;
          float encke = 1.0 - exp(-pow((t - 0.87) / 0.012, 2.0)) * 0.88;
          float bands = 0.74 + 0.16 * sin(t * 92.0) + 0.10 * sin(t * 235.0 + 1.4);
          return clamp((cRing + bRing + aRing) * encke * bands * env, 0.0, 1.0);
        }

        void main() {
          float r = length(vLocalPos.xz);
          float t = (r - uInner) / max(0.001, uOuter - uInner);
          float dens = ringDensity(t);
          if (dens < 0.01) discard;

          vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
          vec3 V = normalize(cameraPosition - vWorldPos);

          vec3 oc = vWorldPos - vPlanetCenter;
          float b = dot(oc, L);
          float shadow = 1.0;
          if (b < 0.0) {
            float d2 = max(0.0, dot(oc, oc) - b * b);
            float penumbra = (sqrt(d2) - uPlanetRadius) / uPlanetRadius;
            shadow = smoothstep(-0.018, 0.032, penumbra);
          }

          float ang = atan(vLocalPos.z, vLocalPos.x);
          float grain = 0.88 + 0.12 * sin(t * 420.0 + sin(ang * 14.0) * 1.6);
          float fwd = pow(max(0.0, dot(-V, L)), 4.0) * 0.55;
          vec3 col = mix(uRingTintB, uRingTintA, smoothstep(0.15, 0.85, sin(t * 38.0) * 0.5 + 0.5));
          col *= grain * (0.04 + shadow * (1.28 + fwd));

          gl_FragColor = vec4(col, dens * 0.84);
        }
      `,
    });
    const ringMesh = new THREE.Mesh(rGeo, ringMat);
    ringMesh.quaternion.copy(ringQuat);
    root.add(ringMesh);
    disposables.push(rGeo, ringMat);
  }

  return {
    root,
    planetMesh,
    cloudMesh,
    setSunDir: (dir: THREE.Vector3) => {
      surfaceUniforms.uSunDir.value.copy(dir);
      haloMat.uniforms.uSunDir.value.copy(dir);
      if (cloudMat) cloudMat.uniforms.uSunDir.value.copy(dir);
      if (ringMat) ringMat.uniforms.uSunDir.value.copy(dir);
    },
    update: (timeSec: number, spinSpeed = 0.065) => {
      surfaceUniforms.uTime.value = timeSec;
      planetMesh.rotation.y = timeSec * spinSpeed;
      const cloudDrift = 0.22 + timeSec * 0.016;
      surfaceUniforms.uCloudRot.value = cloudDrift;
      if (cloudMesh && cloudMat) {
        cloudMesh.rotation.y = timeSec * spinSpeed;
        cloudMat.uniforms.uCloudRot.value = cloudDrift;
      }
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

/* ============================================================================
   3. Cratered Normal-Mapped 3D Moon
   ============================================================================ */
export function createCrateredMoon(
  radius: number,
  sunDir: THREE.Vector3,
  sunPos: THREE.Vector3 | null,
  tint: THREE.Color,
  seed: number,
): { mesh: THREE.Mesh; setSunDir: (dir: THREE.Vector3) => void; dispose: () => void } {
  const geo = new THREE.SphereGeometry(radius, 36, 28);
  const mat = new THREE.ShaderMaterial({
    uniforms: {
      uSunDir: { value: sunDir.clone().normalize() },
      uSunPos: { value: sunPos ? sunPos.clone() : new THREE.Vector3(0, 0, 0) },
      uUseSunPos: { value: sunPos ? 1.0 : 0.0 },
      uTint: { value: tint.clone() },
      uSeed: { value: seed },
    },
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;
      void main() {
        vLocalPos = position;
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        mat3 mm = mat3(modelMatrix);
        vMX = normalize(mm[0]);
        vMY = normalize(mm[1]);
        vMZ = normalize(mm[2]);
        vWorldNormal = normalize(mm * normal);
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uSunDir;
      uniform vec3 uSunPos;
      uniform float uUseSunPos;
      uniform vec3 uTint;
      uniform float uSeed;
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      varying vec3 vWorldNormal;
      varying vec3 vMX;
      varying vec3 vMY;
      varying vec3 vMZ;
      ${GLSL_NOISE}

      float moonH(vec3 p) {
        vec3 sp = p + vec3(uSeed);
        float maria = fbm(sp * 2.2, 4) * 0.35;
        vec2 c1 = voronoi3D(sp * 4.4);
        vec2 c2 = voronoi3D(sp * 11.2 + 3.7);
        float bowl1 = smoothstep(0.0, 0.32, c1.x) - exp(-pow((c1.x - 0.34) / 0.055, 2.0)) * 0.28;
        float bowl2 = smoothstep(0.0, 0.28, c2.x) - exp(-pow((c2.x - 0.30) / 0.06, 2.0)) * 0.16;
        return maria + bowl1 * 0.55 + bowl2 * 0.22;
      }

      void main() {
        vec3 p = normalize(vLocalPos);
        vec3 L = uUseSunPos > 0.5 ? normalize(uSunPos - vWorldPos) : normalize(uSunDir);
        vec3 up = abs(p.y) < 0.99 ? vec3(0.0, 1.0, 0.0) : vec3(1.0, 0.0, 0.0);
        vec3 T = normalize(cross(up, p));
        vec3 B = cross(p, T);
        float eps = 0.008;
        float h0 = moonH(p);
        float hx = moonH(normalize(p + T * eps));
        float hy = moonH(normalize(p + B * eps));
        vec3 localN = normalize(p - ((hx - h0) / eps) * 0.08 * T - ((hy - h0) / eps) * 0.08 * B);
        vec3 N = normalize(mat3(vMX, vMY, vMZ) * localN);

        float ndl = max(0.0, dot(N, L)) * smoothstep(-0.08, 0.18, dot(normalize(vWorldNormal), L));
        vec3 col = uTint * mix(0.42, 1.05, clamp(h0 + 0.35, 0.0, 1.0));
        gl_FragColor = vec4(col * (0.015 + ndl * 1.95), 1.0);
      }
    `,
  });
  const mesh = new THREE.Mesh(geo, mat);
  return {
    mesh,
    setSunDir: (dir: THREE.Vector3) => {
      mat.uniforms.uSunDir.value.copy(dir);
    },
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}

/* ============================================================================
   4. Detailed 3D Orbital Ring Station & Fantasy Brass Celestial Astrolabe
   ============================================================================ */
export function createOrbitalStation(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const hullMat = new THREE.MeshStandardMaterial({ color: 0x9aa4b2, roughness: 0.38, metalness: 0.78 });
  const darkHull = new THREE.MeshStandardMaterial({ color: 0x3b4452, roughness: 0.55, metalness: 0.72 });
  const warmGlow = new THREE.MeshBasicMaterial({ color: new THREE.Color(2.4, 1.65, 0.75) });
  const cyanGlow = new THREE.MeshBasicMaterial({ color: new THREE.Color(0.55, 2.1, 2.8) });
  const panelMat = new THREE.MeshStandardMaterial({ color: 0x1e385c, roughness: 0.22, metalness: 0.85 });
  disposables.push(hullMat, darkHull, warmGlow, cyanGlow, panelMat);

  const outerGeo = new THREE.TorusGeometry(0.052, 0.006, 12, 48);
  outerGeo.rotateX(Math.PI / 2);
  g.add(new THREE.Mesh(outerGeo, hullMat));
  disposables.push(outerGeo);

  const litGeo = new THREE.TorusGeometry(0.052, 0.0018, 8, 48);
  litGeo.rotateX(Math.PI / 2);
  const litBand = new THREE.Mesh(litGeo, warmGlow);
  litBand.position.y = 0.0045;
  g.add(litBand);
  disposables.push(litGeo);

  const spokeGeo = new THREE.BoxGeometry(0.104, 0.004, 0.005);
  disposables.push(spokeGeo);
  for (let i = 0; i < 4; i++) {
    const spoke = new THREE.Mesh(spokeGeo, darkHull);
    spoke.rotation.y = (i * Math.PI) / 4;
    g.add(spoke);
  }

  const spireGeo = new THREE.CylinderGeometry(0.007, 0.013, 0.068, 12);
  g.add(new THREE.Mesh(spireGeo, hullMat));
  disposables.push(spireGeo);

  const beaconGeo = new THREE.SphereGeometry(0.005, 10, 10);
  const beaconTop = new THREE.Mesh(beaconGeo, cyanGlow);
  beaconTop.position.y = 0.038;
  g.add(beaconTop);
  disposables.push(beaconGeo);

  const wingGeo = new THREE.BoxGeometry(0.044, 0.0012, 0.016);
  disposables.push(wingGeo);
  for (const dir of [-1, 1]) {
    const wing = new THREE.Mesh(wingGeo, panelMat);
    wing.position.set(dir * 0.076, 0, 0);
    g.add(wing);
  }

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

export function createFantasyAstrolabe(radius: number): {
  group: THREE.Group;
  update: (timeSec: number) => void;
  dispose: () => void;
} {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();
  const brassMat = new THREE.MeshStandardMaterial({
    color: 0xd4a66a,
    emissive: new THREE.Color(0x523018),
    emissiveIntensity: 0.45,
    roughness: 0.34,
    metalness: 0.82,
  });
  const emberMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(1.9, 1.05, 0.55) });
  disposables.push(brassMat, emberMat);

  const ring1Geo = new THREE.TorusGeometry(radius * 1.38, 0.0045, 10, 96);
  const ring1 = new THREE.Mesh(ring1Geo, brassMat);
  ring1.rotation.x = Math.PI * 0.42;
  group.add(ring1);
  disposables.push(ring1Geo);

  const ring2Geo = new THREE.TorusGeometry(radius * 1.54, 0.0032, 10, 96);
  const ring2 = new THREE.Mesh(ring2Geo, brassMat);
  ring2.rotation.set(Math.PI * 0.56, 0.38, 0.24);
  group.add(ring2);
  disposables.push(ring2Geo);

  const nodeGeo = new THREE.OctahedronGeometry(0.011, 0);
  disposables.push(nodeGeo);
  for (let i = 0; i < 8; i++) {
    const a = (i / 8) * Math.PI * 2;
    const node = new THREE.Mesh(nodeGeo, i % 2 === 0 ? emberMat : brassMat);
    node.position.set(Math.cos(a) * radius * 1.38, Math.sin(a) * radius * 1.38, 0);
    ring1.add(node);
  }

  return {
    group,
    update: (timeSec: number) => {
      ring1.rotation.z = timeSec * 0.05;
      ring2.rotation.y = 0.38 - timeSec * 0.035;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

/* ============================================================================
   5. Multi-Layer Animated Plasma Star + Prominence Loops + GLSL Corona
   ============================================================================ */
export function createCinematicStar(spec: SolarStarSpec, radius: number): StarAssembly {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();

  const coreCol = new THREE.Color(spec.hexCore);
  const midCol = new THREE.Color(spec.mid[0] / 255, spec.mid[1] / 255, spec.mid[2] / 255);
  const edgeCol = new THREE.Color(spec.halo[0] / 255, spec.halo[1] / 255, spec.halo[2] / 255);

  const starGeo = new THREE.SphereGeometry(radius, 56, 42);
  const starMat = new THREE.ShaderMaterial({
    uniforms: {
      uTime: { value: 2.8 },
      uCore: { value: coreCol },
      uMid: { value: midCol },
      uEdge: { value: edgeCol },
    },
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        vLocalPos = position;
        vec4 mv = modelViewMatrix * vec4(position, 1.0);
        vNormal = normalize(normalMatrix * normal);
        vViewDir = normalize(-mv.xyz);
        gl_Position = projectionMatrix * mv;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      uniform vec3 uCore;
      uniform vec3 uMid;
      uniform vec3 uEdge;
      varying vec3 vLocalPos;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      ${GLSL_NOISE}

      void main() {
        vec3 p = normalize(vLocalPos) * 4.6;
        vec3 warp = vec3(
          fbm(p + vec3(uTime * 0.09, -uTime * 0.06, 0.0), 3),
          fbm(p + vec3(4.2, uTime * 0.08, -uTime * 0.07), 3),
          fbm(p + vec3(-3.1, 2.7, uTime * 0.09), 3)
        );
        float gran = fbm(p * 1.75 + warp * 0.95, 5) * 0.5 + 0.5;
        float fine = ridgedFbm(p * 4.4 + warp * 0.55, 4);
        float spots = smoothstep(0.18, 0.34, fbm(p * 0.85 + vec3(1.8), 3) * 0.5 + 0.5);

        float ndv = max(0.0, dot(vNormal, vViewDir));
        float limbDark = pow(ndv, 0.65);
        float chromoRim = pow(1.0 - ndv, 3.6);

        float temp = clamp(gran * 0.58 + fine * 0.42, 0.0, 1.0) * (0.28 + 0.72 * spots);
        vec3 col = mix(uEdge * 0.85, uMid, smoothstep(0.16, 0.58, temp));
        col = mix(col, uCore, smoothstep(0.62, 0.95, temp));
        col *= (0.55 + 0.85 * limbDark);
        col += mix(uMid, uCore, 0.55) * chromoRim * 2.25;
        gl_FragColor = vec4(col * 1.52, 1.0);
      }
    `,
  });
  group.add(new THREE.Mesh(starGeo, starMat));
  disposables.push(starGeo, starMat);

  // 3D Magnetic Solar Prominence Loops
  const promMat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    uniforms: {
      uMid: { value: midCol.clone() },
      uEdge: { value: edgeCol.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uMid;
      uniform vec3 uEdge;
      varying vec2 vUv;
      void main() {
        float arch = sin(vUv.x * 3.14159265);
        float core = sin(vUv.y * 3.14159265);
        vec3 col = mix(uEdge, uMid * 1.4, arch * core);
        float alpha = pow(max(0.0, arch), 0.65) * pow(max(0.0, core), 1.5) * 0.95;
        gl_FragColor = vec4(col * 2.6, alpha);
      }
    `,
  });
  disposables.push(promMat);

  const loopConfigs = [
    { rotY: 0.4, rotZ: 0.25, span: 0.55, height: 1.46 },
    { rotY: 2.35, rotZ: -0.42, span: 0.48, height: 1.38 },
    { rotY: -1.45, rotZ: 0.58, span: 0.42, height: 1.32 },
  ];
  const promGroup = new THREE.Group();
  for (const lc of loopConfigs) {
    const pts: THREE.Vector3[] = [];
    for (let i = 0; i <= 20; i++) {
      const t = i / 20;
      const a = (t - 0.5) * lc.span;
      const lift = radius * (0.94 + Math.sin(t * Math.PI) * (lc.height - 0.94));
      pts.push(new THREE.Vector3(Math.cos(a) * lift, Math.sin(t * Math.PI) * radius * 0.14, Math.sin(a) * lift));
    }
    const tubeGeo = new THREE.TubeGeometry(new THREE.CatmullRomCurve3(pts), 28, radius * 0.034, 8, false);
    const loopMesh = new THREE.Mesh(tubeGeo, promMat);
    loopMesh.rotation.set(0, lc.rotY, lc.rotZ);
    promGroup.add(loopMesh);
    disposables.push(tubeGeo);
  }
  group.add(promGroup);

  // Dynamic Billboard GLSL Corona + Radial Streamers + Subtle Anamorphic Flare
  const coronaGeo = new THREE.PlaneGeometry(1, 1);
  const coronaMat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    uniforms: {
      uTime: { value: 2.8 },
      uCore: { value: coreCol.clone() },
      uMid: { value: midCol.clone() },
      uEdge: { value: edgeCol.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() {
        vUv = uv;
        vec4 mvCenter = modelViewMatrix * vec4(0.0, 0.0, 0.0, 1.0);
        vec2 scale = vec2(length(modelMatrix[0].xyz), length(modelMatrix[1].xyz));
        mvCenter.xy += position.xy * scale;
        gl_Position = projectionMatrix * mvCenter;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      uniform vec3 uCore;
      uniform vec3 uMid;
      uniform vec3 uEdge;
      varying vec2 vUv;
      ${GLSL_NOISE}

      void main() {
        vec2 p = vUv * 2.0 - 1.0;
        float r = length(p);
        if (r > 1.0) discard;
        float ang = atan(p.y, p.x);

        float rays = 0.65
          + 0.25 * sin(ang * 7.0 + uTime * 0.2)
          + 0.18 * sin(ang * 13.0 - uTime * 0.15)
          + 0.22 * snoise(vec3(cos(ang) * 2.6, sin(ang) * 2.6, r * 2.5 - uTime * 0.2));

        float inner = exp(-r * 6.8);
        float mid = exp(-r * 3.1) * rays;
        float outer = pow(max(0.0, 1.0 - r), 2.8) * rays * 0.35;

        float anam = exp(-abs(p.y) * 34.0) * exp(-abs(p.x) * 2.6) * 0.62;
        float anamCore = exp(-abs(p.y) * 95.0) * exp(-abs(p.x) * 4.2) * 0.90;

        vec3 col = uCore * (inner * 2.15 + anamCore * 1.35)
                 + uMid  * (mid * 1.32 + anam * 0.85)
                 + uEdge * (outer * 1.12);
        float alpha = clamp(inner + mid * 0.72 + outer + anam * 0.58, 0.0, 1.0);
        gl_FragColor = vec4(col, alpha);
      }
    `,
  });
  const coronaQuad = new THREE.Mesh(coronaGeo, coronaMat);
  coronaQuad.scale.set(radius * 9.2, radius * 9.2, 1);
  group.add(coronaQuad);
  disposables.push(coronaGeo, coronaMat);

  return {
    group,
    update: (timeSec: number) => {
      starMat.uniforms.uTime.value = timeSec + 2.8;
      coronaMat.uniforms.uTime.value = timeSec + 2.8;
      promGroup.rotation.y = timeSec * 0.08;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

export function createBinaryPlasmaBridge(
  posA: THREE.Vector3,
  posB: THREE.Vector3,
  colA: THREE.Color,
  colB: THREE.Color,
): StarAssembly {
  const mid = posA.clone().add(posB).multiplyScalar(0.5);
  const span = posA.distanceTo(posB);
  const perp = new THREE.Vector3(-(posB.z - posA.z), 0, posB.x - posA.x).normalize();
  const c1 = mid.clone().addScaledVector(perp, span * 0.24).add(new THREE.Vector3(0, span * 0.12, 0));
  const c2 = mid.clone().addScaledVector(perp, -span * 0.22).add(new THREE.Vector3(0, -span * 0.08, 0));

  const curve = new THREE.CatmullRomCurve3([posA, c1, c2, posB]);
  const geo = new THREE.TubeGeometry(curve, 40, Math.max(0.008, span * 0.045), 10, false);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    uniforms: {
      uTime: { value: 0 },
      uColA: { value: colA.clone() },
      uColB: { value: colB.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      uniform vec3 uColA;
      uniform vec3 uColB;
      varying vec2 vUv;
      void main() {
        float flow = sin(vUv.x * 18.0 - uTime * 3.5) * 0.5 + 0.5;
        float core = sin(vUv.y * 3.14159265);
        float ends = sin(vUv.x * 3.14159265);
        vec3 col = mix(uColA, uColB, vUv.x) * (1.2 + flow * 1.1);
        gl_FragColor = vec4(col, pow(max(0.0, core), 1.6) * pow(max(0.0, ends), 0.5) * 0.72);
      }
    `,
  });
  const group = new THREE.Group();
  group.add(new THREE.Mesh(geo, mat));
  return {
    group,
    update: (timeSec: number) => {
      mat.uniforms.uTime.value = timeSec;
    },
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}

/* ============================================================================
   6. Gargantua-Class Relativistic Black Hole / Singularity
   ============================================================================ */
export function createRelativisticBlackHole(radius: number): StarAssembly {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();

  const ehGeo = new THREE.SphereGeometry(radius, 56, 42);
  const ehMat = new THREE.ShaderMaterial({
    vertexShader: /* glsl */ `
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        vec4 mv = modelViewMatrix * vec4(position, 1.0);
        vNormal = normalize(normalMatrix * normal);
        vViewDir = normalize(-mv.xyz);
        gl_Position = projectionMatrix * mv;
      }
    `,
    fragmentShader: /* glsl */ `
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        float ndv = max(0.0, dot(vNormal, vViewDir));
        float photonRing = pow(1.0 - ndv, 14.0) * 3.2 + pow(1.0 - ndv, 28.0) * 5.2;
        gl_FragColor = vec4(vec3(1.0, 0.72, 0.36) * photonRing, 1.0);
      }
    `,
  });
  const ehMesh = new THREE.Mesh(ehGeo, ehMat);
  ehMesh.renderOrder = 2;
  group.add(ehMesh);
  disposables.push(ehGeo, ehMat);

  // Swirling Turbulent Doppler-Beamed Accretion Disk
  const diskInner = radius * 1.24;
  const diskOuter = radius * 4.75;
  const diskGeo = new THREE.RingGeometry(diskInner, diskOuter, 128, 10);
  diskGeo.rotateX(-Math.PI / 2);
  const diskMat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uInner: { value: diskInner },
      uOuter: { value: diskOuter },
      uTime: { value: 4.2 },
    },
    vertexShader: /* glsl */ `
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      void main() {
        vLocalPos = position;
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uInner;
      uniform float uOuter;
      uniform float uTime;
      varying vec3 vLocalPos;
      varying vec3 vWorldPos;
      ${GLSL_NOISE}

      void main() {
        float r = length(vLocalPos.xz);
        float t = clamp((r - uInner) / (uOuter - uInner), 0.0, 1.0);
        float ang = atan(vLocalPos.z, vLocalPos.x);

        float swirlAng = ang + 5.8 / (t + 0.32) - uTime * 0.75;
        vec3 p = vec3(cos(swirlAng) * (1.8 + t * 4.5), t * 6.5, sin(swirlAng) * (1.8 + t * 4.5));
        float f1 = fbm(p * 1.4, 4) * 0.5 + 0.5;
        float f2 = ridgedFbm(vec3(cos(swirlAng * 1.5) * 3.0, t * 14.0, sin(swirlAng * 1.5) * 3.0), 4);
        float streaks = 0.52 + 0.48 * sin(t * 48.0 + f1 * 6.0);

        float env = smoothstep(0.0, 0.07, t) * pow(max(0.0, 1.0 - t), 1.55);
        float density = clamp((f1 * 0.55 + f2 * 0.65) * streaks * env, 0.0, 1.0);

        vec3 tangentDir = normalize(vec3(-vLocalPos.z, 0.0, vLocalPos.x));
        vec3 toCam = normalize(cameraPosition - vWorldPos);
        float doppler = clamp(dot(tangentDir, toCam) * 0.55 + 1.0, 0.52, 1.72);

        vec3 innerHot = vec3(3.8, 3.1, 2.2);
        vec3 midGold  = vec3(2.5, 1.15, 0.34);
        vec3 outerRed = vec3(0.95, 0.22, 0.06);
        vec3 col = t < 0.28
          ? mix(innerHot, midGold, t / 0.28)
          : mix(midGold, outerRed, (t - 0.28) / 0.72);

        float isco = exp(-t * 16.0) * 1.85;
        col = (col * (0.65 + f2 * 0.85) + innerHot * isco) * doppler;

        gl_FragColor = vec4(col * env * 1.25, clamp(density * 1.35 + isco * 0.6, 0.0, 1.0));
      }
    `,
  });
  group.add(new THREE.Mesh(diskGeo, diskMat));
  disposables.push(diskGeo, diskMat);

  // Gravitationally Lensed Einstein Arch Billboard
  const lensGeo = new THREE.PlaneGeometry(1, 1);
  const lensMat = new THREE.ShaderMaterial({
    transparent: true,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: { uTime: { value: 4.2 } },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() {
        vUv = uv;
        vec4 mvCenter = modelViewMatrix * vec4(0.0, 0.0, 0.0, 1.0);
        vec2 scale = vec2(length(modelMatrix[0].xyz), length(modelMatrix[1].xyz));
        mvCenter.xy += position.xy * scale;
        gl_Position = projectionMatrix * mvCenter;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      varying vec2 vUv;
      ${GLSL_NOISE}

      void main() {
        vec2 p = vUv * 2.0 - 1.0;
        float r = length(p);
        if (r > 1.0) discard;
        float ehR = 0.218;
        float dr = r - ehR;
        if (dr < 0.002) discard;

        float ang = atan(p.y, p.x);
        float swirl = fbm(vec3(cos(ang) * 3.5, sin(ang) * 3.5, r * 10.0 - uTime * 0.35), 4) * 0.5 + 0.5;

        float upperArch = exp(-pow((r - (ehR + 0.068)) / 0.048, 2.0)) * smoothstep(-0.12, 0.42, p.y / max(0.01, r));
        float lowerArch = exp(-pow((r - (ehR + 0.052)) / 0.038, 2.0)) * smoothstep(-0.08, 0.48, -p.y / max(0.01, r)) * 0.56;
        float photon = exp(-pow((r - (ehR + 0.006)) / 0.010, 2.0)) * 1.9;
        float bloom = exp(-max(0.0, dr) * 5.8) * 0.34 * smoothstep(0.002, 0.025, dr);

        float asym = 1.0 - p.x * 0.46;
        vec3 col = vec3(3.2, 2.4, 1.45) * photon
                 + mix(vec3(1.65, 0.52, 0.12), vec3(2.8, 1.75, 0.85), swirl) * (upperArch + lowerArch) * asym * 1.25
                 + vec3(1.05, 0.36, 0.11) * bloom;
        float alpha = clamp(photon * 0.72 + (upperArch + lowerArch) * 0.82 + bloom, 0.0, 1.0);
        gl_FragColor = vec4(col, alpha);
      }
    `,
  });
  const lensQuad = new THREE.Mesh(lensGeo, lensMat);
  lensQuad.scale.set(radius * 9.2, radius * 9.2, 1);
  group.add(lensQuad);
  disposables.push(lensGeo, lensMat);

  // Twin Relativistic Polar Plasma Jets
  const jetMat = new THREE.ShaderMaterial({
    transparent: true,
    depthWrite: false,
    side: THREE.DoubleSide,
    blending: THREE.AdditiveBlending,
    uniforms: { uTime: { value: 4.2 } },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      void main() {
        vUv = uv;
        vec4 mv = modelViewMatrix * vec4(position, 1.0);
        vNormal = normalize(normalMatrix * normal);
        vViewDir = normalize(-mv.xyz);
        gl_Position = projectionMatrix * mv;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      varying vec2 vUv;
      varying vec3 vNormal;
      varying vec3 vViewDir;
      ${GLSL_NOISE}

      void main() {
        float h = vUv.y;
        float edge = pow(abs(dot(vNormal, vViewDir)), 2.55);
        float coreBeam = pow(abs(dot(vNormal, vViewDir)), 7.0);
        float knot = fbm(vec3(vUv.x * 8.0, h * 11.0 - uTime * 1.1, 1.3), 4) * 0.5 + 0.5;
        float fade = smoothstep(0.0, 0.16, h) * pow(max(0.0, 1.0 - h), 1.85);
        vec3 col = mix(vec3(0.28, 0.44, 1.35), vec3(1.55, 2.15, 3.0), coreBeam * (1.0 - h * 0.65));
        float alpha = (edge * 0.55 + coreBeam * 0.85) * fade * (0.42 + 0.58 * knot) * 0.68;
        gl_FragColor = vec4(col * (0.65 + 0.55 * knot), alpha);
      }
    `,
  });
  disposables.push(jetMat);

  const jetLen = radius * 7.6;
  const jetGeo = new THREE.CylinderGeometry(radius * 0.66, radius * 0.07, jetLen, 24, 1, true);
  disposables.push(jetGeo);
  for (const dir of [1, -1]) {
    const jet = new THREE.Mesh(jetGeo, jetMat);
    jet.position.y = dir * (radius * 0.8 + jetLen * 0.5);
    if (dir < 0) jet.rotation.x = Math.PI;
    group.add(jet);
  }

  return {
    group,
    update: (timeSec: number) => {
      const t = timeSec + 4.2;
      diskMat.uniforms.uTime.value = t;
      lensMat.uniforms.uTime.value = t;
      jetMat.uniforms.uTime.value = t;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

/* ============================================================================
   7. Ecliptic Dust, Habitable Zone Mist, Fading Trails, Asteroids & Space Props
   ============================================================================ */
export function createEclipticDustDisk(
  innerR: number,
  outerR: number,
  tint: THREE.Color,
): { mesh: THREE.Mesh; dispose: () => void } {
  const geo = new THREE.RingGeometry(innerR, outerR, 96, 1);
  geo.rotateX(-Math.PI / 2);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uInner: { value: innerR },
      uOuter: { value: outerR },
      uTint: { value: tint.clone() },
    },
    vertexShader: /* glsl */ `
      varying vec3 vPos;
      void main() { vPos = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform float uInner;
      uniform float uOuter;
      uniform vec3 uTint;
      varying vec3 vPos;
      ${GLSL_NOISE}
      void main() {
        float r = length(vPos.xz);
        float t = clamp((r - uInner) / max(0.001, uOuter - uInner), 0.0, 1.0);
        float ang = atan(vPos.z, vPos.x);
        float swirl = fbm(vec3(cos(ang + t * 3.0) * 2.2, t * 4.0, sin(ang + t * 3.0) * 2.2), 3) * 0.5 + 0.5;
        float radial = smoothstep(0.0, 0.28, t) * pow(max(0.0, 1.0 - t), 2.8);
        gl_FragColor = vec4(uTint * (0.35 + swirl * 0.75), radial * 0.12);
      }
    `,
  });
  return {
    mesh: new THREE.Mesh(geo, mat),
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}

export function createHabitableZoneMist(innerR: number, outerR: number): { mesh: THREE.Mesh; dispose: () => void } {
  const midR = (innerR + outerR) * 0.5;
  const halfW = Math.max(0.03, (outerR - innerR) * 0.5);
  const geo = new THREE.RingGeometry(Math.max(0.1, midR - halfW * 1.9), midR + halfW * 1.9, 96, 1);
  geo.rotateX(-Math.PI / 2);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uMid: { value: midR },
      uSigma: { value: halfW * 0.72 },
    },
    vertexShader: /* glsl */ `
      varying vec3 vP;
      void main() { vP = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform float uMid;
      uniform float uSigma;
      varying vec3 vP;
      void main() {
        float r = length(vP.xz);
        float g = exp(-pow((r - uMid) / max(0.01, uSigma), 2.0));
        gl_FragColor = vec4(vec3(0.22, 0.58, 0.74), g * 0.13);
      }
    `,
  });
  return {
    mesh: new THREE.Mesh(geo, mat),
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}

export function createFadingOrbitTrail(
  orbitR: number,
  planetAngle: number,
  tint: THREE.Color,
  thickness = 0.0018,
): { mesh: THREE.Mesh; dispose: () => void } {
  const geo = new THREE.TorusGeometry(orbitR, thickness, 6, 128);
  geo.rotateX(Math.PI / 2);
  const mat = new THREE.ShaderMaterial({
    transparent: true,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
    uniforms: {
      uTint: { value: tint.clone() },
      uAngle: { value: planetAngle },
    },
    vertexShader: /* glsl */ `
      varying vec3 vPos;
      void main() { vPos = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uTint;
      uniform float uAngle;
      varying vec3 vPos;
      void main() {
        float ang = atan(vPos.z, vPos.x);
        float d = mod(uAngle - ang + 6.2831853, 6.2831853) / 6.2831853;
        float trail = 0.12 + pow(max(0.0, 1.0 - d), 3.2) * 0.92;
        gl_FragColor = vec4(uTint * (0.85 + pow(max(0.0, 1.0 - d), 5.0) * 1.15), trail * 0.54);
      }
    `,
  });
  return {
    mesh: new THREE.Mesh(geo, mat),
    dispose: () => {
      geo.dispose();
      mat.dispose();
    },
  };
}

export function createRichAsteroidBelt(
  seed: string,
  beltR: number,
  beltW: number,
  yCenter: number,
  count = 720,
): { group: THREE.Group; beltMesh: THREE.InstancedMesh; dispose: () => void } {
  const disposables: Disposable[] = [];
  const group = new THREE.Group();
  const rand = random(`${seed}:rich-belt-v1`);

  const baseGeo = new THREE.IcosahedronGeometry(0.0046, 1);
  const pos = baseGeo.attributes.position as THREE.BufferAttribute;
  for (let i = 0; i < pos.count; i++) {
    const x = pos.getX(i);
    const y = pos.getY(i);
    const z = pos.getZ(i);
    const n = 0.72 + 0.42 * Math.sin(x * 380 + y * 240) * Math.cos(z * 310 - x * 190);
    pos.setXYZ(i, x * n * 1.18, y * n * 0.78, z * n);
  }
  baseGeo.computeVertexNormals();

  const mat = new THREE.MeshStandardMaterial({
    color: 0xffffff,
    roughness: 0.92,
    metalness: 0.08,
    flatShading: true,
  });
  disposables.push(baseGeo, mat);

  const inst = new THREE.InstancedMesh(baseGeo, mat, count);
  const dummy = new THREE.Object3D();
  const col = new THREE.Color();
  for (let i = 0; i < count; i++) {
    const ang = (i / count) * Math.PI * 2 + (rand() - 0.5) * 0.18;
    const r = beltR + (rand() - 0.5) * beltW * 1.35;
    const y = yCenter + (rand() - 0.5) * 0.030;
    const sc = 0.35 + Math.pow(rand(), 2.2) * 1.85;
    dummy.position.set(Math.cos(ang) * r, y, Math.sin(ang) * r);
    dummy.scale.set(sc * (0.8 + rand() * 0.5), sc * (0.6 + rand() * 0.4), sc * (0.8 + rand() * 0.5));
    dummy.rotation.set(rand() * Math.PI * 2, rand() * Math.PI * 2, rand() * Math.PI * 2);
    dummy.updateMatrix();
    inst.setMatrixAt(i, dummy.matrix);

    const tone = 0.34 + rand() * 0.42;
    col.setRGB(tone * 1.12, tone * 0.98, tone * 0.86);
    inst.setColorAt(i, col);
  }
  inst.instanceMatrix.needsUpdate = true;
  if (inst.instanceColor) inst.instanceColor.needsUpdate = true;
  group.add(inst);

  const dust = createEclipticDustDisk(
    Math.max(0.1, beltR - beltW * 0.85),
    beltR + beltW * 0.85,
    new THREE.Color(0xa68c72),
  );
  dust.mesh.position.y = yCenter;
  group.add(dust.mesh);
  disposables.push(dust);

  return {
    group,
    beltMesh: inst,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

export function createJumpGate(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const metal = new THREE.MeshStandardMaterial({ color: 0x7b8898, roughness: 0.36, metalness: 0.82 });
  const glowMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(0.55, 2.2, 3.2) });
  disposables.push(metal, glowMat);

  const rimGeo = new THREE.TorusGeometry(0.052, 0.006, 10, 36);
  g.add(new THREE.Mesh(rimGeo, metal));
  disposables.push(rimGeo);

  const pylonGeo = new THREE.BoxGeometry(0.013, 0.026, 0.013);
  const tipGeo = new THREE.SphereGeometry(0.0042, 8, 8);
  disposables.push(pylonGeo, tipGeo);
  for (let i = 0; i < 3; i++) {
    const a = (i / 3) * Math.PI * 2;
    const pylon = new THREE.Mesh(pylonGeo, metal);
    pylon.position.set(Math.cos(a) * 0.060, Math.sin(a) * 0.060, 0);
    pylon.rotation.z = a - Math.PI / 2;
    g.add(pylon);
    const tip = new THREE.Mesh(tipGeo, glowMat);
    tip.position.set(Math.cos(a) * 0.045, Math.sin(a) * 0.045, 0);
    g.add(tip);
  }

  const portalGeo = new THREE.CircleGeometry(0.046, 32);
  const portalMat = new THREE.ShaderMaterial({
    transparent: true,
    side: THREE.DoubleSide,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }
    `,
    fragmentShader: /* glsl */ `
      varying vec2 vUv;
      ${GLSL_NOISE}
      void main() {
        vec2 p = vUv * 2.0 - 1.0;
        float r = length(p);
        if (r > 1.0) discard;
        float ang = atan(p.y, p.x);
        float swirl = fbm(vec3(cos(ang + r * 5.0) * 2.5, sin(ang + r * 5.0) * 2.5, r * 4.0), 3) * 0.5 + 0.5;
        float ring = pow(r, 2.4) * 1.4 + (1.0 - r) * 0.45;
        vec3 col = mix(vec3(0.25, 0.85, 1.8), vec3(1.6, 2.5, 3.2), swirl * ring);
        gl_FragColor = vec4(col, (0.35 + swirl * 0.55) * smoothstep(1.0, 0.72, r));
      }
    `,
  });
  g.add(new THREE.Mesh(portalGeo, portalMat));
  disposables.push(portalGeo, portalMat);

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

export function createSpaceComet(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const coreGeo = new THREE.IcosahedronGeometry(0.012, 1);
  const coreMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(1.4, 2.1, 2.8) });
  g.add(new THREE.Mesh(coreGeo, coreMat));
  disposables.push(coreGeo, coreMat);

  const tailGeo = new THREE.ConeGeometry(0.018, 0.14, 16, 1, true);
  tailGeo.rotateZ(-Math.PI / 2);
  tailGeo.translate(0.072, 0, 0);
  const tailMat = new THREE.MeshBasicMaterial({
    color: new THREE.Color(0.45, 1.4, 2.4),
    transparent: true,
    opacity: 0.42,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.DoubleSide,
  });
  g.add(new THREE.Mesh(tailGeo, tailMat));
  disposables.push(tailGeo, tailMat);

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}

export function createPulsarNode(): { group: THREE.Group; dispose: () => void } {
  const disposables: Disposable[] = [];
  const g = new THREE.Group();
  const coreGeo = new THREE.SphereGeometry(0.022, 24, 18);
  const coreMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(2.2, 2.6, 3.6) });
  g.add(new THREE.Mesh(coreGeo, coreMat));
  disposables.push(coreGeo, coreMat);

  const beamGeo = new THREE.ConeGeometry(0.026, 0.24, 16, 1, true);
  const beamMat = new THREE.MeshBasicMaterial({
    color: new THREE.Color(0.65, 1.65, 3.2),
    transparent: true,
    opacity: 0.52,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.DoubleSide,
  });
  disposables.push(beamGeo, beamMat);

  for (const dir of [1, -1]) {
    const b = new THREE.Mesh(beamGeo, beamMat);
    b.position.y = dir * 0.125;
    if (dir > 0) b.rotation.x = Math.PI;
    g.add(b);
  }
  g.rotation.z = 0.42;

  return {
    group: g,
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
