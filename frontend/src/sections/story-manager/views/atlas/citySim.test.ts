import { describe, expect, it } from "vitest";
import { simulateCity } from "./citySim";
import type { CityStyle } from "./presets";

const CITY_STYLES: CityStyle[] = ["walled_radial", "river_port", "coastal_bay", "crossroads", "canal_city"];

describe("Functional City Engine invariants", () => {
  it("generates valid dry-land landmarks, anchored walls, and waterfront docks across all 5 archetypes", () => {
    for (const style of CITY_STYLES) {
      for (const seed of ["city-alpha", "city-beta", "city-gamma"]) {
        const sim = simulateCity(seed, style, false);
        const marketCount = sim.roles.filter((r) => r === "market").length;
        const citadelCount = sim.roles.filter((r) => r === "citadel").length;
        const cathedralCount = sim.roles.filter((r) => r === "cathedral").length;
        const dockCount = sim.roles.filter((r) => r === "docks").length;

        // Every city must have a Market Plaza and Citadel on dry land
        expect(marketCount).toBe(1);
        expect(citadelCount).toBe(1);
        expect(cathedralCount).toBe(1);

        // Landmarks must NEVER sit inside water
        for (let i = 0; i < sim.roles.length; i++) {
          const r = sim.roles[i];
          if (r === "market" || r === "citadel" || r === "cathedral" || r === "noble" || r === "artisan") {
            expect(sim.isWater(sim.sites[i])).toBe(false);
          }
        }

        // Waterfront archetypes must generate waterfront docks
        if (style === "river_port" || style === "coastal_bay" || style === "canal_city") {
          expect(dockCount).toBeGreaterThanOrEqual(1);
        }

        // Walled cities must have a curtain wall with gatehouses on arterial roads
        if (style === "walled_radial") {
          expect(sim.wallEdges.length).toBeGreaterThan(8);
          const gates = sim.arterials.filter((r) => r.gatePoint).length;
          expect(gates).toBeGreaterThanOrEqual(2);
        }

        // Curtain wall edges must NEVER float over open water
        for (const [a, b] of sim.wallEdges) {
          expect(sim.isWater([(a[0] + b[0]) * 0.5, (a[1] + b[1]) * 0.5])).toBe(false);
        }
      }
    }
  });
});
