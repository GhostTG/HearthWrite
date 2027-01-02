import fs from "node:fs";
import path from "node:path";
import { describe, expect, it, vi } from "vitest";
import {
  computeAtlasBackingSize,
  CRISP_PIXEL_SCALE_THRESHOLD,
  drawPixelAtlasAsset,
  getPixelAtlasQualityMode,
  HALF_MIP_SCALE_THRESHOLD,
  mobileSheetFilename,
  quantizeCompassDir,
  resolveDirectionalSprite,
  resolvePixelAtlasMapping,
  resolveSpriteSamplingMode,
  resolveSpriteSourceRect,
  setPixelAtlasQualityMode,
  shouldPreferMobilePixelAtlas,
  TIER3_TO_PIXEL_ATLAS,
  type PixelAtlasGenre,
  type PixelAtlasManifest,
  type PixelAtlasShadowKind,
  type PixelAtlasSpriteRect,
} from "./atlasPixelAtlasLoader";
import { computeTileBakeSize } from "./atlasPixelAtlasTiles";
import { TIER3_ALL_ASSETS } from "./tier3Assets";
import {
  getAllTier3VariantsForBrush,
  GROUND_DECAL_VARIANTS_BY_GENRE,
} from "./tier3BrushMap";
import type { WorldSetting } from "./mapModel";
import type { SculptBrush } from "./worldSculpt";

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

const EXPECTED_DECAL_SLUGS = [
  "dec-skirt-cardinal",
  "dec-skirt-diag",
  "dec-doorstep",
  "dec-plaza-ring-sm",
  "dec-plaza-ring-lg",
  "dec-hugger-base",
  "dec-hugger-accent",
  "dec-ground-patch",
] as const;

const EXPECTED_DOORSTEP_8WAY = [
  "dec-doorstep",
  "dec-doorstep-se",
  "dec-doorstep-e",
  "dec-doorstep-ne",
  "dec-doorstep-n",
  "dec-doorstep-nw",
  "dec-doorstep-w",
  "dec-doorstep-sw",
] as const;

const LEGACY_REQUIRED_SLUGS_BY_GENRE: Record<PixelAtlasGenre, readonly string[]> = {
  fantasy: [
    "01-cliff-s", "11-water-deep", "23-road-h", "30-road-x", "40-oak-tree", "45-barrel", "46-crate", "47-lamp-post",
    "f01-tavern", "f02-cottage", "f03-blacksmith", "f04-watchtower", "f05-windmill", "f06-bakery", "f07-chapel",
    "f08-watermill", "f09-keep", "f10-barn", "f15-castle-wall", "f16-castle-gate", "f22-fountain", "f23-market-stall",
    "f24-wagon", "f31-pier", "f33-wizard-tower", "f38-crypt", "n01-ancient-oak", "n55-oak-grove",
  ],
  historical: [
    "01-locomotive", "02-airship", "04-schooner", "05-clocktower", "06-townhouse", "07-foundry", "08-station",
    "09-lighthouse", "10-crane", "14-gate", "15-newsstand", "17-cannon", "45-barrel", "46-crate", "47-lamp-post",
    "h20-gothic-cathedral", "h21-opera-house", "h22-steam-factory", "h23-parliament-hall", "h24-victorian-manor",
    "h25-brick-tenement", "h35-stone-monument", "h68-iron-gate",
  ],
  contemporary: [
    "01-sedan", "02-pickup", "03-bus", "04-truck", "05-suburban", "06-apartment", "07-cafe", "08-gas-station",
    "09-office", "10-warehouse", "11-traffic-light", "12-bus-stop", "15-bench", "45-barrel", "46-crate", "47-lamp-post",
    "m20-glass-skyscraper", "m21-hospital", "m26-supermarket", "m29-modern-villa", "m70-colonial-house", "m76-retro-diner",
  ],
  scifi: [
    "01-starfighter", "02-rover", "03-hovercar", "04-hauler", "05-hab-dome", "06-biodome", "07-comms-tower",
    "08-outpost", "09-mech-bay", "10-landing-pad", "11-solar-array", "12-shield-gen", "45-barrel", "46-crate", "47-lamp-post",
    "s20-starport-hangar", "s21-control-tower", "s22-fusion-reactor", "s23-cyber-arcology", "s30-warp-gate", "s75-interceptor-ship",
  ],
  postApoc: [
    "01-wreck", "02-buggy", "03-bus", "04-tank", "05-bunker", "06-watchtower", "07-gas-ruin", "08-overpass",
    "09-container", "10-tent", "12-watertower", "13-barrel-fire", "45-barrel", "46-crate", "47-lamp-post",
    "p20-vault-bunker", "p21-scrap-citadel", "p22-ruined-skyscraper", "p31-shipping-shanty", "p52-war-rig-h",
  ],
  interiors: [
    "09-floor-wood", "13-tavern-bar", "14-table-chairs", "15-bookshelf", "16-study-desk", "17-stone-hearth",
    "18-inn-bed", "19-treasure-chest", "20-alchemy-bench", "i36-rug-ornate", "i40-banquet-table", "i41-royal-throne",
    "i60-bridge-helm", "i61-holo-table", "i70-modern-sofa",
  ],
  dungeon: [
    "d31-pillar-intact", "d34-brazier-lit", "d42-sarcophagus-closed", "d45-boss-altar-arcane",
    "d46-rune-circle-arcane", "d50-chest-closed", "d57-weapon-rack", "d58-crates-barrels", "d59-statue-gargoyle",
  ],
  cavern: [
    "c27-rope-bridge-h", "c34-mine-timber", "c37-crystal-cyan", "c38-ore-gold", "c40-cave-column",
    "c46-campfire-lit", "c47-explorer-tent-tan", "c49-minecart-ore", "c53-cave-shrine",
  ],
};

