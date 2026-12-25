import { random, type RGB } from "./engine";
import type { PlanetStyle } from "./presets";

/* ============================================================================
   HearthWrite Shared Planetary Globe Simulation (1:1 Parity for 2D & 3D)
   Drives both renderPlanet (2D spherical raycast) and buildThreePlanet (3D)
   so continents, clouds, rings, moons, and orbital stations stay synced.
============================================================================ */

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
  exoticVariant: "volcanic" | "cryo";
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

export function simulatePlanet(seed: string, style: PlanetStyle = "terran"): PlanetSimulation {
  const rand = random(`${seed}:planet-sim-v1:${style}`);
  for (let i = 0; i < 6; i++) rand();

  const exoticVariant: "volcanic" | "cryo" = rand() < 0.5 ? "volcanic" : "cryo";
  const axialTilt = (rand() - 0.5) * 0.36;
  const lonOffset = rand() * Math.PI * 2;

  const hasRing =
    style === "ecumenopolis"
      ? rand() < 0.65
      : style === "exotic"
        ? rand() < 0.45
        : rand() < 0.28;

  const atmoMap: Record<PlanetStyle, RGB> = {
    terran:       [92, 178, 255],
    ecumenopolis: [224, 156, 98],
    arid:         [236, 162, 102],
    oceanic:      [72, 206, 255],
    exotic:       exoticVariant === "volcanic" ? [255, 112, 54] : [132, 224, 255],
  };

  const ringColorMap: Record<PlanetStyle, RGB> = {
    terran:       [194, 186, 170],
    ecumenopolis: [164, 184, 206],
    arid:         [212, 182, 144],
    oceanic:      [168, 212, 232],
    exotic:       exoticVariant === "volcanic" ? [184, 134, 108] : [178, 226, 246],
  };

  const cityLightColor: RGB =
    style === "ecumenopolis"
      ? [255, 194, 108]
      : style === "exotic"
        ? (exoticVariant === "volcanic" ? [255, 114, 42] : [116, 236, 255])
        : [255, 214, 138];

  const cityDensity =
    style === "ecumenopolis"
      ? 0.92
      : style === "terran"
        ? 0.52
        : style === "oceanic"
          ? 0.32
          : style === "arid"
            ? 0.26
            : 0.45;

  const cloudCoverage =
    style === "oceanic"
      ? 0.56
      : style === "terran"
        ? 0.44
        : style === "ecumenopolis"
          ? 0.24
          : style === "arid"
            ? 0.16
            : 0.22;

  const moonCount = 1 + Math.floor(rand() * 3); // 1..3 moons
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

  const stationCount = style === "ecumenopolis" ? 4 : style === "terran" || style === "oceanic" ? 3 : 2;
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
    exoticVariant,
    axialTilt,
    lonOffset,
    cloudCoverage,
    hasRing,
    ringInnerMult: 1.32,
    ringOuterMult: 1.98 + rand() * 0.22,
    ringTilt: (rand() - 0.5) * 0.32 + 0.16,
    ringColor: ringColorMap[style],
    atmoColor: atmoMap[style],
    atmoStrength: style === "arid" ? 0.65 : 0.92,
    cityLightColor,
    cityDensity,
    moons,
    stations,
    nebulaPaletteIndex: Math.floor(rand() * 4),
    starLimbSide: rand() < 0.5 ? -1 : 1,
  };
}
