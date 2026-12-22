import type { MapCategory, WorldSetting } from "./mapModel";
import { TIER3_ALL_ASSETS } from "./tier3Assets";
import type { Tier3AssetSpec } from "./tier3Cartography";

/* ============================================================================
   HearthWrite Centralized Asset Registry
   Organizes conceptual assets across 2D, 2.5D, and 3D representations,
   tagged by category, setting compatibility, and physical scale (meters).
============================================================================ */

export type AssetDomain =
  | "terrain"
  | "vegetation"
  | "building"
  | "road"
  | "water"
  | "prop"
  | "architectural"
  | "lighting";

export type AssetRenderMode = "2d" | "2.5d" | "3d";

export type AssetRepresentation = {
  /** 2D illustrated procedural composer key */
  compose2d: string;
  /** 2.5D elevation/extrusion behavior (preserving illustrated 2D identity) */
  depth25d: {
    mode: "flat" | "extruded" | "layered_sprite" | "light_volume";
    heightM: number;
    shadowSoftness: number;
  };
  /** Optional full 3D mesh/instanced geometry key */
  mesh3d?: "terrain_patch" | "pitched_building" | "flat_building" | "tower" | "tree_canopy" | "crystal_cluster" | "wall_segment" | "furniture_prop" | "light_fixture";
};

export type AtlasAssetDef = {
  id: string;
  name: string;
  domain: AssetDomain;
  categories: readonly MapCategory[];
  settings: readonly WorldSetting[];
  /** Physical footprint [widthM, depthM, heightM] */
  physicalSizeM: readonly [number, number, number];
  /** Minimum LOD scale where this asset is visible */
  minLod: "continental" | "regional" | "urban" | "local" | "interior";
  representations: AssetRepresentation;
};

const ALL_SETTINGS: readonly WorldSetting[] = ["fantasy", "scifi", "historical", "contemporary", "post_apoc", "custom"];

