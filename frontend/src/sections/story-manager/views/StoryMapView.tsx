import { useCallback, useEffect, useMemo, useRef, useState, type PointerEvent as ReactPointerEvent } from "react";
import { kindLabel, linkedTo } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";

type MapObject = { kind: string; id: number; title: string; sort: number };

const FILTERS = [
  { id: "", label: "All" },
  { id: "character", label: "Characters" },
  { id: "plot_thread", label: "Plot threads" },
  { id: "chapter", label: "Chapters" },
  { id: "location", label: "Locations" },
  { id: "timeline_event", label: "Timeline" },
  { id: "world_entry", label: "World" },
  { id: "note", label: "Notes" },
];

export type MarkerKind = "point" | "span";

export type MarkerDraft = {
  id?: number;
  name: string;
  summary: string;
  kind: MarkerKind;
  axis_start: number;
  axis_end: number;
  label: string;
  label_end: string;
  track: number;
  color: string;
  sort_order: number;
  updated_at?: string;
  attrs?: Record<string, string>;
  body?: string;
};

export type LinkTarget = { kind: "note" | "chapter" | "entity"; id: number; title: string; label: string };

type StoryMapViewProps = {
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  mode: "relations" | "timeline";
  listFocus?: string;
  listFocusToken?: number;
  onMode: (mode: "relations" | "timeline") => void;
  onOpen: (kind: string, id: number) => void;
  onSaveMarker: (marker: MarkerDraft) => void | Promise<void>;
  onLinkMarker: (markerId: number, target: LinkTarget) => void | Promise<void>;
  onUnlink: (linkId: number) => void | Promise<void>;
  onMigrateMarkers?: (markers: MarkerDraft[]) => void | Promise<void>;
};

const AXIS_MIN = 0;
const AXIS_MAX = 100;
const LINK_ROLES = new Set(["timeline", "placed", "related", "appears"]);

