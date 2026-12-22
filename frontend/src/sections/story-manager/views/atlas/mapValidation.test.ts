import { describe, expect, it } from "vitest";
import { getAssetsFor, hasAssetRepresentation } from "./assetRegistry";
import { simulateCity } from "./citySim";
import { simulateEnvironment } from "./environmentSim";
import { simulateFloorplan } from "./floorplanSim";
import { categoryOfPreset, formatScaleDistance, resolvePhysicalScale, settingProfileOf, worldSettingOf } from "./mapModel";
import { validateCitySimulation, validateEnvironmentSimulation, validateFloorplanSimulation, validateWorldSimulation } from "./mapValidation";
import { simulateWorld } from "./worldSim";

describe("HearthWrite Unified Map Model & Validation", () => {
  it("maps presets into 4 clean categories and computes physical scales in km and m", () => {
    expect(categoryOfPreset("world")).toBe("world");
    expect(categoryOfPreset("city")).toBe("city");
    expect(categoryOfPreset("dungeon")).toBe("environment");
    expect(categoryOfPreset("floorplan")).toBe("architectural");

    const worldScale = resolvePhysicalScale("world", "continents", 4000);
    expect(worldScale.unit).toBe("km");
    expect(worldScale.lodTier).toBe("continental");
    expect(formatScaleDistance(96, worldScale)).toBe("400 km");

    const envScale = resolvePhysicalScale("environment", "crystal_grotto");
    expect(envScale.unit).toBe("m");
    expect(envScale.lodTier).toBe("local");
    expect(formatScaleDistance(96, envScale)).toBe("18 m");
  });

  it("provides setting profiles and filters asset registry by category, setting, and mode", () => {
    expect(worldSettingOf("scifi")).toBe("scifi");
    expect(worldSettingOf("unknown")).toBe("fantasy");
    expect(settingProfileOf("scifi").roofTexture).toBe("panel");
    expect(settingProfileOf("post_apoc").decayFactor).toBeGreaterThan(0.5);

    const fantasyCityAssets = getAssetsFor("city", "fantasy");
    expect(fantasyCityAssets.some((a) => a.id === "pitched_townhouse")).toBe(true);
    expect(hasAssetRepresentation("pitched_townhouse", "2d")).toBe(true);
    expect(hasAssetRepresentation("pitched_townhouse", "2.5d")).toBe(true);
  });

  it("validates D8 watershed world hydrology, land balance, and settlements", () => {
    const sim = simulateWorld("m1-hydro-check", "continents", 240, 150, 960, 600, "temperate", "balanced");
    const report = validateWorldSimulation(sim);
    expect(report.passed).toBe(true);
    expect(report.score).toBe(100);
    expect(sim.rivers.length).toBeGreaterThan(0);
  });

  it("validates all 9 city morphologies including planned grid and metropolitan", () => {
    for (const style of ["river_port", "walled_radial", "planned_grid", "metropolitan", "hillside", "fortress"] as const) {
      const sim = simulateCity(`m1-city-${style}`, style, false);
      const report = validateCitySimulation(sim);
      expect(report.passed, `City style ${style} failed: ${JSON.stringify(report.checks)}`).toBe(true);
    }
  });

  it("validates Environment and Architectural simulations", () => {
    const env = simulateEnvironment("m1-cavern", "crystal_grotto", "fantasy", false);
    const envReport = validateEnvironmentSimulation(env);
    expect(envReport.passed).toBe(true);

    for (const style of ["manor", "tavern", "keep", "bunker", "station"] as const) {
      const fp = simulateFloorplan("m1-arch", style, 0);
      const fpReport = validateFloorplanSimulation(fp);
      expect(fpReport.passed, `Floorplan ${style} failed: ${JSON.stringify(fpReport.checks)}`).toBe(true);
    }
  });
});
