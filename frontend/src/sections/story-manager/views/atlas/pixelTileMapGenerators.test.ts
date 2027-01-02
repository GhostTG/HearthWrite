import { describe, expect, it, vi } from "vitest";
import { H, W } from "./engine";
import type { CityStyle } from "./presets";
import type { EnvironmentStyle } from "./environmentSim";
import type { SculptOp } from "./worldSculpt";
import { COLS, makeGrid, mask4, ROWS, TILE, BIT_N, BIT_E, BIT_S, BIT_W } from "./pixelTileMapAutoTile";
import { buildPixelCityLayout, normalizeCityStyle } from "./pixelTileMapCityLayout";
import { buildPixelCityScene, drawUrbanLotGroundPass, extractPixelCityFeatures, findRoadSnapEdges } from "./pixelTileMapGenerator";
import { GENRE_URBAN_KITS, normalizeBaseBuildingSlug } from "./pixelTileMapPlacement";
import { buildPixelEnvScene, extractPixelEnvFeatures } from "./pixelTileMapEnv";
import { buildPixelCavernScene, extractPixelCavernFeatures, renderPixelCavernMap } from "./pixelTileMapCavern";
import { buildEditSchematicOps, extractPresetOps } from "./atlasPresetExtract";
import { drawCrispPixelRoadTile, drawGenreBridgeTile } from "./atlasPixelAtlasTiles";
import { resolveSpriteSamplingMode, type PixelAtlasGenre } from "./atlasPixelAtlasLoader";
import { drawPixelDirtTrailTile } from "./atlasTerrainPatterns";

const ALL_CITY_STYLES: readonly CityStyle[] = [
  "river_port",
  "walled_radial",
  "coastal_bay",
  "crossroads",
  "canal_city",
  "planned_grid",
  "hillside",
  "fortress",
  "metropolitan",
];

function gridSignature(grid: ReturnType<typeof makeGrid>, pick: (c: ReturnType<typeof makeGrid>[number][number]) => boolean): string {
  let out = "";
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      out += pick(grid[r][c]) ? "1" : "0";
    }
  }
  return out;
}

function makeRecordingCtx() {
  const fillRects: Array<{ x: number; y: number; w: number; h: number; fillStyle: string }> = [];
  const ctx = {
    imageSmoothingEnabled: false,
    fillStyle: "",
    strokeStyle: "",
    lineWidth: 1,
    globalCompositeOperation: "source-over",
    save: vi.fn(),
    restore: vi.fn(),
    beginPath: vi.fn(),
    rect: vi.fn(),
    clip: vi.fn(),
    arc: vi.fn(),
    ellipse: vi.fn(),
    moveTo: vi.fn(),
    fill: vi.fn(),
    stroke: vi.fn(),
    strokeRect: vi.fn(),
    drawImage: vi.fn(),
    translate: vi.fn(),
    rotate: vi.fn(),
    scale: vi.fn(),
    createRadialGradient: vi.fn(() => ({ addColorStop: vi.fn() })),
    fillRect: vi.fn((x: number, y: number, w: number, h: number) => {
      fillRects.push({ x, y, w, h, fillStyle: String(ctx.fillStyle) });
    }),
  } as unknown as CanvasRenderingContext2D;
  return { ctx, fillRects };
}

