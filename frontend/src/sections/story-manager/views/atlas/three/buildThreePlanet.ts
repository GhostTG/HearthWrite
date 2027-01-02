import * as THREE from "three";
import { random } from "../engine";
import type { LightingMood, WorldSetting } from "../mapModel";
import { simulatePlanet } from "../planetSim";
import type { SolarStarSpec } from "../solarSim";
import type { ThreeSceneResult } from "./buildThreeCity";
import {
  bakeDeepSpaceSkybox,
  createCinematicStar,
  createCrateredMoon,
  createDeepSpaceSkybox,
  createFantasyAstrolabe,
  createOrbitalStation,
  createProceduralPlanet,
  type ProceduralPlanetKind,
} from "./spaceShaders";

function seedToFloat(seed: string): number {
  let h = 2166136261;
  for (let i = 0; i < seed.length; i++) {
    h ^= seed.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return ((h >>> 0) % 1000) / 100 + 0.35;
}

function defaultSunDirForMood(side: -1 | 1, lighting?: LightingMood): THREE.Vector3 {
  if (lighting === "night") return new THREE.Vector3(side * 0.88, 0.16, -0.38).normalize();
  if (lighting === "dusk") return new THREE.Vector3(side * 0.88, 0.20, 0.08).normalize();
  if (lighting === "golden") return new THREE.Vector3(side * 0.84, 0.22, 0.24).normalize();
  return new THREE.Vector3(side * 0.82, 0.24, 0.26).normalize();
}

export function buildThreePlanet(
  seed: string,
  rawStyle?: string,
  setting?: WorldSetting,
  lighting?: LightingMood,
  renderer?: THREE.WebGLRenderer,
): ThreeSceneResult {
  const sim = simulatePlanet(seed, rawStyle || "terran");
  const rand = random(`${seed}:three-planet-v2`);
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];

  const seedNum = seedToFloat(seed);
  const isFantasy = setting === "fantasy";
  const sunDir = defaultSunDirForMood(sim.starLimbSide, lighting);

  // 1. Procedural 3D Deep-Space Nebula + Milky Way Skybox (baked once into cubemap when renderer available)
  let background: THREE.CubeTexture | undefined;
  const skyPalette = sim.archetype === "volcanic" ? 2 : sim.nebulaPaletteIndex;
  if (renderer) {
    const baked = bakeDeepSpaceSkybox(renderer, skyPalette, seedNum, 512);
    background = baked.texture;
    disposables.push(baked);
  } else {
    const skybox = createDeepSpaceSkybox(skyPalette, seedNum);
    group.add(skybox.mesh);
    disposables.push(skybox);
  }

  // 2. Subtle Distant Parent Star Glare off the Sunlit Limb
  const distantStarSpec: SolarStarSpec = {
    spectral: "G",
    core: [255, 250, 240],
    mid: sim.atmoColor,
    halo: [184, 92, 58],
    hexCore: 0xfffaf0,
    hexEdge: 0xb85c3a,
    haloCss: "rgba(255, 198, 124, 0.72)",
    radiusNorm: 0.08,
  };
  const distantSun = createCinematicStar(distantStarSpec, 0.078);
  distantSun.group.position.set(sim.starLimbSide * 3.5, 1.35, -3.2);
  const distantSunDist = distantSun.group.position.length();
  group.add(distantSun.group);
  disposables.push(distantSun);

  // 3. GPU Procedural Planet with Smooth Tangent Normals, Rayleigh/Mie Atmosphere & Shadowed Rings
  const planetKind: ProceduralPlanetKind = sim.archetype;

  const atmoColor = new THREE.Color(sim.atmoColor[0] / 255, sim.atmoColor[1] / 255, sim.atmoColor[2] / 255);
  const sunsetColor =
    planetKind === "volcanic"
      ? new THREE.Color(0xff9c38)
      : planetKind === "ice"
        ? new THREE.Color(0x6ecbff)
        : planetKind === "gas"
          ? new THREE.Color(0xffa452)
          : planetKind === "rock"
            ? new THREE.Color(0xd68c5c)
            : new THREE.Color(0xff6b2e);
  const ringTintA = new THREE.Color(sim.ringColor[0] / 255, sim.ringColor[1] / 255, sim.ringColor[2] / 255);
  const ringTintB = ringTintA.clone().multiplyScalar(0.56);

  const planetRadius = 0.48;
  const planet = createProceduralPlanet({
    radius: planetRadius,
    kind: planetKind,
    seed: seedNum,
    sunDir,
    hasRing: sim.hasRing,
    ringInner: sim.ringInnerMult,
    ringOuter: sim.ringOuterMult,
    ringTiltX: 0.26,
    ringTiltZ: sim.ringTilt * 0.65,
    ringTintA,
    ringTintB,
    atmoColor,
    sunsetColor,
    cloudCoverage: sim.cloudCoverage,
    axialTilt: sim.axialTilt,
    segments: 64,
  });
  group.add(planet.root);
  disposables.push(planet);

  // 4. Orbiting Cratered Normal-Mapped Moons
  const moonNodes: Array<{
    mesh: THREE.Mesh;
    setSunDir: (dir: THREE.Vector3) => void;
    dist: number;
    angle: number;
    speed: number;
    yOff: number;
  }> = [];

  for (let i = 0; i < sim.moons.length; i++) {
    const m = sim.moons[i];
    const mr = planetRadius * m.radiusMult * 0.92;
    const tint = new THREE.Color(m.tint[0] / 255, m.tint[1] / 255, m.tint[2] / 255);
    const moon = createCrateredMoon(mr, sunDir, null, tint, (m.craterSeed % 500) / 37 + 1.1);
    const dist = planetRadius * (1.42 + i * 0.36 + (m.orbitMult - 1.52) * 0.32);
    const yOff = (i % 2 === 0 ? 1 : -1) * (0.20 + i * 0.08);
    moon.mesh.position.set(Math.cos(m.angle) * dist, yOff, Math.sin(m.angle) * dist);
    group.add(moon.mesh);
    disposables.push(moon);
    moonNodes.push({
      mesh: moon.mesh,
      setSunDir: moon.setSunDir,
      dist,
      angle: m.angle,
      speed: 0.065 + rand() * 0.065,
      yOff,
    });
  }

  // 5. Fantasy Rotating Brass Celestial Astrolabe OR Sci-Fi 3D Orbital Stations + Locked Space Elevator
  let astrolabe: ReturnType<typeof createFantasyAstrolabe> | null = null;
  const stationNodes: Array<{ group: THREE.Group; spin: number }> = [];

  if (isFantasy) {
    astrolabe = createFantasyAstrolabe(planetRadius);
    group.add(astrolabe.group);
    disposables.push(astrolabe);
  } else {
    const stationSubset = sim.stations.slice(0, 2);
    for (let i = 0; i < stationSubset.length; i++) {
      const st = stationSubset[i];
      const stBuilt = createOrbitalStation();
      const orbitDist = planetRadius * Math.min(1.62, st.orbitMult + 0.14);
      const sx = Math.cos(st.angle) * orbitDist;
      const sy = i % 2 === 0 ? 0.18 : -0.22;
      const sz = Math.sin(st.angle) * orbitDist * 0.72 + 0.22;
      const isElevator = st.kind === "elevator" || i === 0;

      if (isElevator) {
        // Parent geostationary elevator tether + terminal to planetMesh so they spin locked to the surface!
        const endPt = new THREE.Vector3(sx, sy, sz);
        const startPt = endPt.clone().normalize().multiplyScalar(planetRadius * 0.996);
        stBuilt.group.position.copy(endPt);
        stBuilt.group.rotation.set(0.32, -st.angle * 0.5, -0.22);
        stBuilt.group.scale.setScalar(i === 0 ? 1.24 : 0.92);
        planet.planetMesh.add(stBuilt.group);

        const tetherGeo = new THREE.BufferGeometry().setFromPoints([startPt, endPt]);
        const tetherMat = new THREE.LineBasicMaterial({ color: 0x7ad8ff, transparent: true, opacity: 0.56 });
        const tetherLine = new THREE.Line(tetherGeo, tetherMat);
        tetherLine.name = "space-elevator-tether";
        planet.planetMesh.add(tetherLine);
        disposables.push(stBuilt, tetherGeo, tetherMat);
      } else {
        stBuilt.group.position.set(sx, sy, sz);
        stBuilt.group.rotation.set(0.32, -st.angle * 0.5, -0.22);
        stBuilt.group.scale.setScalar(0.92);
        group.add(stBuilt.group);
        disposables.push(stBuilt);
      }
      stationNodes.push({ group: stBuilt.group, spin: 0.18 + i * 0.09 });
    }
  }

  return {
    group,
    background,
    update(timeSec: number, _camera?: THREE.Camera, liveSunDir?: THREE.Vector3) {
      if (liveSunDir) {
        planet.setSunDir(liveSunDir);
        for (const mn of moonNodes) mn.setSunDir(liveSunDir);
        distantSun.group.position.copy(liveSunDir).multiplyScalar(distantSunDist);
      }
      planet.update(timeSec, 0.055);
      distantSun.update(timeSec);
      astrolabe?.update(timeSec);
      for (const sn of stationNodes) {
        sn.group.rotation.y = timeSec * sn.spin;
      }
      for (const mn of moonNodes) {
        const a = mn.angle + timeSec * mn.speed;
        mn.mesh.position.set(Math.cos(a) * mn.dist, mn.yOff, Math.sin(a) * mn.dist);
      }
    },
    dispose() {
      for (const d of disposables) d.dispose();
    },
  };
}
