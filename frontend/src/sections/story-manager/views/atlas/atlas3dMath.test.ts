import { describe, expect, it, vi } from "vitest";
import * as THREE from "three";
import {
  atlasPercentToWorld,
  cameraPosition,
  createDefaultCamera,
  interpolateFlythrough,
} from "./atlas3dMath";
import {
  atlasPercentToSphere,
  buildReader3DOverlays,
  isSpherePointVisible,
  PLANET_GLOBE_RADIUS,
  sampleGeodesicArc,
} from "./atlas3dOverlays";
import { smoothTerrainHeights } from "./atlas3dGeometry";
import { PLANET_ARCHETYPES, resolvePlanetArchetype, simulatePlanet } from "./planetSim";
import { createProceduralPlanet } from "./three/spaceShadersBodies";
import { createCrateredMoon, createRelativisticBlackHole } from "./three/spaceShadersEffects";
import { createRichAsteroidBelt } from "./three/spaceShadersStructures";
import { bakeDeepSpaceSkybox } from "./three/spaceShaders";
import { SpaceBloomComposer } from "./three/spaceBloom";
import { buildThreePlanet } from "./three/buildThreePlanet";
import { buildThreeOrbital } from "./three/buildThreeOrbital";
import { buildBuilderOpsThree } from "./three/buildThreeBuilderOps";
import {
  computeCameraFocusOnPoint,
  raycastAtlas3D,
  spherePointToAtlasPercent,
  worldXZToAtlasPercent,
} from "./atlas3dInput";
import {
  detectGpuQualityTier,
  ensureAtlasPbrTextures,
  getGpuQualityProfile,
  rebuildAtlas3DScene,
  type Atlas3DSceneHandles,
  type ThreeRig,
} from "./atlas3dScene";
import {
  createAtlasPbrTextures,
  getAtlasPbrGenreProfile,
  type PbrGenre,
  type PbrTextureSet,
} from "./three/atlasPbrTextures";
import { buildThreeCity, cityArchitectureProfileOf } from "./three/buildThreeCity";
import { simulateCity } from "./citySim";
import { readLayers } from "./presets";

