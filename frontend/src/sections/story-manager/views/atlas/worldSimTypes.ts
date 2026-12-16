import type { Point, RGB } from "./engine";

// Harmonious, rich illustrated fantasy-atlas biome palette (inspired by classic hand-tinted atlases)
export const BIOME_COLORS: Record<number, RGB> = {
  0: [214, 224, 232], // Polar Glacier / Ice
  1: [162, 158, 150], // Alpine Granite & Snow Ridge
  2: [148, 158, 136], // Tundra / Northern Moor
  3: [68, 96, 74],    // Boreal Taiga
  4: [92, 126, 78],   // Temperate Deciduous Forest
  5: [54, 108, 76],   // Temperate / Tropical Rainforest
  6: [138, 160, 96],  // Fertile Plains / Meadow
  7: [184, 162, 104], // Golden Steppe / Savanna
  8: [178, 128, 86],  // Red-Rock Badlands / Scrub
  9: [212, 186, 134], // Warm Sand Desert / Erg
  10: [82, 120, 104], // Coastal Marsh / Delta Wetland
};

export type RiverPath = {
  points: Point[];
  strength: number;
};

export type LandmassSeed = {
  x: number;
  y: number;
  area: number;
};

export type CapitalSite = {
  x: number; // [0..1]
  y: number; // [0..1]
  realmId: number;
  habitability: number;
  kind: "harbor" | "river" | "heartland";
};

export type WorldSimulation = {
  cols: number;
  rows: number;
  heights: Float32Array;
  ridges: Float32Array;
  temp: Float32Array;
  moisture: Float32Array;
  biome: Uint8Array;
  realms: Uint8Array;
  seaDist: Float32Array;
  riverMask: Float32Array;  // [0..1] carved river water channel
  lakeMask: Float32Array;   // [0..1] priority-flood inland lakes
  riparian: Float32Array;   // [0..1] lush valley floodplain moisture along rivers
  rivers: RiverPath[];
  landmasses: LandmassSeed[];
  capitals?: CapitalSite[];
  tradeRoutes?: Point[][];
};

export type Plate = {
  x: number;
  y: number;
  vx: number;
  vy: number;
  continental: boolean;
  elevation: number;
  group?: number; // Distinct continent ID for hard ocean-strait separation
};