describe("Organic 2D City Morphologies & Road Snapping", () => {
  it("produces genuinely distinct road/water/wall/elevation footprints across all 9 city morphologies", () => {
    const footprints = new Map<CityStyle, string>();
    for (const style of ALL_CITY_STYLES) {
      const layout = buildPixelCityLayout("fantasy", style, "morph-seed-42");
      const sig = [
        gridSignature(layout.grid, (c) => c.road),
        gridSignature(layout.grid, (c) => c.water),
        gridSignature(layout.grid, (c) => c.wall),
        gridSignature(layout.grid, (c) => c.elev > 0),
      ].join("|");
      footprints.set(style, sig);
    }
    expect(new Set(footprints.values()).size).toBe(ALL_CITY_STYLES.length);

    // Style-specific structural invariants
    const walled = buildPixelCityLayout("fantasy", "walled_radial", "morph-seed-42");
    expect(walled.wantsWall).toBe(true);
    expect(walled.gateCoords.length).toBeGreaterThanOrEqual(3);

    const fortress = buildPixelCityLayout("fantasy", "fortress", "morph-seed-42");
    expect(fortress.wantsWall).toBe(true);
    expect(fortress.hasWater).toBe(true); // Defensive moat

    const hillside = buildPixelCityLayout("fantasy", "hillside", "morph-seed-42");
    let elevCount = 0;
    for (let r = 0; r < ROWS; r++) for (let c = 0; c < COLS; c++) if (hillside.grid[r][c].elev > 0) elevCount++;
    expect(elevCount).toBeGreaterThan(30);

    const canal = buildPixelCityLayout("fantasy", "canal_city", "morph-seed-42");
    expect(canal.waterPolylines.length).toBeGreaterThanOrEqual(3);

    const crossroads = buildPixelCityLayout("fantasy", "crossroads", "morph-seed-42");
    expect(crossroads.wantsWall).toBe(false);

    const planned = buildPixelCityLayout("contemporary", "planned_grid", "morph-seed-42");
    const metro = buildPixelCityLayout("contemporary", "metropolitan", "morph-seed-42");
    expect(planned.parkBounds).not.toBeNull();
    expect(metro.extraPlazas.length).toBeGreaterThanOrEqual(1);
    expect(metro.residentialSkipRate).toBeLessThan(planned.residentialSkipRate);

    // Alias normalization
    expect(normalizeCityStyle("walled_old_town")).toBe("walled_radial");
    expect(normalizeCityStyle("hilltop_citadel")).toBe("hillside");
    expect(normalizeCityStyle("crossroads_town")).toBe("crossroads");
  });

  it("maintains zero building/water overlap across all 9 city morphologies", () => {
    for (const style of ALL_CITY_STYLES) {
      const scene = buildPixelCityScene("fantasy", style, `overlap-check-${style}`);
      const buildings = scene.sprites.filter((s) => s.layer === "building");
      expect(buildings.length).toBeGreaterThan(0);
      for (const b of buildings) {
        const tc = Math.floor(b.x / TILE);
        const tr = Math.floor(b.y / TILE);
        expect(scene.layout.grid[tr]?.[tc]?.water).toBe(false);
      }
    }
  });

  it("probes diagonal cells in findRoadSnapEdges for se/sw/ne/nw corner lots", () => {
    const grid = makeGrid();
    // Place road ONLY at diagonal cell (6, 6) relative to building centered in (5, 5)
    grid[6][6].road = true;
    const se = findRoadSnapEdges(grid, 5.5 * TILE, 5.5 * TILE, "se");
    expect(se.snapEdgeX).toBe(6 * TILE + 1);
    expect(se.snapEdgeY).toBe(6 * TILE + 1);

    // Place plaza at NW diagonal cell (4, 4)
    grid[4][4].plaza = true;
    const nw = findRoadSnapEdges(grid, 5.5 * TILE, 5.5 * TILE, "nw");
    expect(nw.snapEdgeX).toBe(5 * TILE);
    expect(nw.snapEdgeY).toBe(5 * TILE);
  });
});

