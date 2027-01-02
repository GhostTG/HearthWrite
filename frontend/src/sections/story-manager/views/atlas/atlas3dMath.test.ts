import { describe, expect, it, vi } from "vitest";
import * as THREE from "three";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough,
  lookAt, multiplyMat4, perspective, projectPoint,
} from "./atlas3dMath";
import { buildCity3DMesh, buildFloorplan3DMesh, buildOrbital3DMesh, buildWorldGridMesh, smoothTerrainHeights } from "./atlas3dGeometry";
import { simulateCity } from "./citySim";
import { simulateFloorplan } from "./floorplanSim";
import { createProceduralPlanet } from "./three/spaceShadersBodies";
import { createRichAsteroidBelt } from "./three/spaceShadersStructures";
import { bakeDeepSpaceSkybox } from "./three/spaceShaders";
import { buildThreePlanet } from "./three/buildThreePlanet";

describe("Atlas 3D Math & Geometry", () => {
  it("projects world origin cleanly to center of viewport", () => {
    const cam = createDefaultCamera("3d", "world");
    const eye = cameraPosition(cam);
    const vp = multiplyMat4(perspective(cam.fov, 16 / 10, 0.02, 18), lookAt(eye, cam.target));
    const center = projectPoint(cam.target, vp, 1000, 625);
    expect(center.visible).toBe(true);
    expect(center.x).toBeGreaterThan(450);
    expect(center.x).toBeLessThan(550);
    expect(center.y).toBeGreaterThan(280);
    expect(center.y).toBeLessThan(345);
  });

  it("produces distinct camera presets for 3D and Street views", () => {
    const orbit = createDefaultCamera("3d", "city");
    const street = createDefaultCamera("street", "city");
    expect(street.pitch).toBeLessThan(orbit.pitch);
    expect(street.distance).toBeLessThan(orbit.distance);
    expect(street.fov).toBeGreaterThan(orbit.fov);
  });

  it("interpolates flythrough smoothly between story pins", () => {
    const waypoints = [
      { pos: atlasPercentToWorld(25, 40, 0.05), label: "Harbor" },
      { pos: atlasPercentToWorld(75, 60, 0.12), label: "Citadel" },
    ];
    const start = interpolateFlythrough(waypoints, 0, false);
    const mid = interpolateFlythrough(waypoints, 0.5, false);
    const end = interpolateFlythrough(waypoints, 1, true);
    expect(start).not.toBeNull();
    expect(mid).not.toBeNull();
    expect(end).not.toBeNull();
    expect(mid!.target[0]).toBeCloseTo(0, 2);
    expect(end!.pitch).toBeLessThan(start!.pitch);
  });

  it("builds valid world grid, smoothed terrain, city assets, and 3D floorplan furniture meshes", () => {
    const grid = buildWorldGridMesh(40, 25);
    expect(grid.uvs.length).toBe(40 * 25 * 2);
    expect(grid.indexCount).toBe(39 * 24 * 6);

    // Terrain smoothing removes sharp spike while preserving ocean <= 0
    const raw = new Float32Array(9 * 9).fill(0.1);
    raw[0] = -0.2;
    raw[4 * 9 + 4] = 0.95;
    const smoothed = smoothTerrainHeights(raw, 9, 9, 4);
    expect(smoothed[0]).toBeLessThanOrEqual(0);
    expect(smoothed[4 * 9 + 4]).toBeLessThan(0.5);

    const citySim = simulateCity("port-valen-3d", "coastal", false);
    const cityMesh = buildCity3DMesh(citySim, 1.0);
    expect(cityMesh.vertexCount).toBeGreaterThan(800);
    expect(cityMesh.data.length).toBe(cityMesh.vertexCount * 10);

    const fpLayout = simulateFloorplan("sunken-tavern-3d", "tavern", 0);
    const fpMesh = buildFloorplan3DMesh(fpLayout, 1.0);
    expect(fpMesh.vertexCount).toBeGreaterThan(600);
    expect(fpMesh.data.length).toBe(fpMesh.vertexCount * 10);

    const orbMesh = buildOrbital3DMesh("ashen-system-3d", 1.0);
    expect(orbMesh.vertexCount).toBeGreaterThan(1200);
    expect(orbMesh.data.length).toBe(orbMesh.vertexCount * 10);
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
    const base = createDefaultCamera("3d", "planet");
    const south = cameraPosition({ ...base, pitch: -1.48 });
    const north = cameraPosition({ ...base, pitch: 1.48 });
    expect(Number.isFinite(south[0]) && Number.isFinite(south[1]) && Number.isFinite(south[2])).toBe(true);
    expect(south[1]).toBeLessThan(-1.5);
    expect(north[1]).toBeGreaterThan(1.5);
  });
});
