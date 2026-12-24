import { describe, expect, it } from "vitest";
import {
  DEFAULT_ATLAS_PACKS,
  findAtlasPack,
  isPresetUnlocked,
  isPrintExportUnlocked,
  isSettingUnlocked,
  normalizeAtlasEntitlements,
  packIdForPreset,
  packIdForSetting,
} from "./atlasPacks";

describe("atlasPacks entitlements", () => {
  const freeState = normalizeAtlasEntitlements({
    authorPremium: false,
    embersBalance: 600,
    ownedPackIds: [],
    unlockedSettings: ["fantasy", "custom"],
    unlockedPresets: ["world", "city", "floorplan", "solar", "planetary", "orbital", "image"],
    unlockedFeatures: [],
    packs: [...DEFAULT_ATLAS_PACKS],
    walletUrl: "/wallet/",
    premiumUrl: "/premium/",
  });

  it("keeps core Fantasy, Custom, World, City, Interiors, Solar, and Planetary free", () => {
    expect(isSettingUnlocked(freeState, "fantasy")).toBe(true);
    expect(isSettingUnlocked(freeState, "custom")).toBe(true);
    expect(isPresetUnlocked(freeState, "world")).toBe(true);
    expect(isPresetUnlocked(freeState, "city")).toBe(true);
    expect(isPresetUnlocked(freeState, "floorplan")).toBe(true);
    expect(isPresetUnlocked(freeState, "solar")).toBe(true);
    expect(isPresetUnlocked(freeState, "planetary")).toBe(true);
  });

  it("gates paid genre settings, dungeon preset, and 4K print export for free users", () => {
    expect(isSettingUnlocked(freeState, "scifi")).toBe(false);
    expect(isSettingUnlocked(freeState, "contemporary")).toBe(false);
    expect(isSettingUnlocked(freeState, "historical")).toBe(false);
    expect(isSettingUnlocked(freeState, "post_apoc")).toBe(false);
    expect(isPresetUnlocked(freeState, "dungeon")).toBe(false);
    expect(isPrintExportUnlocked(freeState)).toBe(false);

    expect(packIdForSetting("scifi")).toBe("atlas-scifi");
    expect(packIdForPreset("dungeon")).toBe("atlas-dungeon");
    expect(findAtlasPack(freeState, "atlas-all-genres")?.price_embers).toBe(1500);
  });

  it("auto-unlocks all expansion packs for Author Premium subscribers", () => {
    const prem = normalizeAtlasEntitlements({ ...freeState, authorPremium: true });
    expect(isSettingUnlocked(prem, "scifi")).toBe(true);
    expect(isSettingUnlocked(prem, "post_apoc")).toBe(true);
    expect(isPresetUnlocked(prem, "dungeon")).toBe(true);
    expect(isPrintExportUnlocked(prem)).toBe(true);
  });
});
