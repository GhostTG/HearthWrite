import type { EntityRow } from "../types";

/** Story Map marker shapes and save attrs, kept apart from the view so the shell can load StoryMapView on demand. */

export type MarkerKind = "point" | "span";

export type MarkerDraft = {
  id?: number;
  name: string;
  summary: string;
  kind: MarkerKind;
  axis_start: number;
  axis_end: number;
  label: string;
  label_end: string;
  track: number;
  /** -1 = above axis, 1 = below. Persisted as attrs.side. */
  side: -1 | 1;
  color: string;
  sort_order: number;
  updated_at?: string;
  attrs?: Record<string, string>;
  body?: string;
};

export type LinkTarget = { kind: "note" | "chapter" | "entity"; id: number; title: string; label: string };

export type AxisTick = { axis: number; label: string };

export function roundAxis(value: number) {
  return Math.round(value * 10) / 10;
}

function clampAxis(value: number, min: number, max: number) {
  return Math.min(max, Math.max(min, value));
}

function plainText(value: string) {
  return value.replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
}

/** One marker draft from a timeline entity. Index and total only fill a missing axis. */
export function markerFromEntity(
  entity: { id?: number; name: string; summary?: string; body?: string; sort_order?: number; updated_at?: string; attrs?: Record<string, string> },
  index = 0,
  total = 1,
): MarkerDraft {
  const attrs = entity.attrs || {};
  const kind: MarkerKind = attrs.kind === "span" ? "span" : "point";
  const parsedStart = Number.parseFloat(attrs.axis_start || "");
  const parsedEnd = Number.parseFloat(attrs.axis_end || "");
  const fallback = total <= 1 ? 20 : roundAxis((index / Math.max(total - 1, 1)) * 80 + 10);
  const axis_start = Number.isFinite(parsedStart) ? clampAxis(parsedStart, 0, kind === "span" ? 99 : 100) : fallback;
  const axis_end = kind === "span"
    ? Number.isFinite(parsedEnd)
      ? clampAxis(parsedEnd, axis_start + 1, 100)
      : clampAxis(axis_start + 12, axis_start + 1, 100)
    : axis_start;
  const sideRaw = String(attrs.side || "").toLowerCase();
  const side: -1 | 1 = sideRaw === "below" || sideRaw === "1" || sideRaw === "under" ? 1 : -1;
  return {
    id: entity.id,
    name: entity.name,
    summary: entity.summary || plainText(entity.body || ""),
    kind,
    axis_start,
    axis_end,
    label: attrs.label || attrs.when || "",
    label_end: attrs.label_end || "",
    track: Number.parseInt(attrs.track || "0", 10) || 0,
    side,
    color: attrs.color || "",
    sort_order: entity.sort_order || 0,
    updated_at: entity.updated_at,
    attrs,
    body: entity.body,
  };
}

export function timelineEvents(entities: EntityRow[]) {
  const rows = entities.filter((row) => row.entity_type === "timeline_event" && row.attrs.kind !== "axis_scale")
    .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name));
  return rows.map((row, index) => ({ ...markerFromEntity(row, index, rows.length), id: row.id }));
}

export function markerAttrs(marker: MarkerDraft): Record<string, string> {
  const attrs: Record<string, string> = {
    ...(marker.attrs || {}),
    kind: marker.kind,
    axis_start: String(roundAxis(marker.axis_start)),
    axis_end: String(roundAxis(marker.kind === "span" ? marker.axis_end : marker.axis_start)),
    label: marker.label,
    label_end: marker.label_end,
    track: String(marker.track || 0),
    side: marker.side === 1 ? "below" : "above",
  };
  if (marker.color) attrs.color = marker.color;
  if (marker.label && !attrs.when) attrs.when = marker.label;
  return attrs;
}
