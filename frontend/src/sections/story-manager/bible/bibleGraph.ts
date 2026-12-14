import type { EntityRow, StoryLink } from "../types";

export const BIBLE_ENTITY_TYPES = new Set(["character", "location", "plot_thread", "world_entry"]);
export const SYSTEM_LINK_ROLES = new Set([
  "related", "appears", "timeline", "timeline_flow", "flow", "plot", "chapter_note", "drafted", "pin_of", "placed",
]);

export type GraphNode = {
  entity: EntityRow;
  x: number;
  y: number;
  degree: number;
};

export type GraphEdge = {
  id: number;
  from: number;
  to: number;
  role: string;
};

export type BibleAuditFinding = {
  id: string;
  kind: "orphan" | "summary" | "thread";
  entity: EntityRow;
  detail: string;
};

export function buildRelationshipGraph(
  entities: EntityRow[],
  links: StoryLink[],
  typeFilter = "all",
): { nodes: GraphNode[]; edges: GraphEdge[] } {
  const pool = entities.filter(
    (e) => e.attrs?.kind !== "axis_scale"
      && BIBLE_ENTITY_TYPES.has(e.entity_type)
      && (typeFilter === "all" || e.entity_type === typeFilter),
  );
  const byId = new Map(pool.map((e) => [e.id, e]));

  const edges: GraphEdge[] = [];
  const degree = new Map<number, number>();
  for (const link of links) {
    if (link.from_kind !== "entity" || link.to_kind !== "entity") continue;
    if (!link.link_role || SYSTEM_LINK_ROLES.has(link.link_role)) continue;
    if (!byId.has(link.from_id) || !byId.has(link.to_id) || link.from_id === link.to_id) continue;
    edges.push({ id: link.id, from: link.from_id, to: link.to_id, role: link.link_role });
    degree.set(link.from_id, (degree.get(link.from_id) ?? 0) + 1);
    degree.set(link.to_id, (degree.get(link.to_id) ?? 0) + 1);
  }

  // Place higher-degree nodes first on a balanced ellipse inside 720x460 viewBox
  const sorted = [...pool].sort((a, b) => (degree.get(b.id) ?? 0) - (degree.get(a.id) ?? 0) || a.name.localeCompare(b.name));
  const cx = 360;
  const cy = 230;
  const rx = sorted.length > 10 ? 275 : 230;
  const ry = sorted.length > 10 ? 175 : 155;

  const nodes: GraphNode[] = sorted.map((entity, idx) => {
    const angle = (idx / Math.max(sorted.length, 1)) * Math.PI * 2 - Math.PI / 2;
    const ring = sorted.length > 14 && idx % 2 === 1 ? 0.64 : 1;
    return {
      entity,
      x: Math.round(cx + Math.cos(angle) * rx * ring),
      y: Math.round(cy + Math.sin(angle) * ry * ring),
      degree: degree.get(entity.id) ?? 0,
    };
  });

  return { nodes, edges };
}

export function auditStoryBible(entities: EntityRow[], links: StoryLink[]): BibleAuditFinding[] {
  const pool = entities.filter((e) => e.attrs?.kind !== "axis_scale" && BIBLE_ENTITY_TYPES.has(e.entity_type));
  const linkedEntities = new Set<number>();
  const threadHasAnchor = new Set<number>();

  for (const link of links) {
    if (link.from_kind === "entity") linkedEntities.add(link.from_id);
    if (link.to_kind === "entity") linkedEntities.add(link.to_id);
    if (link.from_kind === "entity" && (link.to_kind === "chapter" || link.link_role === "timeline")) {
      threadHasAnchor.add(link.from_id);
    }
    if (link.to_kind === "entity" && (link.from_kind === "chapter" || link.link_role === "timeline")) {
      threadHasAnchor.add(link.to_id);
    }
  }

  const findings: BibleAuditFinding[] = [];
  for (const entity of pool) {
    if (!linkedEntities.has(entity.id)) {
      findings.push({
        id: `orphan:${entity.id}`,
        kind: "orphan",
        entity,
        detail: "Not linked to any chapter, event, or other entry.",
      });
    }
    if (!entity.summary?.trim()) {
      findings.push({
        id: `summary:${entity.id}`,
        kind: "summary",
        entity,
        detail: "Missing a one-line summary.",
      });
    }
    if (entity.entity_type === "plot_thread" && !threadHasAnchor.has(entity.id)) {
      findings.push({
        id: `thread:${entity.id}`,
        kind: "thread",
        entity,
        detail: "Plot thread is not anchored to any chapter.",
      });
    }
  }
  return findings;
}