function readImageDimensions(imgPath: string): { width: number; height: number } {
  const buf = fs.readFileSync(imgPath);
  expect(buf.length, `Image too small: ${imgPath}`).toBeGreaterThanOrEqual(30);
  const isPng = buf.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]));
  if (isPng) {
    return {
      width: buf.readUInt32BE(16),
      height: buf.readUInt32BE(20),
    };
  }
  const isWebp = buf.toString("ascii", 0, 4) === "RIFF" && buf.toString("ascii", 8, 12) === "WEBP";
  expect(isWebp, `Unsupported image format (expected WebP or PNG): ${imgPath}`).toBe(true);
  const chunk = buf.toString("ascii", 12, 16);
  if (chunk === "VP8X") {
    const width = 1 + (buf[24] | (buf[25] << 8) | (buf[26] << 16));
    const height = 1 + (buf[27] | (buf[28] << 8) | (buf[29] << 16));
    return { width, height };
  }
  if (chunk === "VP8L") {
    expect(buf[20], `Invalid VP8L signature in ${imgPath}`).toBe(0x2f);
    const bits = buf.readUInt32LE(21);
    return {
      width: (bits & 0x3fff) + 1,
      height: ((bits >>> 14) & 0x3fff) + 1,
    };
  }
  if (chunk === "VP8 ") {
    return {
      width: buf.readUInt16LE(26) & 0x3fff,
      height: buf.readUInt16LE(28) & 0x3fff,
    };
  }
  throw new Error(`Unknown WebP chunk "${chunk}" in ${imgPath}`);
}

function makeRect(slug: string, shadowKind: PixelAtlasShadowKind = "building", page?: number): PixelAtlasSpriteRect {
  return {
    slug,
    category: shadowKind === "none" ? "decals" : "heroes",
    shadowKind,
    x: 2,
    y: 2,
    w: 96,
    h: 96,
    anchorX: 0.5,
    anchorY: shadowKind === "none" ? 0.5 : 0.85,
    ...(page !== undefined ? { page } : {}),
  };
}

