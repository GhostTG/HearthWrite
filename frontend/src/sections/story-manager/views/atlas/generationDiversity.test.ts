import { describe, expect, it } from "vitest";
import { simulateEnvironment } from "./environmentSim";
import { simulateFloorplan } from "./floorplanSim";
import { simulateSolarSystem } from "./solarSim";
import { simulateWorld } from "./worldSim";

describe("HearthWrite Atlas Generation Diversity Guarantees", () => {
  it("generates genuinely varied Floorplan silhouettes & room counts across seeds", () => {
    const seeds = ["inn-1", "inn-2", "inn-3", "inn-4", "inn-5", "inn-6", "inn-7", "inn-8"];
    const signatures = new Set<string>();
    for (const s of seeds) {
      const fp = simulateFloorplan(s, "tavern", 0);
      const roomCount = fp.rooms.length;
      const aspect = Math.round((fp.footprint.w / fp.footprint.h) * 10);
      const firstPos = `${Math.round(fp.rooms[0].x / 80)}:${Math.round(fp.rooms[0].y / 80)}`;
      signatures.add(`${roomCount}|${aspect}|${firstPos}`);
    }
    expect(signatures.size).toBeGreaterThanOrEqual(5);
  });

  it("generates genuinely varied Environment topologies (vertical river, horizontal river, dry labyrinth) across seeds", () => {
    const seeds = ["cave-a", "cave-b", "cave-c", "cave-d", "cave-e", "cave-f", "cave-g", "cave-h"];
    const modes = new Set<string>();
    for (const s of seeds) {
      const env = simulateEnvironment(s, "crystal_grotto", "fantasy", true);
      if (env.riverPoints.length < 2) {
        modes.add("dry_labyrinth");
      } else {
        const dx = Math.abs(env.riverPoints[env.riverPoints.length - 1][0] - env.riverPoints[0][0]);
        const dy = Math.abs(env.riverPoints[env.riverPoints.length - 1][1] - env.riverPoints[0][1]);
        const dir = dx > dy ? "horizontal_river" : "vertical_river";
        const sanctum = env.chambers.find((c) => c.carved);
        const side = sanctum ? (dir === "vertical_river" ? (sanctum.x < 480 ? "W" : "E") : sanctum.y < 300 ? "N" : "S") : "C";
        modes.add(`${dir}:${side}`);
      }
    }
    expect(modes.size).toBeGreaterThanOrEqual(3);
  });

  it("generates genuinely different World continents across seeds (low landmass overlap)", () => {
    const a = simulateWorld("realm-north-1", "continents", 120, 75, 960, 600, "temperate", "balanced", 1000);
    const b = simulateWorld("realm-south-9", "continents", 120, 75, 960, 600, "temperate", "balanced", 1000);
    let bothLand = 0;
    let eitherLand = 0;
    for (let i = 0; i < a.heights.length; i++) {
      const la = a.heights[i] >= 0;
      const lb = b.heights[i] >= 0;
      if (la && lb) bothLand++;
      if (la || lb) eitherLand++;
    }
    const jaccard = eitherLand > 0 ? bothLand / eitherLand : 1;
    expect(jaccard).toBeLessThan(0.65);
  });

  it("generates distinct Solar System layouts across seeds", () => {
    const seeds = ["sol-1", "sol-2", "sol-3", "sol-4", "sol-5", "sol-6"];
    const sigs = new Set(
      seeds.map((s) => {
        const sim = simulateSolarSystem(s);
        return `${sim.primaryStar.spectral}:${sim.isBinary}:${sim.planets.length}:${sim.belt.enabled}`;
      }),
    );
    expect(sigs.size).toBeGreaterThanOrEqual(4);
  });
});
