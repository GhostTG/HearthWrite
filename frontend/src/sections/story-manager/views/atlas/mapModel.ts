import type { RGB } from "./engine";
import { H, W } from "./engine";
import type { AtlasBase, Preset, WorldClimate, WorldSeaLevel } from "./presets";
import type { WorldSimulation } from "./worldSimTypes";

/* ============================================================================
   HearthWrite Unified Map Model — Shared Foundation for 2D, 2.5D, and 3D
   Pipeline: Engine -> MapCategory -> WorldSetting -> AssetRegistry -> RenderMode
============================================================================ */

export type MapCategory = "world" | "city" | "environment" | "architectural";

export const MAP_CATEGORIES: readonly (readonly [MapCategory, string])[] = [
  ["world", "World & Regional"],
  ["city", "City & Settlement"],
  ["environment", "Environment & Wilds"],
  ["architectural", "Architectural Interior"],
] as const;

export const WORLD_SETTINGS = [
  ["fantasy", "Fantasy"],
  ["scifi", "Science Fiction"],
  ["historical", "Historical"],
  ["contemporary", "Contemporary"],
  ["post_apoc", "Post-Apocalyptic"],
  ["custom", "Custom"],
] as const;

export type WorldSetting = typeof WORLD_SETTINGS[number][0];

export function worldSettingOf(raw: string | undefined): WorldSetting {
  return WORLD_SETTINGS.find(([id]) => id === raw)?.[0] ?? "fantasy";
}

export const LIGHTING_MOODS = [
  ["day", "Daylight"],
  ["golden", "Golden Hour"],
  ["dusk", "Twilight Dusk"],
  ["night", "Torchlit Night"],
] as const;

export type LightingMood = typeof LIGHTING_MOODS[number][0];

export function lightingMoodOf(raw: string | undefined): LightingMood {
  return LIGHTING_MOODS.find(([id]) => id === raw)?.[0] ?? "day";
}

/** Map legacy/current AtlasBase presets into the 4 primary map categories. */
export function categoryOfPreset(preset: AtlasBase): MapCategory {
  if (preset === "city") return "city";
  if (preset === "floorplan") return "architectural";
  if (preset === "dungeon") return "environment";
  return "world";
}

/* ----------------------------------------------------------------------------
   Physical Scale & Level-of-Detail (LOD) Coordinate System
---------------------------------------------------------------------------- */

export type PhysicalUnit = "km" | "m";
export type LodTier = "continental" | "regional" | "urban" | "local" | "interior";

export type PhysicalScale = {
  /** Total physical width of the canonical W (960px) canvas. */
  extentWidth: number;
  /** Total physical height of the canonical H (600px) canvas. */
  extentHeight: number;
  unit: PhysicalUnit;
  /** Meters per canonical canvas pixel (consistent across 2D, 2.5D, 3D). */
  metersPerPx: number;
  lodTier: LodTier;
};

export function defaultPhysicalExtent(category: MapCategory, style?: string): { width: number; unit: PhysicalUnit; lodTier: LodTier } {
  if (category === "world") {
    if (style === "coast" || style === "inland_sea") {
      return { width: 1200, unit: "km", lodTier: "regional" };
    }
    return { width: 4200, unit: "km", lodTier: "continental" };
  }
  if (category === "city") {
    if (style === "metropolitan") return { width: 6.5, unit: "km", lodTier: "urban" };
    if (style === "rural_village") return { width: 0.75, unit: "km", lodTier: "local" };
    return { width: 2.2, unit: "km", lodTier: "urban" };
  }
  if (category === "environment") {
    return { width: 180, unit: "m", lodTier: "local" };
  }
  return { width: 42, unit: "m", lodTier: "interior" };
}

export function resolvePhysicalScale(category: MapCategory, style?: string, rawScaleKm?: string | number): PhysicalScale {
  const def = defaultPhysicalExtent(category, style);
  const parsedKm = typeof rawScaleKm === "number" ? rawScaleKm : Number(rawScaleKm || 0);

  let width = def.width;
  let unit: PhysicalUnit = def.unit;
  let lodTier: LodTier = def.lodTier;

  if (category === "world" && Number.isFinite(parsedKm) && parsedKm > 0) {
    width = Math.max(25, Math.min(40000, parsedKm));
    unit = "km";
    lodTier = width <= 1600 ? "regional" : "continental";
  } else if (category === "city" && Number.isFinite(parsedKm) && parsedKm > 0 && parsedKm <= 50) {
    width = parsedKm;
    unit = "km";
    lodTier = width <= 1.0 ? "local" : "urban";
  }

  const height = Number(((width * H) / W).toFixed(2));
  const widthMeters = unit === "km" ? width * 1000 : width;
  const metersPerPx = widthMeters / W;

  return {
    extentWidth: width,
    extentHeight: height,
    unit,
    metersPerPx,
    lodTier,
  };
}

