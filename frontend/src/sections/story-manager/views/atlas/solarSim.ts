import { random, type RGB } from "./engine";
import type { OrbitalStyle } from "./presets";

/* ============================================================================
   HearthWrite Shared Solar System Simulation (1:1 Parity for 2D & 3D Orrery)
   Both renderOrbital (2D Canvas) and buildThreeOrbital (Three.js 3D) consume
   this single deterministic model so stars, binaries, planets, orbital radii,
   angles, rings, moons, and asteroid belts match identically across views.
============================================================================ */

export type SolarPlanetKind = "gas" | "ocean" | "arid" | "ice" | "rock";

export type SolarStarSpec = {
  spectral: "G" | "M" | "B" | "K" | "D";
  core: RGB;
  mid: RGB;
  halo: RGB;
  hexCore: number;
  hexEdge: number;
  haloCss: string;
  /** Normalized radius relative to system scale (approx 0.075..0.115 in 3D units) */
  radiusNorm: number;
};

export type SolarMoonSpec = {
  angle: number;
  /** Multiple of parent planet radius */
  distMult: number;
  /** Multiple of parent planet radius */
  radiusMult: number;
};

export type SolarPlanetSpec = {
  index: number;
  kind: SolarPlanetKind;
  /** Normalized orbital radius fraction (0..1 mapped to [minR..maxR] in both 2D & 3D) */
  orbitFrac: number;
  /** Exact orbital angle in radians (0..2PI) — identical in 2D and 3D! */
  angle: number;
  /** Normalized planet radius (approx 0.020..0.064 in 3D units) */
  radiusNorm: number;
  baseColor: RGB;
  atmoHex: number;
  hasRing: boolean;
  ringTilt: number;
  ringScale: number;
  texSeed: number;
  spinSpeed: number;
  moons: SolarMoonSpec[];
};

export type SolarAsteroidSpec = {
  angle: number;
  /** Radial jitter in [-0.5..0.5] */
  radialJitter: number;
  /** Vertical jitter in [-0.5..0.5] */
  yJitter: number;
  scale: number;
};

export type SolarBeltSpec = {
  enabled: boolean;
  orbitFrac: number;
  widthFrac: number;
  asteroids: SolarAsteroidSpec[];
};

export type SolarJumpGateSpec = {
  orbitFrac: number;
  angle: number;
  label: string;
};

export type SolarSystemSimulation = {
  seed: string;
  style: OrbitalStyle;
  nebulaPaletteIndex: number;
  isBinary: boolean;
  isSingularity: boolean;
  binaryAngle: number;
  binarySepNorm: number;
  primaryStar: SolarStarSpec;
  secondaryStar: SolarStarSpec | null;
  habitableMinFrac: number;
  habitableMaxFrac: number;
  planets: SolarPlanetSpec[];
  jumpGates: SolarJumpGateSpec[];
  belt: SolarBeltSpec;
  planeTilt: number;
  spokeCount: number;
};

const STAR_CLASSES: readonly SolarStarSpec[] = [
  {
    spectral: "G",
    core: [255, 248, 223],
    mid: [244, 168, 92],
    halo: [184, 92, 58],
    hexCore: 0xfff8df,
    hexEdge: 0xe6843c,
    haloCss: "rgba(255, 178, 86, 0.75)",
    radiusNorm: 0.092,
  },
  {
    spectral: "M",
    core: [255, 224, 198],
    mid: [228, 94, 58],
    halo: [152, 42, 34],
    hexCore: 0xffe4cc,
    hexEdge: 0xd4462a,
    haloCss: "rgba(228, 92, 54, 0.75)",
    radiusNorm: 0.112,
  },
  {
    spectral: "B",
    core: [234, 244, 255],
    mid: [132, 186, 248],
    halo: [64, 108, 184],
    hexCore: 0xeaf4ff,
    hexEdge: 0x5c96e6,
    haloCss: "rgba(112, 168, 244, 0.75)",
    radiusNorm: 0.098,
  },
  {
    spectral: "K",
    core: [255, 238, 206],
    mid: [226, 134, 68],
    halo: [164, 72, 42],
    hexCore: 0xffeec8,
    hexEdge: 0xd97a38,
    haloCss: "rgba(232, 142, 68, 0.72)",
    radiusNorm: 0.084,
  },
  {
    spectral: "D",
    core: [246, 250, 255],
    mid: [192, 214, 236],
    halo: [112, 136, 168],
    hexCore: 0xf6faff,
    hexEdge: 0x9bb8d8,
    haloCss: "rgba(176, 204, 236, 0.72)",
    radiusNorm: 0.072,
  },
];

const PLANET_STYLE: Record<SolarPlanetKind, { color: RGB; atmoHex: number }> = {
  rock:  { color: [168, 152, 144], atmoHex: 0xc2b6a8 },
  arid:  { color: [198, 112, 72],  atmoHex: 0xe68452 },
  ocean: { color: [78, 148, 170],  atmoHex: 0x6cd2e8 },
  gas:   { color: [208, 168, 114], atmoHex: 0xe6c288 },
  ice:   { color: [122, 162, 202], atmoHex: 0x7cb8f2 },
};

