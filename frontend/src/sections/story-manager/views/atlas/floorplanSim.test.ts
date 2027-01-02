import { describe, expect, it } from "vitest";
import { roomNorthWallH, simulateFloorplan, type FloorplanStyle } from "./floorplanSim";

const STYLES: FloorplanStyle[] = ["tavern", "manor", "temple", "keep"];

describe("Programmatic Floorplan Engine invariants", () => {
  it("aligns exterior footprints and stairwells vertically across Cellar, Ground, and Upper floors", () => {
    for (const style of STYLES) {
      const cellar = simulateFloorplan("arch-seed-1", style, -1);
      const ground = simulateFloorplan("arch-seed-1", style, 0);
      const upper = simulateFloorplan("arch-seed-1", style, 1);

      // Identical structural footprint across all 3 levels
      expect(cellar.footprint).toEqual(ground.footprint);
      expect(upper.footprint).toEqual(ground.footprint);

      // Aligned stairwells across all 3 levels
      expect(cellar.stairs[0].x).toBe(ground.stairs[0].x);
      expect(cellar.stairs[0].y).toBe(ground.stairs[0].y);
      expect(upper.stairs[0].x).toBe(ground.stairs[0].x);
      expect(upper.stairs[0].y).toBe(ground.stairs[0].y);

      // Ground floor must have a main entry door; cellar must have zero exterior windows
      expect(ground.doors.some((d) => d.isMainEntry)).toBe(true);
      expect(cellar.windows).toHaveLength(0);

      // Distinct archetype signatures
      if (style === "tavern") {
        expect(ground.rooms.some((r) => r.kind === "common_room")).toBe(true);
        expect(upper.rooms.filter((r) => r.kind === "bedroom" || r.kind === "master_suite").length).toBeGreaterThanOrEqual(5);
      } else if (style === "temple") {
        expect(ground.rooms.some((r) => r.kind === "sanctuary")).toBe(true);
        expect(ground.rooms.some((r) => r.kind === "nave")).toBe(true);
        expect(cellar.rooms.some((r) => r.kind === "crypt")).toBe(true);
      } else if (style === "keep") {
        expect(ground.turrets).toHaveLength(4);
        expect(cellar.rooms.some((r) => r.kind === "dungeon")).toBe(true);
      } else if (style === "manor") {
        expect(ground.rooms.some((r) => r.kind === "great_hall")).toBe(true);
        expect(ground.rooms.some((r) => r.kind === "dining")).toBe(true);
      }
    }
  });

  it("anchors every hearth strictly to room.y + roomNorthWallH(room) instead of hardcoded +30", () => {
    expect(roomNorthWallH({ id: "short", kind: "kitchen", x: 0, y: 0, w: 120, h: 80, isPublic: false })).toBe(18);
    expect(roomNorthWallH({ id: "mid", kind: "kitchen", x: 0, y: 0, w: 120, h: 110, isPublic: false })).toBe(24);
    expect(roomNorthWallH({ id: "tall", kind: "great_hall", x: 0, y: 0, w: 200, h: 180, isPublic: true })).toBe(30);
    expect(roomNorthWallH({ id: "court", kind: "courtyard", x: 0, y: 0, w: 200, h: 180, isPublic: true, isExteriorOpen: true })).toBe(0);

    for (const style of STYLES) {
      for (const seed of ["hearth-1", "hearth-2", "hearth-3", "arch-seed-1"]) {
        const layout = simulateFloorplan(seed, style, 0);
        for (const hearth of layout.hearths) {
          const cx = hearth.x + hearth.w * 0.5;
          const host = layout.rooms.find((r) => cx >= r.x && cx <= r.x + r.w && hearth.y >= r.y && hearth.y <= r.y + r.h);
          expect(host, `Hearth in ${style}/${seed} must belong to a room`).toBeDefined();
          if (host) {
            expect(hearth.y).toBe(Math.round(host.y + roomNorthWallH(host)));
          }
        }
      }
    }
  });
});
