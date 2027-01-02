import type { EntityRow, StoryLink } from "../../types";
import { markerPoint, roundCoord, shiftPoints, swatchOf, type MapPoint } from "../mapMarkers";
import type { TimelineEvent } from "../chronology";

export const MAX_KEYFRAMES = 24;
export type Keyframe = { t: number; x?: number; y?: number; points?: MapPoint[]; swatch?: string; label?: string; hidden?: boolean };
export type TemporalDraft = { id: number; frame: Keyframe };

export function centroidOfPoints(points: readonly MapPoint[]): MapPoint {
  if (!points.length) return [50, 50];
  const [x, y] = points.reduce(([a, b], [u, v]) => [a + u / points.length, b + v / points.length], [0, 0]);
  return [roundCoord(x), roundCoord(y)];
}

function parseKeyframePoints(raw: unknown): MapPoint[] | undefined {
  if (!Array.isArray(raw)) return undefined;
  const out: MapPoint[] = [];
  for (const pt of raw.slice(0, 200)) {
    if (Array.isArray(pt) && typeof pt[0] === "number" && typeof pt[1] === "number" && Number.isFinite(pt[0]) && Number.isFinite(pt[1])) {
      out.push([roundCoord(pt[0]), roundCoord(pt[1])]);
    }
  }
  return out.length >= 2 ? out : undefined;
}

function resampleClosedPolygon(points: readonly MapPoint[], targetCount: number): MapPoint[] {
  const n = points.length;
  if (n === targetCount) return points.map(([x, y]) => [x, y]);
  const lengths: number[] = [];
  let perimeter = 0;
  for (let i = 0; i < n; i += 1) {
    const a = points[i];
    const b = points[(i + 1) % n];
    const len = Math.hypot(b[0] - a[0], b[1] - a[1]);
    lengths.push(len);
    perimeter += len;
  }
  if (perimeter <= 1e-6) return Array.from({ length: targetCount }, () => [points[0][0], points[0][1]] as MapPoint);
  const out: MapPoint[] = [];
  for (let k = 0; k < targetCount; k += 1) {
    const targetDist = (k / targetCount) * perimeter;
    let acc = 0;
    let seg = 0;
    while (seg < n - 1 && acc + lengths[seg] < targetDist) {
      acc += lengths[seg];
      seg += 1;
    }
    const segLen = lengths[seg] || 1;
    const localT = Math.max(0, Math.min(1, (targetDist - acc) / segLen));
    const a = points[seg];
    const b = points[(seg + 1) % n];
    out.push([a[0] + (b[0] - a[0]) * localT, a[1] + (b[1] - a[1]) * localT]);
  }
  return out;
}

export function interpolatePolygonPoints(fromPts: readonly MapPoint[], toPts: readonly MapPoint[], blend: number): MapPoint[] {
  const count = Math.min(200, Math.max(fromPts.length, toPts.length));
  const a = resampleClosedPolygon(fromPts, count);
  const b = resampleClosedPolygon(toPts, count);
  return a.map(([ax, ay], idx) => [
    roundCoord(ax + (b[idx][0] - ax) * blend),
    roundCoord(ay + (b[idx][1] - ay) * blend),
  ]);
}

export function axisValue(value: string | undefined) {
  const t = value?.trim() ? Number(value) : NaN;
  return Number.isFinite(t) && t >= 0 && t <= 100 ? t : undefined;
}

export function markerLifespan(marker: EntityRow) {
  return {
    start: axisValue(marker.attrs.lifespan_start) ?? 0,
    end: axisValue(marker.attrs.lifespan_end) ?? 100,
  };
}

export function readKeyframes(raw: string | undefined): Keyframe[] {
  if (!raw) return [];
  let decoded: unknown;
  try { decoded = JSON.parse(raw); } catch { return []; }
  if (!Array.isArray(decoded)) return [];
  const frames = new Map<number, Keyframe>();
  for (const item of decoded.slice(0, MAX_KEYFRAMES)) {
    if (!item || typeof item !== "object") continue;
    const { t, x, y, points, swatch, label, hidden } = item as Record<string, unknown>;
    if (typeof t !== "number" || axisValue(String(t)) === undefined) continue;
    const parsedPoints = parseKeyframePoints(points);
    frames.set(t, {
      t,
      ...(typeof x === "number" && Number.isFinite(x) ? { x: roundCoord(x) } : {}),
      ...(typeof y === "number" && Number.isFinite(y) ? { y: roundCoord(y) } : {}),
      ...(parsedPoints ? { points: parsedPoints } : {}),
      ...(typeof swatch === "string" ? { swatch: swatchOf(swatch) } : {}),
      ...(typeof label === "string" ? { label } : {}),
      ...(typeof hidden === "boolean" ? { hidden } : {}),
    });
  }
  return [...frames.values()].sort((a, b) => a.t - b.t);
}

