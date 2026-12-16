import { useEffect, useRef, useState } from "react";
import { Inspector } from "../../../shared/h3/Inspector";
import { SelectField, TextAreaField, TextField } from "../../../shared/h3/FieldSet";
import { kindLabel, linkedTo } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import { LinkPicker, LinkRows, type LinkRow } from "./LinkRows";
import { CharacterFields } from "../views/CharacterFields";
import { lazy, Suspense } from "react";

const LocationPins = lazy(() => import("./LocationWhere").then((m) => ({ default: m.LocationPins })));
const LocationEvents = lazy(() => import("./LocationWhere").then((m) => ({ default: m.LocationEvents })));
const PieceContext = lazy(() => import("./PieceContext"));

type EntryInspectorProps = {
  entity: EntityRow;
  contextOnly?: boolean;
  chapter: ChapterRow | null;
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  stages: EntityRow[];
  onSave: (next: EntityRow) => void;
  onDelete: () => void;
  onOpen: (kind: string, id: number) => void;
  onShowChapter: () => void;
  onLink: (fromKind: string, fromId: number, toKind: string, toId: number, role: string) => void;
  onUnlink: (id: number) => void;
  onUpload: (file: File) => void;
  onAddPlot: (name: string) => void;
  onConvert: () => void;
};

function snap(row: Pick<EntityRow, "name" | "summary" | "body" | "status" | "parent_id" | "attrs">) {
  return JSON.stringify([row.name, row.summary, row.body, row.status, row.parent_id, row.attrs]);
}

function placeKind(kind: string) {
  if (kind === "location") return "Place";
  return kindLabel(kind);
}

export function EntryInspector(props: EntryInspectorProps) {
  return props.contextOnly
    ? <Suspense fallback={null}><PieceContext key={props.entity.id} entity={props.entity} /></Suspense>
    : <QuickEntryInspector key={props.entity.id} {...props} />;
}

