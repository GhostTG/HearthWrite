import fs from "node:fs";
import path from "node:path";
import { describe, expect, it } from "vitest";
import {
  drawPixelAtlasAsset,
  resolvePixelAtlasMapping,
  TIER3_TO_PIXEL_ATLAS,
  type PixelAtlasGenre,
  type PixelAtlasManifest,
} from "./atlasPixelAtlasLoader";
import { TIER3_ALL_ASSETS } from "./tier3Assets";

const ATLAS_PUBLIC_DIR = path.resolve(
  __dirname,
  "../../../../../public/atlas-pixel-atlases",
);

const GENRES: PixelAtlasGenre[] = [
  "fantasy",
  "scifi",
  "contemporary",
  "historical",
  "postApoc",
  "interiors",
  "dungeon",
  "cavern",
];

describe("atlasPixelAtlasLoader", () => {
  it("ships all 6 v2 genre PNG atlases and valid JSON manifests", () => {
    const masterPath = path.join(ATLAS_PUBLIC_DIR, "master_manifest.json");
    expect(fs.existsSync(masterPath)).toBe(true);
    const master = JSON.parse(fs.readFileSync(masterPath, "utf8")) as {
      version: number;
      pxPerTile: number;
      totalSprites: number;
    };
    expect(master.version).toBe(2);
    expect(master.pxPerTile).toBe(64);
    expect(master.totalSprites).toBeGreaterThanOrEqual(350);

    for (const genre of GENRES) {
      const jsonPath = path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`);
      const pngPath = path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.png`);
      expect(fs.existsSync(jsonPath)).toBe(true);
      expect(fs.existsSync(pngPath)).toBe(true);
      const manifest = JSON.parse(fs.readFileSync(jsonPath, "utf8")) as PixelAtlasManifest;
      expect(manifest.genre).toBe(genre);
      expect(manifest.sprites.length).toBe(manifest.count);
      expect(manifest.sprites.length).toBeGreaterThan(0);
    }
  });

  it("maps every TIER3_TO_PIXEL_ATLAS entry to an existing sprite slug in its genre manifest", () => {
    const slugsByGenre = new Map<PixelAtlasGenre, Set<string>>();
    for (const genre of GENRES) {
      const manifest = JSON.parse(
        fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8"),
      ) as PixelAtlasManifest;
      slugsByGenre.set(genre, new Set(manifest.sprites.map((s) => s.slug)));
    }

    const entries = Object.entries(TIER3_TO_PIXEL_ATLAS);
    expect(entries.length).toBeGreaterThanOrEqual(100);
    for (const [assetId, mapping] of entries) {
      const slugs = slugsByGenre.get(mapping.genre);
      expect(slugs, `Missing manifest for genre ${mapping.genre} (asset ${assetId})`).toBeDefined();
      expect(
        slugs?.has(mapping.slug),
        `Missing slug "${mapping.slug}" in ${mapping.genre}_atlas.json for Tier 3 ID "${assetId}"`,
      ).toBe(true);
    }
  });

  it("resolves 100% of all 280 Tier 3 assets to valid v2 pixel atlas sprites (zero mixed procedural leakage)", () => {
    const slugsByGenre = new Map<PixelAtlasGenre, Set<string>>();
    for (const genre of GENRES) {
      const manifest = JSON.parse(
        fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8"),
      ) as PixelAtlasManifest;
      slugsByGenre.set(genre, new Set(manifest.sprites.map((s) => s.slug)));
    }

    expect(TIER3_ALL_ASSETS.length).toBe(280);
    for (const asset of TIER3_ALL_ASSETS) {
      const mapping = resolvePixelAtlasMapping(asset.id);
      expect(mapping, `Unmapped Tier 3 asset: ${asset.id}`).not.toBeNull();
      if (mapping) {
        expect(
          slugsByGenre.get(mapping.genre)?.has(mapping.slug),
          `Invalid slug "${mapping.slug}" in ${mapping.genre} for "${asset.id}"`,
        ).toBe(true);
      }
    }
  });

  it("returns false safely in non-DOM test environments so procedural fallback runs", () => {
    const fakeCtx = {} as CanvasRenderingContext2D;
    expect(drawPixelAtlasAsset(fakeCtx, "con_glass_tower", 100, 100, 64)).toBe(false);
    expect(drawPixelAtlasAsset(fakeCtx, "non_existent_asset", 100, 100, 64)).toBe(false);
  });
});
