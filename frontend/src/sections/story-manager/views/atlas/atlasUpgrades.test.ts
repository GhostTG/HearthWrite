import { describe, expect, it } from "vitest";
import {
  BUILDER_TOOLS_BY_PRESET,
  createSculptHistory,
  getBuilderToolDef,
  hitTestSculptOp,
  MAX_SCULPT_HISTORY,
  parseSculptOps,
  pushSculptSnapshot,
  redoSculptHistory,
  resamplePath,
  serializeSculptOps,
  snapVertexToGeography,
  undoLastSculptGroup,
  undoSculptHistory,
  type SculptOp,
} from "./worldSculpt";
import { computeAtlasBundlePricing } from "./AtlasPackModal";
import { DEFAULT_ATLAS_PACKS, normalizeAtlasEntitlements } from "./atlasPacks";
import { searchReaderMarkers, type ReaderAtlasMap } from "../../../../islands/reader-atlas/readerAtlasTypes";
import { buildEditSchematicOps, extractPresetOps, hitTestProceduralFeature, isProceduralOpId } from "./atlasPresetExtract";
import { simulateWorld } from "./worldSim";
import { curvedLabelSvgPath } from "./worldTypography";
import { isMarkerRevealedAtChapter, markerMentionSlug, markerMentionToken } from "./atlasReaderPreview";
import { calculatePolylineTerrainTravel, TRAVEL_SPEED_KM_PER_DAY } from "./atlasTravel";
import { routeTravelSummary, travelEstimates } from "./atlasMeasure";
import { parseParentGeoContext, sampleParentGeoAttrs, suggestChildStyle } from "./mapModel";
import { simulateCity } from "./citySim";
import { simulateEnvironment } from "./environmentSim";
import type { EntityRow, StoryLink } from "../../types";