describe("Unified clear_zone Suppression & Edit-Mode Feature Extraction", () => {
  it("suppresses city buildings inside clear_zone without shifting unaffected buildings and matches extractPresetOps 1:1", () => {
    const baseScene = buildPixelCityScene("fantasy", "walled_radial", "clear-city-seed");
    const buildings = baseScene.sprites.filter((s) => s.layer === "building");
    expect(buildings.length).toBeGreaterThan(4);

    const target = buildings[0];
    const clearOp: SculptOp = { id: "cz1", k: "clear_zone", x: target.x / W, y: target.y / H, r: 0.05, s: 1 };
    const clearedScene = buildPixelCityScene("fantasy", "walled_radial", "clear-city-seed", [clearOp]);

    // Target building removed; every remaining sprite lies outside the cleared circle
    for (const sp of clearedScene.sprites) {
      expect(Math.hypot(sp.x - clearOp.x * W, sp.y - clearOp.y * H)).toBeGreaterThan(Math.max(12, clearOp.r * W * 0.9));
    }
    expect(clearedScene.sprites.length).toBeLessThan(baseScene.sprites.length);

    // Edit-mode extraction matches the generated pixel building coordinates identically!
    const extracted = extractPresetOps("city", "clear-city-seed", "walled_radial", 0, "fantasy");
    const direct = extractPixelCityFeatures("clear-city-seed", "walled_radial", "fantasy");
    expect(extracted).toEqual(direct);
    expect(
      extracted.some((o) => Math.abs(o.x - target.x / W) < 0.002 && Math.abs(o.y - target.y / H) < 0.002),
    ).toBe(true);

    // Schematic Edit Mode omits the cleared building cleanly
    const schematicAfter = buildEditSchematicOps("city", "clear-city-seed", "walled_radial", 0, [clearOp], "fantasy");
    expect(
      schematicAfter.some((o) => o.k !== "clear_zone" && o.k !== "blank" && o.k !== "city_road" && o.k !== "city_wall" && o.k !== "city_canal" && Math.hypot(o.x - clearOp.x, o.y - clearOp.y) < 0.02),
    ).toBe(false);
  });

  it("suppresses environment sprites inside clear_zone and extracts real meandering trails & landmarks", () => {
    const envBase = buildPixelEnvScene("fantasy", "forest_glade", "env-clear-seed");
    expect(envBase.sprites.length).toBeGreaterThan(5);
    const target = envBase.sprites.find((s) => s.layer === "building") ?? envBase.sprites[0];
    const clearOp: SculptOp = { id: "cz-env", k: "clear_zone", x: target.x / W, y: target.y / H, r: 0.06, s: 1 };
    const envCleared = buildPixelEnvScene("fantasy", "forest_glade", "env-clear-seed", [clearOp]);

    expect(envCleared.sprites.length).toBeLessThan(envBase.sprites.length);
    for (const sp of envCleared.sprites) {
      expect(Math.hypot(sp.x - clearOp.x * W, sp.y - clearOp.y * H)).toBeGreaterThan(Math.max(12, clearOp.r * W * 0.9));
    }

    // Verify trails meander organically (not a single constant row or column)
    const primaryTrail = envBase.trailPolylines[0];
    expect(primaryTrail.length).toBeGreaterThan(10);
    const uniqueCols = new Set(primaryTrail.map(([c]) => c)).size;
    const uniqueRows = new Set(primaryTrail.map(([, r]) => r)).size;
    expect(uniqueCols).toBeGreaterThan(2);
    expect(uniqueRows).toBeGreaterThan(2);

    // Edit-mode extraction matches pixel env directly
    const ops = extractPresetOps("dungeon", "env-clear-seed", "forest_glade", 0, "fantasy");
    expect(ops).toEqual(extractPixelEnvFeatures("env-clear-seed", "forest_glade", "fantasy"));
    expect(ops.some((o) => o.k === "cave_carve" && (o.pts?.length ?? 0) >= 2)).toBe(true);
  });

  it("suppresses cavern props inside clear_zone and extracts seed-specific chambers (zero hardcoded 4 nodes)", () => {
    const cavA = buildPixelCavernScene("crystal_grotto", "cavern-alpha");
    const cavB = buildPixelCavernScene("crystal_grotto", "cavern-beta");
    expect(cavA.chambers.length).toBeGreaterThanOrEqual(4);
    expect(cavA.sprites.length).toBeGreaterThan(4);

    // Zero sprites overlap subterranean water
    for (const sp of cavA.sprites) {
      const tc = Math.floor(sp.x / TILE);
      const tr = Math.floor(sp.y / TILE);
      expect(cavA.grid[tr][tc].water).toBe(false);
    }

    // clear_zone suppresses sprites inside circle
    const target = cavA.sprites[0];
    const clearOp: SculptOp = { id: "cz-cav", k: "clear_zone", x: target.x / W, y: target.y / H, r: 0.06, s: 1 };
    const cavCleared = buildPixelCavernScene("crystal_grotto", "cavern-alpha", [clearOp]);
    expect(cavCleared.sprites.length).toBeLessThan(cavA.sprites.length);
    for (const sp of cavCleared.sprites) {
      expect(Math.hypot(sp.x - clearOp.x * W, sp.y - clearOp.y * H)).toBeGreaterThan(Math.max(12, clearOp.r * W * 0.9));
    }

    // Extracted ops differ by seed and match buildPixelCavernScene chambers!
    const opsA = extractPresetOps("dungeon", "cavern-alpha", "crystal_grotto", 0);
    const opsB = extractPresetOps("dungeon", "cavern-beta", "crystal_grotto", 0);
    expect(opsA).toEqual(extractPixelCavernFeatures("cavern-alpha", "crystal_grotto"));
    const chambersA = opsA.filter((o) => o.k === "cave_chamber").map((o) => `${o.x.toFixed(3)},${o.y.toFixed(3)}`);
    const chambersB = opsB.filter((o) => o.k === "cave_chamber").map((o) => `${o.x.toFixed(3)},${o.y.toFixed(3)}`);
    expect(chambersA).not.toEqual(chambersB);

    // Passages meander across multiple rows & cols
    expect(cavA.passages.some((p) => new Set(p.map(([c]) => c)).size > 2 && new Set(p.map(([, r]) => r)).size > 2)).toBe(true);
    expect(cavB.chambers.length).toBeGreaterThanOrEqual(4);
  });
});

