import { useDesk } from "../deskContext";
import type { EntityRow, StoryLink } from "../types";
import { mapMarkerAttrs, markerPoint, parseSketch } from "../views/mapMarkers";
import { pinsForLocation, placedLocation, storyMaps } from "../views/mapLinks";
import { AtlasCanvas } from "../views/atlas/AtlasCanvas";
import { lightingMoodOf, worldSettingOf } from "../views/atlas/mapModel";
import { presetOf, styleOf, worldClimateOf, worldSeaLevelOf, worldThemeOf } from "../views/atlas/presets";
import { resolveMarkerAtTime } from "../views/atlas/temporal";
import { parseSculptOps } from "../views/atlas/worldSculpt";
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

  const mapPreset = map ? presetOf(map.attrs) : "sketch";
  const mapSculptOps = map?.attrs.sculpt_ops ? parseSculptOps(map.attrs.sculpt_ops) : undefined;
  const mapImageUrl = map ? (map.media_url || map.attrs.image_url || "") : "";
  const mapWidthKm = map ? Math.max(1, Number(map.attrs.scale_km || map.attrs.width_km || 1000) || 1000) : 1000;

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
        {shape && pin && map && (
          <div
            style={{
              position: "relative",
              width: "100%",
              height: "112px",
              overflow: "hidden",
              borderRadius: "var(--r-md)",
              border: "1px solid var(--cline)",
              background: "var(--well)",
              opacity: active && visible ? 1 : 0.65,
            }}
          >
            {mapPreset === "image" && mapImageUrl ? (
              <img
                src={mapImageUrl}
                alt=""
                draggable={false}
                style={{ width: "100%", height: "100%", objectFit: "cover", display: "block" }}
              />
            ) : mapPreset !== "sketch" ? (
              <div style={{ position: "absolute", inset: 0, width: "100%", height: "100%", pointerEvents: "none" }}>
                <AtlasCanvas
                  preset={mapPreset}
                  seed={map.attrs.seed || String(map.id)}
                  style={styleOf(map.attrs.map_style, mapPreset)}
                  setting={worldSettingOf(map.attrs.map_setting)}
                  lighting={lightingMoodOf(map.attrs.map_lighting || (mapPreset === "dungeon" ? "night" : "day"))}
                  theme={worldThemeOf(map.attrs.map_theme)}
                  climate={worldClimateOf(map.attrs.climate)}
                  seaLevel={worldSeaLevelOf(map.attrs.sea_level)}
                  scaleKm={mapWidthKm}
                  floor={Number(map.attrs.floor || 0)}
                  layers={map.attrs.layers}
                  features={map.attrs.features}
                  sculptOps={mapSculptOps}
                  preview
                />
              </div>
            ) : null}
            <svg
              viewBox="0 0 100 100"
              preserveAspectRatio="none"
              role="img"
              aria-label={`${pin.name} on ${map.name}`}
              style={{
                position: "absolute",
                inset: 0,
                width: "100%",
                height: "100%",
                border: 0,
                background: mapPreset === "sketch" ? undefined : "transparent",
                pointerEvents: "none",
              }}
            >
              {mapPreset === "sketch" ? parseSketch(map.attrs.sketch).map((item, i) => item.type === "label" ? null
                : <polyline key={i} fill={item.type === "polygon" ? "var(--control)" : "none"} stroke="var(--cline)" points={item.points.join(" ")} />) : null}
              {shape.kind === "region" && shape.points.length > 2
                ? <polygon points={shape.points.join(" ")} fill="var(--bad)" fillOpacity={0.28} stroke="var(--bad)" strokeWidth={1.2} strokeDasharray="2 1" />
                : shape.kind === "route" && shape.points.length >= 2
                  ? <polyline points={shape.points.join(" ")} fill="none" stroke="var(--gold)" strokeWidth={1.6} strokeDasharray="3 2" />
                  : (
                    <g>
                      <ellipse cx={shape.x} cy={shape.y} rx={4.5} ry={7.5} fill="var(--gold)" fillOpacity={0.25} />
                      <ellipse cx={shape.x} cy={shape.y} rx={2.5} ry={4.5} fill="var(--gold)" stroke="var(--well)" strokeWidth={1.1} />
                    </g>
                  )}
            </svg>
          </div>
        )}
      </div>
      <button type="button" className="toggle" aria-pressed={visible} onClick={() => onToggle(!visible)}>
        <span>Show on Map</span><i />
      </button>
      {(pin || locationIds.length > 0) && <button type="button" className="hw-sm-textbtn" onClick={() => void show().catch(desk.fail)}>{pin ? "Open in Atlas" : "Place on Atlas"}</button>}
    </div>
  );
}
