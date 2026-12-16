import { describe, expect, it } from "vitest";
import {
  atlasPercentToWorld, cameraPosition, createDefaultCamera, interpolateFlythrough,
  lookAt, multiplyMat4, perspective, projectPoint,
} from "./atlas3dMath";
import { buildCity3DMesh, buildFloorplan3DMesh, buildOrbital3DMesh, buildWorldGridMesh, smoothTerrainHeights } from "./atlas3dGeometry";
import { simulateCity } from "./citySim";
import { simulateFloorplan } from "./floorplanSim";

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
});