describe("Tilemap Seam Fixes & 4-Variant World-Hashed Tiles", () => {
  it("varies road and dirt tile textures across world-hashed (col ^ row) & 3 variants without corner curb overdraw", () => {
    // 4-way intersection (mask = 15): verify NW inner apron [0..6, 0..6] has NO crossing curb rect overdrawing interior
    const { ctx, fillRects } = makeRecordingCtx();
    drawCrispPixelRoadTile(ctx, "contemporary", 0, 0, TILE, 15, false);
    // For mask = 15, drawHSidewalk / drawVSidewalk are NOT called — only 4 clean corner aprons!
    const nwApronBase = fillRects.filter((f) => f.x === 0 && f.y === 0 && f.w === 6 && f.h === 6);
    expect(nwApronBase).toHaveLength(1);

    // Verify 4 variants produce distinct fill sequences on straight road tiles
    const signatures = new Set<string>();
    for (let col = 0; col < 4; col++) {
      const rec = makeRecordingCtx();
      drawCrispPixelRoadTile(rec.ctx, "fantasy", col * TILE, 0, TILE, 10, false);
      const norm = rec.fillRects.map((f) => `${f.x - col * TILE},${f.y},${f.w},${f.h},${f.fillStyle}`).join(";");
      signatures.add(norm);
    }
    expect(signatures.size).toBe(4);

    // Verify 4-variant dirt trail tiles also diverge across world-hashed coordinates
    const dirtSigs = new Set<string>();
    const dirtPalette = { trailBase: "#8a6d48", trailAlt: "#785d3c", trailEdge: "#56422a", trailPebble: "#b29c78" };
    for (let col = 0; col < 4; col++) {
      const rec = makeRecordingCtx();
      drawPixelDirtTrailTile(rec.ctx, col * TILE, 0, TILE, 10, dirtPalette, false);
      const norm = rec.fillRects.map((f) => `${f.x - col * TILE},${f.y},${f.w},${f.h},${f.fillStyle}`).join(";");
      dirtSigs.add(norm);
    }
    expect(dirtSigs.size).toBe(4);
  });

  it("renders cavern map safely when atlas is absent (returns false without throwing)", () => {
    const { ctx } = makeRecordingCtx();
    const styles: EnvironmentStyle[] = ["crystal_grotto", "mine_network"];
    for (const st of styles) {
      expect(renderPixelCavernMap(ctx, st, "no-atlas-seed")).toBe(false);
    }
  });
});