export function formatScaleDistance(px: number, scale: PhysicalScale): string {
  const meters = px * scale.metersPerPx;
  if (meters >= 1000) {
    const km = meters / 1000;
    return km >= 100 ? `${Math.round(km)} km` : `${km.toFixed(1)} km`;
  }
  return `${Math.max(1, Math.round(meters))} m`;
}

/* ----------------------------------------------------------------------------
   World Setting Profiles — Unified HearthWrite Artistic Identity
   Adapts visual vocabulary across settings without fragmenting the engine.
---------------------------------------------------------------------------- */

export type SettingProfile = {
  id: WorldSetting;
  label: string;
  /** Architectural & urban material vocabulary */
  roofPalettes: RGB[];
  civicRoof: RGB;
  wallStone: RGB;
  wallHighlight: RGB;
  roadSurface: RGB;
  roadTrim: RGB;
  groundBase: RGB;
  foliageBase: RGB;
  foliageHighlight: RGB;
  waterShallow: RGB;
  waterDeep: RGB;
  /** Warmth / mood of localized lanterns, sconces, windows, beacons */
  lightColor: RGB;
  lightSecondary: RGB;
  /** Atmospheric fog / depth tint for 2.5D & 3D continuity */
  atmosphereTint: RGB;
  /** Architectural detail style cues */
  roofTexture: "shingle" | "slate" | "panel" | "corrugated" | "tile";
  floorTexture: "timber" | "stone" | "deckplate" | "concrete" | "weathered";
  decayFactor: number; // 0 = pristine, 1 = heavily weathered/overgrown
};

