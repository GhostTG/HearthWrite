import type { EntityRow, StoryLink } from "../../types";
import { causalDirection, tick } from "../chronology";
import { axisValue, markerLifespan } from "./temporal";

export type ContinuityFinding = {
  id: string;
  severity: "warn" | "info";
  kind: "ubiquity" | "lifespan" | "causality" | "unpinned";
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
  for (const [eventId, targets] of placements) {
    const event = events.get(eventId)!;
    const t = axisValue(event.attrs.axis_start);
    for (const target of targets) {
      const place = rows.get(placeByMarker.get(target) ?? target)!;
      addToIndex(placesByEvent, eventId, place.id);
      const linkedMarkers = markersByPlace.get(place.id);
      if (place.entity_type === "location" && !pinnedPlaces.has(place.id)) {
        add({ id: `unpinned:${eventId}:${place.id}`, severity: "info", kind: "unpinned", title: "Location has no pin",
          detail: `${event.name} is placed at ${place.name}.`, entityId: eventId, t });
      }
      if (t === undefined) continue;
      for (const id of markers.has(target) ? [target] : linkedMarkers ?? []) {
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
      return [{ id, name, start, end: Math.max(start, end ?? start), place, alternate }];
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
    }
  }

  return [...findings.values()].sort((a, b) => Number(a.severity === "info") - Number(b.severity === "info")
    || (a.t ?? Infinity) - (b.t ?? Infinity) || (a.id < b.id ? -1 : 1));
}
