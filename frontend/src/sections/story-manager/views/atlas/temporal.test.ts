import { describe, expect, it } from "vitest";
import type { EntityRow, StoryLink } from "../../types";
import { timelineEvents } from "../storyMapMarkers";
import { characterTrail, onionSkin, readKeyframes, resolveMarkerAtTime, type Keyframe } from "./temporal";

function row(id: number, attrs: EntityRow["attrs"], entity_type: EntityRow["entity_type"] = "map_marker"): EntityRow {
  return {
    id, attrs, entity_type, story_id: 1, parent_id: 2, name: `Record ${id}`, summary: "", body: "",
    media_id: 0, status: "", sort_order: 0, created_at: "", updated_at: "",
  };
}

function frames(...entries: Keyframe[]) {
  return JSON.stringify(entries);
}

function link(from_id: number, to_id: number): StoryLink {
  return { id: from_id * 100 + to_id, story_id: 1, from_kind: "entity", to_kind: "entity", from_id, to_id, link_role: "related" };
}

describe("Temporal Atlas", () => {
  it("resolves inclusive lifespans, sparse state and pin interpolation", () => {
    const pin = row(1, {
      x: "20", y: "30", label: "Harbour", lifespan_start: "5", lifespan_end: "80",
      keyframes: frames({ t: 70, hidden: false }, { t: 10, x: 30, swatch: "gold" }, { t: 30, x: 70, label: "Port" }, { t: 50, hidden: true }),
    });
    expect(resolveMarkerAtTime(pin, 4).visible).toBe(false);
    expect(resolveMarkerAtTime(pin, 5)).toMatchObject({ visible: true, x: 20, label: "Harbour" });
    expect(resolveMarkerAtTime(pin, 20)).toMatchObject({ x: 50, y: 30, swatch: "gold", label: "Harbour" });
    expect(resolveMarkerAtTime(pin, 20, false).x).toBe(30);
    expect(resolveMarkerAtTime(pin, 30).label).toBe("Port");
    expect(resolveMarkerAtTime(pin, 50).visible).toBe(false);
    expect(resolveMarkerAtTime(pin, 80).visible).toBe(true);
    expect(resolveMarkerAtTime(pin, 81).visible).toBe(false);
  });

  it("moves a region as a unit and compares saved states independently of drafts", () => {
    const region = row(3, {
      kind: "region", x: "20", y: "20", points: "[[10,10],[30,10],[20,30]]",
      keyframes: frames({ t: 10, x: 20 }, { t: 30, x: 50 }),
    });
    const draft = { t: 20, x: 30, y: 40 };
    expect(resolveMarkerAtTime(region, 20, true, draft).points).toEqual([[20, 30], [40, 30], [30, 50]]);
    expect(onionSkin([region], 20)[0].point.x).toBe(20);
    expect(onionSkin([region], 30)[0].point.points).toEqual([[40, 10], [60, 10], [50, 30]]);
  });

  it("orders stops and resolves each location at the event time, not the playhead", () => {
    const pins = [
      { row: row(11, { x: "10", keyframes: frames({ t: 20, x: 30 }, { t: 60, x: 90 }) }), locationId: 21 },
      { row: row(12, { x: "80", lifespan_end: "50" }), locationId: 22 },
    ];
    const events = timelineEvents([
      row(31, { axis_start: "40" }, "timeline_event"),
      row(32, { axis_start: "20" }, "timeline_event"),
      row(33, { axis_start: "60" }, "timeline_event"),
      row(34, { axis_start: "25" }, "timeline_event"),
    ]);
    const links = [link(1, 31), link(31, 22), link(32, 1), link(32, 21), link(1, 33), link(33, 22), link(34, 21)];
    expect(characterTrail(1, pins, events, links, 35).map(({ t, x }) => [t, x])).toEqual([[20, 30]]);
    expect(characterTrail(1, pins, events, links, 80).map(({ t, x }) => [t, x])).toEqual([[20, 30], [40, 80]]);
  });

  it("does not treat malformed frames as time zero or accept more than 24 entries", () => {
    expect(readKeyframes('[{"t":"0","hidden":true},{"t":0,"hidden":false}]')).toEqual([{ t: 0, hidden: false }]);
    expect(readKeyframes(frames(...Array.from({ length: 25 }, (_, t) => ({ t })))).map(({ t }) => t))
      .toEqual(Array.from({ length: 24 }, (_, t) => t));
  });

  it("persists and smoothly morphs keyframed region border polygons across chapters", () => {
    const startPoly: [number, number][] = [[10, 10], [30, 10], [30, 30], [10, 30]];
    const endPoly: [number, number][] = [[20, 10], [50, 10], [50, 40], [20, 40]];
    const region = row(9, {
      kind: "region",
      x: "20",
      y: "20",
      points: JSON.stringify(startPoly),
      keyframes: frames(
        { t: 10, x: 20, y: 20, points: startPoly },
        { t: 30, x: 35, y: 25, points: endPoly },
      ),
    });

    const mid = resolveMarkerAtTime(region, 20, true);
    expect(mid.points).toEqual([[15, 10], [40, 10], [40, 35], [15, 35]]);
    expect(resolveMarkerAtTime(region, 20, false).points).toEqual(startPoly);
    expect(resolveMarkerAtTime(region, 30, true).points).toEqual(endPoly);

    // Morphs cleanly even when vertex counts differ between keyframes
    const tri: [number, number][] = [[10, 10], [40, 10], [25, 40]];
    const quad: [number, number][] = [[20, 20], [60, 20], [60, 60], [20, 60]];
    const morphing = row(10, {
      kind: "region",
      x: "25",
      y: "20",
      points: JSON.stringify(tri),
      keyframes: frames(
        { t: 0, points: tri },
        { t: 40, points: quad },
      ),
    });
    const half = resolveMarkerAtTime(morphing, 20, true);
    expect(half.points).toHaveLength(4);
    expect(half.points[0][0]).toBeGreaterThan(10);
    expect(half.points[0][0]).toBeLessThan(20);

    // Draft vertex edits override resolved polygon at the active playhead
    const draftPoly: [number, number][] = [[12, 12], [44, 12], [28, 46]];
    expect(resolveMarkerAtTime(morphing, 20, true, { t: 20, points: draftPoly }).points).toEqual(draftPoly);
  });
});
