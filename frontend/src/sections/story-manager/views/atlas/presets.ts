export const PRESETS = [
  { id: "image", name: "Image Upload" },
  { id: "floorplan", name: "Floorplan" },
  { id: "city", name: "City & Transit" },
  { id: "world", name: "Regional World" },
  { id: "sector", name: "Star Sector" },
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

export function presetOf(attrs: Record<string, string>): AtlasBase {
  return PRESETS.find(({ id }) => id === attrs.preset)?.id ?? (attrs.base === "image" ? "image" : "sketch");
}

export function readLayers(raw: string | undefined, preset: AtlasBase): Layers {
  let values: Partial<Layers> | null = null;
  try { values = raw ? JSON.parse(raw) : null; } catch { /* Legacy or malformed attributes use preset defaults. */ }
  return Object.fromEntries(LAYERS.map(([id]) => {
    const layer = values?.[id];
    return [id, {
      visible: typeof layer?.visible === "boolean" ? layer.visible : id !== "grid" || preset !== "image",
      opacity: typeof layer?.opacity === "number" ? Math.max(0, Math.min(1, layer.opacity)) : 1,
    }];
  })) as Layers;
}

export function newSeed() {
  return String(crypto.getRandomValues(new Uint32Array(1))[0]);
}
