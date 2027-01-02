import type { EntityRow, StoryLink } from "../../types";
import { causalDirection, tick } from "../chronology";
import {
  calculatePolylineTerrainTravel,
  formatTravelDuration,
  TRAVEL_MODES,
  type TravelMode,
} from "./atlasTravel";
import { axisValue, markerLifespan, resolveMarkerAtTime } from "./temporal";

export type ContinuityFinding = {
  id: string;
  severity: "warn" | "info";
  kind: "ubiquity" | "lifespan" | "causality" | "unpinned" | "travel";
  title: string;
  detail: string;
  entityId: number;
  t?: number;
};

function addToIndex(index: Map<number, Set<number>>, key: number, value: number) {
  const values = index.get(key) ?? new Set<number>();
  values.add(value);
  index.set(key, values);
}

function parseDayNumber(attrs: Record<string, string>): number | undefined {
  const raw = attrs.when || attrs.label || "";
  const match = raw.match(/\bday\s*(\d+(?:\.\d+)?)\b/i);
  if (!match) return undefined;
  const n = Number(match[1]);
  return Number.isFinite(n) ? n : undefined;
}

function travelModeForMap(map: EntityRow): TravelMode {
  const raw = map.attrs.travel_mode;
  if (raw && TRAVEL_MODES.some((m) => m.id === raw)) return raw as TravelMode;
  if (map.attrs.map_setting === "scifi" || map.attrs.preset === "orbital" || map.attrs.preset === "planet") {
    return "ftl";
  }
  return "horse";
}

function daysPerAxisTick(entities: readonly EntityRow[], map: EntityRow): number {
  const mapSpan = Number(map.attrs.timeline_days || map.attrs.axis_days || 0);
  if (Number.isFinite(mapSpan) && mapSpan > 0) return mapSpan / 100;
  const scaleRow = entities.find((row) => row.entity_type === "timeline_event" && row.attrs.kind === "axis_scale");
  const axisSpan = Number(scaleRow?.attrs.timeline_days || scaleRow?.attrs.axis_days || 0);
  if (Number.isFinite(axisSpan) && axisSpan > 0) return axisSpan / 100;
  return 1;
}

