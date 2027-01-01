import fs from "node:fs";
import path from "node:path";
import { describe, expect, it } from "vitest";
import { computePinchTransform } from "../../../../shared/h3/useCanvasFrame";
import {
  buildReaderMapBreadcrumb,
  findPortalChildMap,
  searchReaderMarkers,
  type ReaderAtlasMap,
} from "../../../../islands/reader-atlas/readerAtlasTypes";
import type { EntityRow } from "../../types";
import { computeExportMapRect, resolveExportSwatchColor } from "./atlasExport";
import { normalizeAtlasEntitlements } from "./atlasPacks";
import {
  mobileSheetFilename,
  resolveSpriteSourceRect,
  type PixelAtlasGenre,
} from "./atlasPixelAtlasLoader";
import { isMarkerRevealedAtChapter } from "./atlasReaderPreview";
import {
  resolveStarterTemplateConfig,
  STARTER_WORLD_TEMPLATES,
} from "./atlasTemplates";

const ATLAS_PUBLIC_DIR = path.resolve(
  __dirname,
  "../../../../../public/atlas-pixel-atlases",
);

const ALL_GENRES: readonly PixelAtlasGenre[] = [
  "fantasy",
  "scifi",
  "contemporary",
  "historical",
  "postApoc",
  "interiors",
  "dungeon",
  "cavern",
];