describe("Atlas Upgrades A & B invariants", () => {
  it("serializes and parses stamp brush ops cleanly without data loss", () => {
    const ops: SculptOp[] = [
      { k: "stamp", x: 0.42123, y: 0.55345, r: 0.055, s: 0.65, st: "citadel" },
      { k: "stamp", x: 0.612, y: 0.388, r: 0.048, s: 0.65, st: "volcano" },
    ];
    const raw = serializeSculptOps(ops);
    const parsed = parseSculptOps(raw);
    expect(parsed).toHaveLength(2);
    expect(parsed[0].k).toBe("stamp");
    expect(parsed[0].st).toBe("citadel");
    expect(parsed[1].st).toBe("volcano");
  });

  it("snaps region vertices near a coastline onto the actual land/sea boundary", () => {
    const sim = simulateWorld("snap-test-seed", "single", 200, 125, 960, 600);
    // Find a coastal cell
    let coastX = -1;
    let coastY = -1;
    for (let j = 10; j < sim.rows - 10 && coastX < 0; j++) {
      for (let i = 10; i < sim.cols - 10; i++) {
        const k = j * sim.cols + i;
        if (sim.heights[k] >= 0 && sim.heights[k - 1] < 0) {
          coastX = (i / (sim.cols - 1)) * 100;
          coastY = (j / (sim.rows - 1)) * 100;
          break;
        }
      }
    }
    expect(coastX).toBeGreaterThan(0);
    // Offset slightly into water by 1.5% and verify snap pulls it onto a genuine coastline cell
    const [sx, sy] = snapVertexToGeography(sim, coastX - 1.5, coastY, 4.5);
    const si = Math.round((sx / 100) * (sim.cols - 1));
    const sj = Math.round((sy / 100) * (sim.rows - 1));
    const sk = sj * sim.cols + si;
    expect(sim.heights[sk]).toBeGreaterThanOrEqual(0);
    const touchesSea =
      sim.heights[sk - 1] < 0 ||
      sim.heights[sk + 1] < 0 ||
      sim.heights[sk - sim.cols] < 0 ||
      sim.heights[sk + sim.cols] < 0;
    expect(touchesSea).toBe(true);
    expect(Math.hypot(sx - (coastX - 1.5), sy - coastY)).toBeLessThanOrEqual(4.5);
  });

  it("generates symmetric quadratic Bezier SVG paths for curved labels", () => {
    const up = curvedLabelSvgPath("The Whispering Sea", 0.75, 16);
    const down = curvedLabelSvgPath("The Whispering Sea", -0.75, 16);
    expect(up.d).toContain("Q 0 -");
    expect(down.d).toContain("Q 0 ");
    expect(up.width).toBeGreaterThan(100);
  });

  it("places natural capitals strictly on habitable land and computes cost-surface realms & trade corridors", () => {
    const seeds = ["causal-alpha", "causal-beta", "causal-gamma"];
    for (const seed of seeds) {
      const sim = simulateWorld(seed, "continents", 200, 125, 960, 600, "temperate", "balanced", 6000);
      expect(sim.capitals && sim.capitals.length).toBeGreaterThanOrEqual(3);
      for (const cap of sim.capitals || []) {
        const ci = Math.min(sim.cols - 1, Math.max(0, Math.round(cap.x * sim.cols)));
        const cj = Math.min(sim.rows - 1, Math.max(0, Math.round(cap.y * sim.rows)));
        const k = cj * sim.cols + ci;
        // Capitals must never sit in water or on extreme alpine peaks
        expect(sim.heights[k]).toBeGreaterThan(0);
        expect(sim.heights[k]).toBeLessThan(0.65);
        // Never in deep sand desert or polar glacier on a temperate world
        expect(sim.biome[k]).not.toBe(0);
        expect(sim.biome[k]).not.toBe(9);
      }
      // Every ocean cell must have realm 0; land cells must be claimed
      let oceanNonZero = 0;
      let landClaimed = 0;
      for (let k = 0; k < sim.heights.length; k++) {
        if (sim.heights[k] < 0 && sim.realms[k] !== 0) oceanNonZero++;
        if (sim.heights[k] >= 0 && sim.realms[k] > 0) landClaimed++;
      }
      expect(oceanNonZero).toBe(0);
      expect(landClaimed).toBeGreaterThan(500);
    }
  });
});

