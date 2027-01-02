import { random, type RGB } from "./engine";
import type { PlanetStyle } from "./presets";

/* ============================================================================
   HearthWrite Shared Planetary Globe Simulation (1:1 Parity for 2D & 3D)
   Drives both renderPlanet (2D spherical raycast) and buildThreePlanet (3D)
   so continents, clouds, rings, moons, and orbital stations stay synced.
   Deterministically exposes all 8 planetary archetypes:
   terran, ecumenopolis, arid, oceanic, volcanic, ice, gas, rock.
============================================================================ */

export type PlanetArchetype =
  | "terran"
  | "ecumenopolis"
  | "arid"
  | "oceanic"
  | "volcanic"
  | "ice"
  | "gas"
  | "rock";

export const PLANET_ARCHETYPES: readonly PlanetArchetype[] = [
  "terran",
  "ecumenopolis",
  "arid",
  "oceanic",
  "volcanic",
  "ice",
  "gas",
  "rock",
] as const;

export type ExoticPlanetVariant = "volcanic" | "cryo" | "gas" | "rock";

export type PlanetMoonSpec = {
  angle: number;
  orbitMult: number; // multiple of planet radius
  radiusMult: number;
  tint: RGB;
  craterSeed: number;
};

export type PlanetOrbitalStationSpec = {
  angle: number;
  orbitMult: number;
  kind: "station" | "elevator" | "relay" | "ring_dock";
  label: string;
};

export type PlanetSimulation = {
  seed: string;
  style: PlanetStyle;
  archetype: PlanetArchetype;
  exoticVariant: ExoticPlanetVariant;
  axialTilt: number;
  lonOffset: number;
  cloudCoverage: number;
  hasRing: boolean;
  ringInnerMult: number;
  ringOuterMult: number;
  ringTilt: number;
  ringColor: RGB;
  atmoColor: RGB;
  atmoStrength: number;
  cityLightColor: RGB;
  cityDensity: number;
  moons: PlanetMoonSpec[];
  stations: PlanetOrbitalStationSpec[];
  nebulaPaletteIndex: number;
  starLimbSide: -1 | 1;
};

const EXOTIC_ARCHETYPES: readonly PlanetArchetype[] = ["volcanic", "ice", "gas", "rock"];