export function StoryMapView({
  chapters,
  entities,
  notes,
  links,
  mode,
  listFocus = "",
  listFocusToken = 0,
  onMode,
  onOpen,
  onSaveMarker,
  onLinkMarker,
  onUnlink,
  onMigrateMarkers,
}: StoryMapViewProps) {
  const objects = useMemo(() => collect(chapters, entities, notes), [chapters, entities, notes]);
  const [filter, setFilter] = useState(listFocus);
  useEffect(() => {
    if (listFocus) setFilter(listFocus);
  }, [listFocus, listFocusToken]);
  const [selected, setSelected] = useState<MapObject | null>(null);
  const visible = filter ? objects.filter((row) => row.kind === filter) : objects;
  const events = useMemo(
    () => entities.filter((row) => row.entity_type === "timeline_event").slice().sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name)),
    [entities],
  );
  const markers = useMemo(() => events.map((row, index) => normalizeMarker(row, index, events.length)), [events]);
  const migratedRef = useRef(false);

  useEffect(() => {
    if (migratedRef.current || !onMigrateMarkers || events.length === 0) return;
    const needs = markers.filter((_marker, index) => {
      const raw = events[index];
      return !raw?.attrs?.axis_start || !raw?.attrs?.kind;
    });
    if (needs.length === 0) {
      migratedRef.current = true;
      return;
    }
    migratedRef.current = true;
    void onMigrateMarkers(needs);
  }, [events, markers, onMigrateMarkers]);

  const current = selected && visible.some((row) => row.kind === selected.kind && row.id === selected.id) ? selected : null;
  const neighbors = current
    ? linkedTo(
        links,
        current.kind === "chapter" || current.kind === "note" ? current.kind : "entity",
        current.id,
        chapters,
        entities,
        notes,
      )
    : [];

  return (
    <section className="hw-sm-map">
      <div className="hw-sm-group-head">
        <div>
          <h2>Story map</h2>
          <p className="hw-sm-meta">
            {mode === "timeline"
              ? "Chronology lives on the timeline. Add points and spans on the axis; link notes when you want â€” they are optional."
              : "Pick a type, then select an item to see what it connects to. Open it when you want to edit."}
          </p>
        </div>
        <div className="hw-sm-inline">
          <button type="button" className={`hw-sm-btn${mode === "relations" ? " is-active" : ""}`} onClick={() => onMode("relations")}>Relationships</button>
          <button type="button" className={`hw-sm-btn${mode === "timeline" ? " is-active" : ""}`} onClick={() => onMode("timeline")}>Timeline</button>
        </div>
      </div>
      {mode === "timeline" ? (
        <TimelineCanvas
          markers={markers}
          entities={entities}
          notes={notes}
          chapters={chapters}
          links={links}
          onOpen={onOpen}
          onSaveMarker={onSaveMarker}
          onLinkMarker={onLinkMarker}
          onUnlink={onUnlink}
        />
      ) : (
        <div className="hw-sm-map-grid">
          <div>
            <div className="hw-sm-filters" role="tablist" aria-label="Object types">
              {FILTERS.map((item) => (
                <button key={item.id || "all"} type="button" className={`hw-sm-btn${filter === item.id ? " is-active" : ""}`} onClick={() => setFilter(item.id)}>
                  {item.label}
                </button>
              ))}
            </div>
            {visible.length === 0 ? <p className="hw-sm-meta">Nothing in this story matches that filter.</p> : null}
            <ul className="hw-sm-map-list">
              {visible.map((row) => (
                <li key={`${row.kind}-${row.id}`}>
                  <button type="button" className={current && current.kind === row.kind && current.id === row.id ? "is-active" : ""} onClick={() => setSelected(row)}>
                    <span>{kindLabel(row.kind)}</span>
                    <strong>{row.title}</strong>
                  </button>
                </li>
              ))}
            </ul>
          </div>
          {current ? (
            <>
              <button type="button" className="hw-sm-inspect-backdrop" aria-label="Close inspection" onClick={() => setSelected(null)} />
              <aside className="hw-sm-inspect" role="dialog" aria-label={current.title}>
                <button type="button" className="hw-sm-btn" onClick={() => setSelected(null)}>Close</button>
                <p className="hw-sm-kicker">{kindLabel(current.kind)}</p>
                <h3>{current.title}</h3>
                {neighbors.length === 0 ? <p className="hw-sm-meta">No links yet.</p> : null}
                <ul>
                  {neighbors.map((ref) => (
                    <li key={`${ref.kind}-${ref.id}-${ref.role || ""}`}>
                      <button type="button" onClick={() => onOpen(ref.kind, ref.id)}>
                        <span>{kindLabel(ref.kind)}{ref.role && ref.role !== "appears" && ref.role !== "related" ? ` Â· ${ref.role}` : ""}</span>
                        <strong>{ref.title}</strong>
                      </button>
                    </li>
                  ))}
                </ul>
                <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => onOpen(current.kind, current.id)}>
                  Open {kindLabel(current.kind).toLowerCase()}
                </button>
              </aside>
            </>
          ) : null}
        </div>
      )}
    </section>
  );
}

