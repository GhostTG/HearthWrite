import { describe, expect, it } from "vitest";
import { auditStoryBible, buildRelationshipGraph } from "./bibleGraph";
import type { EntityRow, StoryLink } from "../types";

const entities: EntityRow[] = [
  { id: 1, entity_type: "character", name: "Mara", summary: "Keeper of the northern gate", body: "", attrs: {} },
  { id: 2, entity_type: "character", name: "Kael", summary: "", body: "", attrs: {} },
  { id: 3, entity_type: "plot_thread", name: "The Iron Seal", summary: "Who broke the seal", body: "", attrs: {} },
];

const links: StoryLink[] = [
  { id: 10, from_kind: "entity", from_id: 1, to_kind: "entity", to_id: 2, link_role: "sibling" },
  { id: 11, from_kind: "chapter", from_id: 50, to_kind: "entity", to_id: 1, link_role: "appears" },
];

describe("bibleGraph", () => {
  it("builds relationship edges while excluding system roles", () => {
    const graph = buildRelationshipGraph(entities, links);
    expect(graph.nodes).toHaveLength(3);
    expect(graph.edges).toEqual([{ id: 10, from: 1, to: 2, role: "sibling" }]);
  });

  it("audits orphans, missing summaries, and unanchored plot threads", () => {
    const findings = auditStoryBible(entities, links);
    expect(findings.map((f) => f.id)).toEqual(["summary:2", "orphan:3", "thread:3"]);
  });
});
