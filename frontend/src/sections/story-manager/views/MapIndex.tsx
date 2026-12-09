import { useState } from "react";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { currentMap, storyMaps, unplacedLocations } from "./mapLinks";
import { mapMarkerAttrs } from "./mapMarkers";

export function MapIndex({ places }: { places: boolean }) {
  const desk = useDesk();
  const maps = storyMaps(desk.payload.entities);
  const map = currentMap(desk.payload.entities, desk.entityId);
  const unplaced = map ? unplacedLocations(desk.payload.links, desk.payload.entities, map.id) : [];
  const hasPlaces = desk.payload.entities.some((row) => row.entity_type === "location");
  const [name, setName] = useState("");

  async function addMap(title: string) {
    const saved = await desk.saveEntity({ entity_type: "map", name: title, summary: "", attrs: { base: "sketch" } }, false);
    if (saved) desk.goMode("map", { entityId: saved.id, railTab: "codex" });
  }

  async function place(location: EntityRow) {
    if (!map) return;
    const saved = await desk.saveEntity({
      entity_type: "map_marker",
      parent_id: map.id,
      name: location.name,
      summary: "",
      attrs: mapMarkerAttrs({ kind: "pin", x: 50, y: 50, swatch: "accent", label: location.name, onTimeline: true }),
    }, true);
    if (saved) await desk.linkPair("entity", saved.id, "entity", location.id, "pin_of");
  }

  return (
    <>
      <h3 className="section-label">Maps</h3>
      {maps.length === 0 ? <p className="empty-note">No maps yet.</p> : (
        <ul className="tree" aria-label="Maps">
          {maps.map((row) => (
            <li key={row.id} role="none">
              <button
                type="button"
                className={`tr leaf${map?.id === row.id ? " cur" : ""}`}
                aria-current={map?.id === row.id ? "true" : undefined}
                onClick={() => desk.goMode("map", { entityId: row.id, railTab: "codex" })}
              >
                <span className="ti">{row.name || "Untitled map"}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
      <form
        className="hw-sm-tree-addform"
        onSubmit={(event) => {
          event.preventDefault();
          const title = name.trim();
          if (!title) return;
          setName("");
          void addMap(title).catch(desk.fail);
        }}
      >
        <input aria-label="Map name" placeholder="Map name" value={name} onChange={(event) => setName(event.target.value)} />
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={!name.trim()}>Add</button>
      </form>
      {places ? (
        <>
          <h3 className="section-label">Unplaced locations</h3>
          {unplaced.length > 0 ? <p className="drag-hint">Drag onto the map</p> : (
            <p className="empty-note">{hasPlaces ? "Every place is on this map." : "No places yet."}</p>
          )}
          {unplaced.length > 0 ? (
            <ul aria-label="Unplaced locations">
              {unplaced.map((row) => (
                <li key={row.id} className="map-place">
                  <button
                    type="button"
                    className="tr grip leaf"
                    draggable
                    aria-label={`Place ${row.name} on the map`}
                    onDragStart={(event) => event.dataTransfer.setData("application/x-hw-location", String(row.id))}
                    onClick={() => void place(row).catch(desk.fail)}
                  >
                    <span className="gr" aria-hidden="true">⋮⋮</span>
                    <span className="ti">{row.name}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : null}
          <h3 className="section-label">Boards</h3>
          <button type="button" className="tr leaf" onClick={() => desk.goMode("outline")}><span className="ti">Outline</span></button>
          <button type="button" className="tr leaf" onClick={() => desk.goMode("timeline")}><span className="ti">Timeline</span></button>
        </>
      ) : null}
    </>
  );
}
