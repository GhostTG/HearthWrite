import { describe, expect, it } from "vitest";
import { computePacingSummary } from "./pacingMetrics";
import type { ChapterRow, EntityRow, StoryLink, StoryTree } from "../types";

const chapters: ChapterRow[] = [
  { id: 1, title: "Ash on the stones", status: "publish", word_count: 2400 },
  { id: 2, title: "The iron bell", status: "draft", word_count: 1600 },
  { id: 3, title: "North road", status: "draft", word_count: 2000 },
];

const tree: StoryTree = {
  volumes: [
    {
      id: 10,
      title: "Volume I",
      arcs: [{ id: 20, title: "The Gate", chapters: [chapters[0], chapters[1]] }],
      volume_only: [],
    },
  ],
  ungrouped: [chapters[2]],
};

const entities: EntityRow[] = [
  { id: 100, entity_type: "character", name: "Mara", summary: "", body: "", attrs: {} },
  { id: 101, entity_type: "character", name: "Kael", summary: "", body: "", attrs: {} },
  { id: 200, entity_type: "timeline_event", name: "Door forced", summary: "", body: "", attrs: {} },
];

const links: StoryLink[] = [
  { id: 1, from_kind: "chapter", from_id: 1, to_kind: "entity", to_id: 100, link_role: "appears" },
  { id: 2, from_kind: "chapter", from_id: 1, to_kind: "entity", to_id: 200, link_role: "timeline" },
];

describe("computePacingSummary", () => {
  it("computes word stats, POV shares, stage counts, and section labels", () => {
    const summary = computePacingSummary(
      chapters,
      tree,
      { 2: { stage: "revising", pov_id: 100 }, 3: { stage: "outline", pov_id: 101 } },
      entities,
      links,
    );
    expect(summary.totalChapters).toBe(3);
    expect(summary.totalWords).toBe(6000);
    expect(summary.avgWords).toBe(2000);
    expect(summary.minWords).toBe(1600);
    expect(summary.maxWords).toBe(2400);
    expect(summary.stageCounts).toEqual({ published: 1, revising: 1, outline: 1 });
    expect(summary.rows[0].sectionLabel).toBe("Volume I › The Gate");
    expect(summary.rows[0].entityLinks).toBe(1);
    expect(summary.rows[0].eventLinks).toBe(1);
    expect(summary.rows[0].events.map((e) => e.name)).toEqual(["Door forced"]);
    expect(summary.rows[0].tags.map((t) => t.name)).toEqual(["Mara"]);
    expect(summary.rows[2].sectionLabel).toBe("Ungrouped");
    expect(summary.povShares.map((s) => `${s.name}:${s.chapters}`)).toEqual(["Kael:1", "Mara:1", "Unassigned:1"]);
  });
});
