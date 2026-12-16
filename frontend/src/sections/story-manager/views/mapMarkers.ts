import type { DeskSwatch } from "../../../shared/h3/desk-swatches";
import { DESK_SWATCHES } from "../../../shared/h3/desk-swatches";
import type { EntityRow } from "../types";

export type MapPoint = [number, number];

export type SketchLabel = { type: "label"; x: number; y: number; text: string; swatch: DeskSwatch };
export type SketchPath = { type: "polygon" | "line"; points: MapPoint[]; swatch: DeskSwatch };
export type SketchShape = SketchLabel | SketchPath;

export type MapMarkerKind = "pin" | "region" | "route" | "label";
export const MARKER_NAMES: Record<MapMarkerKind, string> = { pin: "Pin", region: "Region", route: "Route", label: "Label" };

export const PIN_ICONS = [
  { id: "city", label: "City" },
  { id: "keep", label: "Keep" },
  { id: "port", label: "Port" },
  { id: "ruin", label: "Ruin" },
  { id: "camp", label: "Camp" },
  { id: "peak", label: "Peak" },
  { id: "shrine", label: "Shrine" },
  { id: "hazard", label: "Hazard" },
] as const;
export type PinIcon = typeof PIN_ICONS[number]["id"];

export const ROUTE_LINE_STYLES = [
  { id: "solid", label: "Solid" },
  { id: "dashed", label: "Dashed" },
  { id: "dotted", label: "Dotted" },
] as const;
export type RouteLineStyle = typeof ROUTE_LINE_STYLES[number]["id"];

export const LABEL_FONT_SIZES = [
  { id: "sm", label: "S" },
  { id: "md", label: "M" },
  { id: "lg", label: "L" },
] as const;
export type LabelFontSize = typeof LABEL_FONT_SIZES[number]["id"];

export const LABEL_FONT_STYLES = [
  { id: "serif", label: "Serif" },
  { id: "italic", label: "Italic" },
  { id: "caps", label: "Caps" },
] as const;
export type LabelFontStyle = typeof LABEL_FONT_STYLES[number]["id"];

export function pinIconOf(raw: string | undefined): PinIcon {
  return PIN_ICONS.find(({ id }) => id === raw)?.id ?? "city";
}

export function routeLineStyleOf(attrs: Record<string, string> | undefined): RouteLineStyle {
  const raw = attrs?.line_style || attrs?.style;
  return raw === "dashed" || raw === "dotted" ? raw : "solid";
}

export function routeCurvedOf(attrs: Record<string, string> | undefined): boolean {
  return attrs?.curve !== "0";
}

export function labelFontSizeOf(raw: string | undefined): LabelFontSize {
  return raw === "sm" || raw === "lg" ? raw : "md";
}

export function labelFontStyleOf(raw: string | undefined): LabelFontStyle {
  return raw === "italic" || raw === "caps" ? raw : "serif";
}

export function labelRotationOf(raw: string | undefined): number {
  const n = Number.parseFloat(raw || "0");
  if (!Number.isFinite(n)) return 0;
  return Math.round(Math.max(-45, Math.min(45, n)));
}

export function labelCurveOf(raw: string | undefined): number {
  const n = Number.parseFloat(raw || "0");
  if (!Number.isFinite(n)) return 0;
  return Math.max(-1, Math.min(1, Math.round(n * 100) / 100));
}

export function straightRoutePath(points: MapPoint[]): string {
  if (points.length < 2) return "";
  return `M ${points.map((p) => `${p[0]} ${p[1]}`).join(" L ")}`;
}

/**
 * Converts waypoints into a smooth Catmull-Rom cubic Bezier SVG path that passes
 * directly through every author-placed vertex.
 */
export function smoothRoutePath(points: MapPoint[]): string {
  if (points.length < 2) return "";
  if (points.length === 2) return straightRoutePath(points);
  const fmt = (n: number) => Math.round(n * 100) / 100;
  let d = `M ${fmt(points[0][0])} ${fmt(points[0][1])}`;
  for (let i = 0; i < points.length - 1; i++) {
    const p0 = points[Math.max(0, i - 1)];
    const p1 = points[i];
    const p2 = points[i + 1];
    const p3 = points[Math.min(points.length - 1, i + 2)];
    const cp1x = p1[0] + (p2[0] - p0[0]) / 6;
    const cp1y = p1[1] + (p2[1] - p0[1]) / 6;
    const cp2x = p2[0] - (p3[0] - p1[0]) / 6;
    const cp2y = p2[1] - (p3[1] - p1[1]) / 6;
    d += ` C ${fmt(cp1x)} ${fmt(cp1y)}, ${fmt(cp2x)} ${fmt(cp2y)}, ${fmt(p2[0])} ${fmt(p2[1])}`;
  }
  return d;
}

/**
 * Computes the midpoint at 50% of the route's visual arc length (accounting for 8:5 stage aspect).
 */
export function routeMidpoint(points: MapPoint[]): MapPoint {
  if (points.length === 0) return [50, 50];
  if (points.length === 1) return points[0];
  const aspectY = 600 / 960;
  const segs: number[] = [];
  let total = 0;
  for (let i = 1; i < points.length; i++) {
    const len = Math.hypot(points[i][0] - points[i - 1][0], (points[i][1] - points[i - 1][1]) * aspectY);
    segs.push(len);
    total += len;
  }
  if (total <= 0) return points[0];
  const target = total * 0.5;
  let acc = 0;
  for (let i = 0; i < segs.length; i++) {
    if (acc + segs[i] >= target && segs[i] > 0) {
      const t = (target - acc) / segs[i];
      return [
        roundCoord(points[i][0] + (points[i + 1][0] - points[i][0]) * t),
        roundCoord(points[i][1] + (points[i + 1][1] - points[i][1]) * t),
      ];
    }
    acc += segs[i];
  }
  return points[Math.floor(points.length / 2)];
}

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
  if (marker.kind === "region" || marker.kind === "route") attrs.points = JSON.stringify(marker.points || []);
  if (marker.kind === "pin") attrs.icon = pinIconOf(attrs.icon);
  if (marker.kind === "route") {
    attrs.curve = attrs.curve === "0" ? "0" : "1";
    attrs.line_style = routeLineStyleOf(attrs);
  }
  if (marker.kind === "label") {
    attrs.font_size = labelFontSizeOf(attrs.font_size);
    attrs.font_style = labelFontStyleOf(attrs.font_style);
    attrs.rotation = String(labelRotationOf(attrs.rotation));
    attrs.label_curve = String(labelCurveOf(attrs.label_curve));
  }
  return attrs;
}

export function markerPoint(row: EntityRow) {
  const rawKind = row.attrs.kind;
  const kind: MapMarkerKind = rawKind === "region" || rawKind === "route" || rawKind === "label" ? rawKind : "pin";
  return {
    x: roundCoord(Number.parseFloat(row.attrs.x || "50") || 0),
    y: roundCoord(Number.parseFloat(row.attrs.y || "50") || 0),
    kind,
    points: parsePoints(row.attrs.points),
    swatch: swatchOf(row.attrs.swatch),
    onTimeline: row.attrs.on_timeline !== "0",
    icon: pinIconOf(row.attrs.icon),
    curve: routeCurvedOf(row.attrs),
    lineStyle: routeLineStyleOf(row.attrs),
    fontSize: labelFontSizeOf(row.attrs.font_size),
    fontStyle: labelFontStyleOf(row.attrs.font_style),
    rotation: labelRotationOf(row.attrs.rotation),
    labelCurve: labelCurveOf(row.attrs.label_curve),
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
