import { useMemo, useState } from "react";
import { useDesk } from "../deskContext";
import type { EntityRow } from "../types";
import { currentMap, storyMaps, unplacedLocations } from "./mapLinks";
import { mapMarkerAttrs } from "./mapMarkers";

type MapTreeNode = {
  row: EntityRow;
  children: MapTreeNode[];
};

function buildMapTree(maps: EntityRow[]): MapTreeNode[] {
  const byId = new Map<number, MapTreeNode>();
  for (const row of maps) {
    byId.set(row.id, { row, children: [] });
  }
  const roots: MapTreeNode[] = [];
  for (const row of maps) {
    const node = byId.get(row.id)!;
    const parent = row.parent_id && row.parent_id !== row.id ? byId.get(row.parent_id) : undefined;
    if (parent) parent.children.push(node);
    else roots.push(node);
  }
  return roots;
}

export function MapIndex({ places }: { places: boolean }) {
  const desk = useDesk();
  const maps = storyMaps(desk.payload.entities);
  const map = currentMap(desk.payload.entities, desk.entityId, desk.atlasMapId);
  const unplaced = map ? unplacedLocations(desk.payload.links, desk.payload.entities, map.id) : [];
  const tree = useMemo(() => buildMapTree(maps), [maps]);
  const [collapsed, setCollapsed] = useState<Set<number>>(() => new Set());

  function toggleBranch(id: number) {
    setCollapsed((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function openSubmapDraft(parentId: number) {
    if (desk.mode !== "map") desk.goMode("map");
    desk.patch({ atlasDraft: { parentId }, ...(desk.phone ? { railCollapsed: true } : {}) });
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

  function renderNodes(nodes: MapTreeNode[], depth = 0) {
    return (
      <ul className={`tree map-tree${depth > 0 ? " map-tree--branch" : ""}`} aria-label={depth === 0 ? "Maps" : undefined}>
        {nodes.map(({ row, children }) => {
          const hasChildren = children.length > 0;
          const isCollapsed = collapsed.has(row.id);
          const isCurrent = map?.id === row.id;
          return (
            <li key={row.id} role="none" className="map-tree__item">
              <div className={`map-tree__row${isCurrent ? " is-cur" : ""}`} style={{ paddingInlineStart: `${depth * 14}px` }}>
                {hasChildren ? (
                  <button
                    type="button"
                    className={`map-tree__chev${isCollapsed ? " is-closed" : ""}`}
                    aria-label={isCollapsed ? `Expand ${row.name || "map"}` : `Collapse ${row.name || "map"}`}
                    aria-expanded={!isCollapsed}
                    onClick={() => toggleBranch(row.id)}
                  >
                    ▾
                  </button>
                ) : (
                  <span className="map-tree__spacer" aria-hidden="true" />
                )}
                <button
                  type="button"
                  className={`tr leaf${isCurrent ? " cur" : ""}`}
                  aria-current={isCurrent ? "true" : undefined}
                  onClick={() => desk.goMode("map", { entityId: row.id, railTab: "codex" })}
                >
                  <span className="ti">{row.name || "Untitled map"}</span>
                </button>
                <button
                  type="button"
                  className="map-tree__add"
                  title={`Add submap under ${row.name || "map"}`}
                  aria-label={`Add submap under ${row.name || "map"}`}
                  onClick={() => openSubmapDraft(row.id)}
                >
                  +
                </button>
              </div>
              {hasChildren && !isCollapsed ? renderNodes(children, depth + 1) : null}
            </li>
          );
        })}
      </ul>
    );
  }

  return (
    <>
      <h3 className="section-label">Maps</h3>
      {tree.length > 0 ? renderNodes(tree, 0) : null}
      <div className="map-tree__actions">
        <button type="button" className="hw-sm-btn" onClick={() => {
          if (desk.mode !== "map") desk.goMode("map");
          desk.patch({ atlasDraft: {}, ...(desk.phone ? { railCollapsed: true } : {}) });
        }}>New Map</button>
        {map ? (
          <button type="button" className="hw-sm-btn" onClick={() => openSubmapDraft(map.id)}>
            + Submap
          </button>
        ) : null}
      </div>
      {places ? (
        <>
          <h3 className="section-label">Unplaced locations</h3>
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
