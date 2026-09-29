import { useEffect, useMemo, useState, type DragEvent } from "react";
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

type PlaceSource = { kind: "note" | "entity"; id: number; title: string; summary: string; label: string };

type BeatDraft = { id?: number; name: string; when: string; summary: string; sort_order: number; updated_at?: string; attrs?: Record<string, string>; body?: string };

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
  onReorderEvents: (ids: number[]) => void;
  onSaveBeat: (beat: BeatDraft) => void;
  onPlace: (source: PlaceSource, insertBeforeId: number | null) => void;
};

export function StoryMapView({ chapters, entities, notes, links, mode, listFocus = "", listFocusToken = 0, onMode, onOpen, onReorderEvents, onSaveBeat, onPlace }: StoryMapViewProps) {
  const objects = useMemo(() => collect(chapters, entities, notes), [chapters, entities, notes]);
  const [filter, setFilter] = useState(listFocus);
  useEffect(() => {
    if (listFocus) setFilter(listFocus);
  }, [listFocus, listFocusToken]);
  const [selected, setSelected] = useState<MapObject | null>(null);
  const [zoom, setZoom] = useState(1);
  const [dragId, setDragId] = useState<number | null>(null);
  const [placing, setPlacing] = useState<PlaceSource | null>(null);
  const [writing, setWriting] = useState(false);
  const visible = filter ? objects.filter((row) => row.kind === filter) : objects;
  const events = entities.filter((row) => row.entity_type === "timeline_event").slice().sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name));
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

  function dropEvent(targetId: number) {
    if (!dragId || dragId === targetId) return;
    const ids = events.map((row) => row.id);
    const from = ids.indexOf(dragId);
    const to = ids.indexOf(targetId);
    if (from < 0 || to < 0) return;
    ids.splice(from, 1);
    ids.splice(to, 0, dragId);
    setDragId(null);
    onReorderEvents(ids);
  }

  return (
    <section className="hw-sm-map">
      <div className="hw-sm-group-head">
        <div>
          <h2>Story map</h2>
          <p className="hw-sm-meta">
            {mode === "timeline"
              ? "Lay the story out in time. Write a beat on the line, or place a note or outline item where it happens."
              : "Pick a type, then select an item to see what it connects to. Open it when you want to edit."}
          </p>
        </div>
        <div className="hw-sm-inline">
          <button type="button" className={`hw-sm-btn${mode === "relations" ? " is-active" : ""}`} onClick={() => onMode("relations")}>Relationships</button>
          <button type="button" className={`hw-sm-btn${mode === "timeline" ? " is-active" : ""}`} onClick={() => onMode("timeline")}>Timeline</button>
        </div>
      </div>
      {mode === "timeline" ? (
        <TimelineBoard
          events={events}
          notes={notes}
          entities={entities}
          links={links}
          zoom={zoom}
          dragId={dragId}
          placing={placing}
          writing={writing}
          onZoom={setZoom}
          onDragId={setDragId}
          onPlacing={setPlacing}
          onWriting={setWriting}
          onOpen={onOpen}
          onDropBeat={dropEvent}
          onSaveBeat={onSaveBeat}
          onPlace={onPlace}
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

function TimelineBoard({
  events,
  notes,
  entities,
  links,
  zoom,
  dragId,
  placing,
  writing,
  onZoom,
  onDragId,
  onPlacing,
  onWriting,
  onOpen,
  onDropBeat,
  onSaveBeat,
  onPlace,
}: {
  events: EntityRow[];
  notes: NoteRow[];
  entities: EntityRow[];
  links: StoryLink[];
  zoom: number;
  dragId: number | null;
  placing: PlaceSource | null;
  writing: boolean;
  onZoom: (value: number | ((value: number) => number)) => void;
  onDragId: (id: number | null) => void;
  onPlacing: (source: PlaceSource | null) => void;
  onWriting: (open: boolean) => void;
  onOpen: (kind: string, id: number) => void;
  onDropBeat: (targetId: number) => void;
  onSaveBeat: (beat: BeatDraft) => void;
  onPlace: (source: PlaceSource, insertBeforeId: number | null) => void;
}) {
  const placed = new Set(links.filter((link) => link.link_role === "placed").map((link) => `${link.to_kind}:${link.to_id}`));
  const pool: PlaceSource[] = [
    ...notes
      .filter((note) => !placed.has(`note:${note.id}`))
      .map((note) => ({ kind: "note" as const, id: note.id, title: note.title, summary: plain(note.body), label: "Note" })),
    ...entities
      .filter((row) => row.entity_type === "outline_item" && !placed.has(`entity:${row.id}`))
      .map((row) => ({ kind: "entity" as const, id: row.id, title: row.name, summary: row.summary || plain(row.body), label: "Outline" })),
  ];

  function takePlace(insertBeforeId: number | null) {
    if (!placing) return;
    onPlace(placing, insertBeforeId);
    onPlacing(null);
  }

  return (
    <div className="hw-sm-timeline">
      <div className="hw-sm-inline">
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => onWriting(true)}>Write a beat</button>
        <span className="hw-sm-kicker">Text size</span>
        <button type="button" className="hw-sm-btn" aria-label="Decrease text size" onClick={() => onZoom((value) => Math.max(0.85, Number((value - 0.1).toFixed(2))))}>Smaller text</button>
        <button type="button" className="hw-sm-btn" aria-label="Increase text size" onClick={() => onZoom((value) => Math.min(1.25, Number((value + 0.1).toFixed(2))))}>Larger text</button>
      </div>
      <div
        className="hw-sm-axis"
        style={{ fontSize: `${zoom}rem` }}
        onDragOver={(event) => event.preventDefault()}
        onDrop={() => takePlace(null)}
      >
        {events.length === 0 && !writing ? <p className="hw-sm-axis__empty">The line is empty. Write the first beat, or drag a note or outline item onto it.</p> : null}
        {events.map((event) => {
          const source = links.find((link) => link.link_role === "placed" && link.from_kind === "entity" && link.from_id === event.id);
          return (
            <Beat
              key={event.id}
              event={event}
              sourceLabel={source ? (source.to_kind === "note" ? "Note" : "Outline") : ""}
              dragging={dragId === event.id}
              onOpen={() => onOpen("timeline_event", event.id)}
              onSave={(draft) => onSaveBeat({ ...draft, id: event.id, sort_order: event.sort_order, updated_at: event.updated_at, attrs: event.attrs, body: event.body })}
              onDragStart={() => onDragId(event.id)}
              onDragEnd={() => onDragId(null)}
              onDragOver={(drag) => drag.preventDefault()}
              onDrop={() => {
                if (placing) takePlace(event.id);
                else onDropBeat(event.id);
              }}
            />
          );
        })}
        {writing ? (
          <BeatForm
            when=""
            name=""
            summary=""
            submitLabel="Place on timeline"
            onCancel={() => onWriting(false)}
            onSubmit={(draft) => {
              onSaveBeat({ ...draft, sort_order: events.length + 1 });
              onWriting(false);
            }}
          />
        ) : null}
      </div>
      <section className="hw-sm-lane">
        <h3>Ready to place</h3>
        <p className="hw-sm-meta">Place a note or an outline item on the line, or drag it onto a beat to drop it there. It stays linked to the original.</p>
        {pool.length === 0 ? <p className="hw-sm-meta">Nothing is waiting. New notes and outline items show up here until you place them.</p> : null}
        <ul>
          {pool.map((item) => (
            <li key={`${item.kind}-${item.id}`}>
              <div
                className="hw-sm-chip"
                draggable
                onDragStart={() => onPlacing(item)}
                onDragEnd={() => onPlacing(null)}
              >
                <span>{item.label}</span>
                <strong>{item.title}</strong>
                <button type="button" className="hw-sm-text-btn" onClick={() => onPlace(item, null)}>Place</button>
              </div>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

function Beat({
  event,
  sourceLabel,
  dragging,
  onOpen,
  onSave,
  onDragStart,
  onDragEnd,
  onDragOver,
  onDrop,
}: {
  event: EntityRow;
  sourceLabel: string;
  dragging: boolean;
  onOpen: () => void;
  onSave: (draft: { name: string; when: string; summary: string }) => void;
  onDragStart: () => void;
  onDragEnd: () => void;
  onDragOver: (event: DragEvent) => void;
  onDrop: () => void;
}) {
  const [editing, setEditing] = useState(false);
  const plan = event.summary || plain(event.body);
  return (
    <article
      className={`hw-sm-beat${dragging ? " is-dragging" : ""}`}
      onDragOver={onDragOver}
      onDrop={(drag) => {
        drag.preventDefault();
        drag.stopPropagation();
        onDrop();
      }}
    >
      <p className="hw-sm-beat__when">{event.attrs.when || "Unspecified time"}</p>
      <button type="button" className="hw-sm-beat__node" draggable aria-label={`Move ${event.name}`} onDragStart={onDragStart} onDragEnd={onDragEnd} />
      {editing ? (
        <BeatForm
          when={event.attrs.when || ""}
          name={event.name}
          summary={plan}
          submitLabel="Save beat"
          onCancel={() => setEditing(false)}
          onSubmit={(draft) => {
            onSave(draft);
            setEditing(false);
          }}
        />
      ) : (
        <>
          <h3 className="hw-sm-beat__title">{event.name}</h3>
          {plan ? <p className="hw-sm-beat__plan">{plan}</p> : <p className="hw-sm-beat__plan">No plan written yet.</p>}
          {sourceLabel ? <p className="hw-sm-kicker">{sourceLabel}</p> : null}
          <div className="hw-sm-inline">
            <button type="button" className="hw-sm-text-btn" onClick={() => setEditing(true)}>Edit on timeline</button>
            <button type="button" className="hw-sm-text-btn" onClick={onOpen}>Open record</button>
          </div>
        </>
      )}
    </article>
  );
}

function BeatForm({
  when,
  name,
  summary,
  submitLabel,
  onCancel,
  onSubmit,
}: {
  when: string;
  name: string;
  summary: string;
  submitLabel: string;
  onCancel: () => void;
  onSubmit: (draft: { name: string; when: string; summary: string }) => void;
}) {
  const [draftWhen, setWhen] = useState(when);
  const [draftName, setName] = useState(name);
  const [draftSummary, setSummary] = useState(summary);
  return (
    <form
      className="hw-sm-beat__form"
      onSubmit={(event) => {
        event.preventDefault();
        if (!draftName.trim()) return;
        onSubmit({ name: draftName.trim(), when: draftWhen.trim(), summary: draftSummary.trim() });
      }}
    >
      <label>
        <span>When</span>
        <input value={draftWhen} placeholder="Day 3, midwinter, after the siege" onChange={(event) => setWhen(event.target.value)} />
      </label>
      <label>
        <span>Beat</span>
        <input value={draftName} required placeholder="What happens" onChange={(event) => setName(event.target.value)} />
      </label>
      <label>
        <span>Plan</span>
        <textarea rows={4} value={draftSummary} placeholder="The note you want this moment to hold" onChange={(event) => setSummary(event.target.value)} />
      </label>
      <div className="hw-sm-inline">
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary">{submitLabel}</button>
        <button type="button" className="hw-sm-btn" onClick={onCancel}>Cancel</button>
      </div>
    </form>
  );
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
