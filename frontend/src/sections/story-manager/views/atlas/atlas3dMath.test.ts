import { describe, expect, it, vi } from "vitest";
import * as THREE from "three";
import {
  atlasPercentToWorld,
  cameraPosition,
  createDefaultCamera,
  interpolateFlythrough,
} from "./atlas3dMath";
import { smoothTerrainHeights } from "./atlas3dGeometry";
import { createProceduralPlanet } from "./three/spaceShadersBodies";
import { createRichAsteroidBelt } from "./three/spaceShadersStructures";
import { bakeDeepSpaceSkybox } from "./three/spaceShaders";
import { buildThreePlanet } from "./three/buildThreePlanet";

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
});
