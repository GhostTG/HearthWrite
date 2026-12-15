export const PRESETS = [
  { id: "image", name: "Image Upload" },
  { id: "floorplan", name: "Floorplan" },
  { id: "city", name: "City & Transit" },
  { id: "world", name: "Regional World" },
  { id: "sector", name: "Star Sector" },
  { id: "dungeon", name: "Cavern & Dungeon" },
  { id: "transit", name: "Metro & Transit" },
  { id: "orbital", name: "Solar System" },
  { id: "tactical", name: "Battlefield" },
] as const;

export type Preset = typeof PRESETS[number]["id"];
export type AtlasBase = Preset | "sketch";

export const LAYERS = [
  ["terrain", "Terrain / Base"],
  ["grid", "Grid / Contours"],
  ["water", "Water / Streets"],
  ["realms", "Realms / Districts"],
  ["routes", "Routes"],
  ["pins", "Pins"],
  ["labels", "Labels"],
] as const;

export type Layer = typeof LAYERS[number][0];
export type LayerState = { visible: boolean; opacity: number };
export type Layers = Record<Layer, LayerState>;

export const WORLD_STYLES = [
  ["continents", "Continents"],
  ["single", "Single Continent"],
  ["archipelago", "Archipelago"],
  ["inland_sea", "Inland Sea"],
  ["coast", "Peninsula & Coast"],
] as const;

export const WORLD_THEMES = [
  ["biome", "Painted Biomes"],
  ["parchment", "Parchment & Ink"],
  ["political", "Political Atlas"],
  ["night", "Starlit Vellum"],
] as const;

export const WORLD_CLIMATES = [
  ["temperate", "Temperate"],
  ["cold", "Frozen"],
  ["arid", "Arid"],
  ["tropical", "Tropical"],
] as const;

export const WORLD_SEA_LEVELS = [
  ["low", "Low"],
  ["balanced", "Balanced"],
  ["high", "High"],
] as const;

export const CITY_STYLES = [
  ["river_port", "River Port"],
  ["walled_radial", "Walled Old Town"],
  ["coastal_bay", "Coastal Bay"],
  ["crossroads", "Crossroads Town"],
  ["hilltop_citadel", "Hilltop Citadel"],
  ["canal_city", "Canal City"],
  ["besieged", "Besieged City"],
] as const;

export const FLOORPLAN_STYLES = [
  ["keep", "Keep & Castle"],
  ["manor", "Manor House"],
  ["tavern", "Tavern & Inn"],
  ["temple", "Temple & Cathedral"],
  ["starship", "Starship Deck"],
] as const;

export type WorldStyle = typeof WORLD_STYLES[number][0];
export type WorldTheme = typeof WORLD_THEMES[number][0];
export type WorldClimate = typeof WORLD_CLIMATES[number][0];
export type WorldSeaLevel = typeof WORLD_SEA_LEVELS[number][0];
export type CityStyle = typeof CITY_STYLES[number][0];
export type FloorplanStyle = typeof FLOORPLAN_STYLES[number][0];
export type MapStyle = WorldStyle | CityStyle | FloorplanStyle;

export function worldThemeOf(raw: string | undefined): WorldTheme {
  return WORLD_THEMES.find(([id]) => id === raw)?.[0] ?? "biome";
}

export function worldClimateOf(raw: string | undefined): WorldClimate {
  return WORLD_CLIMATES.find(([id]) => id === raw)?.[0] ?? "temperate";
}

export function worldSeaLevelOf(raw: string | undefined): WorldSeaLevel {
  return WORLD_SEA_LEVELS.find(([id]) => id === raw)?.[0] ?? "balanced";
}

export function stylesForPreset(preset: AtlasBase): readonly (readonly [string, string])[] {
  if (preset === "world") return WORLD_STYLES;
  if (preset === "city") return CITY_STYLES;
  if (preset === "floorplan") return FLOORPLAN_STYLES;
  return [];
}

export function styleOf(raw: string | undefined, preset: AtlasBase): string {
  const list = stylesForPreset(preset);
  if (!list.length) return "";
  return list.find(([id]) => id === raw)?.[0] ?? list[0][0];
}

export const WORLD_FEATURES = [
  ["contours", "Elevation contours"],
  ["rivers", "Rivers"],
  ["borders", "Political borders"],
  ["relief", "Mountains & forests"],
] as const;

export const CITY_FEATURES = [
  ["grid", "Overlay grid"],
  ["piers", "Harbor piers"],
  ["districts", "Sample districts"],
  ["transit", "Transit lines"],
] as const;

export type WorldFeature = typeof WORLD_FEATURES[number][0];
export type CityFeature = typeof CITY_FEATURES[number][0];
export type GeneratedFeature = WorldFeature | CityFeature;
export type GeneratedFeatures = Record<GeneratedFeature, boolean>;

const ALL_FEATURES: GeneratedFeature[] = [
  ...WORLD_FEATURES.map(([id]) => id),
  ...CITY_FEATURES.map(([id]) => id),
];

export function featuresForPreset(preset: AtlasBase): readonly (readonly [GeneratedFeature, string])[] {
  if (preset === "world") return WORLD_FEATURES;
  if (preset === "city") return CITY_FEATURES;
  return [];
}

/**
 * Optional procedural overlays default to OFF so newly generated Regional World
 * and City & Transit maps start with the bare minimum geography/streets.
 */
export function readFeatures(raw: string | undefined): GeneratedFeatures {
  let values: Partial<Record<GeneratedFeature, unknown>> | null = null;
  try { values = raw ? JSON.parse(raw) : null; } catch { /* Invalid JSON falls back to bare minimum. */ }
  return Object.fromEntries(ALL_FEATURES.map((id) => [id, values?.[id] === true])) as GeneratedFeatures;
}

export function presetOf(attrs: Record<string, string>): AtlasBase {
  return PRESETS.find(({ id }) => id === attrs.preset)?.id ?? (attrs.base === "image" ? "image" : "sketch");
}

export function readLayers(raw: string | undefined, preset: AtlasBase): Layers {
  let values: Partial<Layers> | null = null;
  try { values = raw ? JSON.parse(raw) : null; } catch { /* Legacy or malformed attributes use preset defaults. */ }
  const bareGrid = preset === "image" || preset === "world" || preset === "city";
  return Object.fromEntries(LAYERS.map(([id]) => {
    const layer = values?.[id];
    return [id, {
      visible: typeof layer?.visible === "boolean" ? layer.visible : id !== "grid" || !bareGrid,
      opacity: typeof layer?.opacity === "number" ? Math.max(0, Math.min(1, layer.opacity)) : 1,
    }];
  })) as Layers;
}

export function newSeed() {
  return String(crypto.getRandomValues(new Uint32Array(1))[0]);
}
