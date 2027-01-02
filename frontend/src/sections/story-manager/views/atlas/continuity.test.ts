import { describe, expect, it } from "vitest";
import type { EntityRow, StoryLink } from "../../types";
import { checkContinuity } from "./continuity";

function row(id: number, entity_type: string, attrs: EntityRow["attrs"] = {}, parent_id = 0): EntityRow {
  return { id, entity_type, attrs, parent_id, name: `${entity_type} ${id}`, story_id: 1,
    summary: "", body: "", media_id: 0, status: "", sort_order: 0, created_at: "", updated_at: "" };
}

const event = (id: number, start: number, end?: number) => row(id, "timeline_event", end === undefined
  ? { axis_start: String(start) }
  : { kind: "span", axis_start: String(start), axis_end: String(end) });
const link = (from_id: number, to_id: number, link_role: string): StoryLink => ({
  id: 1, story_id: 1, from_kind: "entity", from_id, to_kind: "entity", to_id, link_role,
});

describe("checkContinuity", () => {
  it("flags a shared character at distinct places during an inclusive overlap, once per pair", () => {
    const entities = [event(1, 10, 20), event(2, 20), event(3, 21), row(4, "character"),
      row(5, "location"), row(6, "location"), row(7, "map"), row(8, "map_marker", {}, 7)];
    const links = [link(1, 4, "timeline"), link(4, 2, "appears"), link(3, 4, "timeline"),
      link(1, 5, "placed"), link(2, 6, "placed"), link(3, 6, "placed"), link(8, 5, "pin_of"), link(1, 8, "placed")];
    const findings = checkContinuity(entities, links);
    expect(findings.filter(({ kind }) => kind === "ubiquity")).toEqual([
      expect.objectContaining({ severity: "warn", entityId: 2, t: 20, detail: expect.stringContaining("character 4") }),
    ]);
    expect(checkContinuity([...entities].reverse(), [...links].reverse())).toEqual(findings);
    expect(checkContinuity(entities, links.map((item) => item.link_role === "placed" && item.to_id === 6
      ? { ...item, to_id: 8 } : item)).filter(({ kind }) => kind === "ubiquity")).toEqual([]);
  });

  it("jumps to the marker when the event starts outside its inclusive lifespan", () => {
    const entities = [event(1, 0, 30), event(2, 10), event(3, 25), event(4, 26),
      row(5, "location"), row(6, "map"), row(7, "map_marker", { lifespan_start: "10", lifespan_end: "25" }, 6),
      row(8, "map_marker", { lifespan_end: "40", keyframes: '[{"t":0,"hidden":true}]' }, 6)];
    const links = [link(7, 5, "pin_of"), link(8, 5, "pin_of"),
      link(1, 5, "placed"), link(2, 5, "placed"), link(3, 7, "placed"), link(4, 7, "placed")];
    expect(checkContinuity(entities, links)).toEqual([
      expect.objectContaining({ kind: "lifespan", severity: "warn", entityId: 7, t: 0 }),
      expect.objectContaining({ kind: "lifespan", severity: "warn", entityId: 7, t: 26 }),
    ]);
  });

  it.each(["triggers", "follows", "flow", "timeline_flow"])("uses the causal direction of %s", (role) => {
    const entities = [event(1, 60), event(2, 20), event(3, 60), row(4, "timeline_event", { kind: "axis_scale", axis_start: "0" })];
    const causal = (cause: number, effect: number) => role === "follows" ? link(effect, cause, role) : link(cause, effect, role);
    expect(checkContinuity(entities, [causal(1, 2), causal(2, 1), causal(1, 3), causal(1, 4), link(3, 2, "related")])).toEqual([
      expect.objectContaining({ kind: "causality", severity: "warn", entityId: 2, t: 20 }),
    ]);
  });

  it("flags explicit placements without a pin on any map, including nested maps", () => {
    const entities = [event(1, 42), row(2, "location"), row(3, "map"), row(4, "map", {}, 3),
      row(5, "map_marker", { kind: "region" }, 3), row(6, "map_marker", {}, 4), row(7, "map_marker")];
    const links = [link(1, 2, "placed"), link(5, 2, "pin_of"), link(7, 2, "pin_of")];
    expect(checkContinuity(entities, links)).toEqual([
      expect.objectContaining({ kind: "unpinned", severity: "info", entityId: 1, t: 42 }),
    ]);
    expect(checkContinuity(entities, [...links, link(6, 2, "pin_of")])).toEqual([]);
    expect(checkContinuity(entities, [link(1, 2, "timeline")])).toEqual([]);
  });

  it("flags physically impossible travel time between sequential character events and clears plausible or FTL trips", () => {
    const worldMap = row(10, "map", { preset: "world", scale_km: "2000", map_setting: "fantasy" });
    const pinWest = row(11, "map_marker", { kind: "pin", x: "10", y: "50" }, 10);
    const pinEast = row(12, "map_marker", { kind: "pin", x: "90", y: "50" }, 10);
    const locWest = row(13, "location");
    const locEast = row(14, "location");
    const hero = row(15, "character");
    const ev1 = event(16, 10);
    const ev2 = event(17, 12); // 2 ticks (~2 days) for 1600 km (>27d by horse)
    const links = [
      link(11, 13, "pin_of"),
      link(12, 14, "pin_of"),
      link(16, 13, "placed"),
      link(17, 14, "placed"),
      link(16, 15, "appears"),
      link(17, 15, "appears"),
    ];

    const findings = checkContinuity([worldMap, pinWest, pinEast, locWest, locEast, hero, ev1, ev2], links);
    expect(findings.filter(({ kind }) => kind === "travel")).toEqual([
      expect.objectContaining({
        kind: "travel",
        severity: "warn",
        entityId: 17,
        t: 12,
        detail: expect.stringContaining("1,600 km"),
      }),
    ]);

    // Giving enough timeline days (40 ticks = 40 days for 1600 km at 58 km/d = 27.6d) clears the warning
    const ev2Later = event(17, 50);
    expect(
      checkContinuity([worldMap, pinWest, pinEast, locWest, locEast, hero, ev1, ev2Later], links)
        .filter(({ kind }) => kind === "travel"),
    ).toEqual([]);

    // Explicit Day N labels override tick spacing
    const evDay1 = row(16, "timeline_event", { axis_start: "10", when: "Day 1" });
    const evDay2 = row(17, "timeline_event", { axis_start: "60", when: "Day 2" });
    expect(
      checkContinuity([worldMap, pinWest, pinEast, locWest, locEast, hero, evDay1, evDay2], links)
        .filter(({ kind }) => kind === "travel"),
    ).toHaveLength(1);

    // Sci-fi / orbital maps permit FTL jumps across the same distance without false positives
    const scifiMap = row(10, "map", { preset: "orbital", scale_km: "2000", map_setting: "scifi" });
    expect(
      checkContinuity([scifiMap, pinWest, pinEast, locWest, locEast, hero, ev1, ev2], links)
        .filter(({ kind }) => kind === "travel"),
    ).toEqual([]);
  });
});