describe("atlasPixelAtlasLoader", () => {
  describe("quantizeCompassDir", () => {
    it("quantizes all 8 exact 45-degree compass headings (0° = S, 45° = SE, ...)", () => {
      const deg = (d: number) => (d * Math.PI) / 180;
      expect(quantizeCompassDir(deg(0))).toBe("s");
      expect(quantizeCompassDir(deg(45))).toBe("se");
      expect(quantizeCompassDir(deg(90))).toBe("e");
      expect(quantizeCompassDir(deg(135))).toBe("ne");
      expect(quantizeCompassDir(deg(180))).toBe("n");
      expect(quantizeCompassDir(deg(225))).toBe("nw");
      expect(quantizeCompassDir(deg(270))).toBe("w");
      expect(quantizeCompassDir(deg(315))).toBe("sw");
      expect(quantizeCompassDir(deg(360))).toBe("s");
    });

    it("handles negative angles, multi-turn wraps, and rounding boundaries cleanly", () => {
      const deg = (d: number) => (d * Math.PI) / 180;
      expect(quantizeCompassDir(deg(-45))).toBe("sw");
      expect(quantizeCompassDir(deg(-90))).toBe("w");
      expect(quantizeCompassDir(deg(-180))).toBe("n");
      expect(quantizeCompassDir(deg(-360))).toBe("s");
      expect(quantizeCompassDir(deg(720 + 90))).toBe("e");
      expect(quantizeCompassDir(deg(20))).toBe("s");
      expect(quantizeCompassDir(deg(25))).toBe("se");
      expect(quantizeCompassDir(deg(335))).toBe("sw");
      expect(quantizeCompassDir(deg(340))).toBe("s");
    });
  });

  describe("resolveDirectionalSprite", () => {
    it("selects exact true 8-way 3D directional sprites without 2D canvas tilt", () => {
      const bySlug = new Map<string, PixelAtlasSpriteRect>([
        ["f01-tavern", makeRect("f01-tavern", "building")],
        ["f01-tavern-se", makeRect("f01-tavern-se", "building")],
        ["f01-tavern-e", makeRect("f01-tavern-e", "building")],
        ["f01-tavern-ne", makeRect("f01-tavern-ne", "building")],
        ["f01-tavern-n", makeRect("f01-tavern-n", "building")],
        ["f01-tavern-nw", makeRect("f01-tavern-nw", "building")],
        ["f01-tavern-w", makeRect("f01-tavern-w", "building")],
        ["f01-tavern-sw", makeRect("f01-tavern-sw", "building")],
      ]);

      const cases: Array<[number, string]> = [
        [0, "f01-tavern"],
        [45, "f01-tavern-se"],
        [90, "f01-tavern-e"],
        [135, "f01-tavern-ne"],
        [180, "f01-tavern-n"],
        [225, "f01-tavern-nw"],
        [270, "f01-tavern-w"],
        [315, "f01-tavern-sw"],
      ];

      for (const [deg, expectedSlug] of cases) {
        const res = resolveDirectionalSprite(bySlug, "f01-tavern", (deg * Math.PI) / 180);
        expect(res).not.toBeNull();
        expect(res?.rect.slug).toBe(expectedSlug);
        expect(res?.use2DRotate).toBe(false);
      }

      // Calling with an already-suffixed slug + nonzero rotation normalizes cleanly
      const fromSuffixed = resolveDirectionalSprite(bySlug, "f01-tavern-e", Math.PI);
      expect(fromSuffixed?.rect.slug).toBe("f01-tavern-n");
      expect(fromSuffixed?.use2DRotate).toBe(false);
    });

    it("falls back cleanly from 8-way angles on 4-way and 2-way (-ew) directional sprites", () => {
      const bySlug4 = new Map<string, PixelAtlasSpriteRect>([
        ["i40-banquet-table", makeRect("i40-banquet-table", "silhouette")],
        ["i40-banquet-table-e", makeRect("i40-banquet-table-e", "silhouette")],
        ["i40-banquet-table-n", makeRect("i40-banquet-table-n", "silhouette")],
        ["i40-banquet-table-w", makeRect("i40-banquet-table-w", "silhouette")],
      ]);
      const deg = (d: number) => (d * Math.PI) / 180;
      expect(resolveDirectionalSprite(bySlug4, "i40-banquet-table", deg(45))?.rect.slug).toBe("i40-banquet-table-e");
      expect(resolveDirectionalSprite(bySlug4, "i40-banquet-table", deg(135))?.rect.slug).toBe("i40-banquet-table-e");
      expect(resolveDirectionalSprite(bySlug4, "i40-banquet-table", deg(225))?.rect.slug).toBe("i40-banquet-table-w");
      expect(resolveDirectionalSprite(bySlug4, "i40-banquet-table", deg(315))?.rect.slug).toBe("i40-banquet-table-w");
      expect(resolveDirectionalSprite(bySlug4, "i40-banquet-table", deg(225))?.use2DRotate).toBe(false);

      const bySlugEw = new Map<string, PixelAtlasSpriteRect>([
        ["f16-castle-gate", makeRect("f16-castle-gate", "building")],
        ["f16-castle-gate-ew", makeRect("f16-castle-gate-ew", "building")],
      ]);
      expect(resolveDirectionalSprite(bySlugEw, "f16-castle-gate", deg(90))?.rect.slug).toBe("f16-castle-gate-ew");
      expect(resolveDirectionalSprite(bySlugEw, "f16-castle-gate", deg(270))?.rect.slug).toBe("f16-castle-gate-ew");
      expect(resolveDirectionalSprite(bySlugEw, "f16-castle-gate", deg(270))?.use2DRotate).toBe(false);
    });

    it("rotates flat non-directional decals in 2D while keeping upright 3/4 buildings locked upright", () => {
      const bySlug = new Map<string, PixelAtlasSpriteRect>([
        ["dec-ground-patch", makeRect("dec-ground-patch", "none")],
        ["dec-doorstep", makeRect("dec-doorstep", "none")],
        ["dec-doorstep-se", makeRect("dec-doorstep-se", "none")],
        ["f04-watchtower", makeRect("f04-watchtower", "building")],
        ["f25-well", makeRect("f25-well", "silhouette")],
        ["f24-wagon", makeRect("f24-wagon", "vehicle")],
      ]);
      const rot45 = Math.PI * 0.25;

      // Flat ground decal with no directional variants rotates smoothly in 2D
      const flatDecal = resolveDirectionalSprite(bySlug, "dec-ground-patch", rot45);
      expect(flatDecal?.rect.slug).toBe("dec-ground-patch");
      expect(flatDecal?.use2DRotate).toBe(true);

      // Directional 8-way doorstep decal uses exact pre-baked pixel sprite without 2D tilt
      const dirDecal = resolveDirectionalSprite(bySlug, "dec-doorstep", rot45);
      expect(dirDecal?.rect.slug).toBe("dec-doorstep-se");
      expect(dirDecal?.use2DRotate).toBe(false);

      // Upright 3/4 buildings, props, and vehicles without directional variants NEVER 2D-tilt sideways
      expect(resolveDirectionalSprite(bySlug, "f04-watchtower", rot45)?.use2DRotate).toBe(false);
      expect(resolveDirectionalSprite(bySlug, "f25-well", rot45)?.use2DRotate).toBe(false);
      expect(resolveDirectionalSprite(bySlug, "f24-wagon", rot45)?.use2DRotate).toBe(false);

      // Unknown slug returns null
      expect(resolveDirectionalSprite(bySlug, "missing-slug", rot45)).toBeNull();
    });
  });

  describe("multi-page manifest and legacy slug integrity", () => {
    it("ships all 8 genre manifests with valid WebGL-safe image pages (<= 4096x4096) and in-bounds sprite rects", () => {
      const masterPath = path.join(ATLAS_PUBLIC_DIR, "master_manifest.json");
      expect(fs.existsSync(masterPath)).toBe(true);
      const master = JSON.parse(fs.readFileSync(masterPath, "utf8")) as {
        version: number;
        pxPerTile: number;
        totalSprites: number;
        atlases: Record<string, { count: number; image: string; pages?: string[]; manifest: string }>;
      };
      expect(master.version).toBe(2);
      expect(master.pxPerTile).toBe(64);
      expect(master.totalSprites).toBeGreaterThanOrEqual(350);

      let sumSprites = 0;
      for (const genre of GENRES) {
        const jsonPath = path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`);
        expect(fs.existsSync(jsonPath), `Missing manifest: ${jsonPath}`).toBe(true);
        const manifest = JSON.parse(fs.readFileSync(jsonPath, "utf8")) as PixelAtlasManifest;
        expect(manifest.genre).toBe(genre);
        expect(manifest.sprites.length).toBe(manifest.count);
        expect(manifest.sprites.length).toBeGreaterThan(0);
        sumSprites += manifest.count;

        const pageFiles = Array.isArray(manifest.pages) && manifest.pages.length > 0
          ? manifest.pages
          : [manifest.atlasImage];
        expect(pageFiles.length).toBeGreaterThan(0);

        const pageDims = pageFiles.map((fname) => {
          const imgPath = path.join(ATLAS_PUBLIC_DIR, fname);
          expect(fs.existsSync(imgPath), `Missing page image for ${genre}: ${fname}`).toBe(true);
          const dims = readImageDimensions(imgPath);
          expect(dims.width, `${fname} width exceeds 4096 WebGL limit`).toBeLessThanOrEqual(4096);
          expect(dims.height, `${fname} height exceeds 4096 WebGL limit`).toBeLessThanOrEqual(4096);
          expect(dims.width).toBeGreaterThan(0);
          expect(dims.height).toBeGreaterThan(0);
          return dims;
        });

        const seenSlugs = new Set<string>();
        for (const rect of manifest.sprites) {
          expect(seenSlugs.has(rect.slug), `Duplicate slug "${rect.slug}" in ${genre}`).toBe(false);
          seenSlugs.add(rect.slug);
          const pIdx = rect.page ?? 0;
          expect(pIdx, `Invalid page index ${pIdx} on ${genre}/${rect.slug}`).toBeGreaterThanOrEqual(0);
          expect(pIdx, `Out-of-range page index ${pIdx} on ${genre}/${rect.slug}`).toBeLessThan(pageDims.length);
          const dim = pageDims[pIdx];
          expect(rect.w, `Non-positive width on ${genre}/${rect.slug}`).toBeGreaterThan(0);
          expect(rect.h, `Non-positive height on ${genre}/${rect.slug}`).toBeGreaterThan(0);
          expect(rect.x).toBeGreaterThanOrEqual(0);
          expect(rect.y).toBeGreaterThanOrEqual(0);
          expect(rect.x + rect.w, `Rect X overflow on ${genre}/${rect.slug}`).toBeLessThanOrEqual(dim.width);
          expect(rect.y + rect.h, `Rect Y overflow on ${genre}/${rect.slug}`).toBeLessThanOrEqual(dim.height);
        }

        expect(manifest.pipeline, `${genre}_atlas.json must be v4.5-crisp-studio`).toBe("v4.5-crisp-studio");
        for (const dSlug of [...EXPECTED_DECAL_SLUGS, ...EXPECTED_DOORSTEP_8WAY]) {
          const rect = manifest.sprites.find((s) => s.slug === dSlug);
          expect(rect, `Missing v4.5 decal "${dSlug}" in ${genre}_atlas.json`).toBeDefined();
          expect(rect?.shadowKind, `Decal "${dSlug}" in ${genre} must have shadowKind="none"`).toBe("none");
        }
        const has8Way = manifest.sprites.some((s) => s.slug.endsWith("-se") && !s.slug.startsWith("dec-"));
        expect(has8Way, `v4.5 pack ${genre} missing 8-way directional variants (-se)`).toBe(true);
      }

      expect(master.totalSprites).toBe(sumSprites);
    });

    it("preserves zero missing legacy slugs across all 8 genres", () => {
      for (const genre of GENRES) {
        const manifest = JSON.parse(
          fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8"),
        ) as PixelAtlasManifest;
        const slugs = new Set(manifest.sprites.map((s) => s.slug));
        for (const reqSlug of LEGACY_REQUIRED_SLUGS_BY_GENRE[genre]) {
          expect(slugs.has(reqSlug), `Missing legacy slug "${reqSlug}" in ${genre}_atlas.json`).toBe(true);
        }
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

    it("exposes all 8 Ground & Doorstep Decals per genre in tier3BrushMap and validates every brush variant ID against real atlas JSON keys", () => {
      const manifestsByGenre = new Map<PixelAtlasGenre, { pipeline?: string; slugs: Set<string> }>();
      for (const genre of GENRES) {
        const manifest = JSON.parse(
          fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8"),
        ) as PixelAtlasManifest;
        manifestsByGenre.set(genre, {
          pipeline: manifest.pipeline,
          slugs: new Set(manifest.sprites.map((s) => s.slug)),
        });

        const decals = GROUND_DECAL_VARIANTS_BY_GENRE[genre];
        expect(decals.map((d) => d.id)).toEqual(EXPECTED_DECAL_SLUGS.map((s) => `px:${genre}:${s}`));
      }

      const brushesToCheck: readonly SculptBrush[] = [
        "city_house", "city_manor", "city_keep", "city_tower", "city_tree", "city_dock", "city_market", "city_fountain", "city_garden",
        "city_mill", "city_monument", "city_lighthouse", "city_fort", "city_depot", "city_gate", "city_bridge",
        "fp_table", "fp_bed", "fp_hearth", "fp_rug", "fp_chest", "fp_pillar", "fp_spiral", "fp_throne", "fp_alchemy", "fp_bookshelf", "fp_weapons", "fp_harp",
        "cave_crystal", "cave_pillar", "cave_torch", "cave_bridge", "cave_rope_bridge", "cave_tree", "cave_mushroom", "cave_waterfall", "cave_geyser", "cave_camp", "cave_cairn", "cave_ruins",
      ];
      const settings: readonly WorldSetting[] = ["fantasy", "historical", "contemporary", "scifi", "post_apoc"];

      for (const setting of settings) {
        for (const brush of brushesToCheck) {
          const { all } = getAllTier3VariantsForBrush(brush, setting);
          for (const variant of all) {
            const mapping = variant.id.startsWith("px:")
              ? resolvePixelAtlasMapping(variant.id)
              : TIER3_TO_PIXEL_ATLAS[variant.id] ?? null;
            expect(
              mapping,
              `Brush "${brush}" (${setting}) references unmapped variant ID "${variant.id}"`,
            ).not.toBeNull();
            if (!mapping) continue;
            const entry = manifestsByGenre.get(mapping.genre);
            expect(entry, `Unknown genre for ${variant.id}`).toBeDefined();
            expect(
              entry?.slugs.has(mapping.slug),
              `Brush "${brush}" (${setting}) references missing slug "${mapping.slug}" in ${mapping.genre}_atlas.json`,
            ).toBe(true);
          }
        }
      }
    });
  });

  it("returns false safely in non-DOM test environments so procedural fallback runs", () => {
    const fakeCtx = {} as CanvasRenderingContext2D;
    expect(drawPixelAtlasAsset(fakeCtx, "con_glass_tower", 100, 100, 64)).toBe(false);
    expect(drawPixelAtlasAsset(fakeCtx, "non_existent_asset", 100, 100, 64)).toBe(false);
  });

  describe("desktop crispness, backing floor, tile baking, and auto quality mode", () => {
    it("enforces a 2x backing resolution floor on desktop pixel maps at 1x zoom and scales up to 3840x2400 when zoomed", () => {
      for (const preset of ["city", "dungeon", "floorplan"] as const) {
        const at1x = computeAtlasBackingSize({
          preset,
          clientWidth: 860,
          clientHeight: 538,
          devicePixelRatio: 1,
          zoomScale: 1,
        });
        expect(at1x.minBackingScale).toBe(2);
        expect(at1x.width).toBe(1920);
        expect(at1x.height).toBeGreaterThanOrEqual(1200);
        expect(at1x.usePixelatedCss).toBe(false);

        const at2x = computeAtlasBackingSize({
          preset,
          clientWidth: 960,
          clientHeight: 600,
          devicePixelRatio: 1,
          zoomScale: 2,
        });
        expect(at2x.width).toBe(3840);
        expect(at2x.height).toBe(2400);
        expect(at2x.usePixelatedCss).toBe(true);
      }

      const previewSize = computeAtlasBackingSize({
        preset: "city",
        clientWidth: 240,
        clientHeight: 150,
        devicePixelRatio: 2,
        zoomScale: 1,
        preview: true,
      });
      expect(previewSize.minBackingScale).toBe(1);
      expect(previewSize.width).toBe(240);
      expect(previewSize.usePixelatedCss).toBe(false);

      const interactiveWide = computeAtlasBackingSize({
        preset: "city",
        clientWidth: 1200,
        clientHeight: 750,
        devicePixelRatio: 1,
        zoomScale: 1,
        interactive: true,
      });
      expect(interactiveWide.minBackingScale).toBe(1);
      expect(interactiveWide.width).toBe(960);
      expect(interactiveWide.usePixelatedCss).toBe(true);

      const worldAt1x = computeAtlasBackingSize({
        preset: "world",
        clientWidth: 960,
        clientHeight: 600,
        devicePixelRatio: 1,
        zoomScale: 1,
      });
      expect(worldAt1x.minBackingScale).toBe(1);
      expect(worldAt1x.width).toBe(960);
      expect(worldAt1x.usePixelatedCss).toBe(false);

      const mobileCity = computeAtlasBackingSize({
        preset: "city",
        clientWidth: 375,
        clientHeight: 234,
        devicePixelRatio: 2,
        zoomScale: 1,
        isMobileViewport: true,
      });
      expect(mobileCity.minBackingScale).toBe(1);
      expect(mobileCity.width).toBe(750);
    });

    it("uses crisp nearest-neighbor only at >=0.95x, smooth filtering for fractional downscales (0.45..0.95x), and half-mip below 0.45x", () => {
      // True 1:1 native or zoomed upscaling stays razor-sharp nearest-neighbor
      expect(CRISP_PIXEL_SCALE_THRESHOLD).toBe(0.95);
      expect(HALF_MIP_SCALE_THRESHOLD).toBe(0.45);
      expect(resolveSpriteSamplingMode("full", CRISP_PIXEL_SCALE_THRESHOLD)).toBe("crisp");
      expect(resolveSpriteSamplingMode("full", 1.0)).toBe("crisp");
      expect(resolveSpriteSamplingMode("full", 1.5)).toBe("crisp");

      // Fractional downscales (0.45..0.94x) use smooth high-quality filtering (zero pixel-row shredding)
      expect(resolveSpriteSamplingMode("full", 0.94)).toBe("smooth");
      expect(resolveSpriteSamplingMode("full", 0.86)).toBe("smooth");
      expect(resolveSpriteSamplingMode("full", 0.72)).toBe("smooth");
      expect(resolveSpriteSamplingMode("full", 0.54)).toBe("smooth");
      expect(resolveSpriteSamplingMode("full", HALF_MIP_SCALE_THRESHOLD)).toBe("smooth");

      // Heavy shrinks (<0.45x) use cached pre-filtered 0.5x half-mip cleanly
      expect(resolveSpriteSamplingMode("full", 0.44)).toBe("half-mip");
      expect(resolveSpriteSamplingMode("full", 0.34)).toBe("half-mip");
      expect(resolveSpriteSamplingMode("full", 0.12)).toBe("half-mip");

      // Mobile lossy sheets stay smooth at >=0.45x and half-mip below 0.45x
      expect(resolveSpriteSamplingMode("mobile", 1.2)).toBe("smooth");
      expect(resolveSpriteSamplingMode("mobile", 0.8)).toBe("smooth");
      expect(resolveSpriteSamplingMode("mobile", 0.25)).toBe("half-mip");
    });

    it("preserves full native tile pixels without bilinear blur for full-res atlases", () => {
      expect(computeTileBakeSize("full", 32, 64, 64)).toEqual({ bakeW: 64, bakeH: 64, smooth: false });
      expect(computeTileBakeSize("full", 32, 71, 61)).toEqual({ bakeW: 71, bakeH: 61, smooth: false });
      expect(computeTileBakeSize("full", 32, 33, 98)).toEqual({ bakeW: 33, bakeH: 98, smooth: false });
      expect(computeTileBakeSize("full", 64, 64, 64)).toEqual({ bakeW: 64, bakeH: 64, smooth: false });
      expect(computeTileBakeSize("full", 32, 256, 128)).toEqual({ bakeW: 128, bakeH: 64, smooth: false });
      expect(computeTileBakeSize("mobile", 32, 22, 22)).toEqual({ bakeW: 32, bakeH: 32, smooth: true });
    });

    it("selects full-res on desktop and mobile sheets on phones, coarse pointers, and Save-Data in auto mode", () => {
      const prevMode = getPixelAtlasQualityMode();
      try {
        setPixelAtlasQualityMode("auto");
        const stubEnv = (opts: { narrow?: boolean; coarse?: boolean; saveData?: boolean; effectiveType?: string }) => {
          vi.stubGlobal("window", {
            matchMedia: (q: string) => ({
              matches:
                (q.includes("max-width: 900px") && Boolean(opts.narrow)) ||
                (q.includes("pointer: coarse") && Boolean(opts.coarse)),
            }),
          });
          vi.stubGlobal("navigator", {
            connection: { saveData: Boolean(opts.saveData), effectiveType: opts.effectiveType ?? "4g" },
          });
        };

        stubEnv({});
        expect(shouldPreferMobilePixelAtlas()).toBe(false);

        stubEnv({ narrow: true });
        expect(shouldPreferMobilePixelAtlas()).toBe(true);

        stubEnv({ coarse: true });
        expect(shouldPreferMobilePixelAtlas()).toBe(true);

        stubEnv({ saveData: true });
        expect(shouldPreferMobilePixelAtlas()).toBe(true);

        setPixelAtlasQualityMode("full");
        expect(shouldPreferMobilePixelAtlas()).toBe(false);

        setPixelAtlasQualityMode("mobile");
        stubEnv({});
        expect(shouldPreferMobilePixelAtlas()).toBe(true);
      } finally {
        vi.unstubAllGlobals();
        setPixelAtlasQualityMode(prevMode);
      }
    });
  });

  describe("canonical repacked atlas integrity, mobile 0.5x sheets, and anchor/UV precision", () => {
    const VALID_SHADOW_KINDS = new Set<PixelAtlasShadowKind>(["building", "foliage", "vehicle", "silhouette", "none"]);

    it("validates normalized [0..1] anchors, valid shadowKind, zero overlaps, and zero OOB across all 3,883 sprites (incl. 4-genre modular wall kits)", () => {
      let totalSprites = 0;
      for (const genre of GENRES) {
        const manifest = JSON.parse(fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8")) as PixelAtlasManifest;
        const pageFiles = Array.isArray(manifest.pages) && manifest.pages.length > 0 ? manifest.pages : [manifest.atlasImage];
        const pageDims = pageFiles.map((f) => readImageDimensions(path.join(ATLAS_PUBLIC_DIR, f)));
        const rectsByPage: PixelAtlasSpriteRect[][] = pageFiles.map(() => []);

        for (const rect of manifest.sprites) {
          totalSprites += 1;
          expect(Number.isFinite(rect.anchorX) && rect.anchorX >= 0 && rect.anchorX <= 1, `${genre}/${rect.slug} anchorX`).toBe(true);
          expect(Number.isFinite(rect.anchorY) && rect.anchorY >= 0 && rect.anchorY <= 1, `${genre}/${rect.slug} anchorY`).toBe(true);
          expect(VALID_SHADOW_KINDS.has(rect.shadowKind), `${genre}/${rect.slug} shadowKind=${String(rect.shadowKind)}`).toBe(true);
          const pIdx = rect.page ?? 0;
          const dim = pageDims[pIdx];
          expect(rect.x >= 0 && rect.y >= 0 && rect.x + rect.w <= dim.width && rect.y + rect.h <= dim.height, `${genre}/${rect.slug} OOB`).toBe(true);
          rectsByPage[pIdx].push(rect);
        }

        for (let pIdx = 0; pIdx < rectsByPage.length; pIdx++) {
          const sorted = [...rectsByPage[pIdx]].sort((a, b) => a.x - b.x || a.y - b.y);
          for (let i = 0; i < sorted.length; i++) {
            const a = sorted[i];
            for (let j = i + 1; j < sorted.length; j++) {
              const b = sorted[j];
              if (b.x >= a.x + a.w) break;
              expect(b.y < a.y + a.h && a.y < b.y + b.h, `Overlap ${genre}[${pIdx}]: ${a.slug} vs ${b.slug}`).toBe(false);
            }
          }
        }
      }
      expect(totalSprites).toBe(3883);
      for (const [g, prefix] of [
        ["historical", "h15-bastion"],
        ["scifi", "s15-energy"],
        ["postApoc", "p15-scrap"],
      ] as const) {
        const m = JSON.parse(fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${g}_atlas.json`), "utf8")) as PixelAtlasManifest;
        const slugs = new Set(m.sprites.map((s) => s.slug));
        for (const sfx of ["wall-n", "wall-s", "wall-w", "wall-e", "corner-nw", "corner-ne", "corner-sw", "corner-se"]) {
          expect(slugs.has(`${prefix}-${sfx}`), `Missing ${g}/${prefix}-${sfx}`).toBe(true);
        }
      }
    });

    it("guarantees every mobile sheet page is >= 0.5x scale and strictly under 512 KB", () => {
      for (const genre of GENRES) {
        const manifest = JSON.parse(fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8")) as PixelAtlasManifest;
        const pageFiles = Array.isArray(manifest.pages) && manifest.pages.length > 0 ? manifest.pages : [manifest.atlasImage];
        for (const pageFile of pageFiles) {
          const mobileFile = mobileSheetFilename(pageFile);
          const mobilePath = path.join(ATLAS_PUBLIC_DIR, mobileFile);
          expect(fs.existsSync(mobilePath), `Missing mobile page: ${mobileFile}`).toBe(true);
          const fullDims = readImageDimensions(path.join(ATLAS_PUBLIC_DIR, pageFile));
          const mobileDims = readImageDimensions(mobilePath);
          expect(mobileDims.width / fullDims.width, `${mobileFile} X scale`).toBeGreaterThanOrEqual(0.5);
          expect(mobileDims.height / fullDims.height, `${mobileFile} Y scale`).toBeGreaterThanOrEqual(0.5);
          const bytes = fs.statSync(mobilePath).size;
          expect(bytes, `${mobileFile} < 512 KB`).toBeLessThan(512_000);
          expect(bytes).toBeGreaterThan(20_000);
        }
      }
    });

    it("snaps exact 0.5x mobile source rects to integer pixels without subpixel UV bleed", () => {
      expect(
        resolveSpriteSourceRect(
          { manifestWidth: 2046, manifestHeight: 2264 },
          { x: 100, y: 200, w: 64, h: 96 },
          { naturalWidth: 1023, naturalHeight: 1132 },
        ),
      ).toEqual({ sx: 50, sy: 100, sw: 32, sh: 48 });

      const odd = resolveSpriteSourceRect(
        { manifestWidth: 2046, manifestHeight: 2264 },
        { x: 100, y: 200, w: 71, h: 61 },
        { naturalWidth: 1023, naturalHeight: 1132 },
      );
      expect([odd.sx, odd.sy, odd.sw, odd.sh].every(Number.isInteger)).toBe(true);
      expect(odd).toEqual({ sx: 50, sy: 100, sw: 36, sh: 31 });
    });

    it("honors rect.anchorX/anchorY in drawPixelAtlasSprite when useSpriteAnchor is enabled while keeping default centered", async () => {
      vi.resetModules();
      const mockManifest: PixelAtlasManifest = {
        version: 2, genre: "fantasy", title: "Test", atlasImage: "fantasy_atlas.webp",
        width: 256, height: 256, pxPerTile: 64, count: 1,
        sprites: [{ slug: "n55-oak-grove", category: "nature", shadowKind: "foliage", x: 2, y: 2, w: 100, h: 100, anchorX: 0.5, anchorY: 0.9 }],
      };
      class FakeImage {
        naturalWidth = 256;
        naturalHeight = 256;
        onload: (() => void) | null = null;
        set src(_v: string) { queueMicrotask(() => this.onload?.()); }
      }
      vi.stubGlobal("window", {});
      vi.stubGlobal("Image", FakeImage);
      vi.stubGlobal("fetch", vi.fn(async () => ({ ok: true, json: async () => mockManifest })));

      try {
        const mod = await import("./atlasPixelAtlasLoader");
        mod.setPixelAtlasQualityMode("full");
        const ready = new Promise<void>((resolve) => { mod.onPixelAtlasReady(() => resolve()); });
        mod.ensureGenreLoaded("fantasy");
        await ready;

        const draws: Array<{ dx: number; dy: number; dw: number; dh: number }> = [];
        const ctx = {
          imageSmoothingEnabled: true, imageSmoothingQuality: "low" as ImageSmoothingQuality, fillStyle: "",
          getTransform: () => ({ a: 1, b: 0, c: 0, d: 1, e: 0, f: 0 }),
          save: vi.fn(), restore: vi.fn(), translate: vi.fn(), rotate: vi.fn(), scale: vi.fn(),
          beginPath: vi.fn(), ellipse: vi.fn(), fill: vi.fn(), fillRect: vi.fn(),
          drawImage: vi.fn((_img, _sx, _sy, _sw, _sh, dx: number, dy: number, dw: number, dh: number) => { draws.push({ dx, dy, dw, dh }); }),
        } as unknown as CanvasRenderingContext2D;

        expect(mod.drawPixelAtlasSprite(ctx, "fantasy", "n55-oak-grove", 50, 80, 100, 0, false, false)).toBe(true);
        expect(mod.drawPixelAtlasSprite(ctx, "fantasy", "n55-oak-grove", 50, 80, 100, 0, false, true)).toBe(true);
        expect(draws).toEqual([
          { dx: -57, dy: -57, dw: 115, dh: 115 },
          { dx: -57, dy: -103, dw: 115, dh: 115 },
        ]);
      } finally {
        vi.unstubAllGlobals();
      }
    });

    it("enforces Wave 3 v4.5 sprite-bible sheet hygiene: lossless VP8L full sheets, even UV rects with >=2px gutters, and slab-trimmed footprints", () => {
      const manifests = new Map<PixelAtlasGenre, PixelAtlasManifest>();
      for (const genre of GENRES) {
        const manifest = JSON.parse(
          fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.json`), "utf8"),
        ) as PixelAtlasManifest;
        manifests.set(genre, manifest);
        const pageFiles = Array.isArray(manifest.pages) && manifest.pages.length > 0 ? manifest.pages : [manifest.atlasImage];

        for (const pageFile of pageFiles) {
          const buf = fs.readFileSync(path.join(ATLAS_PUBLIC_DIR, pageFile));
          expect(buf.includes(Buffer.from("VP8L")), `${pageFile} must be lossless WebP (VP8L)`).toBe(true);
          const dims = readImageDimensions(path.join(ATLAS_PUBLIC_DIR, pageFile));
          expect(dims.width % 2, `${pageFile} even width`).toBe(0);
          expect(dims.height % 2, `${pageFile} even height`).toBe(0);
        }

        const byPage: PixelAtlasSpriteRect[][] = pageFiles.map(() => []);
        for (const r of manifest.sprites) {
          expect(r.x % 2, `${genre}/${r.slug} even x`).toBe(0);
          expect(r.y % 2, `${genre}/${r.slug} even y`).toBe(0);
          byPage[r.page ?? 0].push(r);
        }
        for (const rects of byPage) {
          const sorted = [...rects].sort((a, b) => a.x - b.x || a.y - b.y);
          for (let i = 0; i < sorted.length; i++) {
            const a = sorted[i];
            for (let j = i + 1; j < sorted.length; j++) {
              const b = sorted[j];
              if (b.x >= a.x + a.w + 2) break;
              expect(b.y < a.y + a.h + 2 && a.y < b.y + b.h + 2, `Gutter < 2px in ${genre}: ${a.slug} vs ${b.slug}`).toBe(false);
            }
          }
        }
      }

      const findRect = (g: PixelAtlasGenre, slug: string) => manifests.get(g)?.sprites.find((s) => s.slug === slug);
      expect(findRect("interiors", "i70-modern-sofa")?.h).toBeLessThanOrEqual(56);
      expect(findRect("postApoc", "p24-crashed-airliner")?.h).toBeLessThanOrEqual(75);
      expect(findRect("dungeon", "d101-stone-golem-dormant")?.h).toBeLessThanOrEqual(72);
      for (const g of ["contemporary", "scifi", "postApoc"] as const) {
        expect(findRect(g, "23-road-h")).toMatchObject({ w: 64, h: 64 });
        expect(findRect(g, "30-road-x")).toMatchObject({ w: 64, h: 64 });
      }
      expect(findRect("dungeon", "d06-lava-deep")).toMatchObject({ w: 64, h: 64 });
      expect(findRect("cavern", "c29-rock-bridge-h")).toMatchObject({ w: 64, h: 64 });
      expect(findRect("fantasy", "41-pine-tree")?.h).toBeGreaterThanOrEqual(80);
      expect(findRect("fantasy", "n56-pine-stand")?.w).toBeGreaterThanOrEqual(64);
      expect(findRect("fantasy", "n56-pine-stand")?.h).toBeGreaterThanOrEqual(90);
    });
  });
});
