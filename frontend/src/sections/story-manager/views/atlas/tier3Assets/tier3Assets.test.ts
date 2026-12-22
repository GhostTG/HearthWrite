import { describe, expect, it } from "vitest";
import {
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
});