export function simulateSolarSystem(seed: string, rawStyle?: string): SolarSystemSimulation {
  const style: OrbitalStyle =
    rawStyle === "binary" || rawStyle === "singularity" || rawStyle === "frontier"
      ? rawStyle
      : "standard";
  const rand = random(`${seed}:solar-unified-v2:${style}`);

  const nebulaPaletteIndex = Math.floor(rand() * 4);
  const isSingularity = style === "singularity";
  const isBinary = style === "binary" || (style === "standard" && rand() < 0.22);
  const primaryStar = STAR_CLASSES[Math.floor(rand() * STAR_CLASSES.length)];
  const secondaryStar = isBinary ? STAR_CLASSES[Math.floor(rand() * STAR_CLASSES.length)] : null;
  const binaryAngle = rand() * Math.PI * 2;
  const binarySepNorm = 0.085 + rand() * 0.04;
  const habitableMinFrac = isSingularity ? -1 : 0.24 + (rand() - 0.5) * 0.04;
  const habitableMaxFrac = isSingularity ? -1 : habitableMinFrac + 0.19;

  const planetCount = 4 + Math.floor(rand() * 5); // 4 to 8 planets
  const planets: SolarPlanetSpec[] = [];
  let ringsAssigned = 0;
  const maxRings = 1 + Math.floor(rand() * 2); // 1 or 2 ringed giants

  for (let i = 0; i < planetCount; i++) {
    const t = planetCount === 1 ? 0.5 : i / (planetCount - 1);
    const orbitFrac = Math.max(0.02, Math.min(0.98, Math.pow(t, 1.04) + (rand() - 0.5) * 0.03));
    const angle = rand() * Math.PI * 2;

    // Physically coherent orbital zone planet types (inner rocky/arid -> habitable ocean -> outer gas/ice giants)
    let kind: SolarPlanetKind;
    if (t < 0.22) {
      kind = rand() < 0.55 ? "rock" : "arid";
    } else if (t < 0.48) {
      kind = rand() < 0.52 ? "ocean" : rand() < 0.5 ? "arid" : "rock";
    } else if (t < 0.8) {
      kind = rand() < 0.62 ? "gas" : "ice";
    } else {
      kind = rand() < 0.65 ? "ice" : "gas";
    }

    const radiusNorm =
      kind === "gas"
        ? 0.046 + rand() * 0.016
        : kind === "ice"
          ? 0.034 + rand() * 0.012
          : kind === "ocean"
            ? 0.03 + rand() * 0.008
            : 0.02 + rand() * 0.011;

    const hasRing =
      ringsAssigned < maxRings && (kind === "gas" || (kind === "ice" && rand() < 0.35));
    if (hasRing) ringsAssigned++;

    const ringTilt = (rand() - 0.5) * 0.65;
    const ringScale = 1.9 + rand() * 0.45;
    const moonCount =
      kind === "gas"
        ? 1 + Math.floor(rand() * 3)
        : kind === "ocean" || kind === "ice"
          ? rand() < 0.7 ? 1 : 0
          : rand() < 0.25 ? 1 : 0;

    const moons: SolarMoonSpec[] = [];
    for (let m = 0; m < moonCount; m++) {
      moons.push({
        angle: rand() * Math.PI * 2,
        distMult: 2.0 + m * 0.72 + rand() * 0.3,
        radiusMult: 0.18 + rand() * 0.1,
      });
    }

    const style = PLANET_STYLE[kind];
    planets.push({
      index: i,
      kind,
      orbitFrac,
      angle,
      radiusNorm,
      baseColor: style.color,
      atmoHex: style.atmoHex,
      hasRing,
      ringTilt,
      ringScale,
      texSeed: Math.floor(rand() * 10000),
      spinSpeed: 0.14 + rand() * 0.22,
      moons,
    });
  }

  // Deterministic asteroid belt (mid-system or outer Kuiper belt)
  const beltRoll = rand();
  const beltEnabled = beltRoll > 0.22;
  const beltOrbitFrac = beltRoll > 0.62 ? 0.88 : 0.44 + (rand() - 0.5) * 0.08;
  const beltWidthFrac = 0.08 + rand() * 0.04;
  const asteroidCount = beltEnabled ? 140 : 0;
  const asteroids: SolarAsteroidSpec[] = [];
  for (let a = 0; a < asteroidCount; a++) {
    asteroids.push({
      angle: (a / asteroidCount) * Math.PI * 2 + (rand() - 0.5) * 0.14,
      radialJitter: rand() - 0.5,
      yJitter: rand() - 0.5,
      scale: 0.5 + rand() * 1.1,
    });
  }

  const jumpGates: SolarJumpGateSpec[] = [];
  if (style === "frontier" || (style === "standard" && rand() < 0.45)) {
    const gateCount = style === "frontier" ? 3 : 2;
    const gateNames = ["GATE-ALPHA", "GATE-SIGMA", "GATE-OMEGA"];
    for (let g = 0; g < gateCount; g++) {
      jumpGates.push({
        orbitFrac: 0.96 + (g % 2) * 0.08,
        angle: (g / gateCount) * Math.PI * 2 + rand() * 0.7,
        label: gateNames[g % gateNames.length],
      });
    }
  }

  return {
    seed,
    style,
    nebulaPaletteIndex,
    isBinary,
    isSingularity,
    binaryAngle,
    binarySepNorm,
    primaryStar,
    secondaryStar,
    habitableMinFrac,
    habitableMaxFrac,
    planets,
    jumpGates,
    belt: {
      enabled: beltEnabled,
      orbitFrac: beltOrbitFrac,
      widthFrac: beltWidthFrac,
      asteroids,
    },
    planeTilt: (rand() - 0.5) * 0.65,
    spokeCount: [8, 12, 16][Math.floor(rand() * 3)],
  };
}
