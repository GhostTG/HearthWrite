import type { EntityRow, StoryLink } from "../../types";
import { markerPoint, roundCoord, shiftPoints, swatchOf } from "../mapMarkers";
import type { TimelineEvent } from "../chronology";

export const MAX_KEYFRAMES = 24;
export type Keyframe = { t: number; x?: number; y?: number; swatch?: string; label?: string; hidden?: boolean };
export type TemporalDraft = { id: number; frame: Keyframe };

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
    const { t, x, y, swatch, label, hidden } = item as Record<string, unknown>;
    if (typeof t !== "number" || axisValue(String(t)) === undefined) continue;
    frames.set(t, {
      t,
      ...(typeof x === "number" && Number.isFinite(x) ? { x: roundCoord(x) } : {}),
      ...(typeof y === "number" && Number.isFinite(y) ? { y: roundCoord(y) } : {}),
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
  let previous: Keyframe | undefined;
  for (const frame of readKeyframes(marker.attrs.keyframes)) {
    if (frame.t > t) {
      if (previous && interpolate && base.kind === "pin" && !hidden && !frame.hidden) {
        const blend = (t - previous.t) / (frame.t - previous.t);
        x += ((frame.x ?? x) - x) * blend;
        y += ((frame.y ?? y) - y) * blend;
      }
      break;
    }
    ({ x = x, y = y, label = label, hidden = hidden } = frame);
    if (frame.swatch !== undefined) swatch = swatchOf(frame.swatch);
    previous = frame;
  }
  if (draft?.t === t) {
    ({ x = x, y = y, label = label, hidden = hidden } = draft);
    if (draft.swatch !== undefined) swatch = swatchOf(draft.swatch);
  }
  const { start, end } = markerLifespan(marker);
  const alive = t >= start && t <= end;
  const points = x === base.x && y === base.y ? base.points : shiftPoints(base.points, x - base.x, y - base.y);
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