export const SETTING_PROFILES: Record<WorldSetting, SettingProfile> = {
  fantasy: {
    id: "fantasy",
    label: "Fantasy",
    roofPalettes: [
      [158, 86, 58],
      [94, 108, 120],
      [134, 102, 74],
      [112, 86, 68],
      [166, 124, 82],
    ],
    civicRoof: [184, 92, 58],
    wallStone: [132, 122, 108],
    wallHighlight: [176, 164, 146],
    roadSurface: [108, 98, 86],
    roadTrim: [72, 62, 52],
    groundBase: [54, 62, 44],
    foliageBase: [46, 78, 48],
    foliageHighlight: [92, 126, 68],
    waterShallow: [52, 114, 124],
    waterDeep: [24, 58, 76],
    lightColor: [255, 196, 108],
    lightSecondary: [112, 224, 244],
    atmosphereTint: [26, 22, 18],
    roofTexture: "shingle",
    floorTexture: "timber",
    decayFactor: 0.12,
  },
  scifi: {
    id: "scifi",
    label: "Science Fiction",
    roofPalettes: [
      [74, 88, 104],
      [88, 98, 112],
      [62, 74, 88],
      [98, 112, 124],
      [78, 94, 108],
    ],
    civicRoof: [184, 108, 68],
    wallStone: [102, 114, 128],
    wallHighlight: [152, 168, 184],
    roadSurface: [66, 74, 84],
    roadTrim: [94, 164, 192],
    groundBase: [38, 44, 50],
    foliageBase: [42, 88, 78],
    foliageHighlight: [78, 146, 128],
    waterShallow: [44, 122, 144],
    waterDeep: [18, 52, 74],
    lightColor: [118, 224, 248],
    lightSecondary: [244, 164, 84],
    atmosphereTint: [16, 24, 34],
    roofTexture: "panel",
    floorTexture: "deckplate",
    decayFactor: 0.04,
  },
  historical: {
    id: "historical",
    label: "Historical",
    roofPalettes: [
      [164, 96, 64],
      [142, 112, 84],
      [118, 102, 88],
      [154, 118, 78],
      [126, 94, 72],
    ],
    civicRoof: [174, 88, 56],
    wallStone: [148, 136, 116],
    wallHighlight: [192, 178, 154],
    roadSurface: [122, 108, 90],
    roadTrim: [84, 72, 58],
    groundBase: [68, 68, 48],
    foliageBase: [60, 84, 50],
    foliageHighlight: [106, 128, 74],
    waterShallow: [66, 108, 114],
    waterDeep: [34, 64, 76],
    lightColor: [248, 188, 104],
    lightSecondary: [224, 156, 86],
    atmosphereTint: [34, 28, 22],
    roofTexture: "tile",
    floorTexture: "stone",
    decayFactor: 0.16,
  },
  contemporary: {
    id: "contemporary",
    label: "Contemporary",
    roofPalettes: [
      [104, 108, 112],
      [124, 120, 114],
      [88, 94, 100],
      [138, 130, 120],
      [96, 102, 108],
    ],
    civicRoof: [142, 92, 74],
    wallStone: [138, 138, 134],
    wallHighlight: [182, 182, 178],
    roadSurface: [62, 64, 68],
    roadTrim: [168, 156, 118],
    groundBase: [58, 68, 52],
    foliageBase: [52, 88, 52],
    foliageHighlight: [96, 134, 78],
    waterShallow: [58, 112, 132],
    waterDeep: [26, 58, 82],
    lightColor: [248, 224, 168],
    lightSecondary: [164, 212, 242],
    atmosphereTint: [28, 30, 34],
    roofTexture: "slate",
    floorTexture: "concrete",
    decayFactor: 0.05,
  },
  post_apoc: {
    id: "post_apoc",
    label: "Post-Apocalyptic",
    roofPalettes: [
      [126, 84, 62],
      [98, 88, 76],
      [112, 96, 74],
      [86, 78, 68],
      [136, 94, 68],
    ],
    civicRoof: [152, 84, 56],
    wallStone: [108, 98, 86],
    wallHighlight: [144, 132, 116],
    roadSurface: [84, 76, 66],
    roadTrim: [64, 72, 52],
    groundBase: [66, 62, 46],
    foliageBase: [64, 82, 48],
    foliageHighlight: [104, 114, 62],
    waterShallow: [68, 96, 84],
    waterDeep: [34, 52, 48],
    lightColor: [246, 164, 82],
    lightSecondary: [148, 212, 114],
    atmosphereTint: [38, 30, 22],
    roofTexture: "corrugated",
    floorTexture: "weathered",
    decayFactor: 0.65,
  },
  custom: {
    id: "custom",
    label: "Custom",
    roofPalettes: [
      [164, 92, 62],
      [98, 108, 118],
      [136, 108, 82],
      [118, 92, 74],
      [154, 118, 82],
    ],
    civicRoof: [184, 92, 58],
    wallStone: [134, 124, 110],
    wallHighlight: [178, 166, 148],
    roadSurface: [106, 96, 86],
    roadTrim: [76, 66, 56],
    groundBase: [54, 60, 44],
    foliageBase: [48, 80, 50],
    foliageHighlight: [92, 126, 70],
    waterShallow: [54, 112, 124],
    waterDeep: [24, 58, 76],
    lightColor: [255, 198, 112],
    lightSecondary: [132, 206, 232],
    atmosphereTint: [26, 22, 18],
    roofTexture: "shingle",
    floorTexture: "timber",
    decayFactor: 0.15,
  },
};

export function settingProfileOf(setting?: WorldSetting): SettingProfile {
  return SETTING_PROFILES[setting ?? "fantasy"] ?? SETTING_PROFILES.fantasy;
}

/* ----------------------------------------------------------------------------
   Parent-to-Child Geographic Context Inheritance
---------------------------------------------------------------------------- */

export type ParentGeoContext = {
  parentMapId: number;
  parentBiome?: string;
  parentClimate?: WorldClimate;
  parentSeaLevel?: WorldSeaLevel;
  parentElevation?: number; // [0..1]
  hasCoast?: boolean;
  hasRiver?: boolean;
  setting?: WorldSetting;
};

export type UnifiedMapConfig = {
  category: MapCategory;
  preset: AtlasBase;
  seed: string;
  style: string;
  setting: WorldSetting;
  scale: PhysicalScale;
  parentContext?: ParentGeoContext;
};

export const BIOME_SLUGS: Readonly<Record<number, string>> = {
  0: "glacier",
  1: "alpine",
  2: "tundra",
  3: "taiga",
  4: "forest",
  5: "rainforest",
  6: "plains",
  7: "steppe",
  8: "badlands",
  9: "desert",
  10: "marsh",
};

