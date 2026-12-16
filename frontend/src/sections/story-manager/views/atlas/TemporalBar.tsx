import { useMemo, useRef, type PointerEvent } from "react";
import { useDesk } from "../../deskContext";
import { flattenChapters } from "../../format";
import { chronology, clamp, tick, type TimelineEvent } from "../chronology";
import { roundAxis } from "../storyMapMarkers";

export function TemporalBar({
  events, playhead, onSeek, playing, onPlay, character, onCharacter, compare, onCompare,
}: {
  events: TimelineEvent[];
  playhead: number;
  onSeek: (t: number) => void;
  playing: boolean;
  onPlay: () => void;
  character: number;
  onCharacter: (id: number) => void;
  compare: number | null;
  onCompare: () => void;
}) {
  const desk = useDesk();
  const { entities, links, tree, index_categories } = desk.payload;
  const trackRef = useRef<HTMLDivElement>(null);

  const model = useMemo(
    () => chronology(events, flattenChapters(tree), tree, entities, links, index_categories ?? []),
    [events, tree, entities, links, index_categories],
  );
  const { chapterTicks, lanes, byLane } = model;
  const visibleLanes = lanes.slice(0, 3);
  const hasChapters = chapterTicks.length > 0;
  const activeChapter = chapterTicks.findLast(({ axis }) => axis <= playhead + 0.5) ?? chapterTicks[0];
  const readout = activeChapter ? `Ch. ${activeChapter.number}${activeChapter.title ? ` · ${activeChapter.title}` : ""}` : tick(playhead);
  const characters = entities.filter((row) => row.entity_type === "character");

  function seekFromPointer(clientX: number) {
    const rect = trackRef.current?.getBoundingClientRect();
    if (!rect?.width) return;
    const next = roundAxis(clamp(((clientX - rect.left) / rect.width) * 100, 0, 100));
    onSeek(next);
  }

  function onTrackDown(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    if ((event.target as Element).closest("button")) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    seekFromPointer(event.clientX);
  }

  function onTrackMove(event: PointerEvent<HTMLDivElement>) {
    if (!event.currentTarget.hasPointerCapture(event.pointerId)) return;
    seekFromPointer(event.clientX);
  }

  return (
    <div className="atlas-temporal-wrap" role="group" aria-label="Atlas time">
      <div className="atlas-temporal-head">
        <button type="button" className="btn sm" onClick={onPlay}>{playing ? "Pause" : "Play"}</button>
        <span className="atlas-time-readout">{readout}</span>
        <select aria-label="Character trail" value={character} onChange={(event) => onCharacter(Number(event.target.value))}>
          <option value={0}>Character trail</option>
          {characters.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
        </select>
        <button type="button" className="btn sm" aria-pressed={compare !== null} onClick={onCompare}>
          {compare === null ? "Compare" : `Compare · ${tick(compare)}`}
        </button>
        <button type="button" className="btn sm" onClick={() => desk.goMode("timeline")}>Full timeline</button>
      </div>

      <div className="atlas-temporal-well">
        <div className="atlas-tw-left">
          <div className="atlas-tw-head">Tracks · {events.length}</div>
          {visibleLanes.map((lane) => (
            <div key={lane.key} className="atlas-tw-label">{lane.label}</div>
          ))}
        </div>
        <div
          ref={trackRef}
          className="atlas-tw-right"
          onPointerDown={onTrackDown}
          onPointerMove={onTrackMove}
        >
          <div className="atlas-tw-ruler">
            {hasChapters ? (
              chapterTicks.map((ch) => (
                <button
                  key={ch.id}
                  type="button"
                  className={`atlas-tw-tick${activeChapter?.id === ch.id ? " is-on" : ""}`}
                  style={{ left: `${ch.axis}%` }}
                  title={`Ch. ${ch.number} · ${ch.title || "Untitled"}`}
                  onClick={() => onSeek(ch.axis)}
                >
                  Ch. {ch.number}
                </button>
              ))
            ) : (
              [0, 20, 40, 60, 80, 100].map((v) => (
                <button key={v} type="button" className="atlas-tw-tick" style={{ left: `${v}%` }} onClick={() => onSeek(v)}>
                  T{v}
                </button>
              ))
            )}
          </div>
          {visibleLanes.map((lane) => {
            const laneEvents = byLane.get(lane.key) ?? [];
            return (
              <div key={lane.key} className="atlas-tw-lane">
                {laneEvents.map((ev) => {
                  const isSpan = ev.kind === "span" && ev.axis_end > ev.axis_start;
                  return (
                    <button
                      key={ev.id}
                      type="button"
                      className={`atlas-tw-ev${isSpan ? " is-span" : ""}`}
                      style={{
                        left: `${ev.axis_start}%`,
                        width: isSpan ? `${Math.max(4, ev.axis_end - ev.axis_start)}%` : undefined,
                      }}
                      title={ev.name}
                      onClick={() => {
                        onSeek(ev.axis_start);
                        desk.openRecord("timeline_event", ev.id);
                      }}
                    >
                      <span>{ev.name}</span>
                    </button>
                  );
                })}
              </div>
            );
          })}
          <div className="atlas-tw-hair" style={{ left: `${playhead}%` }} aria-hidden="true">
            <i />
          </div>
          <input
            type="range"
            className="atlas-tw-sr"
            aria-label="Atlas playhead"
            aria-valuetext={readout}
            min={0}
            max={100}
            step={0.1}
            value={playhead}
            onChange={(event) => onSeek(event.target.valueAsNumber)}
          />
        </div>
      </div>
    </div>
  );
}