function hashSeedIndex(seed: string, mod: number): number {
  let h = 2166136261;
  for (let i = 0; i < seed.length; i++) {
    h ^= seed.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return (h >>> 0) % mod;
}

/**
 * Deterministically resolve any PlanetStyle or direct archetype string to one
 * of the 8 supported 3D planetary archetypes.
 */
export function resolvePlanetArchetype(
  seed: string,
  rawStyle: PlanetStyle | PlanetArchetype | "cryo" | string = "terran",
): PlanetArchetype {
  if (rawStyle === "cryo") return "ice";
  if (
    rawStyle === "terran" ||
    rawStyle === "ecumenopolis" ||
    rawStyle === "arid" ||
    rawStyle === "oceanic" ||
    rawStyle === "volcanic" ||
    rawStyle === "ice" ||
    rawStyle === "gas" ||
    rawStyle === "rock"
  ) {
    return rawStyle;
  }
  if (rawStyle === "exotic") {
    return EXOTIC_ARCHETYPES[hashSeedIndex(seed, EXOTIC_ARCHETYPES.length)];
  }
  return "terran";
}

function archetypeToStyle(archetype: PlanetArchetype): PlanetStyle {
  if (
    archetype === "terran" ||
    archetype === "ecumenopolis" ||
    archetype === "arid" ||
    archetype === "oceanic"
  ) {
    return archetype;
  }
  return "exotic";
}

function archetypeToExoticVariant(archetype: PlanetArchetype): ExoticPlanetVariant {
  if (archetype === "volcanic") return "volcanic";
  if (archetype === "gas") return "gas";
  if (archetype === "rock") return "rock";
  return "cryo";
}

const ATMO_BY_ARCHETYPE: Record<PlanetArchetype, RGB> = {
  terran:       [92, 178, 255],
  ecumenopolis: [224, 156, 98],
  arid:         [236, 162, 102],
  oceanic:      [72, 206, 255],
  volcanic:     [255, 112, 54],
  ice:          [132, 224, 255],
  gas:          [238, 186, 122],
  rock:         [172, 158, 146],
};

const RING_BY_ARCHETYPE: Record<PlanetArchetype, RGB> = {
  terran:       [194, 186, 170],
  ecumenopolis: [164, 184, 206],
  arid:         [212, 182, 144],
  oceanic:      [168, 212, 232],
  volcanic:     [184, 134, 108],
  ice:          [178, 226, 246],
  gas:          [232, 208, 172],
  rock:         [166, 152, 138],
};

const CITY_LIGHT_BY_ARCHETYPE: Record<PlanetArchetype, RGB> = {
  terran:       [255, 214, 138],
  ecumenopolis: [255, 194, 108],
  arid:         [255, 206, 132],
  oceanic:      [255, 222, 152],
  volcanic:     [255, 114, 42],
  ice:          [116, 236, 255],
  gas:          [255, 204, 128],
  rock:         [232, 188, 124],
};

const CITY_DENSITY_BY_ARCHETYPE: Record<PlanetArchetype, number> = {
  terran:       0.52,
  ecumenopolis: 0.92,
  arid:         0.26,
  oceanic:      0.32,
  volcanic:     0.45,
  ice:          0.38,
  gas:          0.0,
  rock:         0.12,
};

const CLOUD_COVERAGE_BY_ARCHETYPE: Record<PlanetArchetype, number> = {
  terran:       0.44,
  ecumenopolis: 0.24,
  arid:         0.16,
  oceanic:      0.56,
  volcanic:     0.24,
  ice:          0.14,
  gas:          0.0,
  rock:         0.0,
};

const ATMO_STRENGTH_BY_ARCHETYPE: Record<PlanetArchetype, number> = {
  terran:       0.92,
  ecumenopolis: 0.88,
  arid:         0.65,
  oceanic:      0.95,
  volcanic:     0.88,
  ice:          0.82,
  gas:          0.96,
  rock:         0.26,
};

export function simulatePlanet(
  seed: string,
  rawStyle: PlanetStyle | PlanetArchetype | "cryo" | string = "terran",
): PlanetSimulation {
  const archetype = resolvePlanetArchetype(seed, rawStyle);
  const style = archetypeToStyle(archetype);
  const exoticVariant = archetypeToExoticVariant(archetype);
  const rand = random(`${seed}:planet-sim-v1:${archetype}`);
  for (let i = 0; i < 6; i++) rand();

  const axialTilt = (rand() - 0.5) * 0.36;
  const lonOffset = rand() * Math.PI * 2;

  const hasRing =
    archetype === "gas"
      ? rand() < 0.85
      : archetype === "ecumenopolis"
        ? rand() < 0.65
        : archetype === "ice"
          ? rand() < 0.48
          : archetype === "volcanic"
            ? rand() < 0.38
            : archetype === "rock"
              ? rand() < 0.16
              : rand() < 0.28;

  const moonCount = archetype === "gas" ? 2 + Math.floor(rand() * 2) : 1 + Math.floor(rand() * 3);
  const moons: PlanetMoonSpec[] = [];
  for (let m = 0; m < moonCount; m++) {
    const baseAngle = rand() * Math.PI * 2;
    const tintRoll = rand();
    const tint: RGB =
      tintRoll < 0.4
        ? [176, 174, 168]
        : tintRoll < 0.72
          ? [188, 164, 142]
          : [152, 178, 198];
    moons.push({
      angle: baseAngle,
      orbitMult: 1.52 + m * 0.36 + rand() * 0.16,
      radiusMult: Math.max(0.08, 0.17 - m * 0.03 + (rand() - 0.5) * 0.03),
      tint,
      craterSeed: Math.floor(rand() * 10000),
    });
  }

  const stationCount =
    archetype === "ecumenopolis" ? 4 : archetype === "terran" || archetype === "oceanic" ? 3 : 2;
  const stationKinds: readonly PlanetOrbitalStationSpec["kind"][] = ["station", "elevator", "relay", "ring_dock"];
  const stationLabels = ["HIGHPORT ALPHA", "TETHER ANCHOR", "RELAY-04", "ORBITAL YARD"];
  const stations: PlanetOrbitalStationSpec[] = [];
  for (let s = 0; s < stationCount; s++) {
    stations.push({
      angle: (s / stationCount) * Math.PI * 2 + rand() * 0.65,
      orbitMult: 1.24 + (s % 2) * 0.24 + rand() * 0.08,
      kind: stationKinds[s % stationKinds.length],
      label: stationLabels[s % stationLabels.length],
    });
  }

  return {
    seed,
    style,
    archetype,
    exoticVariant,
    axialTilt,
    lonOffset,
    cloudCoverage: CLOUD_COVERAGE_BY_ARCHETYPE[archetype],
    hasRing,
    ringInnerMult: 1.32,
    ringOuterMult: 1.98 + rand() * 0.22,
    ringTilt: (rand() - 0.5) * 0.32 + 0.16,
    ringColor: RING_BY_ARCHETYPE[archetype],
    atmoColor: ATMO_BY_ARCHETYPE[archetype],
    atmoStrength: ATMO_STRENGTH_BY_ARCHETYPE[archetype],
    cityLightColor: CITY_LIGHT_BY_ARCHETYPE[archetype],
    cityDensity: CITY_DENSITY_BY_ARCHETYPE[archetype],
    moons,
    stations,
    nebulaPaletteIndex: Math.floor(rand() * 4),
    starLimbSide: rand() < 0.5 ? -1 : 1,
  };
}
