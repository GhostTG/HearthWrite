import { useCallback, useEffect, useMemo, useRef, useState, type PointerEvent as ReactPointerEvent } from "react";
import { kindLabel, linkedTo, noteTitle } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import "./timeline-guides.css";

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
  /** -1 = above axis, 1 = below. Persisted as attrs.side. */
  side: -1 | 1;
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
  onLinkMarker: (markerId: number, target: LinkTarget, role?: string) => void | Promise<void>;
  onUnlink: (linkId: number) => void | Promise<void>;
  onMigrateMarkers?: (markers: MarkerDraft[]) => void | Promise<void>;
  onSaveAxisTicks?: (ticks: AxisTick[], existingId?: number) => void | Promise<void>;
  /** Desk Timeline mode: the canvas only, no section header or relations toggle. */
  canvasOnly?: boolean;
};

export type AxisTick = { axis: number; label: string };

const AXIS_SCALE_KIND = "axis_scale";


const AXIS_MIN = 0;
const AXIS_MAX = 100;
const LINK_ROLES = new Set(["timeline", "timeline_flow", "flow", "placed", "related", "appears"]);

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
  onSaveAxisTicks,
  canvasOnly = false,
}: StoryMapViewProps) {
  const objects = useMemo(() => collect(chapters, entities, notes), [chapters, entities, notes]);
  const [filter, setFilter] = useState(listFocus);
  useEffect(() => {
    if (listFocus) setFilter(listFocus);
  }, [listFocus, listFocusToken]);
  const [selected, setSelected] = useState<MapObject | null>(null);
  const visible = filter ? objects.filter((row) => row.kind === filter) : objects;
  const events = useMemo(
    () =>
      entities
        .filter((row) => row.entity_type === "timeline_event" && row.attrs?.kind !== AXIS_SCALE_KIND)
        .slice()
        .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name)),
    [entities],
  );
  const scaleEntity = useMemo(
    () => entities.find((row) => row.entity_type === "timeline_event" && row.attrs?.kind === AXIS_SCALE_KIND) || null,
    [entities],
  );
  const axisTicks = useMemo(() => parseAxisTicks(scaleEntity?.attrs?.ticks || ""), [scaleEntity]);
  const markers = useMemo(() => events.map((row, index) => normalizeMarker(row, index, events.length)), [events]);
  const migratedRef = useRef(false);

  useEffect(() => {
    if (migratedRef.current || !onMigrateMarkers || events.length === 0) return;
    const needs = markers.filter((_marker, index) => {
      const raw = events[index];
      if (!raw || raw.attrs?.kind === AXIS_SCALE_KIND) return false;
      return !raw.attrs?.axis_start || !raw.attrs?.kind;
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
    <section className={`hw-sm-map${canvasOnly ? " hw-sm-map--canvas" : ""}`}>
      {canvasOnly ? null : <div className="hw-sm-group-head">
        <div>
          <h2>Timeline</h2>
          <p className="hw-sm-meta">
            {mode === "timeline"
              ? "Chronology lives on the timeline. Add points and spans on the axis; link notes when you want — they are optional."
              : "Pick a type, then select an item to see what it connects to. Open it when you want to edit."}
          </p>
        </div>
        <div className="hw-sm-inline">
          <button type="button" className={`hw-sm-btn${mode === "relations" ? " is-active" : ""}`} onClick={() => onMode("relations")}>Relationships</button>
          <button type="button" className={`hw-sm-btn${mode === "timeline" ? " is-active" : ""}`} onClick={() => onMode("timeline")}>Timeline</button>
        </div>
      </div>}
      {mode === "timeline" || canvasOnly ? (
        <TimelineCanvas
          markers={markers}
          entities={entities}
          notes={notes}
          chapters={chapters}
          links={links}
          axisTicks={axisTicks}
          axisScaleId={scaleEntity?.id}
          onOpen={onOpen}
          onSaveMarker={onSaveMarker}
          onLinkMarker={onLinkMarker}
          onUnlink={onUnlink}
          onSaveAxisTicks={onSaveAxisTicks}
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
                        <span>{kindLabel(ref.kind)}{ref.role && ref.role !== "appears" && ref.role !== "related" ? ` · ${ref.role}` : ""}</span>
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
  axisTicks,
  axisScaleId,
  onOpen,
  onSaveMarker,
  onLinkMarker,
  onUnlink,
  onSaveAxisTicks,
}: {
  markers: MarkerDraft[];
  entities: EntityRow[];
  notes: NoteRow[];
  chapters: ChapterRow[];
  links: StoryLink[];
  axisTicks: AxisTick[];
  axisScaleId?: number;
  onOpen: (kind: string, id: number) => void;
  onSaveMarker: (marker: MarkerDraft) => void | Promise<void>;
  onLinkMarker: (markerId: number, target: LinkTarget, role?: string) => void | Promise<void>;
  onUnlink: (linkId: number) => void | Promise<void>;
  onSaveAxisTicks?: (ticks: AxisTick[], existingId?: number) => void | Promise<void>;
}) {
  const railRef = useRef<HTMLDivElement | null>(null);
  const [zoom, setZoom] = useState(1);
  const [pan, setPan] = useState(0);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [composer, setComposer] = useState<null | { kind: MarkerKind }>(null);
  const [axisEditorOpen, setAxisEditorOpen] = useState(false);
  const [draftTicks, setDraftTicks] = useState<AxisTick[] | null>(null);
  const [local, setLocal] = useState<Record<number, Partial<MarkerDraft>>>({});
  const localRef = useRef(local);
  localRef.current = local;

  const dragRef = useRef<null | {
    id: number;
    mode: "move" | "resize-start" | "resize-end" | "pan";
    kind: MarkerKind | null;
    pointerId: number;
    originX: number;
    originY: number;
    start: number;
    end: number;
    startSide: -1 | 1;
    liveStart: number;
    liveEnd: number;
    liveSide: -1 | 1;
    pan0: number;
    viewStart: number;
    viewSpan: number;
    laneFreeze: Record<number, { side: -1 | 1; rank: number }>;
  }>(null);
  const [draggingId, setDraggingId] = useState<number | null>(null);
  const [laneFreeze, setLaneFreeze] = useState<Record<number, { side: -1 | 1; rank: number }> | null>(null);

  const view = useMemo(() => {
    const span = AXIS_MAX / zoom;
    const start = clamp(pan, AXIS_MIN, Math.max(AXIS_MIN, AXIS_MAX - span));
    return { start, end: start + span };
  }, [pan, zoom]);
  const viewRef = useRef(view);
  viewRef.current = view;

  const display = useMemo(
    () =>
      markers.map((marker) => {
        const patch = marker.id ? local[marker.id] : undefined;
        return patch ? { ...marker, ...patch } : marker;
      }),
    [markers, local],
  );

  // Keep optimistic patches until server markers catch up (avoids snap-back mid-roundtrip).
  useEffect(() => {
    setLocal((prev) => {
      let changed = false;
      const next = { ...prev };
      for (const idStr of Object.keys(next)) {
        const id = Number(idStr);
        if (draggingId === id) continue;
        const marker = markers.find((row) => row.id === id);
        const patch = next[id];
        if (!marker || !patch) {
          delete next[id];
          changed = true;
          continue;
        }
        const startOk = patch.axis_start === undefined || Math.abs(marker.axis_start - patch.axis_start) < 0.05;
        const endOk = patch.axis_end === undefined || Math.abs(marker.axis_end - patch.axis_end) < 0.05;
        const sideOk = patch.side === undefined || patch.side === marker.side;
        if (startOk && endOk && sideOk) {
          delete next[id];
          changed = true;
        }
      }
      return changed ? next : prev;
    });
  }, [markers, draggingId]);

  const lanes = useMemo(() => {
    const assigned = assignLanes(display);
    if (!laneFreeze) return assigned;
    const merged = { ...assigned.byId, ...laneFreeze };
    const maxRank = Math.max(0, ...Object.values(merged).map((p) => p.rank));
    return { byId: merged, max: Math.max(assigned.max, maxRank) };
  }, [display, laneFreeze]);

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
      if (!used.has(key)) rows.push({ kind: "note", id: note.id, title: noteTitle(note), label: "Note" });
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

  const ticks = useMemo(
    () => buildTicks(display, view.start, view.end, axisTicks),
    [display, view.end, view.start, axisTicks],
  );
  const previewTicks = axisEditorOpen && draftTicks
    ? draftTicks.filter((tick) => Number.isFinite(tick.axis))
    : [];
  const flowLinks = useMemo(() => {
    const eventIds = new Set(display.map((row) => row.id).filter(Boolean) as number[]);
    return links
      .filter((link) => link.link_role === "timeline_flow" || link.link_role === "flow")
      .map((link) => {
        const fromId = link.from_kind === "entity" ? link.from_id : 0;
        const toId = link.to_kind === "entity" ? link.to_id : 0;
        if (!eventIds.has(fromId) || !eventIds.has(toId) || fromId === toId) return null;
        return { id: link.id, fromId, toId };
      })
      .filter((row): row is { id: number; fromId: number; toId: number } => !!row);
  }, [display, links]);

  function percent(axis: number) {
    const span = view.end - view.start || 1;
    return ((axis - view.start) / span) * 100;
  }

  const persist = useCallback(
    (marker: MarkerDraft) => {
      // Keep optimistic local position until markers prop catches up — do not clear here.
      if (marker.id) {
        setLocal((prev) => ({
          ...prev,
          [marker.id!]: {
            ...(prev[marker.id!] || {}),
            axis_start: marker.axis_start,
            axis_end: marker.axis_end,
          },
        }));
      }
      void onSaveMarker(marker);
    },
    [onSaveMarker],
  );

  function patchLocal(id: number, patch: Partial<MarkerDraft>) {
    setLocal((prev) => {
      const next = { ...prev, [id]: { ...(prev[id] || {}), ...patch } };
      localRef.current = next;
      return next;
    });
  }

  function beginDrag(
    event: ReactPointerEvent,
    mode: "move" | "resize-start" | "resize-end" | "pan",
    marker?: MarkerDraft,
  ) {
    const el = railRef.current;
    if (!el) return;
    const v = viewRef.current;
    const freeze = marker?.id ? { ...(assignLanes(display).byId) } : null;
    const startSide: -1 | 1 = marker?.side === 1 ? 1 : -1;
    dragRef.current = {
      id: marker?.id || 0,
      mode,
      kind: marker?.kind ?? null,
      pointerId: event.pointerId,
      originX: event.clientX,
      originY: event.clientY,
      start: marker?.axis_start ?? 0,
      end: marker?.axis_end ?? 0,
      startSide,
      liveStart: marker?.axis_start ?? 0,
      liveEnd: marker?.axis_end ?? 0,
      liveSide: startSide,
      pan0: pan,
      viewStart: v.start,
      viewSpan: v.end - v.start || 1,
      laneFreeze: freeze || {},
    };
    try {
      el.setPointerCapture(event.pointerId);
    } catch {
      /* ignore */
    }
    if (marker?.id) {
      setDraggingId(marker.id);
      setSelectedId(marker.id);
      setLaneFreeze(freeze);
    }
  }

  function onPointerDownMarker(event: ReactPointerEvent, marker: MarkerDraft, mode: "move" | "resize-start" | "resize-end") {
    if (!marker.id) return;
    event.preventDefault();
    event.stopPropagation();
    beginDrag(event, mode, marker);
  }

  function onPointerDownRail(event: ReactPointerEvent) {
    if ((event.target as HTMLElement).closest(".hw-sm-tl-marker, .hw-sm-tl-sheet, .hw-sm-tl-toolbar, .hw-sm-tl-axis-editor, button, a, input, textarea, select, label")) return;
    event.preventDefault();
    beginDrag(event, "pan");
  }

  function onPointerMove(event: ReactPointerEvent) {
    const drag = dragRef.current;
    if (!drag) return;
    const el = railRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const deltaAxis = ((event.clientX - drag.originX) / Math.max(rect.width, 1)) * drag.viewSpan;

    if (drag.mode === "pan") {
      const span = AXIS_MAX / zoom;
      setPan(clamp(drag.pan0 - deltaAxis, AXIS_MIN, Math.max(AXIS_MIN, AXIS_MAX - span)));
      return;
    }

    if (drag.mode === "move") {
      const midY = rect.top + rect.height / 2;
      const nextSide: -1 | 1 = event.clientY < midY ? -1 : 1;
      drag.liveSide = nextSide;
      if (drag.kind === "span") {
        const width = Math.max(1, drag.end - drag.start);
        const nextStart = clamp(drag.start + deltaAxis, AXIS_MIN, AXIS_MAX - width);
        drag.liveStart = nextStart;
        drag.liveEnd = nextStart + width;
        patchLocal(drag.id, { axis_start: nextStart, axis_end: nextStart + width, side: nextSide });
      } else {
        const nextStart = clamp(drag.start + deltaAxis, AXIS_MIN, AXIS_MAX);
        drag.liveStart = nextStart;
        drag.liveEnd = nextStart;
        patchLocal(drag.id, { axis_start: nextStart, axis_end: nextStart, side: nextSide });
      }
      // Keep stacked ranks stable while dragging; only flip the moved beat's side.
      {
        const base = drag.laneFreeze[drag.id] || { side: drag.startSide, rank: 0 };
        setLaneFreeze({ ...drag.laneFreeze, [drag.id]: { side: nextSide, rank: base.rank } });
      }
      return;
    }

    if (drag.mode === "resize-start") {
      const nextStart = clamp(drag.start + deltaAxis, AXIS_MIN, drag.end - 1);
      drag.liveStart = nextStart;
      drag.liveEnd = drag.end;
      patchLocal(drag.id, { axis_start: nextStart });
      return;
    }

    if (drag.mode === "resize-end") {
      const nextEnd = clamp(drag.end + deltaAxis, drag.start + 1, AXIS_MAX);
      drag.liveStart = drag.start;
      drag.liveEnd = nextEnd;
      patchLocal(drag.id, { axis_end: nextEnd });
    }
  }

  function onPointerUp(event: ReactPointerEvent) {
    const drag = dragRef.current;
    if (!drag) return;
    if (event.pointerId !== undefined && drag.pointerId !== event.pointerId) return;
    dragRef.current = null;
    const el = railRef.current;
    try {
      el?.releasePointerCapture(drag.pointerId);
    } catch {
      /* ignore */
    }
    setDraggingId(null);
    setLaneFreeze(null);
    if (drag.mode === "pan" || !drag.id) return;

    const base = markers.find((row) => row.id === drag.id);
    if (!base) return;
    const next = {
      ...base,
      ...(localRef.current[drag.id] || {}),
      axis_start: roundAxis(drag.liveStart),
      axis_end: roundAxis(drag.liveEnd),
      side: drag.liveSide,
    };
    const axisSame = Math.abs(next.axis_start - drag.start) < 0.05 && Math.abs(next.axis_end - drag.end) < 0.05;
    if (axisSame && next.side === drag.startSide) return;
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
      side: -1,
      color: "",
      sort_order: markers.length + 1,
    });
    setComposer(null);
  }

  return (
    <div className="hw-sm-tl">
      <div className="hw-sm-tl-head">
        <div>
          <p className="hw-sm-kicker">Timeline axis</p>
          <p className="hw-sm-meta">Story-relative scale. Name Day 1 / Year 3 / Act II ticks, then place points and spans.</p>
        </div>
        {onSaveAxisTicks ? (
          <button
            type="button"
            className={"hw-sm-btn" + (axisEditorOpen ? " is-active" : "")}
            onClick={() =>
              setAxisEditorOpen((open) => {
                const next = !open;
                if (next) {
                  setDraftTicks(axisTicks.length ? axisTicks.map((t) => ({ ...t })) : [
                    { axis: 0, label: "" },
                    { axis: 50, label: "" },
                    { axis: 100, label: "" },
                  ]);
                } else {
                  setDraftTicks(null);
                }
                return next;
              })
            }
          >
            {axisEditorOpen ? "Hide axis labels" : "Label axis"}
          </button>
        ) : null}
      </div>

      {axisEditorOpen && onSaveAxisTicks ? (
        <AxisScaleEditor
          ticks={axisTicks}
          onDraftChange={setDraftTicks}
          onSave={(nextTicks) => {
            void onSaveAxisTicks(nextTicks, axisScaleId);
            setDraftTicks(nextTicks);
          }}
          onClose={() => {
            setAxisEditorOpen(false);
            setDraftTicks(null);
          }}
        />
      ) : null}

      <div className="hw-sm-tl-toolbar">
        <div className="hw-sm-inline">
          {/* One ember primary per surface: the empty card owns it until a marker exists. */}
          <button type="button" className={`hw-sm-btn${display.length ? " hw-sm-btn--primary" : ""}`} onClick={() => setComposer({ kind: "point" })}>Add point</button>
          <button type="button" className="hw-sm-btn" onClick={() => setComposer({ kind: "span" })}>Add span</button>
        </div>
        <div className="hw-sm-inline hw-sm-tl-zoom">
          <span className="hw-sm-kicker">View</span>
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
        className={`hw-sm-tl-canvas${draggingId ? " is-dragging" : ""}`}
        ref={railRef}
        onPointerDown={onPointerDownRail}
        onPointerMove={onPointerMove}
        onPointerUp={onPointerUp}
        onPointerCancel={onPointerUp}
        role="region"
        aria-label="Story timeline axis"
      >
        <div className="hw-sm-tl-glow" aria-hidden="true" />
        <div className="hw-sm-tl-rail" style={{ minHeight: `${railHeightRem(lanes.max)}rem` }}>
          <div className="hw-sm-tl-axis-line" aria-hidden="true" />
          <div className="hw-sm-tl-ticks">
            {ticks.map((tick) => (
              <div key={tick.key} className={"hw-sm-tl-tick" + (tick.authored ? " is-authored" : "")} style={{ left: percent(tick.axis) + "%" }}>
                <span>{tick.label}</span>
              </div>
            ))}
            {previewTicks.map((tick, index) => (
              <div
                key={"preview-" + index + "-" + tick.axis}
                className="hw-sm-tl-tick hw-sm-tl-tick--preview"
                style={{ left: percent(clamp(tick.axis, AXIS_MIN, AXIS_MAX)) + "%" }}
                aria-hidden="true"
              >
                <span>{tick.label.trim() || formatAxis(tick.axis)}</span>
              </div>
            ))}
          </div>

          <svg
            className="hw-sm-tl-flows"
            viewBox={"0 0 1000 " + Math.max(640, railHeightRem(lanes.max) * 16)}
            preserveAspectRatio="none"
            aria-hidden="true"
          >
            {flowLinks.map((flow) => {
              const from = display.find((row) => row.id === flow.fromId);
              const to = display.find((row) => row.id === flow.toId);
              if (!from || !from.id || !to || !to.id) return null;
              const railRem = railHeightRem(lanes.max);
              const x1 = (from.kind === "span" ? (from.axis_start + from.axis_end) / 2 : from.axis_start) * 10;
              const x2 = (to.kind === "span" ? (to.axis_start + to.axis_end) / 2 : to.axis_start) * 10;
              const fromPlace = lanes.byId[from.id] || { side: (from.side === 1 ? 1 : -1) as -1 | 1, rank: 0 };
              const toPlace = lanes.byId[to.id] || { side: (to.side === 1 ? 1 : -1) as -1 | 1, rank: 0 };
              const y1 = markerCenterY(fromPlace, railRem) * 16;
              const y2 = markerCenterY(toPlace, railRem) * 16;
              const midY = (y1 + y2) / 2 - 36;
              return (
                <path
                  key={flow.id}
                  className="hw-sm-tl-flow"
                  d={"M " + x1 + " " + y1 + " Q " + ((x1 + x2) / 2) + " " + midY + " " + x2 + " " + y2}
                  fill="none"
                />
              );
            })}
          </svg>

          {display.length === 0 && !composer ? (
            <div className="hw-sm-tl-empty">
              <p>Nothing is on the timeline yet. Points mark a moment (Day 1); spans mark a stretch (Act II). Place beats above or below the axis.</p>
              <div className="hw-sm-inline">
                <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setComposer({ kind: "point" })}>Add a point</button>
              </div>
            </div>
          ) : null}

          {display.map((marker) => {
            if (!marker.id) return null;
            const lane = lanes.byId[marker.id] || { side: (marker.side === 1 ? 1 : -1) as -1 | 1, rank: 0 };
            const place = lanePlacement(lane.side, lane.rank);
            const left = percent(marker.axis_start);
            const width = marker.kind === "span" ? Math.max(percent(marker.axis_end) - left, 1.2) : 0;
            const title = marker.name || "Untitled";
            const timeLabel =
              marker.kind === "span"
                ? [marker.label || formatAxis(marker.axis_start), marker.label_end || formatAxis(marker.axis_end)].filter(Boolean).join(" → ")
                : marker.label || formatAxis(marker.axis_start);
            const showWhen = timeLabel.trim().toLowerCase() !== title.trim().toLowerCase();
            const sideClass = place.above ? "hw-sm-tl-marker--above" : "hw-sm-tl-marker--below";
            return (
              <article
                key={marker.id}
                className={`hw-sm-tl-marker hw-sm-tl-marker--${marker.kind} ${sideClass}${selectedId === marker.id ? " is-selected" : ""}${draggingId === marker.id ? " is-dragging" : ""}`}
                style={
                  marker.kind === "span"
                    ? {
                        left: `${left}%`,
                        width: `${width}%`,
                        top: "50%",
                        ["--hw-sm-tl-stem" as string]: `${place.offsetRem}rem`,
                      }
                    : {
                        left: `${left}%`,
                        top: "50%",
                        ["--hw-sm-tl-stem" as string]: `${place.offsetRem}rem`,
                      }
                }
                onPointerDown={(event) => onPointerDownMarker(event, marker, "move")}
                onClick={() => {
                  setSelectedId(marker.id!);
                  setSheetOpen(true);
                }}
                onDoubleClick={() => onOpen("timeline_event", marker.id!)}
              >
                <span className="hw-sm-tl-stem" aria-hidden="true" />
                {marker.kind === "span" ? (
                  <>
                    <span className="hw-sm-tl-endpoint-guide" aria-hidden="true" />
                    <span
                      className="hw-sm-tl-endpoint-guide"
                      style={{ left: `${((percent(marker.axis_end) - left) / width) * 100}%` }}
                      aria-hidden="true"
                    />
                    <div className="hw-sm-tl-span-row">
                      <button
                        type="button"
                        className="hw-sm-tl-handle hw-sm-tl-handle--start"
                        aria-label={`Resize start of ${title}`}
                        onPointerDown={(event) => onPointerDownMarker(event, marker, "resize-start")}
                      />
                      <div className="hw-sm-tl-span-body">
                        {showWhen ? <p className="hw-sm-tl-when">{timeLabel}</p> : null}
                        <h3>{title}</h3>
                      </div>
                      <button
                        type="button"
                        className="hw-sm-tl-handle hw-sm-tl-handle--end"
                        aria-label={`Resize end of ${title}`}
                        onPointerDown={(event) => onPointerDownMarker(event, marker, "resize-end")}
                      />
                    </div>
                  </>
                ) : (
                  <div className="hw-sm-tl-point-card">
                    {showWhen ? <p className="hw-sm-tl-when">{timeLabel}</p> : null}
                    <h3>{title}</h3>
                  </div>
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
          markers={display}
          onClose={() => setSheetOpen(false)}
          onOpenRecord={() => onOpen("timeline_event", selected.id!)}
          onSave={(draft) => persist({ ...selected, ...draft })}
          onNudge={(delta) => nudge(selected, delta)}
          onLink={(target, role) => selected.id && void onLinkMarker(selected.id, target, role)}
          onUnlink={(linkId) => void onUnlink(linkId)}
          onOpenLinked={(kind, id) => onOpen(kind, id)}
        />
      ) : (
        <p className="hw-sm-meta hw-sm-tl-hint">Drag the canvas to pan. Drag a marker to move it; drag span edges to resize. Label the axis or each point/span. On phone, tap a marker to edit in the sheet.</p>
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
        <span>{kind === "span" ? "Start time label" : "Time label"}</span>
        <input value={label} placeholder={kind === "span" ? "Act II · begins" : "Day 1, midwinter"} onChange={(event) => setLabel(event.target.value)} />
      </label>
      {kind === "span" ? (
        <label>
          <span>End time label</span>
          <input value={labelEnd} placeholder="Act II · ends" onChange={(event) => setLabelEnd(event.target.value)} />
        </label>
      ) : null}
      <label>
        <span>{kind === "span" ? "Span name" : "Point name"}</span>
        <input value={name} required placeholder="What happens" onChange={(event) => setName(event.target.value)} autoFocus />
      </label>
      <label>
        <span>Notes (optional)</span>
        <textarea rows={3} value={summary} placeholder="Optional plan text — not required to exist on the axis" onChange={(event) => setSummary(event.target.value)} />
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
  markers = [],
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
  onLink: (target: LinkTarget, role?: string) => void;
  onUnlink: (linkId: number) => void;
  onOpenLinked: (kind: string, id: number) => void;
  markers?: MarkerDraft[];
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
          <span>{kind === "span" ? "Start time label" : "Time label"}</span>
          <input value={label} placeholder="Day 1 / Year 3 / Act II" onChange={(event) => setLabel(event.target.value)} />
        </label>
        {kind === "span" ? (
          <label>
            <span>End time label</span>
            <input value={labelEnd} placeholder="When this span ends" onChange={(event) => setLabelEnd(event.target.value)} />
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
        <p className="hw-sm-meta">Axis {formatAxis(marker.axis_start)}{kind === "span" ? ` → ${formatAxis(marker.axis_end)}` : ""} (story-relative)</p>
        <div className="hw-sm-inline">
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Save marker</button>
          <button type="button" className="hw-sm-btn" onClick={onOpenRecord}>Open record</button>
        </div>
      </form>

      <div className="hw-sm-tl-links">
        <h4>Flow</h4>
        <p className="hw-sm-meta">Draw a connection line to another marker to organize eventful stretches.</p>
        <div className="hw-sm-inline">
          <select
            defaultValue=""
            aria-label="Connect flow to marker"
            onChange={(event) => {
              const id = Number(event.target.value);
              if (!id) return;
              const other = markers.find((row) => row.id === id);
              if (!other || !other.id) return;
              onLink({ kind: "entity", id: other.id, title: other.name, label: "Timeline" }, "timeline_flow");
              event.currentTarget.value = "";
            }}
          >
            <option value="">Connect flow to…</option>
            {markers
              .filter((row) => row.id && row.id !== marker.id)
              .map((row) => (
                <option key={row.id} value={row.id}>{row.name}</option>
              ))}
          </select>
        </div>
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
              <option value="">Link a note, chapter, or entity…</option>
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
  const sideRaw = String(entity.attrs.side || "").toLowerCase();
  const side: -1 | 1 = sideRaw === "below" || sideRaw === "1" || sideRaw === "under" ? 1 : -1;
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
    side,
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
    side: marker.side === 1 ? "below" : "above",
  };
  if (marker.color) attrs.color = marker.color;
  if (marker.label && !attrs.when) attrs.when = marker.label;
  return attrs;
}


const LANE_PITCH = 5.85;
const FIRST_OFFSET = 3.55;

type LanePlace = { side: -1 | 1; rank: number; offsetRem: number; above: boolean };

function lanePlacement(side: -1 | 1, rank: number): LanePlace {
  const offsetRem = FIRST_OFFSET + Math.max(0, rank) * LANE_PITCH;
  return { side, rank, offsetRem, above: side < 0 };
}

function railHeightRem(maxRank: number) {
  const half = FIRST_OFFSET + Math.max(0, maxRank) * LANE_PITCH + 3.4;
  return Math.max(28, half * 2 + 1.5);
}

function markerCenterY(place: { side: -1 | 1; rank: number }, railRem: number) {
  const { side, offsetRem } = lanePlacement(place.side, place.rank);
  return railRem / 2 + side * offsetRem;
}

function assignLanes(markers: MarkerDraft[]) {
  const sorted = markers
    .slice()
    .filter((row) => row.id)
    .sort((a, b) => a.axis_start - b.axis_start || a.id! - b.id! || (a.axis_end - a.axis_start) - (b.axis_end - b.axis_start));
  const aboveEnds: number[] = [];
  const belowEnds: number[] = [];
  const byId: Record<number, { side: -1 | 1; rank: number }> = {};
  sorted.forEach((marker) => {
    const side: -1 | 1 = marker.side === 1 ? 1 : -1;
    const ends = side < 0 ? aboveEnds : belowEnds;
    const start = marker.axis_start;
    const footprint = marker.kind === "span" ? Math.max(marker.axis_end, marker.axis_start + 1) : marker.axis_start + 3.2;
    let rank = ends.findIndex((busy) => busy <= start - 0.05);
    if (rank < 0) {
      rank = ends.length;
      ends.push(footprint);
    } else {
      ends[rank] = footprint;
    }
    byId[marker.id!] = { side, rank };
  });
  const maxRank = Math.max(0, aboveEnds.length - 1, belowEnds.length - 1);
  return { byId, max: maxRank };
}

function buildTicks(_markers: MarkerDraft[], start: number, end: number, axisTicks: AxisTick[] = []) {
  // Axis ticks are scale-only. Beat titles live only on the cards — never under anchors.
  type Tick = { key: string; axis: number; label: string; authored?: boolean; priority: number };
  const scale: Tick[] = axisTicks
    .filter((tick) => tick.label.trim())
    .map((tick, index) => ({
      key: `s-${index}-${tick.axis}`,
      axis: clamp(tick.axis, AXIS_MIN, AXIS_MAX),
      label: tick.label.trim(),
      authored: true,
      priority: 3,
    }));
  const auto: Tick[] = [0, 25, 50, 75, 100]
    .filter((axis) => axis >= start && axis <= end)
    .map((axis) => ({ key: `a-${axis}`, axis, label: formatAxis(axis), authored: false, priority: 1 }));
  const merged = [...scale];
  if (merged.filter((tick) => tick.authored).length < 2) merged.push(...auto);
  return merged
    .filter((tick) => tick.axis >= start - 1 && tick.axis <= end + 1)
    .sort((a, b) => a.axis - b.axis || b.priority - a.priority)
    .filter((tick, index, list) => {
      if (index === 0) return true;
      const prev = list[index - 1];
      if (Math.abs(tick.axis - prev.axis) > 1.5) return true;
      return tick.priority > prev.priority;
    })
    .slice(0, 14);
}

function parseAxisTicks(raw: string): AxisTick[] {
  if (!raw || !raw.trim()) return [];
  try {
    const parsed = JSON.parse(raw) as unknown;
    if (!Array.isArray(parsed)) return [];
    return parsed
      .map((row) => {
        const axis = Number((row as { axis?: unknown }).axis);
        const label = String((row as { label?: unknown }).label || "").trim();
        if (!Number.isFinite(axis) || !label) return null;
        return { axis: clamp(axis, AXIS_MIN, AXIS_MAX), label };
      })
      .filter((row): row is AxisTick => !!row)
      .sort((a, b) => a.axis - b.axis)
      .slice(0, 24);
  } catch {
    return [];
  }
}

function AxisScaleEditor({
  ticks,
  onDraftChange,
  onSave,
  onClose,
}: {
  ticks: AxisTick[];
  onDraftChange?: (ticks: AxisTick[]) => void;
  onSave: (ticks: AxisTick[]) => void;
  onClose: () => void;
}) {
  const [rows, setRows] = useState<AxisTick[]>(() => (ticks.length ? ticks.map((t) => ({ ...t })) : [
    { axis: 0, label: "" },
    { axis: 50, label: "" },
    { axis: 100, label: "" },
  ]));

  function updateRows(next: AxisTick[]) {
    setRows(next);
    onDraftChange?.(next);
  }

  useEffect(() => {
    const next = ticks.length ? ticks.map((t) => ({ ...t })) : [
      { axis: 0, label: "" },
      { axis: 50, label: "" },
      { axis: 100, label: "" },
    ];
    setRows(next);
    onDraftChange?.(next);
  }, [ticks]);

  return (
    <form
      className="hw-sm-tl-composer hw-sm-tl-axis-editor"
      onSubmit={(event) => {
        event.preventDefault();
        const cleaned = rows
          .map((row) => ({ axis: roundAxis(clamp(Number(row.axis) || 0, AXIS_MIN, AXIS_MAX)), label: row.label.trim() }))
          .filter((row) => row.label)
          .sort((a, b) => a.axis - b.axis);
        onSave(cleaned);
        onClose();
      }}
    >
      <p className="hw-sm-kicker">Axis scale labels</p>
      <p className="hw-sm-meta">Name story-relative scale ticks (Day 1, Year 3, Act II). Not calendar dates. Point and span time labels are set on each marker.</p>
      <ul className="hw-sm-tl-axis-rows">
        {rows.map((row, index) => (
          <li key={index}>
            <label>
              <span>Position</span>
              <input
                type="number"
                min={AXIS_MIN}
                max={AXIS_MAX}
                step={0.5}
                value={row.axis}
                onChange={(event) => {
                  const axis = Number(event.target.value);
                  updateRows(rows.map((item, i) => (i === index ? { ...item, axis: Number.isFinite(axis) ? axis : item.axis } : item)));
                }}
              />
            </label>
            <label>
              <span>Label</span>
              <input
                value={row.label}
                placeholder="Day 1 / Year 3 / Act II"
                onChange={(event) => {
                  const label = event.target.value;
                  updateRows(rows.map((item, i) => (i === index ? { ...item, label } : item)));
                }}
              />
            </label>
            <button
              type="button"
              className="hw-sm-btn"
              aria-label="Remove tick"
              onClick={() => updateRows(rows.filter((_, i) => i !== index))}
            >
              Remove
            </button>
          </li>
        ))}
      </ul>
      <div className="hw-sm-inline">
        <button type="button" className="hw-sm-btn" onClick={() => updateRows([...rows, { axis: 25, label: "" }])}>Add tick</button>
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Save axis labels</button>
        <button type="button" className="hw-sm-btn" onClick={onClose}>Cancel</button>
      </div>
    </form>
  );
}

function resolveTitle(kind: string, id: number, notes: NoteRow[], chapters: ChapterRow[], entities: EntityRow[]) {
  if (kind === "note") { const row = notes.find((item) => item.id === id); return row ? noteTitle(row) : `Note #${id}`; }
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
    .filter((entity) => !(entity.entity_type === "timeline_event" && entity.attrs?.kind === AXIS_SCALE_KIND))
    .forEach((entity) => rows.push({ kind: entity.entity_type, id: entity.id, title: entity.name, sort: entity.sort_order }));
  notes.forEach((note) => rows.push({ kind: "note", id: note.id, title: noteTitle(note), sort: 0 }));
  return rows;
}
