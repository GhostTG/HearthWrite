import { useDesk } from "../deskContext";
import type { EntityRow, StoryLink } from "../types";
import { mapMarkerAttrs } from "../views/mapMarkers";
import { pinsForLocation, placedLocation, storyMaps } from "../views/mapLinks";

export function ShowOnMap({
  entity,
  links,
  entities,
  locationIds,
  onLink,
}: {
  entity: EntityRow;
  links: StoryLink[];
  entities: EntityRow[];
  locationIds: number[];
  onLink: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => void;
}) {
  const desk = useDesk();
  const place = placedLocation(links, entities, entity.id);
  const pins = place ? pinsForLocation(links, entities, place.id) : [];

  async function show() {
    const linked = place || entities.find((row) => locationIds.includes(row.id) && row.entity_type === "location");
    if (!linked) return;
    if (!place) onLink("entity", entity.id, "entity", linked.id, "placed");
    let pin: EntityRow | undefined = pinsForLocation(links, entities, linked.id)[0];
    if (!pin) {
      let map: EntityRow | undefined = storyMaps(entities)[0];
      if (!map) {
        map = await desk.saveEntity({ entity_type: "map", name: "Map", summary: "", attrs: { base: "sketch" } }, false);
      }
      if (!map) return;
      pin = await desk.saveEntity({
        entity_type: "map_marker",
        parent_id: map.id,
        name: linked.name,
        summary: "",
        attrs: mapMarkerAttrs({ kind: "pin", x: 50, y: 50, swatch: "accent", label: linked.name, onTimeline: true }),
      }, false);
      if (pin) await desk.linkPair("entity", pin.id, "entity", linked.id, "pin_of");
    }
    if (pin) desk.goMode("map", { entityId: pin.id, railTab: "codex" });
  }

  return (
    <button type="button" className="toggle" aria-pressed={Boolean(place && pins.length)} onClick={() => void show().catch(desk.fail)}>
      <span>Show on map</span>
      <i />
    </button>
  );
}