describe("City Art Direction Quality Locks (Sampling, Anti-Repetition, Cardinal Grid, Vehicles & Bridges)", () => {
  const EXTERIOR_GENRES: readonly PixelAtlasGenre[] = ["contemporary", "fantasy", "scifi", "historical", "postApoc"];
  const DIAGONAL_DIRS = new Set(["ne", "nw", "se", "sw"]);

  it("enforces smooth downscaling at 0.72x and crisp nearest-neighbor at 1.0x", () => {
    expect(resolveSpriteSamplingMode("full", 0.72)).toBe("smooth");
    expect(resolveSpriteSamplingMode("full", 1.0)).toBe("crisp");
  });

  it("places zero identical building slugs within Chebyshev distance <= 2 tiles across genres & styles", () => {
    const stylesToCheck: readonly CityStyle[] = ["planned_grid", "metropolitan", "river_port", "coastal_bay"];
    for (const genre of EXTERIOR_GENRES) {
      for (const style of stylesToCheck) {
        const scene = buildPixelCityScene(genre, style, `anti-rep-${genre}-${style}`);
        expect(scene.lots.length).toBeGreaterThan(4);
        for (let i = 0; i < scene.lots.length; i++) {
          const a = scene.lots[i];
          const baseA = normalizeBaseBuildingSlug(a.slug);
          const ac0 = a.lotC ?? Math.floor(a.x / TILE);
          const ar0 = a.lotR ?? Math.floor(a.y / TILE);
          const ac1 = ac0 + (a.tw ?? 2) - 1;
          const ar1 = ar0 + (a.th ?? 2) - 1;
          for (let j = i + 1; j < scene.lots.length; j++) {
            const b = scene.lots[j];
            if (normalizeBaseBuildingSlug(b.slug) !== baseA) continue;
            const bc0 = b.lotC ?? Math.floor(b.x / TILE);
            const br0 = b.lotR ?? Math.floor(b.y / TILE);
            const bc1 = bc0 + (b.tw ?? 2) - 1;
            const br1 = br0 + (b.th ?? 2) - 1;
            const dx = Math.max(0, bc0 - ac1, ac0 - bc1);
            const dy = Math.max(0, br0 - ar1, ar0 - br1);
            const chebyshevGap = Math.max(dx, dy);
            expect(
              chebyshevGap,
              `Duplicate building "${baseA}" too close in ${genre}/${style}: (${ac0},${ar0}) vs (${bc0},${br0})`,
            ).toBeGreaterThan(2);
          }
        }
      }
    }
  });

  it("bans 45-degree diagonal building rotations on orthogonal street blocks across all genres", () => {
    for (const genre of EXTERIOR_GENRES) {
      for (const style of ALL_CITY_STYLES) {
        const scene = buildPixelCityScene(genre, style, `cardinal-only-${genre}-${style}`);
        const buildings = scene.sprites.filter((s) => s.layer === "building");
        expect(buildings.length).toBeGreaterThan(0);
        for (const b of buildings) {
          expect(DIAGONAL_DIRS.has(b.facingDir ?? "s"), `Diagonal building ${b.slug} (${b.facingDir}) in ${genre}/${style}`).toBe(false);
          expect(["n", "s", "e", "w"]).toContain(b.facingDir ?? "s");
        }
      }
    }
  });

  it("places zero vehicles on road intersections, aligns every vehicle strictly with road direction, and normalizes scale", () => {
    for (const genre of EXTERIOR_GENRES) {
      const kitVehSet = new Set(GENRE_URBAN_KITS[genre].vehicles);
      for (const style of ["planned_grid", "metropolitan", "river_port"] as const) {
        const scene = buildPixelCityScene(genre, style, `vehicles-${genre}-${style}`);
        const { grid } = scene.layout;
        const vehicles = scene.sprites.filter(
          (s) => s.layer === "prop" && kitVehSet.has(normalizeBaseBuildingSlug(s.slug)),
        );
        for (const v of vehicles) {
          const tc = Math.floor(v.x / TILE);
          const tr = Math.floor(v.y / TILE);
          const cell = grid[tr][tc];
          expect(cell.road, `Vehicle ${v.slug} must be on a road tile`).toBe(true);
          expect(cell.water, `Vehicle ${v.slug} must not sit on water`).toBe(false);
          expect(cell.plaza, `Vehicle ${v.slug} must not sit on plaza`).toBe(false);
          const m = mask4(grid, tc, tr, (n) => n.road || n.plaza, false);
          const isStraightH = m === (BIT_E | BIT_W);
          const isStraightV = m === (BIT_N | BIT_S);
          expect(isStraightH || isStraightV, `Vehicle ${v.slug} placed on intersection mask=${m}`).toBe(true);
          if (isStraightH) expect(["e", "w"]).toContain(v.facingDir);
          if (isStraightV) expect(["n", "s"]).toContain(v.facingDir);
          expect(v.scaleMul).toBeLessThanOrEqual(0.5);
          expect(v.scaleMul).toBeGreaterThanOrEqual(0.28);
        }
      }
    }
  });

  it("smooths waterfront boulevards in river_port and coastal_bay and renders genre-authentic bridges & urban lot dressing", () => {
    // Verify coastal_bay & river_port harborfront boulevards are straight lines (no zigzag stair-steps)
    for (const seed of ["quay-a", "quay-b", "quay-c", "quay-d"]) {
      const bay = buildPixelCityLayout("contemporary", "coastal_bay", seed);
      const bayRoad0 = bay.roadPolylines[0];
      expect(bayRoad0.length).toBe(2);
      expect(bayRoad0[0][0] === bayRoad0[1][0] || bayRoad0[0][1] === bayRoad0[1][1]).toBe(true);
    }

    // Verify drawGenreBridgeTile produces distinct per-genre decks (no medieval stone bridges on contemporary/scifi!)
    const bridgeSigs = new Set<string>();
    for (const genre of EXTERIOR_GENRES) {
      const { ctx, fillRects } = makeRecordingCtx();
      drawGenreBridgeTile(ctx, genre, 64, 64, TILE, true, true, false);
      expect(fillRects.length).toBeGreaterThan(5);
      bridgeSigs.add(fillRects.map((f) => `${f.x},${f.y},${f.w},${f.h},${f.fillStyle}`).join("|"));
    }
    expect(bridgeSigs.size).toBeGreaterThanOrEqual(4);

    // Verify drawUrbanLotGroundPass draws genre-authentic ground pads/parking/courtyards cleanly
    for (const genre of EXTERIOR_GENRES) {
      const scene = buildPixelCityScene(genre, "planned_grid", `lot-dress-${genre}`);
      const { ctx, fillRects } = makeRecordingCtx();
      drawUrbanLotGroundPass(ctx, scene.layout.grid, scene.lots, genre, () => 0.5);
      expect(fillRects.length).toBeGreaterThan(scene.lots.length * 2);
    }
  });
});
