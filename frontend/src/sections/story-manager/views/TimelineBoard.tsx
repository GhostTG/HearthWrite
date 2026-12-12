import { useEffect, useMemo, useRef, useState } from "react";
import type { EntityRow, IndexCategory, NoteRow, StoryLink } from "../types";
import { roundAxis, type MarkerDraft, type MarkerKind } from "./storyMapMarkers";
import "./timeline-board.css";

type Shelf = { key: string; label: string };

const BASE: Shelf[] = [
  { key: "character", label: "Characters" },
  { key: "location", label: "Places" },
  { key: "note", label: "Notes" },
];
const TICKS = [0, 25, 50, 75, 100];

function positionLabel(kind: MarkerKind, start: number, end: number) {
  return kind === "span" ? `${roundAxis(start)}% to ${roundAxis(end)}%` : `${roundAxis(start)}%`;
}

type Drag = { id: number; axis: number; end: number; lane: string; dy: number; mode: "move" | "start" | "end" };

function clamp(value: number, min: number, max: number) {
  return Math.min(max, Math.max(min, value));
}

/** Stack items that share a lane and overlap in time onto separate rows. */
function packRows(items: { id: number; start: number; end: number }[]) {
  const sorted = [...items].sort((a, b) => a.start - b.start || a.end - b.end);
  const ends: number[] = [];
  const rowOf = new Map<number, number>();
  for (const item of sorted) {
    let row = ends.findIndex((end) => end <= item.start + 0.05);
    if (row < 0) {
      row = ends.length;
      ends.push(item.end);
    } else {
      ends[row] = item.end;
    }
    rowOf.set(item.id, row);
  }
  return { rowOf, rows: Math.max(ends.length, 1) };
}

function shelves(markers: MarkerDraft[], categories: IndexCategory[]): Shelf[] {
  const rows = [...BASE, ...categories.map((category) => ({ key: `index:${category.id}`, label: category.name }))];
  // Keep occupied legacy rows accessible without restoring empty starter shelves.
  for (const marker of markers) {
    const key = marker.attrs?.lane;
    if (!key || key === "unassigned" || rows.some((row) => row.key === key)) continue;
    rows.push({ key, label: key.startsWith("world:") ? key.slice(6) : key === "plot_thread" ? "Threads" : key === "outline" ? "Outline" : "Other events" });
  }
  return rows;
}

function linkedEntity(markerId: number, links: StoryLink[]): number {
  for (const link of links) {
    if (link.from_kind === "entity" && link.from_id === markerId && link.to_kind === "entity") return link.to_id;
    if (link.to_kind === "entity" && link.to_id === markerId && link.from_kind === "entity") return link.from_id;
  }
  return 0;
}

function laneOf(marker: MarkerDraft, links: StoryLink[], entities: EntityRow[], known: Set<string>): string {
  const saved = (marker.attrs?.lane || "").trim();
  if (saved && (saved === "unassigned" || known.has(saved))) return saved;
  const other = marker.id ? linkedEntity(marker.id, links) : 0;
  const entity = entities.find((row) => row.id === other);
  if (!entity) return "unassigned";
  if (entity.entity_type === "world_entry") {
    const name = (entity.attrs?.category || "").trim();
    const key = name ? `world:${name}` : "unassigned";
    return known.has(key) ? key : "unassigned";
  }
  if (entity.entity_type === "outline_item" || entity.entity_type === "outline_stage") return known.has("outline") ? "outline" : "unassigned";
  return known.has(entity.entity_type) ? entity.entity_type : "unassigned";
}