function TimelineCanvas({
  markers,
  entities,
  notes,
  chapters,
  links,
  onOpen,
  onSaveMarker,
  onLinkMarker,
  onUnlink,
}: {
  markers: MarkerDraft[];
  entities: EntityRow[];
  notes: NoteRow[];
  chapters: ChapterRow[];
  links: StoryLink[];
  onOpen: (kind: string, id: number) => void;
  onSaveMarker: (marker: MarkerDraft) => void | Promise<void>;
  onLinkMarker: (markerId: number, target: LinkTarget) => void | Promise<void>;
  onUnlink: (linkId: number) => void | Promise<void>;
}) {
  const railRef = useRef<HTMLDivElement | null>(null);
  const [zoom, setZoom] = useState(1);
  const [pan, setPan] = useState(0);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [composer, setComposer] = useState<null | { kind: MarkerKind }>(null);
  const [local, setLocal] = useState<Record<number, Partial<MarkerDraft>>>({});
  const dragRef = useRef<null | {
    id: number;
    mode: "move" | "resize-start" | "resize-end" | "pan";
    originX: number;
    start: number;
    end: number;
    pan0: number;
  }>(null);
  const [draggingId, setDraggingId] = useState<number | null>(null);

  const view = useMemo(() => {
    const span = AXIS_MAX / zoom;
    const start = clamp(pan, AXIS_MIN, Math.max(AXIS_MIN, AXIS_MAX - span));
    return { start, end: start + span };
  }, [pan, zoom]);

  const display = useMemo(
    () =>
      markers.map((marker) => {
        const patch = marker.id ? local[marker.id] : undefined;
        return patch ? { ...marker, ...patch } : marker;
      }),
    [markers, local],
  );

  const lanes = useMemo(() => assignLanes(display), [display]);
  const selected = display.find((row) => row.id === selectedId) || null;
  const selectedLinks = selected?.id
    ? links.filter(
        (link) =>
          LINK_ROLES.has(link.link_role) &&
          ((link.from_kind === "entity" && link.from_id === selected.id) || (link.to_kind === "entity" && link.to_id === selected.id)),
      )
    : [];

  const linkTargets = useMemo(() => {
    const used = new Set(
      selectedLinks.map((link) => {
        if (link.from_kind === "entity" && link.from_id === selected?.id) return `${link.to_kind}:${link.to_id}`;
        return `${link.from_kind}:${link.from_id}`;
      }),
    );
    const rows: LinkTarget[] = [];
    notes.forEach((note) => {
      const key = `note:${note.id}`;
      if (!used.has(key)) rows.push({ kind: "note", id: note.id, title: note.title, label: "Note" });
    });
    chapters.forEach((chapter) => {
      const key = `chapter:${chapter.id}`;
      if (!used.has(key)) rows.push({ kind: "chapter", id: chapter.id, title: chapter.title || "Untitled chapter", label: "Chapter" });
    });
    entities
      .filter((row) => row.entity_type !== "timeline_event" && row.entity_type !== "outline_stage")
      .forEach((row) => {
        const key = `entity:${row.id}`;
        if (!used.has(key)) rows.push({ kind: "entity", id: row.id, title: row.name, label: kindLabel(row.entity_type) });
      });
    return rows;
  }, [chapters, entities, notes, selected?.id, selectedLinks]);

  const ticks = useMemo(() => buildTicks(display, view.start, view.end), [display, view.end, view.start]);

  function percent(axis: number) {
    const span = view.end - view.start || 1;
    return ((axis - view.start) / span) * 100;
  }

  const persist = useCallback(
    (marker: MarkerDraft) => {
      if (marker.id) {
        setLocal((prev) => {
          const next = { ...prev };
          delete next[marker.id!];
          return next;
        });
      }
      void onSaveMarker(marker);
    },
    [onSaveMarker],
  );

  function patchLocal(id: number, patch: Partial<MarkerDraft>) {
    setLocal((prev) => ({ ...prev, [id]: { ...(prev[id] || {}), ...patch } }));
  }

  function onPointerDownMarker(event: ReactPointerEvent, marker: MarkerDraft, mode: "move" | "resize-start" | "resize-end") {
    if (!marker.id) return;
    event.preventDefault();
    event.stopPropagation();
    (event.target as HTMLElement).setPointerCapture?.(event.pointerId);
    dragRef.current = {
      id: marker.id,
      mode,
      originX: event.clientX,
      start: marker.axis_start,
      end: marker.axis_end,
      pan0: pan,
    };
    setDraggingId(marker.id);
    setSelectedId(marker.id);
  }

  function onPointerDownRail(event: ReactPointerEvent) {
    if ((event.target as HTMLElement).closest(".hw-sm-tl-marker, .hw-sm-tl-sheet, .hw-sm-tl-toolbar, button, a, input, textarea, select, label")) return;
    dragRef.current = {
      id: 0,
      mode: "pan",
      originX: event.clientX,
      start: 0,
      end: 0,
      pan0: pan,
    };
    (event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId);
  }

  function onPointerMove(event: ReactPointerEvent) {
    const drag = dragRef.current;
    if (!drag) return;
    const el = railRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const deltaAxis = ((event.clientX - drag.originX) / Math.max(rect.width, 1)) * (view.end - view.start);

    if (drag.mode === "pan") {
      const span = AXIS_MAX / zoom;
      setPan(clamp(drag.pan0 - deltaAxis, AXIS_MIN, Math.max(AXIS_MIN, AXIS_MAX - span)));
      return;
    }

    const marker = display.find((row) => row.id === drag.id);
    if (!marker) return;

    if (drag.mode === "move") {
      if (marker.kind === "span") {
        const width = Math.max(1, drag.end - drag.start);
        const nextStart = clamp(drag.start + deltaAxis, AXIS_MIN, AXIS_MAX - width);
        patchLocal(drag.id, { axis_start: roundAxis(nextStart), axis_end: roundAxis(nextStart + width) });
      } else {
        patchLocal(drag.id, { axis_start: roundAxis(clamp(drag.start + deltaAxis, AXIS_MIN, AXIS_MAX)) });
      }
      return;
    }

    if (drag.mode === "resize-start") {
      const nextStart = clamp(drag.start + deltaAxis, AXIS_MIN, drag.end - 1);
      patchLocal(drag.id, { axis_start: roundAxis(nextStart) });
      return;
    }

    if (drag.mode === "resize-end") {
      const nextEnd = clamp(drag.end + deltaAxis, drag.start + 1, AXIS_MAX);
      patchLocal(drag.id, { axis_end: roundAxis(nextEnd) });
    }
  }

  function onPointerUp() {
    const drag = dragRef.current;
    dragRef.current = null;
    setDraggingId(null);
    if (!drag || drag.mode === "pan" || !drag.id) return;
    const marker = display.find((row) => row.id === drag.id);
    const patch = local[drag.id];
    if (!marker) return;
    const next = { ...marker, ...(patch || {}) };
    if (next.axis_start === drag.start && next.axis_end === drag.end) return;
    persist(next);
  }

  function nudge(marker: MarkerDraft, delta: number) {
    if (!marker.id) return;
    if (marker.kind === "span") {
      const width = Math.max(1, marker.axis_end - marker.axis_start);
      const nextStart = clamp(marker.axis_start + delta, AXIS_MIN, AXIS_MAX - width);
      persist({ ...marker, axis_start: roundAxis(nextStart), axis_end: roundAxis(nextStart + width) });
    } else {
      persist({ ...marker, axis_start: roundAxis(clamp(marker.axis_start + delta, AXIS_MIN, AXIS_MAX)) });
    }
  }

  function createMarker(kind: MarkerKind, draft: { name: string; label: string; label_end: string; summary: string }) {
    const mid = (view.start + view.end) / 2;
    const axis_start = roundAxis(clamp(mid - (kind === "span" ? 6 : 0), AXIS_MIN, AXIS_MAX));
    const axis_end = kind === "span" ? roundAxis(clamp(axis_start + 12, axis_start + 1, AXIS_MAX)) : axis_start;
    void onSaveMarker({
      name: draft.name,
      summary: draft.summary,
      kind,
      axis_start,
      axis_end,
      label: draft.label,
      label_end: draft.label_end,
      track: 0,
      color: "",
      sort_order: markers.length + 1,
    });
    setComposer(null);
  }

  return (
    <div className="hw-sm-tl">
      <div className="hw-sm-tl-toolbar">
        <div className="hw-sm-inline">
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setComposer({ kind: "point" })}>Add point</button>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setComposer({ kind: "span" })}>Add span</button>
        </div>
        <div className="hw-sm-inline hw-sm-tl-zoom">
          <span className="hw-sm-kicker">Axis</span>
          <button type="button" className="hw-sm-btn" aria-label="Zoom out" onClick={() => setZoom((value) => clamp(Number((value - 0.25).toFixed(2)), 0.75, 4))}>Zoom out</button>
          <button type="button" className="hw-sm-btn" aria-label="Zoom in" onClick={() => setZoom((value) => clamp(Number((value + 0.25).toFixed(2)), 0.75, 4))}>Zoom in</button>
          <button
            type="button"
            className="hw-sm-btn"
            onClick={() => {
              setZoom(1);
              setPan(0);
            }}
          >
            Reset view
          </button>
        </div>
      </div>

      {composer ? (
        <MarkerComposer
          kind={composer.kind}
          onCancel={() => setComposer(null)}
          onSubmit={(draft) => createMarker(composer.kind, draft)}
        />
      ) : null}

      <div
        className="hw-sm-tl-canvas"
        ref={railRef}
        onPointerDown={onPointerDownRail}
        onPointerMove={onPointerMove}
        onPointerUp={onPointerUp}
        onPointerCancel={onPointerUp}
        role="region"
        aria-label="Story timeline axis"
      >
        <div className="hw-sm-tl-glow" aria-hidden="true" />
        <div className="hw-sm-tl-rail" style={{ minHeight: `${Math.max(8, lanes.max + 1) * 3.4}rem` }}>
          <div className="hw-sm-tl-axis-line" aria-hidden="true" />
          <div className="hw-sm-tl-ticks" aria-hidden="true">
            {ticks.map((tick) => (
              <div key={tick.key} className="hw-sm-tl-tick" style={{ left: `${percent(tick.axis)}%` }}>
                <span>{tick.label}</span>
              </div>
            ))}
          </div>

          {display.length === 0 && !composer ? (
            <div className="hw-sm-tl-empty">
              <p className="hw-sm-kicker">Your chronology</p>
              <h3>Place the story in time</h3>
              <p className="hw-sm-meta">
                Add a <strong>point</strong> for an instant (Day 1, the vow) or a <strong>span</strong> for an interval (Act II, the siege).
                Link a note or chapter later â€” markers stand alone on the axis.
              </p>
              <div className="hw-sm-inline">
                <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setComposer({ kind: "point" })}>Add a point</button>
                <button type="button" className="hw-sm-btn" onClick={() => setComposer({ kind: "span" })}>Add a span</button>
              </div>
            </div>
          ) : null}

          {display.map((marker) => {
            if (!marker.id) return null;
            const lane = lanes.byId[marker.id] ?? 0;
            const left = percent(marker.axis_start);
            const width = marker.kind === "span" ? Math.max(percent(marker.axis_end) - left, 1.2) : 0;
            const top = 2.6 + lane * 3.35;
            const timeLabel =
              marker.kind === "span"
                ? [marker.label || formatAxis(marker.axis_start), marker.label_end || formatAxis(marker.axis_end)].filter(Boolean).join(" â†’ ")
                : marker.label || formatAxis(marker.axis_start);
            return (
              <article
                key={marker.id}
                className={`hw-sm-tl-marker hw-sm-tl-marker--${marker.kind}${selectedId === marker.id ? " is-selected" : ""}${draggingId === marker.id ? " is-dragging" : ""}`}
                style={
                  marker.kind === "span"
                    ? { left: `${left}%`, width: `${width}%`, top: `${top}rem` }
                    : { left: `${left}%`, top: `${top}rem` }
                }
                onPointerDown={(event) => onPointerDownMarker(event, marker, "move")}
                onClick={() => {
                  setSelectedId(marker.id!);
                  setSheetOpen(true);
                }}
                onDoubleClick={() => onOpen("timeline_event", marker.id!)}
              >
                {marker.kind === "span" ? (
                  <>
                    <button
                      type="button"
                      className="hw-sm-tl-handle hw-sm-tl-handle--start"
                      aria-label={`Resize start of ${marker.name}`}
                      onPointerDown={(event) => onPointerDownMarker(event, marker, "resize-start")}
                    />
                    <div className="hw-sm-tl-span-body">
                      <p className="hw-sm-tl-when">{timeLabel}</p>
                      <h3>{marker.name}</h3>
                    </div>
                    <button
                      type="button"
                      className="hw-sm-tl-handle hw-sm-tl-handle--end"
                      aria-label={`Resize end of ${marker.name}`}
                      onPointerDown={(event) => onPointerDownMarker(event, marker, "resize-end")}
                    />
                  </>
                ) : (
                  <>
                    <span className="hw-sm-tl-dot" aria-hidden="true" />
                    <div className="hw-sm-tl-point-card">
                      <p className="hw-sm-tl-when">{timeLabel}</p>
                      <h3>{marker.name}</h3>
                    </div>
                  </>
                )}
              </article>
            );
          })}
        </div>
      </div>

      {selected ? (
        <MarkerSheet
          marker={selected}
          open={sheetOpen}
          links={selectedLinks}
          entities={entities}
          notes={notes}
          chapters={chapters}
          targets={linkTargets}
          onClose={() => setSheetOpen(false)}
          onOpenRecord={() => onOpen("timeline_event", selected.id!)}
          onSave={(draft) => persist({ ...selected, ...draft })}
          onNudge={(delta) => nudge(selected, delta)}
          onLink={(target) => selected.id && void onLinkMarker(selected.id, target)}
          onUnlink={(linkId) => void onUnlink(linkId)}
          onOpenLinked={(kind, id) => onOpen(kind, id)}
        />
      ) : (
        <p className="hw-sm-meta hw-sm-tl-hint">Drag the canvas to pan. Drag a marker to move it; drag span edges to resize. On phone, tap a marker to edit time in the sheet.</p>
      )}
    </div>
  );
}

