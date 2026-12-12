import type { DeskSwatch } from "../../../shared/h3/desk-swatches";
import { DESK_SWATCHES } from "../../../shared/h3/desk-swatches";
import type { EntityRow } from "../types";

export type MapPoint = [number, number];

export type SketchLabel = { type: "label"; x: number; y: number; text: string; swatch: DeskSwatch };
export type SketchPath = { type: "polygon" | "line"; points: MapPoint[]; swatch: DeskSwatch };
export type SketchShape = SketchLabel | SketchPath;

export type MapMarkerKind = "pin" | "region" | "route";
export const MARKER_NAMES = { pin: "Pin", region: "Region", route: "Route" };

const SWATCH_IDS = new Set<string>(DESK_SWATCHES.map((swatch) => swatch.id));

export function roundCoord(value: number) {
  return Math.round(Math.min(100, Math.max(0, value)) * 10) / 10;
}

export function swatchOf(value: string | undefined): DeskSwatch {
  return value && SWATCH_IDS.has(value) ? value as DeskSwatch : "accent";
}

export function parsePoints(raw: string | undefined): MapPoint[] {
  if (!raw) return [];
  try {
    const decoded = JSON.parse(raw) as unknown;
    if (!Array.isArray(decoded)) return [];
    const points: MapPoint[] = [];
    for (const point of decoded) {
      if (points.length >= 200) break;
      if (!Array.isArray(point) || point.length < 2) continue;
      const x = Number(point[0]);
      const y = Number(point[1]);
      if (!Number.isFinite(x) || !Number.isFinite(y)) continue;
      points.push([roundCoord(x), roundCoord(y)]);
    }
    return points;
  } catch {
    return [];
  }
}

export function parseSketch(raw: string | undefined): SketchShape[] {
  if (!raw) return [];
  try {
    const decoded = JSON.parse(raw) as unknown;
    if (!Array.isArray(decoded)) return [];
    const shapes: SketchShape[] = [];
    for (const shape of decoded) {
      if (shapes.length >= 40 || !shape || typeof shape !== "object") continue;
      const row = shape as { type?: string; x?: number; y?: number; text?: string; swatch?: string; points?: unknown };
      const swatch = swatchOf(row.swatch);
      if (row.type === "label") {
        const text = String(row.text || "").trim();
        if (!text) continue;
        shapes.push({ type: "label", x: roundCoord(Number(row.x) || 0), y: roundCoord(Number(row.y) || 0), text, swatch });
      } else if (row.type === "polygon" || row.type === "line") {
        const points = parsePoints(JSON.stringify(row.points || []));
        if (points.length) shapes.push({ type: row.type, points, swatch });
      }
    }
    return shapes;
  } catch {
    return [];
  }
}

export function mapMarkerAttrs(marker: {
  kind: MapMarkerKind;
  x: number;
  y: number;
  points?: MapPoint[];
  swatch?: string;
  label?: string;
  onTimeline?: boolean;
  attrs?: Record<string, string>;
}): Record<string, string> {
  const attrs: Record<string, string> = {
    ...(marker.attrs || {}),
    kind: marker.kind,
    x: String(roundCoord(marker.x)),
    y: String(roundCoord(marker.y)),
    swatch: swatchOf(marker.swatch),
    label: marker.label || "",
    on_timeline: marker.onTimeline === false ? "0" : "1",
  };
  if (marker.kind !== "pin") attrs.points = JSON.stringify(marker.points || []);
  return attrs;
}

export function markerPoint(row: EntityRow) {
  const kind: MapMarkerKind = row.attrs.kind === "region" || row.attrs.kind === "route" ? row.attrs.kind : "pin";
  return {
    x: roundCoord(Number.parseFloat(row.attrs.x || "50") || 0),
    y: roundCoord(Number.parseFloat(row.attrs.y || "50") || 0),
    kind,
    points: parsePoints(row.attrs.points),
    swatch: swatchOf(row.attrs.swatch),
    onTimeline: row.attrs.on_timeline !== "0",
  };
}

export function shiftPoints(points: MapPoint[], dx: number, dy: number): MapPoint[] {
  return points.map(([x, y]) => [roundCoord(x + dx), roundCoord(y + dy)]);
}

export function simplifyFreehand(points: MapPoint[], tolerance = .4): MapPoint[] {
  if (points.length < 4) return points;
  const first = points[0];
  const last = points[points.length - 1];
  const dx = last[0] - first[0], dy = last[1] - first[1];
  const length = dx * dx + dy * dy;
  let split = 0, max = tolerance * tolerance;
  for (let i = 1; i < points.length - 1; i++) {
    const x = points[i][0] - first[0], y = points[i][1] - first[1];
    const t = length ? Math.max(0, Math.min(1, (x * dx + y * dy) / length)) : 0;
    const distance = (x - dx * t) ** 2 + (y - dy * t) ** 2;
    if (distance > max) { max = distance; split = i; }
  }
  if (!split) return [first, last];
  return [...simplifyFreehand(points.slice(0, split + 1), tolerance).slice(0, -1), ...simplifyFreehand(points.slice(split), tolerance)];
}