const BASE_ATLAS_ASSETS: readonly AtlasAssetDef[] = [
  // --- Terrain & Water ---
  {
    id: "mountain_cordillera",
    name: "Mountain Cordillera",
    domain: "terrain",
    categories: ["world", "environment"],
    settings: ALL_SETTINGS,
    physicalSizeM: [18000, 12000, 3200],
    minLod: "continental",
    representations: {
      compose2d: "cordillera_ridge",
      depth25d: { mode: "extruded", heightM: 3200, shadowSoftness: 0.7 },
      mesh3d: "terrain_patch",
    },
  },
  {
    id: "river_channel",
    name: "River Channel",
    domain: "water",
    categories: ["world", "city", "environment"],
    settings: ALL_SETTINGS,
    physicalSizeM: [45, 200, 0],
    minLod: "continental",
    representations: {
      compose2d: "caustic_waterway",
      depth25d: { mode: "flat", heightM: 0, shadowSoftness: 0.2 },
    },
  },
  {
    id: "subterranean_pool",
    name: "Subterranean River & Pool",
    domain: "water",
    categories: ["environment"],
    settings: ["fantasy", "scifi", "post_apoc", "custom"],
    physicalSizeM: [12, 18, 0],
    minLod: "local",
    representations: {
      compose2d: "glowing_cavern_water",
      depth25d: { mode: "flat", heightM: 0, shadowSoftness: 0.35 },
    },
  },

  // --- Vegetation ---
  {
    id: "canopy_oak_cluster",
    name: "Layered Broadleaf Canopy",
    domain: "vegetation",
    categories: ["world", "city", "environment"],
    settings: ["fantasy", "historical", "contemporary", "post_apoc", "custom"],
    physicalSizeM: [9, 9, 12],
    minLod: "regional",
    representations: {
      compose2d: "dungeondraft_canopy",
      depth25d: { mode: "layered_sprite", heightM: 12, shadowSoftness: 0.8 },
      mesh3d: "tree_canopy",
    },
  },
  {
    id: "crystal_formation",
    name: "Bioluminescent Crystal Cluster",
    domain: "vegetation",
    categories: ["environment"],
    settings: ["fantasy", "scifi", "custom"],
    physicalSizeM: [4, 4, 5],
    minLod: "local",
    representations: {
      compose2d: "glowing_crystal",
      depth25d: { mode: "extruded", heightM: 5, shadowSoftness: 0.5 },
      mesh3d: "crystal_cluster",
    },
  },

  // --- Buildings & Urban Structures ---
  {
    id: "pitched_townhouse",
    name: "Shingled Townhouse",
    domain: "building",
    categories: ["city"],
    settings: ["fantasy", "historical", "custom"],
    physicalSizeM: [11, 14, 10],
    minLod: "urban",
    representations: {
      compose2d: "inkarnate_shingled_roof",
      depth25d: { mode: "extruded", heightM: 10, shadowSoftness: 0.65 },
      mesh3d: "pitched_building",
    },
  },
  {
    id: "metro_block",
    name: "Modern / Sci-Fi Midrise",
    domain: "building",
    categories: ["city"],
    settings: ["scifi", "contemporary", "post_apoc"],
    physicalSizeM: [24, 24, 28],
    minLod: "urban",
    representations: {
      compose2d: "panel_rooftop",
      depth25d: { mode: "extruded", heightM: 28, shadowSoftness: 0.55 },
      mesh3d: "flat_building",
    },
  },
  {
    id: "citadel_keep",
    name: "Citadel Keep & Bastion",
    domain: "building",
    categories: ["city", "world", "architectural"],
    settings: ["fantasy", "historical", "post_apoc", "custom"],
    physicalSizeM: [34, 34, 22],
    minLod: "regional",
    representations: {
      compose2d: "stone_bastion",
      depth25d: { mode: "extruded", heightM: 22, shadowSoftness: 0.7 },
      mesh3d: "tower",
    },
  },
  {
    id: "market_stall_row",
    name: "Market Awnings & Stalls",
    domain: "prop",
    categories: ["city", "environment"],
    settings: ["fantasy", "historical", "post_apoc", "custom"],
    physicalSizeM: [4, 3, 3],
    minLod: "urban",
    representations: {
      compose2d: "striped_awning",
      depth25d: { mode: "extruded", heightM: 3, shadowSoftness: 0.5 },
    },
  },

  // --- Roads & Transit ---
  {
    id: "cobblestone_avenue",
    name: "Cobblestone Avenue",
    domain: "road",
    categories: ["city", "environment"],
    settings: ["fantasy", "historical", "custom"],
    physicalSizeM: [8, 20, 0],
    minLod: "urban",
    representations: {
      compose2d: "cobblestone_path",
      depth25d: { mode: "flat", heightM: 0, shadowSoftness: 0.2 },
    },
  },
  {
    id: "minecart_rail",
    name: "Timber Minecart Rail",
    domain: "road",
    categories: ["environment"],
    settings: ["fantasy", "historical", "post_apoc", "scifi", "custom"],
    physicalSizeM: [2, 10, 0.3],
    minLod: "local",
    representations: {
      compose2d: "timber_rails",
      depth25d: { mode: "flat", heightM: 0.3, shadowSoftness: 0.3 },
    },
  },

  // --- Architectural Elements & Props ---
  {
    id: "masonry_wall",
    name: "Cut-Stone Masonry Wall",
    domain: "architectural",
    categories: ["architectural", "city", "environment"],
    settings: ALL_SETTINGS,
    physicalSizeM: [1, 4, 3.6],
    minLod: "local",
    representations: {
      compose2d: "masonry_wall",
      depth25d: { mode: "extruded", heightM: 3.6, shadowSoftness: 0.65 },
      mesh3d: "wall_segment",
    },
  },
  {
    id: "banquet_table",
    name: "Furnished Banquet Table",
    domain: "architectural",
    categories: ["architectural"],
    settings: ["fantasy", "historical", "custom"],
    physicalSizeM: [5, 2, 0.9],
    minLod: "interior",
    representations: {
      compose2d: "banquet_table",
      depth25d: { mode: "extruded", heightM: 0.9, shadowSoftness: 0.45 },
      mesh3d: "furniture_prop",
    },
  },
  {
    id: "command_console",
    name: "Holographic Command Console",
    domain: "architectural",
    categories: ["architectural"],
    settings: ["scifi", "contemporary"],
    physicalSizeM: [3, 1.5, 1.2],
    minLod: "interior",
    representations: {
      compose2d: "holo_console",
      depth25d: { mode: "extruded", heightM: 1.2, shadowSoftness: 0.4 },
      mesh3d: "furniture_prop",
    },
  },

  // --- Lighting & Atmosphere ---
  {
    id: "warm_wall_sconce",
    name: "Wall Sconce / Torchlight",
    domain: "lighting",
    categories: ["architectural", "environment", "city"],
    settings: ["fantasy", "historical", "post_apoc", "custom"],
    physicalSizeM: [0.5, 0.5, 2.2],
    minLod: "local",
    representations: {
      compose2d: "warm_torch_bloom",
      depth25d: { mode: "light_volume", heightM: 2.2, shadowSoftness: 0.9 },
      mesh3d: "light_fixture",
    },
  },
  {
    id: "bioluminescent_glow",
    name: "Crystal / Tech Beacon Light",
    domain: "lighting",
    categories: ["environment", "architectural", "city"],
    settings: ["fantasy", "scifi", "custom"],
    physicalSizeM: [1, 1, 1.8],
    minLod: "local",
    representations: {
      compose2d: "cool_crystal_bloom",
      depth25d: { mode: "light_volume", heightM: 1.8, shadowSoftness: 0.85 },
      mesh3d: "light_fixture",
    },
  },
];