function QuickEntryInspector({
  entity,
  chapter,
  chapters,
  entities,
  notes,
  links,
  stages,
  onSave,
  onDelete,
  onOpen,
  onShowChapter,
  onLink,
  onUnlink,
  onUpload,
  onAddPlot,
  onConvert,
}: EntryInspectorProps) {
  const [draft, setDraft] = useState(entity);
  const [seen, setSeen] = useState(entity);
  const [echo, setEcho] = useState(() => snap(entity));
  const [plotName, setPlotName] = useState("");
  const [relId, setRelId] = useState(0);
  const [relRole, setRelRole] = useState("");
  const timer = useRef(0);
  if (entity !== seen) {
    setSeen(entity);
    const stamped = snap(entity);
    if (stamped !== echo) {
      setEcho(stamped);
      setDraft(entity);
    }
  }
  useEffect(() => () => window.clearTimeout(timer.current), []);

  function edit(next: EntityRow) {
    setDraft(next);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      const saved = { ...next, name: next.name.trim() || entity.name };
      setEcho(snap(saved));
      onSave(saved);
    }, 700);
  }

  const refs = linkedTo(links, "entity", entity.id, chapters, entities, notes);
  const appearances = refs.filter((ref) => ref.kind === "chapter");
  const plots = refs.filter((ref) => ref.kind === "plot_thread");
  const relations = refs.filter((ref) => ref.kind === "character" && ref.role && ref.role !== "appears" && ref.role !== "related");
  const others = refs.filter((ref) => ref.kind !== "chapter" && ref.kind !== "plot_thread" && !relations.some((row) => row.id === ref.id && row.role === ref.role));
  const used = new Set(refs.map((ref) => `${ref.kind}:${ref.id}:${ref.role || ""}`));

  function rowsOf(list: typeof refs): LinkRow[] {
    return list.map((ref) => ({
      key: `${ref.kind}-${ref.id}-${ref.role || ""}`,
      label: ref.title,
      kind: ref.kind === "chapter" ? (ref.role === "appears" ? "Appears" : "Linked") : placeKind(ref.kind),
      openKind: ref.kind,
      openId: ref.id,
      linkKind: ref.kind === "chapter" || ref.kind === "note" ? ref.kind : "entity",
    }));
  }

  const chapterOptions = chapters
    .filter((row) => !refs.some((ref) => ref.kind === "chapter" && ref.id === row.id))
    .map((row) => ({ id: String(row.id), label: row.title || "Untitled chapter" }));
  const entryOptions = entities
    .filter((row) => row.id !== entity.id && row.entity_type !== "outline_stage" && row.entity_type !== "map" && row.entity_type !== "map_marker")
    .filter((row) => !used.has(`${row.entity_type}:${row.id}:related`))
    .map((row) => ({ id: `${row.entity_type}:${row.id}`, label: row.name || "Untitled" }));

  const statusOptions = entity.entity_type === "plot_thread"
    ? [{ id: "open", label: "Open" }, { id: "developing", label: "Developing" }, { id: "resolved", label: "Resolved" }]
    : [{ id: "planned", label: "Planned" }, { id: "drafting", label: "Drafting" }, { id: "complete", label: "Complete" }];

  const fields = (
    <>
      <TextField label="Name" value={draft.name} onChange={(name) => edit({ ...draft, name })} />
      {entity.entity_type === "character" ? (
        <CharacterFields attrs={draft.attrs} onChange={(attrs) => edit({ ...draft, attrs })} />
      ) : null}
      {entity.entity_type === "location" ? (
        <TextField label="Kind of place" value={draft.attrs.kind || ""} onChange={(kind) => edit({ ...draft, attrs: { ...draft.attrs, kind } })} />
      ) : null}
      {entity.entity_type === "world_entry" ? (
        <TextField label="Category" value={draft.attrs.category || ""} onChange={(category) => edit({ ...draft, attrs: { ...draft.attrs, category } })} />
      ) : null}
      {entity.entity_type === "outline_item" ? (
        <SelectField
          label="Stage"
          value={String(draft.parent_id || 0)}
          options={[{ id: "0", label: "No stage" }, ...stages.map((stage) => ({ id: String(stage.id), label: stage.name }))]}
          onChange={(next) => edit({ ...draft, parent_id: Number(next) || 0 })}
        />
      ) : null}
      {entity.entity_type === "outline_item" || entity.entity_type === "plot_thread" ? (
        <SelectField label="Status" value={draft.status || statusOptions[0].id} options={statusOptions} onChange={(status) => edit({ ...draft, status })} />
      ) : null}
      {entity.entity_type === "character" || entity.entity_type === "location" ? (
        <label className="field">
          <span>Image</span>
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            aria-label="Image"
            onChange={(event) => {
              const file = event.target.files?.[0];
              if (file) onUpload(file);
            }}
          />
          {entity.media_url ? <img className="hw-sm-portrait" src={entity.media_url} alt="" /> : null}
        </label>
      ) : null}
      {chapter ? (
        <button type="button" className="hw-sm-textbtn" onClick={onShowChapter}>
          Notes on {chapter.title || "this chapter"}
        </button>
      ) : null}
    </>
  );

  return (
    <Inspector
      title={draft.name || "Untitled"}
      badge={placeKind(entity.entity_type)}
      before={fields}
      sections={[
        {
          id: "summary",
          title: "Summary",
          children: <TextAreaField bare label="Summary" value={draft.summary} onChange={(summary) => edit({ ...draft, summary })} />,
        },
        {
          id: "body",
          title: entity.entity_type === "outline_item" ? "Purpose" : "Notes",
          children: <TextAreaField bare label={entity.entity_type === "outline_item" ? "Purpose" : "Notes"} value={draft.body} onChange={(body) => edit({ ...draft, body })} />,
        },
        {
          id: "appearances",
          title: "Appearances",
          count: appearances.length,
          children: (
            <>
              <LinkRows ownerKind="entity" ownerId={entity.id} items={rowsOf(appearances)} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker
                label="Link a chapter"
                options={chapterOptions}
                onPick={(id) => onLink("chapter", Number(id), "entity", entity.id, "related")}
              />
            </>
          ),
        },
        {
          id: "links",
          title: "Links",
          children: (
            <>
              <LinkRows ownerKind="entity" ownerId={entity.id} items={rowsOf(others)} links={links} onOpen={onOpen} onUnlink={onUnlink} />
              <LinkPicker
                label="Link an entry"
                options={entryOptions}
                onPick={(id) => {
                  const target = Number(id.split(":")[1] || 0);
                  if (target) onLink("entity", entity.id, "entity", target, "related");
                }}
              />
            </>
          ),
        },
        ...(entity.entity_type === "location" ? [
          {
            id: "pins",
            title: "Pins",
            children: (
              <Suspense fallback={null}>
                <LocationPins entityId={entity.id} links={links} entities={entities} />
              </Suspense>
            ),
          },
          {
            id: "events",
            title: "Events",
            children: (
              <Suspense fallback={null}>
                <LocationEvents entityId={entity.id} links={links} entities={entities} onLink={onLink} />
              </Suspense>
            ),
          },
        ] : []),
        ...(entity.entity_type === "character" ? [
          {
            id: "plots",
            title: "Plot threads",
            children: (
              <>
                <LinkRows ownerKind="entity" ownerId={entity.id} items={rowsOf(plots)} links={links} onOpen={onOpen} onUnlink={onUnlink} />
                <LinkPicker
                  label="Attach a plot thread"
                  options={entities
                    .filter((row) => row.entity_type === "plot_thread" && !plots.some((ref) => ref.id === row.id))
                    .map((row) => ({ id: String(row.id), label: row.name || "Untitled" }))}
                  onPick={(id) => onLink("entity", entity.id, "entity", Number(id), "plot")}
                />
                <form
                  className="field"
                  onSubmit={(event) => {
                    event.preventDefault();
                    const name = plotName.trim();
                    if (!name) return;
                    onAddPlot(name);
                    setPlotName("");
                  }}
                >
                  <span>New plot thread</span>
                  <input value={plotName} aria-label="New plot thread" onChange={(event) => setPlotName(event.target.value)} />
                  <button type="submit" className="btn">Add plot thread</button>
                </form>
              </>
            ),
          },
          {
            id: "relations",
            title: "Relationships",
            defaultOpen: relations.length > 0,
            children: (
              <>
                <LinkRows ownerKind="entity" ownerId={entity.id} items={rowsOf(relations)} links={links} onOpen={onOpen} onUnlink={onUnlink} />
                <form
                  className="field"
                  onSubmit={(event) => {
                    event.preventDefault();
                    if (!relId || !relRole.trim()) return;
                    onLink("entity", entity.id, "entity", relId, relRole.trim());
                    setRelRole("");
                  }}
                >
                  <span>Relationship</span>
                  <select aria-label="Related character" value={relId} onChange={(event) => setRelId(Number(event.target.value))}>
                    <option value="0">Character</option>
                    {entities.filter((row) => row.entity_type === "character" && row.id !== entity.id).map((row) => (
                      <option key={row.id} value={row.id}>{row.name}</option>
                    ))}
                  </select>
                  <input value={relRole} aria-label="Relationship" placeholder="Brother" onChange={(event) => setRelRole(event.target.value)} />
                  <button type="submit" className="btn">Add relationship</button>
                </form>
              </>
            ),
          },
        ] : []),
      ]}
    >
      <div className="hw-sm-inline">
        {entity.entity_type === "outline_item" && !appearances.length ? (
          <button type="button" className="btn" onClick={onConvert}>Convert to chapter</button>
        ) : null}
        <button type="button" className="hw-sm-btn hw-sm-btn--danger" onClick={onDelete}>Delete</button>
      </div>
    </Inspector>
  );
}
