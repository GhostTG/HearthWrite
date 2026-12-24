import {
  createTier3Rng,
  type Tier3AssetSpec,
  type Tier3Category,
} from "../tier3Cartography";
import type { WorldSetting } from "../mapModel";
import { drawPixelAtlasAsset, type PixelAtlasGenre } from "../atlasPixelAtlasLoader";
import { TIER3_CONTEMPORARY_ASSETS } from "./contemporary";
import { TIER3_FANTASY_ASSETS } from "./fantasy";
import { TIER3_HISTORICAL_ASSETS } from "./historical";
import { TIER3_INTERIOR_ASSETS } from "./interiors";
import { TIER3_NATURE_ASSETS } from "./nature";
import { TIER3_POST_APOC_ASSETS } from "./postApoc";
import { TIER3_SCIFI_ASSETS } from "./scifi";

/* ============================================================================
   HearthWrite Tier 3 Procedural Asset Library Index (280 Level 4 Procedural Assets = 7 x 40)
============================================================================ */

export const TIER3_ASSETS_BY_CATEGORY: Record<Tier3Category, readonly Tier3AssetSpec[]> = {
  nature: TIER3_NATURE_ASSETS,
  fantasy: TIER3_FANTASY_ASSETS,
  historical: TIER3_HISTORICAL_ASSETS,
  scifi: TIER3_SCIFI_ASSETS,
  contemporary: TIER3_CONTEMPORARY_ASSETS,
  post_apoc: TIER3_POST_APOC_ASSETS,
  interiors: TIER3_INTERIOR_ASSETS,
};

export const TIER3_ALL_ASSETS: readonly Tier3AssetSpec[] = [
  ...TIER3_NATURE_ASSETS,
  ...TIER3_FANTASY_ASSETS,
  ...TIER3_HISTORICAL_ASSETS,
  ...TIER3_SCIFI_ASSETS,
  ...TIER3_CONTEMPORARY_ASSETS,
  ...TIER3_POST_APOC_ASSETS,
  ...TIER3_INTERIOR_ASSETS,
];

export const TIER3_ASSET_MAP: ReadonlyMap<string, Tier3AssetSpec> = new Map(
  TIER3_ALL_ASSETS.map((a) => [a.id, a]),
);

export function drawTier3Asset(
  ctx: CanvasRenderingContext2D,
  assetId: string,
  x: number,
  y: number,
  size: number,
  rotRad = 0,
  seed: number | string = assetId,
  preferredGenre?: PixelAtlasGenre,
): boolean {
  if (drawPixelAtlasAsset(ctx, assetId, x, y, size, rotRad, preferredGenre)) return true;
  const spec = TIER3_ASSET_MAP.get(assetId);
  if (!spec) return false;
  ctx.save();
  ctx.translate(x, y);
  if (rotRad !== 0) ctx.rotate(rotRad);
  spec.draw(ctx, size, createTier3Rng(seed));
  ctx.restore();
  return true;
}

export function categoryForSetting(setting: WorldSetting): Tier3Category {
  if (setting === "scifi") return "scifi";
  if (setting === "historical") return "historical";
  if (setting === "contemporary") return "contemporary";
  if (setting === "post_apoc") return "post_apoc";
  return "fantasy";
}

export function getGenreBuildingIds(setting: WorldSetting): readonly string[] {
  const cat = categoryForSetting(setting);
  return TIER3_ASSETS_BY_CATEGORY[cat]
    .filter((a) => a.domain === "building" || a.domain === "civic" || a.domain === "fortification")
    .map((a) => a.id);
}

export function getGenreMaritimeIds(setting: WorldSetting): readonly string[] {
  const cat = categoryForSetting(setting);
  return TIER3_ASSETS_BY_CATEGORY[cat]
    .filter((a) => a.domain === "maritime" || a.domain === "vehicle")
    .map((a) => a.id);
}

export function pickTier3AssetId(
  pool: readonly string[],
  hash: number,
): string {
  return pool[Math.abs(Math.floor(hash)) % pool.length];
}
