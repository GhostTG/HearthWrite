import type { EntityRow, StoryLink } from "../types";

function joins(link: StoryLink, role: string, fromId: number, toId: number) {
  return link.link_role === role
    && link.from_kind === "entity"
    && link.to_kind === "entity"
    && link.from_id === fromId
    && link.to_id === toId;
}

export function locationForPin(links: StoryLink[], entities: EntityRow[], pinId: number): EntityRow | null {
  const link = links.find((row) => row.link_role === "pin_of" && row.from_kind === "entity" && row.from_id === pinId && row.to_kind === "entity");
  if (!link) return null;
  return entities.find((row) => row.id === link.to_id && row.entity_type === "location") || null;
}

export function pinsForLocation(links: StoryLink[], entities: EntityRow[], locationId: number): EntityRow[] {
  const ids = new Set(links.filter((row) => row.link_role === "pin_of" && row.to_kind === "entity" && row.to_id === locationId && row.from_kind === "entity").map((row) => row.from_id));
  return entities.filter((row) => row.entity_type === "map_marker" && ids.has(row.id));
}

/** Events placed at a location. The link runs from the event to the place. */
export function eventsAtLocation(links: StoryLink[], entities: EntityRow[], locationId: number): EntityRow[] {
  const ids = new Set(links.filter((row) => joins(row, "placed", row.from_id, locationId) && row.to_id === locationId).map((row) => row.from_id));
  return entities.filter((row) => row.entity_type === "timeline_event" && row.attrs.kind !== "axis_scale" && row.attrs.show_on_map !== "0" && ids.has(row.id));
}

export function placedLocation(links: StoryLink[], entities: EntityRow[], eventId: number): EntityRow | null {
  const link = links.find((row) => joins(row, "placed", eventId, row.to_id));
  if (!link) return null;
  return entities.find((row) => row.id === link.to_id && row.entity_type === "location") || null;
}

export function storyMaps(entities: EntityRow[]): EntityRow[] {
  return entities
    .filter((row) => row.entity_type === "map")
    .slice()
    .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name));
}

export function currentMap(entities: EntityRow[], entityId: number | null): EntityRow | null {
  const maps = storyMaps(entities);
  const selected = entityId ? entities.find((row) => row.id === entityId) : undefined;
  if (selected?.entity_type === "map") return selected;
  if (selected?.entity_type === "map_marker") {
    return maps.find((row) => row.id === selected.parent_id) || maps[0] || null;
  }
  return maps[0] || null;
}

export function unplacedLocations(links: StoryLink[], entities: EntityRow[], mapId: number): EntityRow[] {
  const placed = new Set<number>();
  for (const marker of entities) {
    if (marker.entity_type !== "map_marker" || marker.parent_id !== mapId) continue;
    const place = locationForPin(links, entities, marker.id);
    if (place) placed.add(place.id);
  }
  return entities.filter((row) => row.entity_type === "location" && !placed.has(row.id));
}

export function whenLabel(row: EntityRow) {
  const start = row.attrs.axis_start || "";
  if (!start) return "";
  const end = row.attrs.axis_end || "";
  if (row.attrs.kind === "span" && end && end !== start) return `${start}–${end}`;
  return start;
}
