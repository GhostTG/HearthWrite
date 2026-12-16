import { useDesk } from "../deskContext";
import type { EntityRow, StoryLink } from "../types";
import { mapMarkerAttrs, markerPoint, parseSketch } from "../views/mapMarkers";
import { pinsForLocation, placedLocation, storyMaps } from "../views/mapLinks";
import { resolveMarkerAtTime } from "../views/atlas/temporal";
import { roundAxis, type MarkerDraft } from "../views/storyMapMarkers";
import "./live-atlas.css";

export function ShowOnMap({
  entity,
  links,
  entities,
  locationIds,
  onLink,
  draft,
  playhead,
  onToggle,
}: {
  entity: EntityRow;
  links: StoryLink[];
  entities: EntityRow[];
  locationIds: number[];
  onLink: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => void;
  draft: MarkerDraft;
  playhead?: number;
  onToggle: (visible: boolean) => void;
}) {
  const desk = useDesk();
  const place = placedLocation(links, entities, entity.id);
  const pins = place ? pinsForLocation(links, entities, place.id) : [];
  const direct = links.find((link) => link.from_kind === "entity" && link.to_kind === "entity"
    && (link.from_id === entity.id || link.to_id === entity.id)
    && entities.some((row) => row.entity_type === "map_marker" && row.id === (link.from_id === entity.id ? link.to_id : link.from_id)));
  const pin = pins[0] || entities.find((row) => direct && row.id === (direct.from_id === entity.id ? direct.to_id : direct.from_id));
  const map = pin && entities.find((row) => row.id === pin.parent_id && row.entity_type === "map");
  const visible = draft.attrs?.show_on_map === "1" || (draft.attrs?.show_on_map !== "0" && Boolean(place || pin));
  const at = playhead ?? draft.axis_start;
  const state = pin && map?.attrs.temporal_enabled === "1" ? resolveMarkerAtTime(pin, at) : null;
  const shape = state ? (state.visible ? state : null) : pin && map ? markerPoint(pin) : null;
  const active = draft.kind === "span" ? at >= draft.axis_start && at <= draft.axis_end : Math.round(at) === Math.round(draft.axis_start);

  async function show() {
    if (pin) {
      desk.goMode("map", { entityId: pin.id, railTab: "codex" });
      return;
    }
    const linked = place || entities.find((row) => locationIds.includes(row.id) && row.entity_type === "location");
    if (!linked) return;
    if (!place) onLink("entity", entity.id, "entity", linked.id, "placed");
    let destination: EntityRow | undefined = pinsForLocation(links, entities, linked.id)[0];
    if (!destination) {
      const targetMap = storyMaps(entities)[0];
      if (!targetMap) {
        desk.goMode("map");
        desk.patch({ atlasDraft: { locationId: linked.id } });
        return;
      }
      destination = await desk.saveEntity({
        entity_type: "map_marker",
        parent_id: targetMap.id,
        name: linked.name,
        summary: "",
        attrs: mapMarkerAttrs({ kind: "pin", x: 50, y: 50, swatch: "accent", label: linked.name, onTimeline: true }),
      }, false);
      if (destination) await desk.linkPair("entity", destination.id, "entity", linked.id, "pin_of");
    }
    if (destination) desk.goMode("map", { entityId: destination.id, railTab: "codex" });
  }

  return (
    <div className="hw-sm-live-atlas">
      <div className="field">
        <span>Live Atlas State at T{roundAxis(at)}</span>
        {shape && pin && (
          <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label={`${pin.name} on ${map?.name}`} style={{ opacity: active && visible ? 1 : 0.65 }}>
            {parseSketch(map?.attrs.sketch).map((item, i) => item.type === "label" ? null
              : <polyline key={i} fill={item.type === "polygon" ? "var(--control)" : "none"} stroke="var(--cline)" points={item.points.join(" ")} />)}
            {shape.kind === "region" && shape.points.length > 2
              ? <polygon points={shape.points.join(" ")} fill="var(--bad)" fillOpacity={0.2} stroke="var(--bad)" strokeDasharray="2 1" />
              : <ellipse cx={shape.x} cy={shape.y} rx={2.5} ry={5} fill="var(--gold)" stroke="var(--well)" />}
          </svg>
        )}
      </div>
      <button type="button" className="toggle" aria-pressed={visible} onClick={() => onToggle(!visible)}>
        <span>Show on Map</span><i />
      </button>
      {(pin || locationIds.length > 0) && <button type="button" className="hw-sm-textbtn" onClick={() => void show().catch(desk.fail)}>{pin ? "Open in Atlas" : "Place on Atlas"}</button>}
    </div>
  );
}