function tier3ToAtlasAsset(spec: Tier3AssetSpec): AtlasAssetDef {
  const domainMap: Record<Tier3AssetSpec["domain"], AssetDomain> = {
    building: "building",
    civic: "building",
    fortification: "building",
    maritime: "prop",
    vegetation: "vegetation",
    terrain: "terrain",
    infrastructure: "road",
    prop: "prop",
    vehicle: "prop",
    interior: "architectural",
  };
  const categories: readonly MapCategory[] =
    spec.category === "interiors"
      ? ["architectural"]
      : spec.category === "nature"
        ? ["world", "city", "environment"]
        : ["city", "environment"];
  const settings: readonly WorldSetting[] =
    spec.category === "nature" || spec.category === "interiors"
      ? ALL_SETTINGS
      : [spec.category, "custom"];
  const minLod: AtlasAssetDef["minLod"] =
    spec.category === "interiors" ? "interior" : spec.category === "nature" ? "regional" : "urban";
  return {
    id: spec.id,
    name: spec.name,
    domain: domainMap[spec.domain],
    categories,
    settings,
    physicalSizeM: [spec.footprintM[0], spec.footprintM[1], spec.domain === "building" ? 10 : 3],
    minLod,
    representations: {
      compose2d: spec.id,
      depth25d: { mode: "extruded", heightM: spec.domain === "building" ? 10 : 3, shadowSoftness: 0.6 },
    },
  };
}

export const ATLAS_ASSETS: readonly AtlasAssetDef[] = [
  ...BASE_ATLAS_ASSETS,
  ...TIER3_ALL_ASSETS.map(tier3ToAtlasAsset),
];

const ASSET_BY_ID = new Map<string, AtlasAssetDef>(ATLAS_ASSETS.map((a) => [a.id, a]));

export function getAssetById(id: string): AtlasAssetDef | undefined {
  return ASSET_BY_ID.get(id);
}

export function getAssetsFor(
  category: MapCategory,
  setting: WorldSetting,
  domain?: AssetDomain,
): AtlasAssetDef[] {
  return ATLAS_ASSETS.filter(
    (a) =>
      a.categories.includes(category) &&
      a.settings.includes(setting) &&
      (!domain || a.domain === domain),
  );
}

export function hasAssetRepresentation(id: string, mode: AssetRenderMode): boolean {
  const asset = ASSET_BY_ID.get(id);
  if (!asset) return false;
  if (mode === "2d") return Boolean(asset.representations.compose2d);
  if (mode === "2.5d") return Boolean(asset.representations.depth25d);
  return Boolean(asset.representations.mesh3d);
}