export function checkContinuity(entities: readonly EntityRow[], links: readonly StoryLink[]): ContinuityFinding[] {
  const rows = new Map(entities.map((row) => [row.id, row]));
  const events = new Map(entities.filter((row) => row.entity_type === "timeline_event" && row.attrs.kind !== "axis_scale")
    .map((row) => [row.id, row]));
  const markers = new Map(entities.filter((row) => row.entity_type === "map_marker" && rows.get(row.parent_id)?.entity_type === "map")
    .map((row) => [row.id, row]));
  const placements = new Map<number, Set<number>>();
  const appearances = new Map<number, Set<number>>();
  const markersByPlace = new Map<number, Set<number>>();
  const pinnedPlaces = new Set<number>();
  const placeByMarker = new Map<number, number>();
  const findings = new Map<string, ContinuityFinding>();
  const add = (finding: ContinuityFinding) => findings.set(finding.id, finding);

  for (const link of links) {
    const { from_id: from, to_id: to, link_role: role } = link;
    if (link.from_kind !== "entity" || link.to_kind !== "entity") continue;
    if (role === "pin_of" && markers.has(from) && rows.get(to)?.entity_type === "location") {
      addToIndex(markersByPlace, to, from);
      placeByMarker.set(from, Math.min(placeByMarker.get(from) ?? to, to));
      const kind = markers.get(from)?.attrs.kind;
      if (kind !== "region" && kind !== "route") pinnedPlaces.add(to);
    }
    if (role === "placed" && events.has(from) && (markers.has(to) || rows.get(to)?.entity_type === "location")) {
      addToIndex(placements, from, to);
    }
    if (events.has(from) && rows.get(to)?.entity_type === "character") addToIndex(appearances, to, from);
    if (events.has(to) && rows.get(from)?.entity_type === "character") addToIndex(appearances, from, to);

    const edge = causalDirection(link);
    if (!edge) continue;
    const cause = events.get(edge.from);
    const effect = events.get(edge.to);
    if (!cause || !effect) continue;
    const start = axisValue(cause.attrs.axis_start);
    const t = axisValue(effect.attrs.axis_start);
    if (start !== undefined && t !== undefined && start > t) {
      add({ id: `causality:${cause.id}:${effect.id}`, severity: "warn", kind: "causality", title: "Cause starts after effect",
        detail: `${cause.name} (${tick(start)}) comes after ${effect.name} (${tick(t)}).`, entityId: effect.id, t });
    }
  }

  const placesByEvent = new Map<number, Set<number>>();
  const markersByEvent = new Map<number, Set<number>>();
  for (const [eventId, targets] of placements) {
    const event = events.get(eventId)!;
    const t = axisValue(event.attrs.axis_start);
    for (const target of targets) {
      const place = rows.get(placeByMarker.get(target) ?? target)!;
      addToIndex(placesByEvent, eventId, place.id);
      const linkedMarkers = markersByPlace.get(place.id);
      const resolvedMarkerIds = markers.has(target) ? [target] : [...(linkedMarkers ?? [])];
      for (const mid of resolvedMarkerIds) addToIndex(markersByEvent, eventId, mid);
      if (place.entity_type === "location" && !pinnedPlaces.has(place.id)) {
        add({ id: `unpinned:${eventId}:${place.id}`, severity: "info", kind: "unpinned", title: "Location has no pin",
          detail: `${event.name} is placed at ${place.name}.`, entityId: eventId, t });
      }
      if (t === undefined) continue;
      for (const id of resolvedMarkerIds) {
        const marker = markers.get(id)!;
        const { start, end } = markerLifespan(marker);
        if (t < start || t > end) {
          add({ id: `lifespan:${eventId}:${id}`, severity: "warn", kind: "lifespan", title: "Outside marker lifespan",
            detail: `${event.name} starts at ${tick(t)}; ${marker.name} lasts ${tick(start)}–${tick(end)}.`, entityId: id, t });
        }
      }
    }
  }

  for (const [characterId, eventIds] of appearances) {
    const dated = [...eventIds].flatMap((id) => {
      const { attrs, name } = events.get(id)!;
      const start = axisValue(attrs.axis_start);
      const places = placesByEvent.get(id);
      if (start === undefined || !places) return [];
      const end = attrs.kind === "span" ? axisValue(attrs.axis_end) : undefined;
      const [place, alternate] = [...places].sort((a, b) => a - b);
      const markerIds = [...(markersByEvent.get(id) ?? [])].sort((a, b) => a - b);
      return [{ id, name, attrs, start, end: Math.max(start, end ?? start), place, alternate, markerIds }];
    }).sort((a, b) => a.start - b.start || a.id - b.id);
    for (const [i, a] of dated.entries()) {
      for (let j = i + 1; j < dated.length && dated[j].start <= a.end; j++) {
        const b = dated[j];
        const aPlace = a.place === b.place && b.alternate === undefined ? a.alternate : a.place;
        const bPlace = aPlace === b.place ? b.alternate : b.place;
        if (aPlace === undefined || bPlace === undefined) continue;
        add({ id: `ubiquity:${characterId}:${Math.min(a.id, b.id)}:${Math.max(a.id, b.id)}`, severity: "warn", kind: "ubiquity", title: "Character in two places",
          detail: `${rows.get(characterId)?.name} is at ${rows.get(aPlace)?.name} (${a.name}) and ${rows.get(bPlace)?.name} (${b.name}) at ${tick(b.start)}.`,
          entityId: b.id, t: b.start });
      }

      const next = dated[i + 1];
      if (!next || next.start <= a.end || a.place === next.place) continue;
      let pair: { map: EntityRow; from: EntityRow; to: EntityRow } | null = null;
      for (const fromId of a.markerIds) {
        const fromMarker = markers.get(fromId);
        if (!fromMarker) continue;
        for (const toId of next.markerIds) {
          if (toId === fromId) continue;
          const toMarker = markers.get(toId);
          if (!toMarker || toMarker.parent_id !== fromMarker.parent_id) continue;
          const map = rows.get(fromMarker.parent_id);
          if (!map) continue;
          const rawScale = Number(map.attrs.scale_km || map.attrs.width_km || 0);
          if (!(Number.isFinite(rawScale) && rawScale > 0) && map.attrs.preset !== "world") continue;
          pair = { map, from: fromMarker, to: toMarker };
          break;
        }
        if (pair) break;
      }
      if (!pair) continue;

      const scaleKm = Math.max(1, Number(pair.map.attrs.scale_km || pair.map.attrs.width_km || 1000) || 1000);
      const fromPos = resolveMarkerAtTime(pair.from, a.end);
      const toPos = resolveMarkerAtTime(pair.to, next.start);
      const modeId = travelModeForMap(pair.map);
      const travel = calculatePolylineTerrainTravel([[fromPos.x, fromPos.y], [toPos.x, toPos.y]], scaleKm, modeId);
      if (travel.distanceKm <= 0) continue;

      const dayA = parseDayNumber(a.attrs);
      const dayB = parseDayNumber(next.attrs);
      const availableDays = dayA !== undefined && dayB !== undefined && dayB > dayA
        ? dayB - dayA
        : (next.start - a.end) * daysPerAxisTick(entities, pair.map);
      if (travel.totalDays > availableDays * 1.1) {
        const modeDef = TRAVEL_MODES.find((m) => m.id === modeId) ?? TRAVEL_MODES[1];
        const charName = rows.get(characterId)?.name || "Character";
        const fromName = rows.get(a.place)?.name || pair.from.name;
        const toName = rows.get(next.place)?.name || pair.to.name;
        const availRounded = Math.round(availableDays * 10) / 10;
        add({
          id: `travel:${characterId}:${a.id}:${next.id}`,
          severity: "warn",
          kind: "travel",
          title: "Impossible travel time",
          detail: `${charName} moves ${travel.distanceKm.toLocaleString()} km from ${fromName} (${a.name}) to ${toName} (${next.name}) in ~${availRounded}d (needs ${formatTravelDuration(travel.days, travel.hours)} by ${modeDef.label.toLowerCase()}).`,
          entityId: next.id,
          t: next.start,
        });
      }
    }
  }

  return [...findings.values()].sort((a, b) => Number(a.severity === "info") - Number(b.severity === "info")
    || (a.t ?? Infinity) - (b.t ?? Infinity) || (a.id < b.id ? -1 : 1));
}
