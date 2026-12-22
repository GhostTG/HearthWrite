import { describe, expect, it } from "vitest";
import { simulateSolarSystem } from "./solarSim";

describe("Unified Solar System Simulation (2D/3D 1:1 parity)", () => {
  it("produces deterministic star, planet, ring, moon, and belt structures for the same seed", () => {
    const a = simulateSolarSystem("kepler-442");
    const b = simulateSolarSystem("kepler-442");
    expect(a).toEqual(b);
    expect(a.planets.length).toBeGreaterThanOrEqual(4);
    expect(a.planets.length).toBeLessThanOrEqual(8);
  });

  it("varies system layout and planet counts across different seeds", () => {
    const seeds = ["alpha-1", "beta-2", "gamma-3", "delta-4", "epsilon-5"];
    const signatures = new Set(
      seeds.map((s) => {
        const sim = simulateSolarSystem(s);
        return `${sim.primaryStar.spectral}:${sim.isBinary}:${sim.planets.length}:${sim.planets.map((p) => p.kind).join(",")}`;
      }),
    );
    expect(signatures.size).toBeGreaterThanOrEqual(4);
  });
});