describe("Map Editor Workstation Overhaul invariants", () => {
  it("separates single-click assets from continuous spline paths across presets", () => {
    expect(getBuilderToolDef("city", "city_house").mode).toBe("asset");
    expect(getBuilderToolDef("city", "city_tower").mode).toBe("asset");
    expect(getBuilderToolDef("city", "city_road").mode).toBe("path");
    expect(getBuilderToolDef("city", "city_wall").mode).toBe("path");
    expect(getBuilderToolDef("floorplan", "fp_room").mode).toBe("room");
    expect(getBuilderToolDef("floorplan", "fp_corridor").mode).toBe("path");
    expect(getBuilderToolDef("floorplan", "fp_door").mode).toBe("asset");
    expect(getBuilderToolDef("dungeon", "cave_carve").mode).toBe("path");
    expect(BUILDER_TOOLS_BY_PRESET.city.length).toBeGreaterThanOrEqual(12);
    expect(BUILDER_TOOLS_BY_PRESET.floorplan.length).toBeGreaterThanOrEqual(10);
  });

  it("round-trips polyline paths, rotation, room dimensions, and ids cleanly", () => {
    const ops: SculptOp[] = [
      { id: "h1", k: "city_house", x: 0.3, y: 0.4, r: 0.046, s: 1, rot: 45 },
      { id: "r1", k: "city_road", x: 0.5, y: 0.5, r: 0.022, s: 1, pts: [[0.1, 0.2], [0.5, 0.5], [0.8, 0.6]] },
      { id: "rm1", k: "fp_room", x: 0.5, y: 0.5, r: 0.06, s: 1, w: 0.22, h: 0.16 },
    ];
    const parsed = parseSculptOps(serializeSculptOps(ops));
    expect(parsed).toHaveLength(3);
    expect(parsed[0].rot).toBe(45);
    expect(parsed[1].pts).toHaveLength(3);
    expect(parsed[2].w).toBeCloseTo(0.22, 3);
    expect(parsed[2].h).toBeCloseTo(0.16, 3);
  });

  it("performs stroke-level Undo for grouped area brushes and single-item Undo for assets", () => {
    const ops: SculptOp[] = [
      { id: "a1", k: "city_house", x: 0.2, y: 0.2, r: 0.045, s: 1 },
      { id: "d1", gid: "g1", k: "city_park", x: 0.4, y: 0.4, r: 0.04, s: 0.65 },
      { id: "d2", gid: "g1", k: "city_park", x: 0.45, y: 0.42, r: 0.04, s: 0.65 },
      { id: "d3", gid: "g1", k: "city_park", x: 0.5, y: 0.44, r: 0.04, s: 0.65 },
    ];
    const afterStrokeUndo = undoLastSculptGroup(ops);
    expect(afterStrokeUndo).toHaveLength(1);
    expect(afterStrokeUndo[0].id).toBe("a1");
    expect(undoLastSculptGroup(afterStrokeUndo)).toHaveLength(0);
  });

  it("hit-tests placed assets, rooms, and polyline road segments cleanly while ignoring blank", () => {
    const ops: SculptOp[] = [
      { id: "b0", k: "blank", x: 0.5, y: 0.5, r: 0.1, s: 1 },
      { id: "r1", k: "city_road", x: 0.5, y: 0.2, r: 0.022, s: 1, pts: [[0.1, 0.2], [0.9, 0.2]] },
      { id: "h1", k: "city_house", x: 0.5, y: 0.6, r: 0.046, s: 1 },
    ];
    expect(hitTestSculptOp(ops, 0.5, 0.205)).toBe(1);
    expect(hitTestSculptOp(ops, 0.5, 0.6)).toBe(2);
    expect(hitTestSculptOp(ops, 0.95, 0.95)).toBe(-1);
  });

  it("resamples dense pointer polylines while preserving endpoints", () => {
    const dense: Array<[number, number]> = [];
    for (let i = 0; i <= 50; i++) dense.push([0.1 + i * 0.002, 0.5]);
    const resampled = resamplePath(dense, 0.01);
    expect(resampled.length).toBeLessThan(20);
    expect(resampled[0]).toEqual([0.1, 0.5]);
    expect(resampled[resampled.length - 1]).toEqual([0.2, 0.5]);
  });

  it("prioritizes foreground assets over underlays and picks the closest object on tight hitboxes", () => {
    const ops: SculptOp[] = [
      { id: "rm", k: "fp_room", x: 0.5, y: 0.5, r: 0.06, s: 1, w: 0.4, h: 0.4 },
      { id: "h1", k: "city_house", x: 0.48, y: 0.5, r: 0.04, s: 1 },
      { id: "h2", k: "city_house", x: 0.53, y: 0.5, r: 0.04, s: 1 },
    ];
    // Clicking right on h1 picks h1 (not h2 and not the underlying room)
    expect(hitTestSculptOp(ops, 0.48, 0.5, 2)).toBe(1);
    // Clicking right on h2 picks h2
    expect(hitTestSculptOp(ops, 0.53, 0.5, 2)).toBe(2);
    // Clicking empty floor inside the room picks the room underlay
    expect(hitTestSculptOp(ops, 0.62, 0.62, 2)).toBe(0);
  });

  it("extracts procedurally-generated features into real editable ops for City, Floorplan, Dungeon, and Orbital", () => {
    const cityOps = extractPresetOps("city", "demo-city", "walled", 0);
    expect(cityOps[0].k).toBe("blank");
    expect(cityOps.some((o) => o.k === "city_road" && (o.pts?.length ?? 0) >= 2)).toBe(true);
    expect(cityOps.some((o) => o.k === "city_house" || o.k === "city_keep" || o.k === "city_manor")).toBe(true);

    const fpOps = extractPresetOps("floorplan", "demo-fp", "tavern", 0);
    expect(fpOps.some((o) => o.k === "fp_room" && (o.w ?? 0) > 0)).toBe(true);

    const caveOps = extractPresetOps("dungeon", "demo-cave", "cavern", 0);
    expect(caveOps.some((o) => o.k === "cave_carve" && (o.pts?.length ?? 0) >= 2)).toBe(true);

    const orbOps = extractPresetOps("orbital", "demo-orb", "system", 0);
    expect(orbOps.some((o) => o.k === "orb_star")).toBe(true);
  });

  it("non-destructively hit-tests individual procedural features and respects clear_zone masks", () => {
    const cityOps = extractPresetOps("city", "non-destruct-seed", "walled", 0);
    const sampleBuilding = cityOps.find((o) => o.k === "city_house" || o.k === "city_keep" || o.k === "city_manor");
    expect(sampleBuilding).toBeDefined();

    // Hit-testing with empty user ops finds the exact procedural feature without mutating anything
    const hit = hitTestProceduralFeature("city", "non-destruct-seed", "walled", 0, [], sampleBuilding!.x, sampleBuilding!.y, 2);
    expect(hit).not.toBeNull();

    // Once a clear_zone is placed at that spot, procedural hit-test skips it cleanly
    const cleared: SculptOp[] = [{ id: "c1", k: "clear_zone", x: sampleBuilding!.x, y: sampleBuilding!.y, r: 0.05, s: 1 }];
    const afterClear = hitTestProceduralFeature("city", "non-destruct-seed", "walled", 0, cleared, sampleBuilding!.x, sampleBuilding!.y, 2);
    expect(afterClear).toBeNull();
    // And hitTestSculptOp never selects invisible clear_zone ops
    expect(hitTestSculptOp(cleared, sampleBuilding!.x, sampleBuilding!.y, 2)).toBe(-1);
  });

  it("materializes clean schematic objects in Edit mode and reverts cleanly when leaving Edit mode", () => {
    const userOps: SculptOp[] = [];
    // In Edit mode: schematic ops include proc_blank + deterministic proc_* objects
    const editOps = buildEditSchematicOps("city", "toggle-seed", "walled", 0, userOps);
    expect(editOps[0].k).toBe("blank");
    expect(editOps[0].id).toBe("proc_blank");
    const firstHouse = editOps.find((o) => o.k === "city_house");
    expect(firstHouse).toBeDefined();
    expect(isProceduralOpId(firstHouse!.id)).toBe(true);

    // Leaving Edit mode without modifying anything: userOps remains completely empty (0 permanent mutations!)
    expect(userOps).toHaveLength(0);

    // When one procedural house is deleted/moved (adding a clear_zone), schematic view hides the old proc_* copy
    const modifiedUserOps: SculptOp[] = [
      { id: "clr1", k: "clear_zone", x: firstHouse!.x, y: firstHouse!.y, r: 0.045, s: 1 },
    ];
    const editOpsAfter = buildEditSchematicOps("city", "toggle-seed", "walled", 0, modifiedUserOps);
    expect(editOpsAfter.some((o) => o.id === firstHouse!.id)).toBe(false);
  });

  it("supports bounded snapshot undo/redo for delete, move, rotate, and multi-step history", () => {
    const opA: SculptOp = { id: "h1", k: "city_house", x: 0.2, y: 0.3, r: 0.045, s: 1, rot: 0 };
    const opB: SculptOp = { id: "h2", k: "city_tower", x: 0.6, y: 0.5, r: 0.042, s: 1, rot: 0 };
    let hist = createSculptHistory([opA, opB]);

    // Move & rotate opA
    const movedA: SculptOp = { ...opA, x: 0.35, y: 0.4, rot: 90 };
    hist = pushSculptSnapshot(hist, [movedA, opB]);
    // Delete opA
    hist = pushSculptSnapshot(hist, [opB]);
    expect(hist.present).toHaveLength(1);
    expect(hist.past).toHaveLength(2);

    // Undo delete -> restores movedA in original index 0
    hist = undoSculptHistory(hist);
    expect(hist.present).toEqual([movedA, opB]);
    expect(hist.future).toHaveLength(1);

    // Undo move/rotate -> restores original opA at (0.2, 0.3, rot 0)
    hist = undoSculptHistory(hist);
    expect(hist.present).toEqual([opA, opB]);
    expect(hist.past).toHaveLength(0);
    expect(hist.future).toHaveLength(2);

    // Multi-step redo -> back to movedA, then back to deleted state
    hist = redoSculptHistory(hist);
    expect(hist.present).toEqual([movedA, opB]);
    hist = redoSculptHistory(hist);
    expect(hist.present).toEqual([opB]);
    expect(hist.future).toHaveLength(0);

    // New edit after undo clears future[]
    hist = undoSculptHistory(hist);
    expect(hist.future).toHaveLength(1);
    hist = pushSculptSnapshot(hist, [movedA]);
    expect(hist.future).toHaveLength(0);

    // Bounded to MAX_SCULPT_HISTORY (50)
    let bounded = createSculptHistory([]);
    for (let i = 0; i < MAX_SCULPT_HISTORY + 15; i++) {
      bounded = pushSculptSnapshot(bounded, [{ id: `op_${i}`, k: "city_house", x: 0.5, y: 0.5, r: 0.04, s: 1 }]);
    }
    expect(bounded.past).toHaveLength(MAX_SCULPT_HISTORY);
  });

  it("computes prorated All-Genres bundle pricing based on owned packs and server overrides", () => {
    const bundle = DEFAULT_ATLAS_PACKS.find((p) => p.id === "atlas-all-genres")!;
    const makeEnt = (ownedPackIds: string[]) =>
      normalizeAtlasEntitlements({ authorPremium: false, ownedPackIds, packs: [...DEFAULT_ATLAS_PACKS] });

    expect(computeAtlasBundlePricing(bundle, makeEnt([]))).toMatchObject({
      finalPrice: 1500, unownedCount: 5, ownedCount: 0, savings: 1000, isProrated: false,
    });
    expect(computeAtlasBundlePricing(bundle, makeEnt(["atlas-scifi"]))).toMatchObject({
      finalPrice: 1500, unownedCount: 4, ownedCount: 1, savings: 500,
    });
    expect(computeAtlasBundlePricing(bundle, makeEnt(["atlas-scifi", "atlas-contemporary"]))).toMatchObject({
      finalPrice: 1350, unownedCount: 3, ownedCount: 2, savings: 150, isProrated: true,
    });
    expect(computeAtlasBundlePricing(bundle, makeEnt(["atlas-scifi", "atlas-contemporary", "atlas-historical"]))).toMatchObject({
      finalPrice: 900, unownedCount: 2, ownedCount: 3, savings: 100, isProrated: true,
    });
    expect(computeAtlasBundlePricing(bundle, makeEnt(["atlas-scifi", "atlas-contemporary", "atlas-historical", "atlas-post-apoc"]))).toMatchObject({
      finalPrice: 450, unownedCount: 1, ownedCount: 4, savings: 50, isProrated: true,
    });
    expect(computeAtlasBundlePricing(bundle, makeEnt(["atlas-scifi", "atlas-contemporary", "atlas-historical", "atlas-post-apoc", "atlas-dungeon"]))).toMatchObject({
      finalPrice: 0, unownedCount: 0, ownedCount: 5,
    });

    // Respects exact server-prorated price when returned on payload
    const serverBundle = { ...bundle, price_embers: 800 };
    expect(computeAtlasBundlePricing(serverBundle, makeEnt(["atlas-scifi", "atlas-contemporary"]))).toMatchObject({
      finalPrice: 800, savings: 700, isProrated: true,
    });
  });

  it("matches unpromoted marker summaries in Reader Atlas search", () => {
    const maps: ReaderAtlasMap[] = [{
      id: 1, parent_id: 0, name: "Realm", summary: "", media_url: "", sort_order: 0, attrs: {},
      markers: [{
        id: 10, name: "Iron Watch", summary: "Ancient cliffside beacon overlooking the strait",
        kind: "pin", x: 40, y: 60, points: [], attrs: {}, location: null, chapters: [],
      }],
    }];
    const hits = searchReaderMarkers(maps, "cliffside beacon", "all");
    expect(hits).toHaveLength(1);
    expect(hits[0].marker.id).toBe(10);
  });
});

