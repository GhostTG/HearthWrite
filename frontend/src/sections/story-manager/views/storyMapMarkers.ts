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