function MarkerComposer({
  kind,
  onCancel,
  onSubmit,
}: {
  kind: MarkerKind;
  onCancel: () => void;
  onSubmit: (draft: { name: string; label: string; label_end: string; summary: string }) => void;
}) {
  const [name, setName] = useState("");
  const [label, setLabel] = useState("");
  const [labelEnd, setLabelEnd] = useState("");
  const [summary, setSummary] = useState("");
  return (
    <form
      className="hw-sm-tl-composer"
      onSubmit={(event) => {
        event.preventDefault();
        if (!name.trim()) return;
        onSubmit({ name: name.trim(), label: label.trim(), label_end: labelEnd.trim(), summary: summary.trim() });
      }}
    >
      <p className="hw-sm-kicker">{kind === "span" ? "New span" : "New point"}</p>
      <label>
        <span>Label on axis</span>
        <input value={label} placeholder={kind === "span" ? "Act II Â· begins" : "Day 1, midwinter"} onChange={(event) => setLabel(event.target.value)} />
      </label>
      {kind === "span" ? (
        <label>
          <span>End label</span>
          <input value={labelEnd} placeholder="Act II Â· ends" onChange={(event) => setLabelEnd(event.target.value)} />
        </label>
      ) : null}
      <label>
        <span>{kind === "span" ? "Span name" : "Point name"}</span>
        <input value={name} required placeholder="What happens" onChange={(event) => setName(event.target.value)} autoFocus />
      </label>
      <label>
        <span>Notes (optional)</span>
        <textarea rows={3} value={summary} placeholder="Optional plan text â€” not required to exist on the axis" onChange={(event) => setSummary(event.target.value)} />
      </label>
      <div className="hw-sm-inline">
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Place on timeline</button>
        <button type="button" className="hw-sm-btn" onClick={onCancel}>Cancel</button>
      </div>
    </form>
  );
}