describe("Wave 2 Manuscript Intelligence Moat invariants", () => {
  const mkEntity = (id: number, entity_type: string, name: string, attrs: Record<string, string> = {}, parent_id = 0): EntityRow => ({
    id, entity_type, name, attrs, parent_id, story_id: 1, summary: "", body: "", media_id: 0, status: "", sort_order: 0, created_at: "", updated_at: "",
  });

  it("generates deterministic [[map:slug|Label]] tokens and mirrors Reader Atlas timeline event spoiler gating", () => {
    expect(markerMentionSlug("Iron Watch", 42)).toBe("iron-watch");
    expect(markerMentionSlug("???", 42)).toBe("pin-42");
    expect(markerMentionToken("Iron Watch", 42)).toBe("[[map:iron-watch|Iron Watch]]");

    const pinReveal = mkEntity(1, "map_marker", "Secret Gate", { reveal_chapter: "3" }, 9);
    const pinEventCh = mkEntity(2, "map_marker", "Siege Camp", {}, 9);
    const evWithCh = mkEntity(3, "timeline_event", "Siege", { axis_start: "60" });
    const pinEventAxis = mkEntity(4, "map_marker", "Sunken Tower", {}, 9);
    const loc = mkEntity(5, "location", "Sunken Tower");
    const evAxisOnly = mkEntity(6, "timeline_event", "Tower Rises", { axis_start: "55" });
    const entitiesById = new Map([pinReveal, pinEventCh, evWithCh, pinEventAxis, loc, evAxisOnly].map((e) => [e.id, e]));
    const orderByChapterId = new Map([[101, 1], [102, 2], [103, 3], [104, 4]]);
    const links: StoryLink[] = [
      { id: 1, story_id: 1, from_kind: "entity", from_id: 2, to_kind: "entity", to_id: 3, link_role: "placed" },
      { id: 2, story_id: 1, from_kind: "entity", from_id: 3, to_kind: "chapter", to_id: 103, link_role: "timeline" },
      { id: 3, story_id: 1, from_kind: "entity", from_id: 4, to_kind: "entity", to_id: 5, link_role: "pin_of" },
      { id: 4, story_id: 1, from_kind: "entity", from_id: 5, to_kind: "entity", to_id: 6, link_role: "placed" },
    ];

    // Explicit reveal_chapter gating
    expect(isMarkerRevealedAtChapter(pinReveal, 2, 4, orderByChapterId, links, entitiesById)).toBe(false);
    expect(isMarkerRevealedAtChapter(pinReveal, 3, 4, orderByChapterId, links, entitiesById)).toBe(true);

    // marker -> timeline_event -> chapter gating
    expect(isMarkerRevealedAtChapter(pinEventCh, 2, 4, orderByChapterId, links, entitiesById)).toBe(false);
    expect(isMarkerRevealedAtChapter(pinEventCh, 3, 4, orderByChapterId, links, entitiesById)).toBe(true);

    // marker -> location -> timeline_event.axis_start gating (Ch.2/4 = T50 < 55; Ch.3/4 = T75 >= 55)
    expect(isMarkerRevealedAtChapter(pinEventAxis, 2, 4, orderByChapterId, links, entitiesById)).toBe(false);
    expect(isMarkerRevealedAtChapter(pinEventAxis, 3, 4, orderByChapterId, links, entitiesById)).toBe(true);
  });

  it("unifies travel speeds across atlasMeasure & atlasTravel with polyline terrain & FTL support", () => {
    const flatEst = travelEstimates(580);
    expect(flatEst.horseDays).toBe(Math.round((580 / TRAVEL_SPEED_KM_PER_DAY.horse) * 10) / 10);
    expect(flatEst.footDays).toBe(Math.round((580 / TRAVEL_SPEED_KM_PER_DAY.foot) * 10) / 10);

    const sim = simulateWorld("travel-terrain-seed", "single", 160, 100, 960, 600);
    const poly: [number, number][] = [[20, 40], [50, 50], [80, 40]];
    const horse = calculatePolylineTerrainTravel(poly, 1000, "horse", sim);
    const ftl = calculatePolylineTerrainTravel(poly, 1000, "ftl", sim);
    const summary = routeTravelSummary(poly, 1000, sim);

    expect(horse.terrainSampled).toBe(true);
    expect(summary.distanceKm).toBe(horse.distanceKm);
    expect(summary.horseDays).toBe(Math.max(0.1, Math.round(horse.totalDays * 10) / 10));
    expect(ftl.days).toBe(0);
    expect(ftl.warning).toBe("");
  });

  it("inherits parent world geo context into child attrs, citySim, and environmentSim", () => {
    const sim = simulateWorld("geo-inherit-seed", "continents", 160, 100, 960, 600, "arid", "balanced");
    // Locate a coastal cell on the parent world
    let coastPct: [number, number] = [50, 50];
    outer: for (let j = 8; j < sim.rows - 8; j++) {
      for (let i = 8; i < sim.cols - 8; i++) {
        const k = j * sim.cols + i;
        if (sim.heights[k] >= 0 && sim.heights[k - 1] < 0) {
          coastPct = [(i / (sim.cols - 1)) * 100, (j / (sim.rows - 1)) * 100];
          break outer;
        }
      }
    }
    const parentMap = mkEntity(77, "map", "Aethel", { preset: "world", map_setting: "historical", climate: "arid", sea_level: "balanced" });
    const childAttrs = sampleParentGeoAttrs(parentMap, coastPct[0], coastPct[1], sim);
    expect(childAttrs.parent_geo_id).toBe("77");
    expect(childAttrs.map_setting).toBe("historical");
    expect(childAttrs.climate).toBe("arid");
    expect(childAttrs.sea_level).toBe("balanced");
    expect(childAttrs.parent_coast).toBe("1");
    expect(childAttrs.parent_biome).toBeTruthy();

    const parsed = parseParentGeoContext(childAttrs)!;
    expect(parsed.hasCoast).toBe(true);
    expect(suggestChildStyle("city", parsed)).toBe("coastal_bay");
    expect(suggestChildStyle("dungeon", parsed)).toBe("coastline");

    // City sim inherits coastline & docks even when style is walled_radial
    const coastalCity = simulateCity("geo-city", "walled_radial", false, childAttrs);
    expect(coastalCity.parentGeo?.hasCoast).toBe(true);
    expect(coastalCity.roles.some((r) => r === "water")).toBe(true);
    expect(coastalCity.roles.some((r) => r === "docks")).toBe(true);

    // Environment sim inherits river & coastline width from parent geo
    const riverEnv = simulateEnvironment("geo-env", "mountain_pass", "fantasy", true, {
      parent_geo_id: "77",
      parent_river: "1",
      parent_coast: "0",
      parent_elev: "0.78",
      climate: "temperate",
    });
    expect(riverEnv.parentGeo?.hasRiver).toBe(true);
    expect(riverEnv.riverPoints.length).toBeGreaterThan(2);
  });
});