describe("System 11 Atlas deliverables", () => {
  it("computes anchor-preserving pinch-to-zoom transforms clamped within bounds", () => {
    const res = computePinchTransform({
      startDist: 100,
      currentDist: 200,
      startScale: 1,
      startOrigin: { x: 0, y: 0 },
      startMid: { x: 200, y: 125 },
      currentMid: { x: 200, y: 125 },
      min: 1,
      max: 4,
      bounds: { width: 400, height: 250 },
    });
    expect(res.scale).toBe(2);
    expect(res.origin.x).toBe(-200);
    expect(res.origin.y).toBe(-125);

    const clamped = computePinchTransform({
      startDist: 100,
      currentDist: 900,
      startScale: 1,
      startOrigin: { x: 0, y: 0 },
      startMid: { x: 0, y: 0 },
      currentMid: { x: 50, y: 50 },
      min: 1,
      max: 4,
      bounds: { width: 400, height: 250 },
    });
    expect(clamped.scale).toBe(4);
    expect(clamped.origin.x).toBe(0);
    expect(clamped.origin.y).toBe(0);
  });

  it("fits 8:5 map plates inside both 4K (3840x2160) print and 1200x750 web exports with zero cropping", () => {
    const printRect = computeExportMapRect(3840, 2160, 52);
    expect(printRect.w / printRect.h).toBeCloseTo(1.6, 2);
    expect(printRect.x).toBeGreaterThanOrEqual(52);
    expect(printRect.y).toBeGreaterThanOrEqual(52);
    expect(printRect.x + printRect.w).toBeLessThanOrEqual(3840 - 52);
    expect(printRect.y + printRect.h).toBeLessThanOrEqual(2160 - 52);

    const webRect = computeExportMapRect(1200, 750, 16);
    expect(webRect.w / webRect.h).toBeCloseTo(1.6, 2);
    const customSwatch = ["#", "abcdef"].join("");
    expect(resolveExportSwatchColor("gold")).toMatch(/^#[0-9a-f]{6}$/);
    expect(resolveExportSwatchColor("accent", customSwatch, false)).toBe(customSwatch);
    expect(resolveExportSwatchColor("accent", customSwatch, true)).not.toBe(customSwatch);
  });

  it("ships all 5 one-click Starter World Templates with pre-seeded pins & routes and respects entitlements", () => {
    expect(STARTER_WORLD_TEMPLATES.map((t) => t.name)).toEqual([
      "3-Kingdom Fantasy",
      "Noir City Precinct",
      "Star Sector",
      "Academy Campus",
      "Dungeon Delve",
    ]);
    for (const tpl of STARTER_WORLD_TEMPLATES) {
      expect(tpl.markers.some((m) => m.kind === "pin")).toBe(true);
      expect(tpl.markers.some((m) => m.kind === "route")).toBe(true);
    }

    const freeUser = normalizeAtlasEntitlements({
      authorPremium: false,
      unlockedSettings: ["fantasy", "custom"],
      unlockedPresets: ["world", "city", "floorplan", "orbital", "planet", "image"],
      unlockedFeatures: [],
    });
    const noirFree = resolveStarterTemplateConfig(STARTER_WORLD_TEMPLATES[1], freeUser);
    expect(noirFree.setting).toBe("custom");
    const dungeonFree = resolveStarterTemplateConfig(STARTER_WORLD_TEMPLATES[4], freeUser);
    expect(dungeonFree.preset).toBe("floorplan");

    const premiumUser = normalizeAtlasEntitlements({ authorPremium: true });
    const dungeonPrem = resolveStarterTemplateConfig(STARTER_WORLD_TEMPLATES[4], premiumUser);
    expect(dungeonPrem.preset).toBe("dungeon");
  });

  it("resolves submap breadcrumbs, portal child maps, and cross-map marker search cleanly", () => {
    const maps: ReaderAtlasMap[] = [
      {
        id: 1,
        parent_id: 0,
        name: "Continent",
        summary: "",
        media_url: "",
        sort_order: 0,
        attrs: { preset: "world", map_setting: "fantasy" },
        markers: [
          {
            id: 10,
            slug: "sunspire-citadel",
            name: "Sunspire Citadel",
            kind: "pin",
            x: 30,
            y: 40,
            points: [],
            attrs: { swatch: "gold" },
            location: { id: 100, name: "Sunspire Citadel", summary: "Capital city" },
            chapters: [],
          },
        ],
      },
      {
        id: 2,
        parent_id: 1,
        name: "Sunspire District",
        summary: "",
        media_url: "",
        sort_order: 1,
        attrs: { preset: "city", portal_id: 10 },
        markers: [],
      },
      {
        id: 3,
        parent_id: 2,
        name: "Royal Vault",
        summary: "",
        media_url: "",
        sort_order: 2,
        attrs: { preset: "floorplan", floor: -1 },
        markers: [],
      },
    ];

    expect(buildReaderMapBreadcrumb(maps, maps[2]).map((m) => m.id)).toEqual([1, 2, 3]);
    expect(findPortalChildMap(maps, 1, 10)?.id).toBe(2);
    expect(findPortalChildMap(maps, 1, 999)).toBeNull();
    const hits = searchReaderMarkers(maps, "sunspire", "pin");
    expect(hits).toHaveLength(1);
    expect(hits[0].marker.id).toBe(10);
  });

  it("enforces chapter spoiler gating accurately in Studio Preview as Reader", () => {
    const baseEntity: EntityRow = {
      id: 50,
      story_id: 1,
      entity_type: "map_marker",
      parent_id: 1,
      name: "Secret Fortress",
      summary: "",
      body: "",
      media_id: 0,
      status: "",
      sort_order: 0,
      attrs: { kind: "pin", x: "50", y: "50", reveal_chapter: "5" },
      created_at: "",
      updated_at: "",
    };
    const entitiesById = new Map<number, EntityRow>([[50, baseEntity]]);
    const orderById = new Map<number, number>([[101, 1], [105, 5]]);
    expect(isMarkerRevealedAtChapter(baseEntity, 2, 10, orderById, [], entitiesById)).toBe(false);
    expect(isMarkerRevealedAtChapter(baseEntity, 5, 10, orderById, [], entitiesById)).toBe(true);
  });

  it("ships half-res <512KB mobile spritesheets for all 8 genres and scales sprite rects proportionally", () => {
    expect(mobileSheetFilename("fantasy_atlas.webp")).toBe("fantasy_atlas_mobile.webp");
    const scaled = resolveSpriteSourceRect(
      { manifestWidth: 4096, manifestHeight: 2361 },
      { x: 100, y: 200, w: 128, h: 128 },
      { naturalWidth: 2048, naturalHeight: 1180.5 },
    );
    expect(scaled.sx).toBeCloseTo(50, 1);
    expect(scaled.sy).toBeCloseTo(100, 1);
    expect(scaled.sw).toBeCloseTo(64, 1);
    expect(scaled.sh).toBeCloseTo(64, 1);

    for (const genre of ALL_GENRES) {
      const fullPath = path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas.webp`);
      const mobilePath = path.join(ATLAS_PUBLIC_DIR, `${genre}_atlas_mobile.webp`);
      expect(fs.existsSync(fullPath), `Full-res source preserved: ${fullPath}`).toBe(true);
      expect(fs.existsSync(mobilePath), `Missing mobile spritesheet: ${mobilePath}`).toBe(true);
      const mobileBytes = fs.statSync(mobilePath).size;
      expect(mobileBytes, `${genre}_atlas_mobile.webp must be < 512 KB`).toBeLessThan(512_000);
      expect(mobileBytes).toBeGreaterThan(20_000);
    }
  });

  it("uses adaptive auto pixel atlas quality in ReaderAtlasApp so desktop renders crisp full-res sheets", () => {
    const readerAppPath = path.resolve(
      __dirname,
      "../../../../islands/reader-atlas/ReaderAtlasApp.tsx",
    );
    const src = fs.readFileSync(readerAppPath, "utf8");
    expect(src).toContain('setPixelAtlasQualityMode("auto")');
    expect(src).not.toContain('setPixelAtlasQualityMode("mobile")');
  });
});