function MarkerSheet({
  marker,
  open,
  links,
  entities,
  notes,
  chapters,
  targets,
  onClose,
  onOpenRecord,
  onSave,
  onNudge,
  onLink,
  onUnlink,
  onOpenLinked,
}: {
  marker: MarkerDraft;
  open: boolean;
  links: StoryLink[];
  entities: EntityRow[];
  notes: NoteRow[];
  chapters: ChapterRow[];
  targets: LinkTarget[];
  onClose: () => void;
  onOpenRecord: () => void;
  onSave: (draft: Partial<MarkerDraft>) => void;
  onNudge: (delta: number) => void;
  onLink: (target: LinkTarget) => void;
  onUnlink: (linkId: number) => void;
  onOpenLinked: (kind: string, id: number) => void;
}) {
  const [name, setName] = useState(marker.name);
  const [label, setLabel] = useState(marker.label);
  const [labelEnd, setLabelEnd] = useState(marker.label_end);
  const [summary, setSummary] = useState(marker.summary);
  const [kind, setKind] = useState<MarkerKind>(marker.kind);
  const [linkId, setLinkId] = useState("");

  useEffect(() => {
    setName(marker.name);
    setLabel(marker.label);
    setLabelEnd(marker.label_end);
    setSummary(marker.summary);
    setKind(marker.kind);
  }, [marker]);

  void open;

  return (
    <aside className="hw-sm-tl-sheet is-open" aria-label="Marker details">
      <div className="hw-sm-tl-sheet__head">
        <div>
          <p className="hw-sm-kicker">{kind === "span" ? "Span" : "Point"}</p>
          <h3>{marker.name}</h3>
        </div>
        <button type="button" className="hw-sm-btn hw-sm-tl-sheet__close" onClick={onClose}>Close</button>
      </div>
      <form
        className="hw-sm-tl-sheet__form"
        onSubmit={(event) => {
          event.preventDefault();
          onSave({
            name: name.trim() || marker.name,
            label: label.trim(),
            label_end: labelEnd.trim(),
            summary: summary.trim(),
            kind,
            axis_end: kind === "span" ? Math.max(marker.axis_end, marker.axis_start + 1) : marker.axis_start,
          });
        }}
      >
        <label>
          <span>Kind</span>
          <select value={kind} onChange={(event) => setKind(event.target.value as MarkerKind)}>
            <option value="point">Point</option>
            <option value="span">Span</option>
          </select>
        </label>
        <label>
          <span>Axis label</span>
          <input value={label} placeholder="Day 1 / Year 3 / Act II" onChange={(event) => setLabel(event.target.value)} />
        </label>
        {kind === "span" ? (
          <label>
            <span>End label</span>
            <input value={labelEnd} onChange={(event) => setLabelEnd(event.target.value)} />
          </label>
        ) : null}
        <label>
          <span>Name</span>
          <input value={name} required onChange={(event) => setName(event.target.value)} />
        </label>
        <label>
          <span>Summary</span>
          <textarea rows={3} value={summary} onChange={(event) => setSummary(event.target.value)} />
        </label>
        <div className="hw-sm-inline">
          <button type="button" className="hw-sm-btn" aria-label="Nudge earlier" onClick={() => onNudge(-1)}>Nudge earlier</button>
          <button type="button" className="hw-sm-btn" aria-label="Nudge later" onClick={() => onNudge(1)}>Nudge later</button>
        </div>
        <p className="hw-sm-meta">Axis {formatAxis(marker.axis_start)}{kind === "span" ? ` â†’ ${formatAxis(marker.axis_end)}` : ""} (story-relative)</p>
        <div className="hw-sm-inline">
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Save marker</button>
          <button type="button" className="hw-sm-btn" onClick={onOpenRecord}>Open record</button>
        </div>
      </form>

      <div className="hw-sm-tl-links">
        <h4>Links</h4>
        <p className="hw-sm-meta">Optional. Unlinking does not remove the marker or its place in time.</p>
        {links.length === 0 ? <p className="hw-sm-meta">No notes, chapters, or entities linked yet.</p> : null}
        <ul>
          {links.map((link) => {
            const otherKind = link.from_kind === "entity" && link.from_id === marker.id ? link.to_kind : link.from_kind;
            const otherId = link.from_kind === "entity" && link.from_id === marker.id ? link.to_id : link.from_id;
            const title = resolveTitle(otherKind, otherId, notes, chapters, entities);
            return (
              <li key={link.id}>
                <button type="button" className="hw-sm-text-btn" onClick={() => onOpenLinked(otherKind === "entity" ? entityTypeOf(otherId, entities) : otherKind, otherId)}>
                  {title}
                </button>
                <button type="button" className="hw-sm-text-btn" onClick={() => onUnlink(link.id)}>Unlink</button>
              </li>
            );
          })}
        </ul>
        {targets.length ? (
          <div className="hw-sm-inline">
            <select value={linkId} onChange={(event) => setLinkId(event.target.value)} aria-label="Link target">
              <option value="">Link a note, chapter, or entityâ€¦</option>
              {targets.slice(0, 80).map((target) => (
                <option key={`${target.kind}-${target.id}`} value={`${target.kind}:${target.id}`}>
                  {target.label}: {target.title}
                </option>
              ))}
            </select>
            <button
              type="button"
              className="hw-sm-btn"
              disabled={!linkId}
              onClick={() => {
                const target = targets.find((row) => `${row.kind}:${row.id}` === linkId);
                if (!target) return;
                onLink(target);
                setLinkId("");
              }}
            >
              Link
            </button>
          </div>
        ) : null}
      </div>
    </aside>
  );
}