export function resolveMarkerAtTime(marker: EntityRow, t: number, interpolate = true, draft?: Keyframe) {
  const base = markerPoint(marker);
  let { x, y, swatch } = base;
  let label = marker.attrs.label || "";
  let hidden = false;
  let currentPoints: MapPoint[] | undefined;
  let previous: Keyframe | undefined;
  for (const frame of readKeyframes(marker.attrs.keyframes)) {
    if (frame.t > t) {
      if (previous && interpolate && !hidden && !frame.hidden) {
        const blend = (t - previous.t) / (frame.t - previous.t);
        if (base.kind === "pin") {
          x += ((frame.x ?? x) - x) * blend;
          y += ((frame.y ?? y) - y) * blend;
        } else if (base.kind === "region" && (previous.points || frame.points)) {
          const fromPts = currentPoints ?? (x === base.x && y === base.y ? base.points : shiftPoints(base.points, x - base.x, y - base.y));
          const toPts = frame.points ?? shiftPoints(base.points, (frame.x ?? x) - base.x, (frame.y ?? y) - base.y);
          if (fromPts.length >= 3 && toPts.length >= 3) {
            currentPoints = interpolatePolygonPoints(fromPts, toPts, blend);
            const [cx, cy] = centroidOfPoints(currentPoints);
            x = cx;
            y = cy;
          }
        }
      }
      break;
    }
    const prevX = x;
    const prevY = y;
    ({ x = x, y = y, label = label, hidden = hidden } = frame);
    if (frame.points) {
      currentPoints = frame.points;
    } else if (currentPoints && (x !== prevX || y !== prevY)) {
      currentPoints = shiftPoints(currentPoints, x - prevX, y - prevY);
    }
    if (frame.swatch !== undefined) swatch = swatchOf(frame.swatch);
    previous = frame;
  }
  if (draft?.t === t) {
    const prevX = x;
    const prevY = y;
    ({ x = x, y = y, label = label, hidden = hidden } = draft);
    if (draft.points) {
      currentPoints = draft.points;
    } else if (currentPoints && (x !== prevX || y !== prevY)) {
      currentPoints = shiftPoints(currentPoints, x - prevX, y - prevY);
    }
    if (draft.swatch !== undefined) swatch = swatchOf(draft.swatch);
  }
  const { start, end } = markerLifespan(marker);
  const alive = t >= start && t <= end;
  const points = currentPoints ?? (x === base.x && y === base.y ? base.points : shiftPoints(base.points, x - base.x, y - base.y));
  return { ...base, x, y, points, swatch, label, hidden, visible: alive && !hidden };
}

export function onionSkin(markers: EntityRow[], t: number) {
  return markers.flatMap((row) => {
    const point = resolveMarkerAtTime(row, t);
    return point.visible ? [{ row, point }] : [];
  });
}

export function characterTrail(
  characterId: number,
  pins: { row: EntityRow; locationId: number }[],
  events: TimelineEvent[],
  links: StoryLink[],
  t: number,
) {
  const connected = new Map<number, Set<number>>();
  const eventIds = new Set(events.map(({ id }) => id));
  function add(eventId: number, target: number) {
    if (!eventIds.has(eventId)) return;
    const targets = connected.get(eventId) ?? new Set<number>();
    targets.add(target);
    connected.set(eventId, targets);
  }
  for (const link of links) {
    if (link.from_kind !== "entity" || link.to_kind !== "entity") continue;
    add(link.from_id, link.to_id);
    add(link.to_id, link.from_id);
  }
  return events.flatMap((event) => {
    const targets = connected.get(event.id);
    if (event.axis_start > t || event.attrs?.show_on_map === "0" || !targets?.has(characterId)) return [];
    return pins.flatMap(({ row, locationId }) => {
      if (!targets.has(locationId)) return [];
      const point = resolveMarkerAtTime(row, event.axis_start);
      return point.kind === "pin" && point.visible && point.onTimeline
        ? [{ id: `${event.id}-${row.id}`, t: event.axis_start, x: point.x, y: point.y, label: event.name }]
        : [];
    });
  }).sort((a, b) => a.t - b.t);
}
