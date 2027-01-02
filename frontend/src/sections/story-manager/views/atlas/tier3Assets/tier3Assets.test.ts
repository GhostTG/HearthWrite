import { describe, expect, it } from "vitest";
import {
  ensureProceduralTier3Loaded,
  isProceduralTier3Loaded,
  TIER3_ALL_ASSETS,
  TIER3_ASSET_MAP,
  TIER3_ASSETS_BY_CATEGORY,
} from "./index";

describe("Tier 3 Procedural Cartography Asset Library", () => {
  it("contains exactly 40 distinct well-designed assets in every category (280 total)", () => {
    const categories = Object.keys(TIER3_ASSETS_BY_CATEGORY) as Array<
      keyof typeof TIER3_ASSETS_BY_CATEGORY
    >;
    expect(categories).toHaveLength(7);
    for (const cat of categories) {
      expect(TIER3_ASSETS_BY_CATEGORY[cat]).toHaveLength(40);
    }
    expect(TIER3_ALL_ASSETS).toHaveLength(280);
    expect(TIER3_ASSET_MAP.size).toBe(280);
  });

  it("ensures every asset has a non-empty name, valid footprint, and callable draw function", () => {
    for (const asset of TIER3_ALL_ASSETS) {
      expect(asset.id.length).toBeGreaterThan(3);
      expect(asset.name.length).toBeGreaterThan(3);
      expect(asset.footprintM[0]).toBeGreaterThan(0);
      expect(asset.footprintM[1]).toBeGreaterThan(0);
      expect(typeof asset.draw).toBe("function");
    }
  });

  it("lazy-loads all 280 procedural fallback drawers in exact parity with the metadata catalog", async () => {
    await ensureProceduralTier3Loaded();
    expect(isProceduralTier3Loaded()).toBe(true);

    const modules = await Promise.all([
      import("./nature").then((m) => m.TIER3_NATURE_ASSETS),
      import("./fantasy").then((m) => m.TIER3_FANTASY_ASSETS),
      import("./historical").then((m) => m.TIER3_HISTORICAL_ASSETS),
      import("./scifi").then((m) => m.TIER3_SCIFI_ASSETS),
      import("./contemporary").then((m) => m.TIER3_CONTEMPORARY_ASSETS),
      import("./postApoc").then((m) => m.TIER3_POST_APOC_ASSETS),
      import("./interiors").then((m) => m.TIER3_INTERIOR_ASSETS),
    ]);
    const loadedSpecs = modules.flat();
    expect(loadedSpecs).toHaveLength(280);

    for (const spec of loadedSpecs) {
      const meta = TIER3_ASSET_MAP.get(spec.id);
      expect(meta, `Missing metadata entry for ${spec.id}`).toBeDefined();
      expect(meta?.name).toBe(spec.name);
      expect(meta?.category).toBe(spec.category);
      expect(meta?.domain).toBe(spec.domain);
      expect(meta?.footprintM).toEqual(spec.footprintM);
      expect(typeof spec.draw).toBe("function");
    }
  });
});