export function normalizeMarker(entity: EntityRow, index: number, total: number): MarkerDraft {
  const kind: MarkerKind = entity.attrs.kind === "span" ? "span" : "point";
  const parsedStart = Number.parseFloat(entity.attrs.axis_start || "");
  const parsedEnd = Number.parseFloat(entity.attrs.axis_end || "");
  const fallback = total <= 1 ? 20 : roundAxis((index / Math.max(total - 1, 1)) * 80 + 10);
  const axis_start = Number.isFinite(parsedStart) ? clamp(parsedStart, AXIS_MIN, AXIS_MAX) : fallback;
  const axis_end =
    kind === "span"
      ? Number.isFinite(parsedEnd)
        ? clamp(parsedEnd, axis_start + 1, AXIS_MAX)
        : clamp(axis_start + 12, axis_start + 1, AXIS_MAX)
      : axis_start;
  const label = entity.attrs.label || entity.attrs.when || "";
  const label_end = entity.attrs.label_end || "";
  const track = Number.parseInt(entity.attrs.track || "0", 10) || 0;
  return {
    id: entity.id,
    name: entity.name,
    summary: entity.summary || plain(entity.body),
    kind,
    axis_start,
    axis_end,
    label,
    label_end,
    track,
    color: entity.attrs.color || "",
    sort_order: entity.sort_order,
    updated_at: entity.updated_at,
    attrs: entity.attrs,
    body: entity.body,
  };
}