export function TimelineBoard({
  chapters,
  entities,
  notes,
  links,
  categories,
  onAddCategory,
  markers,
  selectedId,
  onSelect,
  onCommit,
  onCreate,
}: {
  chapters: { id: number; title: string }[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  categories: IndexCategory[];
  onAddCategory?: (name: string, type: IndexCategory["feature_type"]) => Promise<void>;
  markers: MarkerDraft[];
  selectedId?: number | null;
  onSelect?: (id: number) => void;
  onCommit?: (marker: MarkerDraft) => void;
  onCreate?: (marker: MarkerDraft) => void;
}) {
  const rows = useMemo(() => shelves(markers, categories), [categories, markers]);
  const known = useMemo(() => new Set(rows.map((row) => row.key)), [rows]);
  const placed = useMemo(() => markers.filter((marker) => marker.id), [markers]);
  const [drag, setDrag] = useState<Drag | null>(null);
  const dragRef = useRef<Drag | null>(null);
  const [composer, setComposer] = useState<MarkerKind | null>(null);
  const [name, setName] = useState("");
  const [categoryName, setCategoryName] = useState("");
  const [categoryType, setCategoryType] = useState<IndexCategory["feature_type"]>("character");
  const [categoryBusy, setCategoryBusy] = useState(false);
  const [categoryError, setCategoryError] = useState("");
  const cleanup = useRef<(() => void) | null>(null);
  useEffect(() => () => cleanup.current?.(), []);

  function laneFor(marker: MarkerDraft) {
    return laneOf(marker, links, entities, known);
  }

  const lanes = useMemo(() => {
    const extra = placed.some((marker) => laneFor(marker) === "unassigned");
    return extra ? [...rows, { key: "unassigned", label: "Unassigned" }] : rows;
    // Lane membership stays fixed during a drag; only the floating event moves.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [placed, rows, links, entities, known]);

  function axisOf(marker: MarkerDraft) {
    if (drag && marker.id === drag.id) return { start: drag.axis, end: drag.end };
    return { start: marker.axis_start, end: marker.axis_end };
  }

  function begin(event: React.PointerEvent, marker: MarkerDraft, mode: Drag["mode"]) {
    if (!marker.id || event.button !== 0) return;
    event.preventDefault();
    event.stopPropagation();
    const track = (event.currentTarget as HTMLElement).closest(".hw-sm-tl-track");
    if (!(track instanceof HTMLElement)) return;
    const origin = event.clientX;
    const originY = event.clientY;
    const width = track.getBoundingClientRect().width || 1;
    const start = marker.axis_start;
    const end = marker.kind === "span" ? marker.axis_end : marker.axis_start;
    const lane = laneOf(marker, links, entities, known);
    const laneBoxes = [...track.closest(".hw-sm-tl")!.querySelectorAll<HTMLElement>("[data-lane]")].map((el) => ({
      key: el.dataset.lane || "", box: el.getBoundingClientRect(),
    }));
    cleanup.current?.();
    const next: Drag = { id: marker.id, axis: start, end, lane, dy: 0, mode };
    dragRef.current = next;
    setDrag(next);
    const move = (ev: PointerEvent) => {
      const dx = ((ev.clientX - origin) / width) * 100;
      const hit = laneBoxes.find(({ box }) => ev.clientY >= box.top && ev.clientY <= box.bottom && ev.clientX >= box.left && ev.clientX <= box.right);
      const laneKey = mode === "move" ? hit?.key || dragRef.current?.lane || lane : lane;
      let axis = start;
      let edge = end;
      if (mode === "start") axis = clamp(start + dx, 0, end - 1);
      else if (mode === "end") edge = clamp(end + dx, start + 1, 100);
      else if (marker.kind === "span") {
        const span = Math.max(1, end - start);
        axis = clamp(start + dx, 0, 100 - span);
        edge = axis + span;
      } else {
        axis = clamp(start + dx, 0, 100);
        edge = axis;
      }
      const live: Drag = { id: marker.id!, axis, end: edge, lane: laneKey, dy: mode === "move" ? ev.clientY - originY : 0, mode };
      dragRef.current = live;
      setDrag(live);
    };
    const finish = (ev: PointerEvent) => {
      if (ev.type !== "pointercancel") move(ev);
      cleanup.current?.();
      const live = dragRef.current;
      dragRef.current = null;
      setDrag(null);
      if (!live || ev.type === "pointercancel") return;
      const moved = Math.abs(live.axis - start) > 0.2 || Math.abs(live.end - end) > 0.2 || live.lane !== lane;
      if (!moved) {
        onSelect?.(marker.id!);
        return;
      }
      onCommit?.({
        ...marker,
        axis_start: live.axis,
        axis_end: marker.kind === "span" ? live.end : live.axis,
        attrs: { ...(marker.attrs || {}), lane: live.lane },
      });
    };
    window.addEventListener("pointermove", move);
    window.addEventListener("pointerup", finish);
    window.addEventListener("pointercancel", finish);
    cleanup.current = () => {
      window.removeEventListener("pointermove", move);
      window.removeEventListener("pointerup", finish);
      window.removeEventListener("pointercancel", finish);
      cleanup.current = null;
    };
  }

  function place(kind: MarkerKind) {
    const title = name.trim();
    if (!title || !onCreate) return;
    const span = kind === "span";
    onCreate({
      name: title,
      summary: "",
      kind,
      axis_start: span ? 18 : 30,
      axis_end: span ? 36 : 30,
      label: "",
      label_end: "",
      track: 0,
      side: -1,
      color: "",
      sort_order: placed.length,
      attrs: { lane: rows[0]?.key || "character" },
    });
    setName("");
    setComposer(null);
  }

  const width = Math.max(chapters.length, 1);
  const empty = placed.length === 0;
  const focused = placed.find((marker) => marker.id === (drag?.id ?? selectedId));
  const focusedAxis = focused ? axisOf(focused) : null;
  return (
    <div className={`hw-sm-tl${drag ? " is-dragging" : ""}`}>
      <div className="hw-sm-tl-tools">
        <p>{empty ? "Start on a row. A point is one moment. A span covers a stretch. Drag either one to place it." : "Drag a point or a span. Drop it on another row to move it."}</p>
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setComposer("point")}>Add point</button>
        <button type="button" className="hw-sm-btn" onClick={() => setComposer("span")}>Add span</button>
        {onAddCategory ? (
          <details>
            <summary>Add row</summary>
            <form className="hw-sm-tl-compose" onSubmit={(event) => {
              event.preventDefault();
              if (!categoryName.trim() || categoryBusy) return;
              setCategoryBusy(true);
              setCategoryError("");
              void onAddCategory(categoryName.trim(), categoryType).then(() => setCategoryName(""))
                .catch((error: unknown) => setCategoryError(error instanceof Error ? error.message : "The row could not be saved."))
                .finally(() => setCategoryBusy(false));
            }}>
              <input aria-label="Row name" required maxLength={80} value={categoryName} onChange={(event) => setCategoryName(event.target.value)} />
              <select aria-label="Row type" value={categoryType} onChange={(event) => setCategoryType(event.target.value as typeof categoryType)}>
                <option value="character">Characters</option><option value="location">Places</option><option value="note">Notes</option>
              </select>
              <button className="hw-sm-btn" disabled={categoryBusy}>Add row</button>
              {categoryError ? <p role="alert">{categoryError}</p> : null}
            </form>
          </details>
        ) : null}
      </div>
      {composer ? (
        <form
          className="hw-sm-tl-compose"
          onSubmit={(event) => {
            event.preventDefault();
            place(composer);
          }}
        >
          <label>
            <span>{composer === "span" ? "Span name" : "Point name"}</span>
            <input autoFocus value={name} placeholder={composer === "span" ? "Name the stretch" : "Name the moment"} aria-label={composer === "span" ? "Span name" : "Point name"} onChange={(event) => setName(event.target.value)} />
          </label>
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={!name.trim()}>Place on timeline</button>
          <button type="button" className="hw-sm-btn" onClick={() => setComposer(null)}>Cancel</button>
        </form>
      ) : null}
      <div className="hw-sm-tl-plot" role="region" aria-label="Timeline plot" tabIndex={0}>
        <div className="hw-sm-tl-axis">
          <div className="hw-sm-tl-name">Lanes</div>
          <div className="hw-sm-tl-scale">
            <div className="hw-sm-tl-scale-heading">
              <strong>Story progress</strong>
              {focused && focusedAxis ? <span>{positionLabel(focused.kind, focusedAxis.start, focusedAxis.end)}</span> : null}
            </div>
            {chapters.length ? (
              <div className="hw-sm-tl-chapters">
                {chapters.map((chapter, index) => (
                  <span className="hw-sm-tl-ch" key={chapter.id} title={chapter.title} style={{ left: `${(index / width) * 100}%`, width: `${100 / width}%` }}>
                    <b>{chapter.title}</b>
                  </span>
                ))}
              </div>
            ) : null}
            <div className="hw-sm-tl-ruler">
              {TICKS.map((tick) => (
                <span key={tick} className={tick === 0 ? "is-start" : tick === 100 ? "is-end" : undefined} style={{ left: `${tick}%` }}>{tick}%</span>
              ))}
            </div>
          </div>
        </div>
        <div className="hw-sm-tl-lanes">
          {lanes.map((lane) => {
            const mine = placed.filter((marker) => laneFor(marker) === lane.key);
            const packed = packRows(mine.map((marker) => {
              const start = marker.axis_start;
              const span = marker.kind === "span";
              return {
                id: marker.id || 0,
                start: !span && start >= 50 ? start - 14 : start,
                end: span ? marker.axis_end : start >= 50 ? start : start + 14,
              };
            }));
            return (
              <div className={`hw-sm-tl-lane${drag?.lane === lane.key ? " is-hot" : ""}${mine.some((marker) => marker.id === drag?.id) ? " is-source" : ""}`} key={lane.key} data-lane={lane.key}>
                <div className="hw-sm-tl-name" title={lane.label}>{lane.label}</div>
                <div className="hw-sm-tl-track" style={{ minHeight: `${Math.max(40, 4 + packed.rows * 24)}px` }}>
                  {mine.map((marker) => {
                    const span = marker.kind === "span";
                    const axis = axisOf(marker);
                    const position = positionLabel(marker.kind, axis.start, axis.end);
                    const tone = marker.color ? { ["--ev" as string]: marker.color } : undefined;
                    return (
                      <div
                        key={marker.id}
                        className={`hw-sm-tl-ev${span ? " is-span" : " is-point"}${!span && axis.start >= 50 ? " is-label-left" : ""}${marker.id === selectedId ? " is-on" : ""}${drag?.id === marker.id ? " is-dragging" : ""}`}
                        title={`${marker.name}: ${position}`}
                        style={{
                          left: `${axis.start}%`,
                          width: span ? `${axis.end - axis.start}%` : undefined,
                          ["--row" as string]: packed.rowOf.get(marker.id || 0) || 0,
                          transform: drag && marker.id === drag.id ? `translateY(${drag.dy}px)` : undefined,
                          ...tone,
                        }}
                        onPointerDown={(event) => begin(event, marker, "move")}
                      >
                        {span ? (
                          <button type="button" className="hw-sm-tl-resize is-start" aria-label={`Resize start of ${marker.name}`} onPointerDown={(event) => begin(event, marker, "start")} />
                        ) : <i />}
                        <b>{marker.name}</b>
                        {span ? (
                          <button type="button" className="hw-sm-tl-resize is-end" aria-label={`Resize end of ${marker.name}`} onPointerDown={(event) => begin(event, marker, "end")} />
                        ) : null}
                        <span className="hw-sm-tl-endpoint-guide is-start" aria-hidden="true" />
                        {span ? <span className="hw-sm-tl-endpoint-guide is-end" aria-hidden="true" /> : null}
                      </div>
                    );
                  })}
                </div>
              </div>
            );
          })}
        </div>
      </div>
      {notes.length === 0 ? null : <p className="hw-sm-tl-foot">{notes.length === 1 ? "1 note is in the Index." : `${notes.length} notes are in the Index.`} Open Pieces to read them.</p>}
    </div>
  );
}
