import { useEffect, useMemo, useRef, useState } from "react";
import { kindLabel, linkedTo, noteTitle } from "../format";
import type { ChapterRow, EntityRow, IndexCategory, NoteRow, StoryLink } from "../types";
import { markerFromEntity, type AxisTick, type MarkerDraft } from "./storyMapMarkers";
import { TimelineBoard } from "./TimelineBoard";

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
  onSaveMarker: (marker: MarkerDraft, focus?: boolean) => void | Promise<void>;
  onMigrateMarkers?: (markers: MarkerDraft[]) => void | Promise<void>;
  onSaveAxisTicks?: (ticks: AxisTick[], existingId?: number) => void | Promise<void>;
  /** Desk Timeline mode: the canvas only, no section header or relations toggle. */
  canvasOnly?: boolean;
  selectedId?: number | null;
  onSelect?: (id: number) => void;
  categories?: IndexCategory[];
  onAddCategory?: (name: string, type: IndexCategory["feature_type"]) => Promise<void>;
};


const AXIS_SCALE_KIND = "axis_scale";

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
  onMigrateMarkers,
  canvasOnly = false,
  selectedId: selectedMarkerId = null,
  onSelect,
  categories = [],
  onAddCategory,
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
      {canvasOnly || mode === "timeline" ? (
        <TimelineBoard
          chapters={chapters}
          entities={entities}
          notes={notes}
          links={links}
          categories={categories}
          onAddCategory={onAddCategory}
          markers={markers}
          selectedId={selectedMarkerId}
          onSelect={onSelect}
          onCommit={(marker) => void onSaveMarker(marker, false)}
          onCreate={(marker) => void onSaveMarker(marker, true)}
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


export function normalizeMarker(entity: EntityRow, index: number, total: number): MarkerDraft {
  return markerFromEntity(entity, index, total);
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