describe("Atlas 3D Math & Geometry", () => {
  it("computes valid default camera presets and orbital eye position", () => {
    const world = createDefaultCamera("world");
    const city = createDefaultCamera("city");
    const planet = createDefaultCamera("planet");
    const eye = cameraPosition(world);

    expect(eye[1]).toBeGreaterThan(world.target[1]);
    expect(city.distance).toBeLessThan(world.distance);
    expect(planet.pitch).toBeLessThan(world.pitch);
  });

  it("interpolates flythrough smoothly between story pins", () => {
    const waypoints = [
      { pos: atlasPercentToWorld(25, 40, 0.05), label: "Harbor" },
      { pos: atlasPercentToWorld(75, 60, 0.12), label: "Citadel" },
    ];
    const start = interpolateFlythrough(waypoints, 0);
    const mid = interpolateFlythrough(waypoints, 0.5);
    const end = interpolateFlythrough(waypoints, 1);
    expect(start).not.toBeNull();
    expect(mid).not.toBeNull();
    expect(end).not.toBeNull();
    expect(mid!.target[0]).toBeCloseTo(0, 2);
    expect(end!.target[0]).toBeGreaterThan(start!.target[0]);
  });

  it("smooths terrain heights while preserving ocean <= 0", () => {
    const raw = new Float32Array(9 * 9).fill(0.1);
    raw[0] = -0.2;
    raw[4 * 9 + 4] = 0.95;
    const smoothed = smoothTerrainHeights(raw, 9, 9, 4);
    expect(smoothed[0]).toBeLessThanOrEqual(0);
    expect(smoothed[4 * 9 + 4]).toBeLessThan(0.5);
  });

  it("inverse-rotates planetary ring shadow normal to stay locked to ring plane as planet spins", () => {
    const planet = createProceduralPlanet({
      radius: 0.48,
      kind: "terran",
      seed: 1.5,
      hasRing: true,
      ringTiltX: 0.32,
      ringTiltZ: 0.24,
      atmoColor: new THREE.Color(0x55aaff),
      segments: 16,
    });
    const mat = planet.planetMesh.material as THREE.ShaderMaterial;
    const initialNormal = (mat.uniforms.uRingNormal.value as THREE.Vector3).clone();

    planet.update(10, 0.2);
    const rotatedUniform = (mat.uniforms.uRingNormal.value as THREE.Vector3).clone();
    const backInRootSpace = rotatedUniform.clone().applyAxisAngle(new THREE.Vector3(0, 1, 0), planet.planetMesh.rotation.y);
    expect(backInRootSpace.x).toBeCloseTo(initialNormal.x, 5);
    expect(backInRootSpace.y).toBeCloseTo(initialNormal.y, 5);
    expect(backInRootSpace.z).toBeCloseTo(initialNormal.z, 5);
    planet.dispose();
  });

  it("disposes asteroid belt InstancedMesh GPU buffers on cleanup", () => {
    const belt = createRichAsteroidBelt("belt-dispose-seed", 0.65, 0.08, 0.04, 24);
    const disposeSpy = vi.spyOn(belt.beltMesh, "dispose");
    belt.dispose();
    expect(disposeSpy).toHaveBeenCalledTimes(1);
  });

  it("falls back to UnsignedByteType when HalfFloat render targets are unsupported in bakeDeepSpaceSkybox", () => {
    const makeMockRenderer = (hasExt: boolean) =>
      ({
        coordinateSystem: THREE.WebGLCoordinateSystem,
        capabilities: { isWebGL2: true },
        xr: { enabled: false },
        getContext: () => ({ getExtension: (name: string) => (hasExt && name === "EXT_color_buffer_float" ? {} : null) }),
        getRenderTarget: () => null,
        getActiveCubeFace: () => 0,
        getActiveMipmapLevel: () => 0,
        setRenderTarget: vi.fn(),
        setClearColor: vi.fn(),
        clear: vi.fn(),
        render: vi.fn(),
        toneMapping: THREE.ACESFilmicToneMapping,
        shadowMap: { autoUpdate: true },
      }) as unknown as THREE.WebGLRenderer;

    const fallbackBaked = bakeDeepSpaceSkybox(makeMockRenderer(false), 0, 1.0, 16);
    expect(fallbackBaked.texture.type).toBe(THREE.UnsignedByteType);
    fallbackBaked.dispose();

    const floatBaked = bakeDeepSpaceSkybox(makeMockRenderer(true), 0, 1.0, 16);
    expect(floatBaked.texture.type).toBe(THREE.HalfFloatType);
    floatBaked.dispose();
  });

  it("syncs distantSun position with liveSunDir in buildThreePlanet", () => {
    const res = buildThreePlanet("sun-sync-seed", "terran", "scifi", "day");
    const liveDir = new THREE.Vector3(-0.6, 0.5, 0.6245).normalize();
    res.update?.(1.0, undefined, liveDir);
    // distantSun is the second child (after skybox mesh)
    const distantSunGroup = res.group.children[1];
    const dirNorm = distantSunGroup.position.clone().normalize();
    expect(dirNorm.x).toBeCloseTo(liveDir.x, 4);
    expect(dirNorm.y).toBeCloseTo(liveDir.y, 4);
    expect(dirNorm.z).toBeCloseTo(liveDir.z, 4);
    res.dispose();
  });

  it("supports full polar orbit pitch [-1.48, 1.48] cleanly", () => {
    const base = createDefaultCamera("planet");
    const south = cameraPosition({ ...base, pitch: -1.48 });
    const north = cameraPosition({ ...base, pitch: 1.48 });
    expect(Number.isFinite(south[0]) && Number.isFinite(south[1]) && Number.isFinite(south[2])).toBe(true);
    expect(south[1]).toBeLessThan(-1.5);
    expect(north[1]).toBeGreaterThan(1.5);
  });

  it("projects spherical globe coordinates, back-face horizon occlusion, and geodesic arcs", () => {
    const front = atlasPercentToSphere(50, 50, PLANET_GLOBE_RADIUS);
    const north = atlasPercentToSphere(50, 0, PLANET_GLOBE_RADIUS);
    const south = atlasPercentToSphere(50, 100, PLANET_GLOBE_RADIUS);
    const back = atlasPercentToSphere(0, 50, PLANET_GLOBE_RADIUS);

    expect(front[2]).toBeCloseTo(PLANET_GLOBE_RADIUS, 5);
    expect(north[1]).toBeCloseTo(PLANET_GLOBE_RADIUS, 5);
    expect(south[1]).toBeCloseTo(-PLANET_GLOBE_RADIUS, 5);
    expect(back[2]).toBeCloseTo(-PLANET_GLOBE_RADIUS, 5);

    const eye: [number, number, number] = [0, 0, 1.8];
    expect(isSpherePointVisible(front, eye)).toBe(true);
    expect(isSpherePointVisible(back, eye)).toBe(false);

    const arc = sampleGeodesicArc([30, 40], [70, 60], PLANET_GLOBE_RADIUS, 12);
    expect(arc.length).toBe(13);
    for (const pt of arc) {
      const r = Math.hypot(pt[0], pt[1], pt[2]);
      expect(r).toBeGreaterThan(PLANET_GLOBE_RADIUS);
    }

    const antipodal = sampleGeodesicArc([0, 50], [50, 50], PLANET_GLOBE_RADIUS, 8);
    expect(antipodal.every((p) => Number.isFinite(p[0]) && Number.isFinite(p[1]) && Number.isFinite(p[2]))).toBe(true);
  });

  it("builds filtered Reader 3D overlays with pins, routes, regions, and labels", () => {
    const layers = readLayers(undefined, "world");
    const markers = [
      { id: 1, name: "Port", kind: "pin" as const, x: 20, y: 30, points: [], attrs: { swatch: "gold" }, location: null, chapters: [] },
      { id: 2, name: "King's Road", kind: "route" as const, x: 35, y: 40, points: [[20, 30], [50, 50]] as Array<[number, number]>, attrs: { line_style: "dashed" }, location: null, chapters: [] },
      { id: 3, name: "Valelands", kind: "region" as const, x: 40, y: 40, points: [[10, 10], [40, 10], [40, 40]] as Array<[number, number]>, attrs: { color: "#4488aa" }, location: null, chapters: [] },
      { id: 4, name: "North Sea", kind: "label" as const, x: 50, y: 15, points: [], attrs: { font_size: "lg", font_style: "italic" }, location: null, chapters: [] },
    ];
    const overlays = buildReader3DOverlays(markers, [], layers, 2);
    expect(overlays.pins).toHaveLength(1);
    expect(overlays.routes).toHaveLength(1);
    expect(overlays.routes[0].selected).toBe(true);
    expect(overlays.routes[0].lineStyle).toBe("dashed");
    expect(overlays.regions).toHaveLength(1);
    expect(overlays.regions[0].color).toBe("#4488aa");
    expect(overlays.labels).toHaveLength(1);
    expect(overlays.labels[0].fontStyle).toBe("italic");
  });

  it("enables WebGL2 MSAA (samples: 4) on desktop and falls back to 0 on WebGL1 in SpaceBloomComposer", () => {
    const makeComposerRenderer = (isWebGL2: boolean) =>
      ({
        capabilities: { isWebGL2, maxSamples: isWebGL2 ? 4 : 0 },
        getContext: () => ({ getExtension: () => ({}) }),
      }) as unknown as THREE.WebGLRenderer;

    const webgl2Bloom = new SpaceBloomComposer(makeComposerRenderer(true), 800, 600);
    expect(webgl2Bloom.msaaSamples).toBe(4);
    webgl2Bloom.dispose();

    const webgl1Bloom = new SpaceBloomComposer(makeComposerRenderer(false), 800, 600);
    expect(webgl1Bloom.msaaSamples).toBe(0);
    webgl1Bloom.dispose();
  });

  it("uses 3-tap tangent normals, seeded gas storm, Rayleigh/Mie atmosphere, and inclination-aware black hole", () => {
    const gas = createProceduralPlanet({
      radius: 0.48,
      kind: "gas",
      seed: 4.2,
      atmoColor: new THREE.Color(0xebb878),
      segments: 16,
    });
    const surfShader = (gas.planetMesh.material as THREE.ShaderMaterial).fragmentShader;
    expect(surfShader).not.toContain("dFdx");
    expect(surfShader).not.toContain("dFdy");
    expect(surfShader).not.toContain("vec3(0.76, -0.28, 0.58)");
    expect(surfShader).toContain("stormLon");
    expect(surfShader).toContain("phaseM");
    gas.dispose();

    const moon = createCrateredMoon(0.1, new THREE.Vector3(1, 0, 0), null, new THREE.Color(0xcccccc), 2.1);
    const moonShader = (moon.mesh.material as THREE.ShaderMaterial).fragmentShader;
    expect(moonShader).not.toContain("dFdx");
    expect(moonShader).not.toContain("dFdy");
    moon.dispose();

    const bh = createRelativisticBlackHole(0.12);
    const lensMesh = bh.group.children.find(
      (c): c is THREE.Mesh => c instanceof THREE.Mesh && c.geometry instanceof THREE.PlaneGeometry,
    );
    expect(lensMesh).toBeDefined();
    const lensMat = lensMesh!.material as THREE.ShaderMaterial;
    expect(lensMat.fragmentShader).toContain("vCosInc");
    expect(lensMat.fragmentShader).toContain("vRight2D");
    bh.dispose();
  });

  it("exposes all 8 planet archetypes deterministically and bakes planet skybox + locks space elevator", () => {
    for (const arch of PLANET_ARCHETYPES) {
      expect(resolvePlanetArchetype("fixed-seed", arch)).toBe(arch);
      const sim = simulatePlanet("fixed-seed", arch);
      expect(sim.archetype).toBe(arch);
    }

    // Exotic deterministically spans volcanic, ice, gas, rock across seeds
    const exoticSeen = new Set<string>();
    for (let i = 0; i < 40; i++) {
      exoticSeen.add(resolvePlanetArchetype(`exotic-seed-${i}`, "exotic"));
    }
    expect(exoticSeen.has("volcanic")).toBe(true);
    expect(exoticSeen.has("ice")).toBe(true);
    expect(exoticSeen.has("gas")).toBe(true);
    expect(exoticSeen.has("rock")).toBe(true);

    // Baked skybox when renderer is provided + space elevator parented to planetMesh
    const mockRenderer = {
      coordinateSystem: THREE.WebGLCoordinateSystem,
      capabilities: { isWebGL2: true },
      xr: { enabled: false },
      getContext: () => ({ getExtension: () => ({}) }),
      getRenderTarget: () => null,
      getActiveCubeFace: () => 0,
      getActiveMipmapLevel: () => 0,
      setRenderTarget: vi.fn(),
      setClearColor: vi.fn(),
      clear: vi.fn(),
      render: vi.fn(),
      toneMapping: THREE.ACESFilmicToneMapping,
      shadowMap: { autoUpdate: true },
    } as unknown as THREE.WebGLRenderer;

    const planetRes = buildThreePlanet("baked-elevator-seed", "gas", "scifi", "day", mockRenderer);
    expect(planetRes.background).toBeInstanceOf(THREE.CubeTexture);
    let foundTetherParentedToPlanet = false;
    planetRes.group.traverse((obj) => {
      if (obj.name === "space-elevator-tether" && obj.parent instanceof THREE.Mesh) {
        foundTetherParentedToPlanet = true;
      }
    });
    expect(foundTetherParentedToPlanet).toBe(true);
    planetRes.dispose();
  });

  it("animates Keplerian planet orbits and fading trail uAngle in buildThreeOrbital", () => {
    const orb = buildThreeOrbital("kepler-seed", "standard", 1.0);
    const trails: THREE.ShaderMaterial[] = [];
    for (const child of orb.group.children) {
      if (child instanceof THREE.Mesh && child.material instanceof THREE.ShaderMaterial && "uAngle" in child.material.uniforms) {
        trails.push(child.material);
      }
    }
    expect(trails.length).toBeGreaterThanOrEqual(4);
    const beforeAngles = trails.map((m) => m.uniforms.uAngle.value as number);
    orb.update?.(6.0);
    const afterAngles = trails.map((m) => m.uniforms.uAngle.value as number);
    expect(afterAngles[0]).not.toBeCloseTo(beforeAngles[0], 4);
    // Inner planet moves further in angle than outer planet (Kepler 3rd law)
    const TAU = Math.PI * 2;
    const delta0 = (afterAngles[0] - beforeAngles[0] + TAU) % TAU;
    const deltaLast = (afterAngles[afterAngles.length - 1] - beforeAngles[beforeAngles.length - 1] + TAU) % TAU;
    expect(delta0).toBeGreaterThan(deltaLast);
    orb.dispose();
  });

  it("builds all 9 newly supported 3D builder ops, animates space ops, and syncs world stamp Y relief", () => {
    const dummyTex = new THREE.DataTexture(new Uint8Array([255, 255, 255, 255]), 1, 1);
    const mockPbr: PbrTextureSet = {
      stoneDiffuse: dummyTex,
      stoneBump: dummyTex,
      timberWallDiffuse: dummyTex,
      timberWallEmissive: dummyTex,
      roofTileDiffuse: dummyTex,
      roofTileBump: dummyTex,
      woodPlankDiffuse: dummyTex,
      woodPlankBump: dummyTex,
      cobbleDiffuse: dummyTex,
      cobbleBump: dummyTex,
      dispose: () => dummyTex.dispose(),
    };

    const nineOps = [
      { id: "1", k: "orb_lane" as const, x: 0.2, y: 0.2, r: 0.015, s: 1, pts: [[0.2, 0.2], [0.7, 0.6]] as Array<[number, number]> },
      { id: "2", k: "orb_nebula" as const, x: 0.5, y: 0.5, r: 0.08, s: 1 },
      { id: "3", k: "orb_belt" as const, x: 0.3, y: 0.3, r: 0.02, s: 1, pts: [[0.2, 0.4], [0.8, 0.4]] as Array<[number, number]> },
      { id: "4", k: "fp_door" as const, x: 0.4, y: 0.4, r: 0.035, s: 1, rot: 45 },
      { id: "5", k: "fp_stairs" as const, x: 0.5, y: 0.5, r: 0.048, s: 1, rot: 90 },
      { id: "6", k: "cave_bridge" as const, x: 0.6, y: 0.5, r: 0.056, s: 1, rot: 30 },
      { id: "7", k: "cave_door" as const, x: 0.7, y: 0.5, r: 0.04, s: 1, rot: 0 },
      { id: "8", k: "city_park" as const, x: 0.3, y: 0.7, r: 0.05, s: 1 },
      { id: "9", k: "city_plaza" as const, x: 0.7, y: 0.7, r: 0.055, s: 1, w: 0.12, h: 0.08 },
      { id: "10", k: "orb_star" as const, x: 0.4, y: 0.2, r: 0.05, s: 1 },
    ];
    const built = buildBuilderOpsThree("orbital", nineOps, mockPbr);
    expect(built.group.children.length).toBeGreaterThan(2);
    expect(built.hasAnimated).toBe(true);
    expect(() => built.update(2.5)).not.toThrow();
    built.dispose();

    // World stamp vertical relief sync
    const worldOps = [{ id: "w1", k: "stamp" as const, st: "peak" as const, x: 0.5, y: 0.5, r: 0.048, s: 1 }];
    const worldBuilt = buildBuilderOpsThree("world", worldOps, mockPbr, () => 0.10);
    const inst = worldBuilt.group.children.find((c): c is THREE.InstancedMesh => c instanceof THREE.InstancedMesh);
    expect(inst).toBeDefined();
    const m0 = new THREE.Matrix4();
    const m1 = new THREE.Matrix4();
    inst!.getMatrixAt(0, m0);
    const yBefore = new THREE.Vector3().setFromMatrixPosition(m0).y;
    worldBuilt.syncGroundY(() => 0.25);
    inst!.getMatrixAt(0, m1);
    const yAfter = new THREE.Vector3().setFromMatrixPosition(m1).y;
    expect(yAfter - yBefore).toBeCloseTo(0.15, 4);
    worldBuilt.dispose();
    mockPbr.dispose();
  });

  it("inverts spherical globe and world XZ raycasts back to exact [0..100] map coordinates", () => {
    const samples: Array<[number, number]> = [
      [50, 50],
      [25, 25],
      [75, 75],
      [10, 65],
      [90, 35],
      [50, 5],
      [50, 95],
      [1, 50],
      [99, 50],
    ];
    for (const [px, py] of samples) {
      const p3 = atlasPercentToSphere(px, py, PLANET_GLOBE_RADIUS);
      const [rx, ry] = spherePointToAtlasPercent(p3[0], p3[1], p3[2]);
      expect(rx).toBeCloseTo(px, 4);
      expect(ry).toBeCloseTo(py, 4);
    }

    // Exact pole round-trip latitude
    const north = atlasPercentToSphere(50, 0, PLANET_GLOBE_RADIUS);
    expect(spherePointToAtlasPercent(north[0], north[1], north[2])[1]).toBeCloseTo(0, 4);
    const south = atlasPercentToSphere(50, 100, PLANET_GLOBE_RADIUS);
    expect(spherePointToAtlasPercent(south[0], south[1], south[2])[1]).toBeCloseTo(100, 4);

    // World XZ round-trip inversion
    for (const [px, py] of [[0, 0], [50, 50], [22.5, 78.4], [100, 100]] as Array<[number, number]>) {
      const w = atlasPercentToWorld(px, py, 0.12);
      const inv = worldXZToAtlasPercent(w[0], w[2]);
      expect(inv).not.toBeNull();
      expect(inv![0]).toBeCloseTo(px, 4);
      expect(inv![1]).toBeCloseTo(py, 4);
    }

    // Live THREE.Raycaster globe + ground plane hit tests
    const cam = new THREE.PerspectiveCamera(40, 16 / 10, 0.02, 36);
    cam.position.set(0, 0, 1.8);
    cam.lookAt(0, 0, 0);
    cam.updateMatrixWorld();
    const rect = { left: 0, top: 0, width: 800, height: 500 } as DOMRect;
    const globeHit = raycastAtlas3D(400, 250, rect, cam, "planet", null);
    expect(globeHit).not.toBeNull();
    expect(globeHit!.mapX).toBeCloseTo(50, 2);
    expect(globeHit!.mapY).toBeCloseTo(50, 2);

    cam.position.set(0, 1.6, 1.2);
    cam.lookAt(0, 0, 0);
    cam.updateMatrixWorld();
    const planeHit = raycastAtlas3D(400, 250, rect, cam, "world", null);
    expect(planeHit).not.toBeNull();
    expect(planeHit!.mapX).toBeCloseTo(50, 2);
    expect(planeHit!.mapY).toBeCloseTo(50, 2);

    // Shortest-arc camera focus on globe point
    const baseCam = createDefaultCamera("planet");
    const targetPt = atlasPercentToSphere(75, 25, PLANET_GLOBE_RADIUS);
    const focused = computeCameraFocusOnPoint(baseCam, "planet", targetPt);
    expect(focused.yaw).toBeCloseTo(Math.PI / 2, 3);
    expect(focused.pitch).toBeCloseTo(Math.PI / 4, 3);
    expect(focused.distance).toBeLessThanOrEqual(baseCam.distance);
  });

  it("selects accurate low, medium, and high GPU quality tiers and profiles", () => {
    const mobileTier = detectGpuQualityTier({
      isMobileViewport: true,
      hardwareConcurrency: 4,
      maxTextureSize: 4096,
      devicePixelRatio: 3,
    });
    expect(mobileTier).toBe("low");
    const lowProf = getGpuQualityProfile(mobileTier);
    expect(lowProf.shadowMapSize).toBe(1024);
    expect(lowProf.maxDpr).toBe(1.25);
    expect(lowProf.antialias).toBe(false);
    expect(lowProf.cityDetailScale).toBeLessThan(1);

    const lowCoresDesktop = detectGpuQualityTier({
      isMobileViewport: false,
      hardwareConcurrency: 2,
      maxTextureSize: 8192,
      devicePixelRatio: 1,
    });
    expect(lowCoresDesktop).toBe("low");

    const mediumTier = detectGpuQualityTier({
      isMobileViewport: false,
      hardwareConcurrency: 4,
      maxTextureSize: 8192,
      devicePixelRatio: 1.5,
    });
    expect(mediumTier).toBe("medium");
    expect(getGpuQualityProfile(mediumTier).shadowMapSize).toBe(1536);

    const desktopTier = detectGpuQualityTier({
      isMobileViewport: false,
      hardwareConcurrency: 8,
      maxTextureSize: 16384,
      devicePixelRatio: 2,
    });
    expect(desktopTier).toBe("high");
    const highProf = getGpuQualityProfile(desktopTier);
    expect(highProf.shadowMapSize).toBe(2048);
    expect(highProf.maxDpr).toBe(2.0);
    expect(highProf.antialias).toBe(true);
    expect(highProf.bloomScale).toBe(1.0);
  });

  it("differentiates all 5 genre PBR profiles, lazy PBR swap, and 3D city architecture", () => {
    const genres: PbrGenre[] = ["fantasy", "historical", "contemporary", "scifi", "post_apoc"];
    const roofStyles = new Set<string>();
    const emissives = new Set<number>();

    for (const genre of genres) {
      const pbrProf = getAtlasPbrGenreProfile(genre);
      const archProf = cityArchitectureProfileOf(genre);
      roofStyles.add(archProf.roofStyle);
      emissives.add(pbrProf.windowEmissiveHex);
    }
    expect(roofStyles.size).toBe(5);
    expect(emissives.size).toBe(5);

    expect(getAtlasPbrGenreProfile("scifi").wallMetalness).toBeGreaterThan(0.6);
    expect(getAtlasPbrGenreProfile("contemporary").wallRoughness).toBeLessThan(0.35);
    expect(getAtlasPbrGenreProfile("post_apoc").stoneRoughness).toBeGreaterThan(0.9);
    expect(cityArchitectureProfileOf("contemporary").hasChimneys).toBe(false);
    expect(cityArchitectureProfileOf("scifi").heightMultiplier).toBeGreaterThan(1.8);

    // Lazy PBR allocation & genre swap disposal
    const fakeRig = {
      pbr: null,
      pbrSetting: null,
      gpuQuality: getGpuQualityProfile("high"),
    } as unknown as ThreeRig;

    const firstPbr = ensureAtlasPbrTextures(fakeRig, "fantasy");
    expect(firstPbr.setting).toBe("fantasy");
    expect(ensureAtlasPbrTextures(fakeRig, "fantasy")).toBe(firstPbr);
    const disposeSpy = vi.spyOn(firstPbr, "dispose");
    const scifiPbr = ensureAtlasPbrTextures(fakeRig, "scifi");
    expect(disposeSpy).toHaveBeenCalledTimes(1);
    expect(scifiPbr.setting).toBe("scifi");
    expect(scifiPbr.stoneRoughness).toBeDefined();
    expect(scifiPbr.wallRoughness).toBeDefined();

    // Build 3D cities cleanly across genres with distinct material setups
    const sim = simulateCity("genre-city-seed", "walled", false);
    const dummyCanvas = {} as HTMLCanvasElement;
    for (const genre of genres) {
      const pbr = createAtlasPbrTextures(genre);
      const city = buildThreeCity(sim, dummyCanvas, pbr, 1.0, undefined, genre, 1.0);
      expect(city.group.children.length).toBeGreaterThan(0);
      city.dispose();
      pbr.dispose();
    }
    scifiPbr.dispose();
  });

  it("keeps PBR textures null (zero Canvas2D PBR generation) when building space presets", async () => {
    const mockRenderer = {
      coordinateSystem: THREE.WebGLCoordinateSystem,
      capabilities: { isWebGL2: true, maxSamples: 4 },
      xr: { enabled: false },
      getContext: () => ({ getExtension: () => ({}) }),
      getRenderTarget: () => null,
      getActiveCubeFace: () => 0,
      getActiveMipmapLevel: () => 0,
      setRenderTarget: vi.fn(),
      setClearColor: vi.fn(),
      clear: vi.fn(),
      render: vi.fn(),
      toneMapping: THREE.ACESFilmicToneMapping,
      shadowMap: { enabled: true, autoUpdate: false, needsUpdate: false },
    } as unknown as THREE.WebGLRenderer;

    const rig: ThreeRig = {
      renderer: mockRenderer,
      scene: new THREE.Scene(),
      camera: new THREE.PerspectiveCamera(),
      sunLight: new THREE.DirectionalLight(),
      hemiLight: new THREE.HemisphereLight(),
      pbr: null,
      pbrSetting: null,
      gpuQuality: getGpuQualityProfile("high"),
      contentRoot: new THREE.Group(),
      bloom: null,
    };
    const handles: Atlas3DSceneHandles = { world: null, active: null };

    for (const preset of ["orbital", "planet"] as const) {
      await rebuildAtlas3DScene({
        tr: rig,
        hostCanvas: {} as HTMLCanvasElement,
        handles,
        isCancelled: () => false,
        getSize: () => ({ cssW: 800, cssH: 500, dpr: 1 }),
        getExaggeration: () => 1.0,
        getHaze: () => 0.3,
        scheduleFrame: vi.fn(),
        preset,
        seed: "lazy-space-seed",
      });
      expect(rig.pbr).toBeNull();
      expect(rig.pbrSetting).toBeNull();
    }
    handles.active?.dispose();
    rig.bloom?.dispose();
  });
});