export function parseParentGeoContext(attrs: Record<string, string>): ParentGeoContext | undefined {
  const parentId = Number(attrs.parent_geo_id || 0);
  const hasSignals = Boolean(
    parentId ||
    attrs.parent_biome ||
    attrs.parent_elev !== undefined && attrs.parent_elev !== "" ||
    attrs.parent_coast === "1" ||
    attrs.parent_river === "1",
  );
  if (!hasSignals) return undefined;
  const rawElev = attrs.parent_elev;
  const parsedElev = rawElev !== undefined && rawElev !== "" && Number.isFinite(Number(rawElev))
    ? Math.max(0, Math.min(1, Number(rawElev)))
    : undefined;
  return {
    parentMapId: parentId,
    parentBiome: attrs.parent_biome || undefined,
    parentClimate: (attrs.climate as WorldClimate | undefined) || undefined,
    parentSeaLevel: (attrs.sea_level as WorldSeaLevel | undefined) || undefined,
    parentElevation: parsedElev,
    hasCoast: attrs.parent_coast === "1",
    hasRiver: attrs.parent_river === "1",
    setting: attrs.map_setting ? worldSettingOf(attrs.map_setting) : undefined,
  };
}

export function sampleParentGeoAttrs(
  parentMap: { id: number; attrs: Record<string, string> },
  xPct: number,
  yPct: number,
  sim?: WorldSimulation | null,
): Record<string, string> {
  const inherited: Record<string, string> = {
    parent_geo_id: String(parentMap.id),
    ...(parentMap.attrs.map_setting ? { map_setting: parentMap.attrs.map_setting } : {}),
    ...(parentMap.attrs.climate ? { climate: parentMap.attrs.climate } : {}),
    ...(parentMap.attrs.sea_level ? { sea_level: parentMap.attrs.sea_level } : {}),
  };

  if (sim) {
    const nx = Math.max(0, Math.min(1, xPct / 100));
    const ny = Math.max(0, Math.min(1, yPct / 100));
    const col = Math.max(0, Math.min(sim.cols - 1, Math.round(nx * (sim.cols - 1))));
    const row = Math.max(0, Math.min(sim.rows - 1, Math.round(ny * (sim.rows - 1))));
    const centerIdx = row * sim.cols + col;
    const elev = Math.max(0, Math.min(1, sim.heights[centerIdx]));
    let hasWaterNeighbor = false;
    let hasLandNeighbor = false;
    let hasRiver = false;
    let landBiome = sim.biome[centerIdx];
    let foundLandBiome = sim.heights[centerIdx] >= 0;
    const radius = 3;
    for (let dy = -radius; dy <= radius; dy += 1) {
      const rr = row + dy;
      if (rr < 0 || rr >= sim.rows) continue;
      for (let dx = -radius; dx <= radius; dx += 1) {
        const cc = col + dx;
        if (cc < 0 || cc >= sim.cols) continue;
        const idx = rr * sim.cols + cc;
        const h = sim.heights[idx];
        if (h < 0) hasWaterNeighbor = true;
        else {
          hasLandNeighbor = true;
          if (!foundLandBiome) {
            landBiome = sim.biome[idx];
            foundLandBiome = true;
          }
        }
        if (sim.riverMask[idx] > 0.15 || sim.lakeMask[idx] > 0.25) hasRiver = true;
      }
    }
    inherited.parent_biome = foundLandBiome ? (BIOME_SLUGS[landBiome] ?? "plains") : "ocean";
    inherited.parent_elev = elev.toFixed(3);
    inherited.parent_coast = hasWaterNeighbor && hasLandNeighbor ? "1" : "0";
    inherited.parent_river = hasRiver ? "1" : "0";
  } else {
    if (parentMap.attrs.parent_biome) inherited.parent_biome = parentMap.attrs.parent_biome;
    if (parentMap.attrs.parent_elev) inherited.parent_elev = parentMap.attrs.parent_elev;
    if (parentMap.attrs.parent_coast) inherited.parent_coast = parentMap.attrs.parent_coast;
    if (parentMap.attrs.parent_river) inherited.parent_river = parentMap.attrs.parent_river;
  }

  return inherited;
}

export function suggestChildStyle(preset: Preset, geo?: ParentGeoContext): string | undefined {
  if (!geo) return undefined;
  if (preset === "city") {
    if (geo.hasCoast) return "coastal_bay";
    if (geo.hasRiver) return "river_port";
    if ((geo.parentElevation ?? 0) >= 0.55) return "hillside";
    return undefined;
  }
  if (preset === "dungeon") {
    if (geo.hasCoast) return "coastline";
    if (geo.parentBiome === "desert" || geo.parentBiome === "badlands" || geo.parentClimate === "arid") return "desert_oasis";
    if (geo.parentBiome === "alpine" || (geo.parentElevation ?? 0) >= 0.55) return "mountain_pass";
    if (geo.parentBiome === "forest" || geo.parentBiome === "rainforest" || geo.parentBiome === "taiga") return "forest_glade";
    return undefined;
  }
  return undefined;
}
