export const PRESETS = [
  { id: "image", name: "Image Upload" },
  { id: "city", name: "City & Settlement" },
  { id: "world", name: "World & Regional" },
  { id: "floorplan", name: "Interiors" },
  { id: "dungeon", name: "Environment & Wilds" },
  { id: "planet", name: "Planetary Globe" },
  { id: "orbital", name: "Solar System" },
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
  ["river_port", "River Settlement"],
  ["walled_radial", "Organic Medieval"],
  ["coastal_bay", "Coastal Port"],
  ["crossroads", "Rural Village"],
  ["canal_city", "Canal & Colonial"],
  ["planned_grid", "Planned Grid"],
  ["hillside", "Hillside Terrace"],
  ["fortress", "Fortress Citadel"],
  ["metropolitan", "Dense Metropolitan"],
] as const;

export const FLOORPLAN_STYLES = [
  ["manor", "Manor / Estate"],
  ["tavern", "Tavern / Commercial"],
  ["temple", "Temple / Cathedral"],
  ["keep", "Keep / Fortress"],
  ["bunker", "Underground Facility"],
  ["station", "Starship / Station"],
] as const;

export const ENVIRONMENT_PRESET_STYLES = [
  ["forest_glade", "Forest & River Wilds"],
  ["mountain_pass", "Highland Cliff Pass"],
  ["battlefield", "Ruined Battlefield"],
  ["crystal_grotto", "Dungeon / Cave System"],
] as const;

export const PLANET_STYLES = [
  ["terran", "Terran / Habitable"],
  ["ecumenopolis", "Ecumenopolis / City-World"],
  ["arid", "Arid / Desert World"],
  ["oceanic", "Oceanic / Archipelago"],
  ["exotic", "Exotic (Volcanic / Cryo)"],
] as const;

export const ORBITAL_STYLES = [
  ["standard", "Main Sequence System"],
  ["binary", "Binary Star System"],
  ["singularity", "Black Hole / Singularity"],
  ["frontier", "Frontier Jump-Gate Sector"],
] as const;

export type WorldStyle = typeof WORLD_STYLES[number][0];
export type WorldTheme = typeof WORLD_THEMES[number][0];
export type WorldClimate = typeof WORLD_CLIMATES[number][0];
export type WorldSeaLevel = typeof WORLD_SEA_LEVELS[number][0];
export type CityStyle = typeof CITY_STYLES[number][0];
export type FloorplanPresetStyle = typeof FLOORPLAN_STYLES[number][0];
export type EnvironmentPresetStyle = typeof ENVIRONMENT_PRESET_STYLES[number][0];
export type PlanetStyle = typeof PLANET_STYLES[number][0];
export type OrbitalStyle = typeof ORBITAL_STYLES[number][0];
export type MapStyle =
  | WorldStyle
  | CityStyle
  | FloorplanPresetStyle
  | EnvironmentPresetStyle
  | PlanetStyle
  | OrbitalStyle;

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
  if (preset === "dungeon") return ENVIRONMENT_PRESET_STYLES;
  if (preset === "planet") return PLANET_STYLES;
  if (preset === "orbital") return ORBITAL_STYLES;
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
  if (attrs.preset === "tactical") return "world";
  if (attrs.preset === "sector") return "orbital";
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
