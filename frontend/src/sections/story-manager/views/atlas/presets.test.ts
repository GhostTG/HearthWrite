import { describe, expect, it } from "vitest";
import { featuresForPreset, ORBITAL_STYLES, PLANET_STYLES, PRESETS, presetOf, readFeatures, readLayers, stylesForPreset } from "./presets";

describe("atlas bare-minimum defaults", () => {
  it("disables all optional procedural features by default", () => {
    const features = readFeatures(undefined);
    expect(Object.values(features).every((enabled) => enabled === false)).toBe(true);
  });

  it("enables only explicitly opted-in procedural features", () => {
    const features = readFeatures(JSON.stringify({ rivers: true, transit: true, borders: "yes" }));
    expect(features.rivers).toBe(true);
    expect(features.transit).toBe(true);
    expect(features.borders).toBe(false);
    expect(features.districts).toBe(false);
  });

  it("keeps grid layer off by default for world, city, and image presets while keeping author pin/region/route layers on", () => {
    for (const preset of ["world", "city", "image"] as const) {
      const layers = readLayers(undefined, preset);
      expect(layers.grid.visible).toBe(false);
      expect(layers.pins.visible).toBe(true);
      expect(layers.realms.visible).toBe(true);
      expect(layers.routes.visible).toBe(true);
    }
  });

  it("exposes optional generated features for world and city presets", () => {
    expect(featuresForPreset("world").map(([id]) => id)).toEqual(["contours", "rivers", "borders", "relief"]);
    expect(featuresForPreset("city").map(([id]) => id)).toEqual(["grid", "piers", "districts", "transit"]);
    expect(featuresForPreset("dungeon")).toEqual([]);
  });

  it("keeps active presets and backward-compatible legacy presetOf mapping", () => {
    expect(PRESETS.map((p) => p.id)).toEqual(["image", "city", "world", "floorplan", "dungeon", "planet", "orbital"]);
    expect(presetOf({ preset: "floorplan" })).toBe("floorplan");
    expect(presetOf({ preset: "tactical" })).toBe("world");
    expect(presetOf({ preset: "sector" })).toBe("orbital");
    expect(presetOf({ preset: "planet" })).toBe("planet");
  });

  it("exposes 4 Solar System styles and 5 Planetary Globe styles", () => {
    expect(ORBITAL_STYLES.map(([id]) => id)).toEqual(["standard", "binary", "singularity", "frontier"]);
    expect(PLANET_STYLES.map(([id]) => id)).toEqual(["terran", "ecumenopolis", "arid", "oceanic", "exotic"]);
    expect(stylesForPreset("orbital")).toEqual(ORBITAL_STYLES);
    expect(stylesForPreset("planet")).toEqual(PLANET_STYLES);
  });
});
