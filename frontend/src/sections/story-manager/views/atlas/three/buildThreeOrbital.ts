import * as THREE from "three";
import { simulateSolarSystem, type SolarPlanetKind } from "../solarSim";
import type { ThreeSceneResult } from "./buildThreeCity";
import {
  bakeDeepSpaceSkybox,
  createBinaryPlasmaBridge,
  createCinematicStar,
  createCrateredMoon,
  createDeepSpaceSkybox,
  createEclipticDustDisk,
  createFadingOrbitTrail,
  createHabitableZoneMist,
  createJumpGate,
  createProceduralPlanet,
  createRelativisticBlackHole,
  createRichAsteroidBelt,
  type ProceduralPlanetAssembly,
  type ProceduralPlanetKind,
  type StarAssembly,
} from "./spaceShaders";

function seedToFloat(seed: string): number {
  let h = 2166136261;
  for (let i = 0; i < seed.length; i++) {
    h ^= seed.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return ((h >>> 0) % 1000) / 100 + 0.5;
}

function mapSolarPlanetKind(kind: SolarPlanetKind, index: number, isSingularity: boolean): ProceduralPlanetKind {
  if (kind === "gas") return "gas";
  if (kind === "ice") return "ice";
  if (kind === "ocean") return "terran";
  if (kind === "arid") return "arid";
  return index === 0 || isSingularity ? "volcanic" : "rock";
}

/**
 * High-Intensity 3D Solar System Orrery Builder:
 * - Procedural Nebula + Milky Way + Multi-Spectral Star Skybox
 * - Multi-layer boiling plasma stars with 3D prominence loops & dynamic GLSL corona
 * - Full 1:1 style parity: Standard, Binary (with tidal plasma bridge), Singularity (relativistic Black Hole), Frontier (3D Jump Gates)
 * - Shared GPU procedural planets with analytical normals, ocean glint, night lights, & shadowed rings
 * - GPU-instanced noise-displaced asteroid belt, volumetric ecliptic dust & directional fading orbital trails
 */
export function buildThreeOrbital(
  seed: string,
  rawStyle?: string,
  scale = 1.0,
  renderer?: THREE.WebGLRenderer,
): ThreeSceneResult {
  const group = new THREE.Group();
  const disposables: Array<{ dispose: () => void }> = [];
  const sim = simulateSolarSystem(seed, rawStyle);
  const s = Math.max(0.55, Math.min(1.45, scale));
  const starY = 0.04;
  const starPos = new THREE.Vector3(0, starY, 0);
  const seedNum = seedToFloat(seed);

  // 1. Procedural 3D Deep-Space Nebula + Milky Way Skybox (baked once into cubemap when renderer available)
  let background: THREE.CubeTexture | undefined;
  const skyPalette = sim.isSingularity ? 3 : sim.nebulaPaletteIndex;
  if (renderer) {
    const baked = bakeDeepSpaceSkybox(renderer, skyPalette, seedNum, 512);
    background = baked.texture;
    disposables.push(baked);
  } else {
    const skybox = createDeepSpaceSkybox(skyPalette, seedNum);
    group.add(skybox.mesh);
    disposables.push(skybox);
  }

  // 2. Central Star(s) OR Relativistic Singularity / Black Hole
  const animatedBodies: StarAssembly[] = [];

  if (sim.isSingularity) {
    const bhRadius = 0.118 * Math.min(1.22, s);
    const bh = createRelativisticBlackHole(bhRadius);
    bh.group.position.copy(starPos);
    bh.group.rotation.z = -0.14;
    group.add(bh.group);
    disposables.push(bh);
    animatedBodies.push(bh);

    const bhLight = new THREE.PointLight(0xffa85c, 5.2, 10.0, 0.65);
    bhLight.position.copy(starPos);
    group.add(bhLight);
    disposables.push(bhLight);
  } else if (sim.isBinary && sim.secondaryStar) {
    const rA = Math.max(0.082, sim.primaryStar.radiusNorm * 0.96 * s);
    const rB = Math.max(0.064, sim.secondaryStar.radiusNorm * 0.76 * s);
    const sep = Math.max((rA + rB) * 0.82 + 0.036, sim.binarySepNorm * 1.45 * s);
    const posA = new THREE.Vector3(-Math.cos(sim.binaryAngle) * sep, starY, -Math.sin(sim.binaryAngle) * sep);
    const posB = new THREE.Vector3(Math.cos(sim.binaryAngle) * sep, starY, Math.sin(sim.binaryAngle) * sep);

    const starA = createCinematicStar(sim.primaryStar, rA);
    starA.group.position.copy(posA);
    group.add(starA.group);
    disposables.push(starA);
    animatedBodies.push(starA);

    const starB = createCinematicStar(sim.secondaryStar, rB);
    starB.group.position.copy(posB);
    group.add(starB.group);
    disposables.push(starB);
    animatedBodies.push(starB);

    const bridge = createBinaryPlasmaBridge(
      posA,
      posB,
      new THREE.Color(sim.primaryStar.hexCore),
      new THREE.Color(sim.secondaryStar.hexCore),
    );
    group.add(bridge.group);
    disposables.push(bridge);
    animatedBodies.push(bridge);

    const starLight = new THREE.PointLight(sim.primaryStar.hexCore, 5.0, 10.0, 0.65);
    starLight.position.copy(starPos);
    group.add(starLight);
    disposables.push(starLight);
  } else {
    const starR = Math.max(0.108, sim.primaryStar.radiusNorm * 1.38 * s);
    const primary = createCinematicStar(sim.primaryStar, starR);
    primary.group.position.copy(starPos);
    group.add(primary.group);
    disposables.push(primary);
    animatedBodies.push(primary);

    const starLight = new THREE.PointLight(sim.primaryStar.hexCore, 5.0, 10.0, 0.65);
    starLight.position.copy(starPos);
    group.add(starLight);
    disposables.push(starLight);
  }

  // 3. Subtle Volumetric Ecliptic Dust Disk + Feathered Habitable Zone Mist
  const minR = sim.isSingularity ? 0.56 : sim.isBinary ? 0.38 : 0.27;
  const maxR = 1.08;

  const dustTint = sim.isSingularity
    ? new THREE.Color(0xb85c3a)
    : new THREE.Color(sim.primaryStar.mid[0] / 255, sim.primaryStar.mid[1] / 255, sim.primaryStar.mid[2] / 255);
  const eclipticDust = createEclipticDustDisk(sim.isSingularity ? 0.50 : 0.18, maxR + 0.12, dustTint);
  eclipticDust.mesh.position.y = starY - 0.004;
  group.add(eclipticDust.mesh);
  disposables.push(eclipticDust);

  if (!sim.isSingularity && sim.habitableMinFrac >= 0 && sim.habitableMaxFrac > sim.habitableMinFrac) {
    const hzInner = minR + sim.habitableMinFrac * (maxR - minR);
    const hzOuter = minR + sim.habitableMaxFrac * (maxR - minR);
    const hz = createHabitableZoneMist(hzInner, hzOuter);
    hz.mesh.position.y = starY - 0.005;
    group.add(hz.mesh);
    disposables.push(hz);
  }

  // 4. GPU Procedural Planets, Shadowed Rings, Fading Orbital Trails & Cratered Moons
  const planetAssemblies: Array<{ assembly: ProceduralPlanetAssembly; speed: number }> = [];
  const trailTint = sim.isSingularity ? new THREE.Color(0xdc8c5e) : new THREE.Color(0xd8b27c);
  const sharedSunsetColor = new THREE.Color(0xff6b2e);
  const sharedMoonTint = new THREE.Color(0xc4bcb2);
  const fallbackSunDir = new THREE.Vector3(1, 0.2, 0).normalize();

  for (const p of sim.planets) {
    const orbitR = minR + p.orbitFrac * (maxR - minR);
    const ang = p.angle + sim.planeTilt;

    const trail = createFadingOrbitTrail(orbitR, ang, trailTint, 0.0018);
    trail.mesh.position.y = starY;
    group.add(trail.mesh);
    disposables.push(trail);

    const pRadius = p.radiusNorm * Math.min(1.32, s * 1.15);
    const pKind = mapSolarPlanetKind(p.kind, p.index, sim.isSingularity);
    const px = Math.cos(ang) * orbitR;
    const pz = Math.sin(ang) * orbitR;

    const built = createProceduralPlanet({
      radius: pRadius,
      kind: pKind,
      seed: (p.texSeed % 700) / 53 + 0.4,
      sunPos: starPos,
      hasRing: p.hasRing,
      ringInner: 1.38,
      ringOuter: Math.max(2.05, p.ringScale + 0.22),
      ringTiltX: 0.25,
      ringTiltZ: p.ringTilt * 0.45,
      atmoColor: new THREE.Color(p.atmoHex),
      sunsetColor: sharedSunsetColor,
      cloudCoverage: pKind === "terran" ? 0.46 : pKind === "volcanic" ? 0.22 : 0.0,
      axialTilt: p.hasRing ? p.ringTilt * 0.35 : (p.index % 2 === 0 ? 0.16 : -0.18),
      segments: 36,
    });
    built.root.position.set(px, starY, pz);
    group.add(built.root);
    disposables.push(built);
    planetAssemblies.push({ assembly: built, speed: p.spinSpeed });

    for (const m of p.moons) {
      const mRadius = Math.max(0.006, pRadius * m.radiusMult * 1.05);
      const moon = createCrateredMoon(
        mRadius,
        fallbackSunDir,
        starPos,
        sharedMoonTint,
        (p.texSeed % 100) * 0.13 + m.angle,
      );
      const md = pRadius * m.distMult * 1.08;
      moon.mesh.position.set(px + Math.cos(m.angle) * md, starY + pRadius * 0.24, pz + Math.sin(m.angle) * md);
      group.add(moon.mesh);
      disposables.push(moon);
    }
  }

  // 5. Frontier Jump Gates (3D Portal Assemblies on Outer Sector Rim)
  const jumpGateGroups: THREE.Group[] = [];
  for (const jg of sim.jumpGates) {
    const gate = createJumpGate();
    const r = minR + Math.min(1.06, jg.orbitFrac) * (maxR - minR);
    const a = jg.angle + sim.planeTilt;
    gate.group.position.set(Math.cos(a) * r, starY + 0.04, Math.sin(a) * r);
    gate.group.lookAt(starPos);
    gate.group.scale.setScalar(1.18);
    group.add(gate.group);
    disposables.push(gate);
    jumpGateGroups.push(gate.group);
  }

  // 6. Rich GPU-Instanced Noise-Displaced Asteroid Belt + Luminous Dust Band
  let beltMesh: THREE.InstancedMesh | null = null;
  if (sim.belt.enabled) {
    const beltR = minR + sim.belt.orbitFrac * (maxR - minR);
    const beltW = Math.max(0.06, sim.belt.widthFrac * (maxR - minR));
    const belt = createRichAsteroidBelt(seed, beltR, beltW, starY, 720);
    group.add(belt.group);
    disposables.push(belt);
    beltMesh = belt.beltMesh;
  }

  return {
    group,
    background,
    update: (timeSec: number) => {
      for (const body of animatedBodies) body.update(timeSec);
      for (const pa of planetAssemblies) pa.assembly.update(timeSec, pa.speed);
      for (const jg of jumpGateGroups) jg.rotation.z = timeSec * 0.22;
      if (beltMesh) beltMesh.rotation.y = timeSec * 0.018;
    },
    dispose: () => {
      for (const d of disposables) d.dispose();
    },
  };
}
