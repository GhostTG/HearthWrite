import { useMemo } from "react";
import type { ChapterRow, EntityRow, StoryLink } from "../types";
import type { MarkerDraft } from "./storyMapMarkers";
import "./timeline-board.css";

const LANE_TYPES = new Set(["character", "location"]);

type Lane = { id: number; name: string };

function laneFor(markerId: number, lanes: Lane[], links: StoryLink[]): number | null {
  const ids = new Set(lanes.map((lane) => lane.id));
  for (const link of links) {
    const hit = link.from_kind === "entity" && link.from_id === markerId
      ? link.to_id
      : link.to_kind === "entity" && link.to_id === markerId
        ? link.from_id
        : 0;
    if (hit && ids.has(hit)) return hit;
  }
  return null;
}

export function TimelineBoard({
  chapters,
  entities,
  links,
  markers,
  selectedId,
  onSelect,
}: {
  chapters: ChapterRow[];
  entities: EntityRow[];
  links: StoryLink[];
  markers: MarkerDraft[];
  selectedId?: number | null;
  onSelect?: (id: number) => void;
}) {
  const lanes = useMemo<Lane[]>(() => {
    const named = entities
      .filter((row) => LANE_TYPES.has(row.entity_type) && row.name.trim())
      .map((row) => ({ id: row.id, name: row.name }));
    const linked = new Set(named.map((lane) => lane.id));
    const loose = markers.some((marker) => marker.id && laneFor(marker.id, named, links) == null);
    return loose ? [...named, { id: 0, name: "Unassigned" }] : named.filter((lane) => linked.has(lane.id));
  }, [entities, links, markers]);

  const width = Math.max(chapters.length, 1);
  return (
    <div className="hw-sm-tl">
      <div className="hw-sm-tl-axis">
        <div />
        <div className="hw-sm-tl-scale">
          {chapters.length ? (
            <div className="hw-sm-tl-chapters">
              {chapters.map((chapter, index) => (
                <span
                  className="hw-sm-tl-ch"
                  key={chapter.id}
                  style={{ left: `${(index / width) * 100}%`, width: `${100 / width}%` }}
                >
                  <b>{chapter.title}</b>
                </span>
              ))}
            </div>
          ) : null}
          <div className="hw-sm-tl-ruler" aria-hidden="true">
            <i className="is-start" style={{ left: "0%" }}>0</i>
            <i style={{ left: "25%" }}>25</i>
            <i style={{ left: "50%" }}>50</i>
            <i style={{ left: "75%" }}>75</i>
            <i className="is-end" style={{ left: "100%" }}>100</i>
          </div>
        </div>
      </div>
      {lanes.length === 0 && markers.length === 0 ? (
        <p className="hw-sm-tl-empty">Nothing is on the timeline yet.</p>
      ) : (
        <div className="hw-sm-tl-lanes">
          {lanes.map((lane) => (
            <div className="hw-sm-tl-lane" key={lane.id}>
              <div className="hw-sm-tl-name">{lane.name}</div>
              <div className="hw-sm-tl-track">
                {markers.filter((marker) => marker.id && (lane.id === 0 ? laneFor(marker.id, lanes.filter((row) => row.id !== 0), links) == null : laneFor(marker.id, lanes, links) === lane.id)).map((marker) => {
                  const span = marker.kind === "span";
                  const tone = marker.color ? { ["--ev" as string]: marker.color } : undefined;
                  return (
                    <button
                      key={marker.id}
                      type="button"
                      className={`hw-sm-tl-ev${span ? " is-span" : " is-point"}${marker.id === selectedId ? " is-on" : ""}`}
                      style={{ left: `${marker.axis_start}%`, width: span ? `${Math.max(marker.axis_end - marker.axis_start, 2)}%` : undefined, ...tone }}
                      onClick={() => marker.id && onSelect?.(marker.id)}
                    >
                      {span ? null : <i />}
                      <b>{marker.name}</b>
                    </button>
                  );
                })}
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