export function markerAttrs(marker: MarkerDraft): Record<string, string> {
  const attrs: Record<string, string> = {
    ...(marker.attrs || {}),
    kind: marker.kind,
    axis_start: String(roundAxis(marker.axis_start)),
    axis_end: String(roundAxis(marker.kind === "span" ? marker.axis_end : marker.axis_start)),
    label: marker.label,
    label_end: marker.label_end,
    track: String(marker.track || 0),
  };
  if (marker.color) attrs.color = marker.color;
  if (marker.label && !attrs.when) attrs.when = marker.label;
  return attrs;
}

function assignLanes(markers: MarkerDraft[]) {
  const sorted = markers
    .slice()
    .filter((row) => row.id)
    .sort((a, b) => a.axis_start - b.axis_start || (a.axis_end - a.axis_start) - (b.axis_end - b.axis_start));
  const ends: number[] = [];
  const byId: Record<number, number> = {};
  sorted.forEach((marker) => {
    const start = marker.axis_start;
    const end = marker.kind === "span" ? marker.axis_end : marker.axis_start + 0.8;
    let lane = ends.findIndex((busy) => busy <= start);
    if (lane < 0) {
      lane = ends.length;
      ends.push(end);
    } else {
      ends[lane] = end;
    }
    byId[marker.id!] = lane;
  });
  return { byId, max: Math.max(0, ends.length - 1) };
}

function buildTicks(markers: MarkerDraft[], start: number, end: number) {
  const labeled = markers
    .filter((marker) => marker.label)
    .map((marker) => ({ key: `m-${marker.id}-a`, axis: marker.axis_start, label: marker.label }));
  const ends = markers
    .filter((marker) => marker.kind === "span" && marker.label_end)
    .map((marker) => ({ key: `m-${marker.id}-b`, axis: marker.axis_end, label: marker.label_end }));
  const auto = [0, 25, 50, 75, 100]
    .filter((axis) => axis >= start && axis <= end)
    .map((axis) => ({ key: `a-${axis}`, axis, label: formatAxis(axis) }));
  const merged = [...labeled, ...ends];
  if (merged.length < 2) merged.push(...auto);
  return merged
    .filter((tick) => tick.axis >= start - 1 && tick.axis <= end + 1)
    .sort((a, b) => a.axis - b.axis)
    .filter((tick, index, list) => index === 0 || Math.abs(tick.axis - list[index - 1].axis) > 1.5)
    .slice(0, 12);
}

function resolveTitle(kind: string, id: number, notes: NoteRow[], chapters: ChapterRow[], entities: EntityRow[]) {
  if (kind === "note") return notes.find((row) => row.id === id)?.title || `Note #${id}`;
  if (kind === "chapter") return chapters.find((row) => row.id === id)?.title || `Chapter #${id}`;
  return entities.find((row) => row.id === id)?.name || `Entity #${id}`;
}

function entityTypeOf(id: number, entities: EntityRow[]) {
  return entities.find((row) => row.id === id)?.entity_type || "entity";
}

function formatAxis(value: number) {
  return `Axis ${roundAxis(value)}`;
}

function roundAxis(value: number) {
  return Math.round(value * 10) / 10;
}

function clamp(value: number, min: number, max: number) {
  return Math.min(max, Math.max(min, value));
}

function plain(value: string) {
  return value.replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
}

function collect(chapters: ChapterRow[], entities: EntityRow[], notes: NoteRow[]): MapObject[] {
  const rows: MapObject[] = [];
  chapters.forEach((chapter, index) => rows.push({ kind: "chapter", id: chapter.id, title: chapter.title || "Untitled chapter", sort: index }));
  entities
    .filter((entity) => entity.entity_type !== "outline_stage" && entity.entity_type !== "outline_item")
    .forEach((entity) => rows.push({ kind: entity.entity_type, id: entity.id, title: entity.name, sort: entity.sort_order }));
  notes.forEach((note) => rows.push({ kind: "note", id: note.id, title: note.title, sort: 0 }));
  return rows;
}
