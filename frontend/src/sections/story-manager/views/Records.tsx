import { useEffect, useState } from "react";
import { kindLabel, linkedTo, relativeTime } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import { NOTE_CATEGORIES } from "../types";

type Open = (kind: string, id: number) => void;

export function CharacterGrid({ rows, chapters, entities, links, onOpen, onCreate }: { rows: EntityRow[]; chapters: ChapterRow[]; entities: EntityRow[]; links: StoryLink[]; onOpen: (id: number) => void; onCreate: () => void }) {
  return (
    <section>
      <div className="hw-sm-group-head">
        <div>
          <h2>Characters</h2>
          <p className="hw-sm-meta">People in the story. Open a person to describe them, link chapters, and add a plot thread.</p>
        </div>
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onCreate}>New character</button>
      </div>
      {rows.length === 0 ? <p className="hw-sm-meta">No characters yet.</p> : null}
      <ul className="hw-sm-cards">
        {rows.map((row) => {
          const refs = linkedTo(links, "entity", row.id, chapters, entities, []);
          const chapterCount = refs.filter((ref) => ref.kind === "chapter").length;
          const plots = refs.filter((ref) => ref.kind === "plot_thread").length;
          return (
            <li key={row.id}>
              <button type="button" className="hw-sm-object" onClick={() => onOpen(row.id)}>
                <Portrait entity={row} />
                <strong>{row.name}</strong>
                <span className="hw-sm-role">{row.attrs.role || "Character"}</span>
                {row.summary ? <p>{row.summary}</p> : null}
                <small>{chapterCount} {chapterCount === 1 ? "chapter" : "chapters"} Â· {plots} {plots === 1 ? "plot" : "plots"}</small>
              </button>
            </li>
          );
        })}
      </ul>
    </section>
  );
}

export function LocationGrid({ rows, chapters, entities, links, onOpen, onCreate }: { rows: EntityRow[]; chapters: ChapterRow[]; entities: EntityRow[]; links: StoryLink[]; onOpen: (id: number) => void; onCreate: () => void }) {
  return (
    <section>
      <div className="hw-sm-group-head">
        <div>
          <h2>Locations</h2>
          <p className="hw-sm-meta">Places the story uses. Open one to describe it and link the chapters where it appears.</p>
        </div>
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onCreate}>New location</button>
      </div>
      {rows.length === 0 ? <p className="hw-sm-meta">No locations yet.</p> : null}
      <ul className="hw-sm-cards">
        {rows.map((row) => {
          const refs = linkedTo(links, "entity", row.id, chapters, entities, []);
          return (
            <li key={row.id}>
              <button type="button" className="hw-sm-object" onClick={() => onOpen(row.id)}>
                <strong>{row.name}</strong>
                <span className="hw-sm-role">{row.attrs.kind || "Place"}</span>
                {row.summary ? <p>{row.summary}</p> : null}
                <small>
                  {refs.filter((ref) => ref.kind === "chapter").length} chapters Â· {refs.filter((ref) => ref.kind === "character").length} characters
                </small>
              </button>
            </li>
          );
        })}
      </ul>
    </section>
  );
}

export function WorldIndex({
  categories,
  entries,
  category,
  onCategory,
  onOpen,
  onCreate,
  onCustom,
  onDelete,
  onDeleteEntries,
}: {
  categories: string[];
  entries: EntityRow[];
  category: string;
  onCategory: (name: string) => void;
  onOpen: (id: number) => void;
  onCreate: () => void;
  onCustom: (name: string) => void;
  onDelete: (name: string) => void;
  onDeleteEntries: (name: string) => void;
}) {
  const [custom, setCustom] = useState("");
  const shown = category ? entries.filter((row) => (row.attrs.category || "") === category) : [];
  return (
    <section>
      <div className="hw-sm-group-head">
        <div>
          <h2>World</h2>
          <p className="hw-sm-meta">Shelves for the setting. Open a shelf to add entries. Actions in the corner of a shelf can remove the shelf or the entries inside it.</p>
        </div>
        {category ? <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onCreate}>New entry</button> : null}
      </div>
      {!category ? (
        <>
          <ul className="hw-sm-categories">
            {categories.map((name) => {
              const count = entries.filter((row) => (row.attrs.category || "") === name).length;
              return (
                <li key={name} className="hw-sm-shelf">
                  <button type="button" className="hw-sm-category" onClick={() => onCategory(name)}>
                    <strong>{name}</strong>
                    <small>{count} {count === 1 ? "entry" : "entries"}</small>
                  </button>
                  <ShelfMenu name={name} count={count} onDelete={onDelete} onDeleteEntries={onDeleteEntries} />
                </li>
              );
            })}
          </ul>
          <form
            className="hw-sm-inline"
            onSubmit={(event) => {
              event.preventDefault();
              const name = custom.trim();
              if (!name) return;
              onCustom(name);
              setCustom("");
            }}
          >
            <input value={custom} onChange={(event) => setCustom(event.target.value)} aria-label="Custom category" placeholder="Custom category" />
            <button type="submit" className="hw-sm-btn">Add category</button>
          </form>
        </>
      ) : (
        <>
          <div className="hw-sm-shelf-open">
            <button type="button" className="hw-sm-btn" onClick={() => onCategory("")}>All categories</button>
            <h3>{category}</h3>
            <ShelfMenu
              name={category}
              count={shown.length}
              onDelete={onDelete}
              onDeleteEntries={onDeleteEntries}
            />
          </div>
          {shown.length === 0 ? <p className="hw-sm-meta">No entries in {category}.</p> : null}
          <ul className="hw-sm-cards">
            {shown.map((row) => (
              <li key={row.id}>
                <button type="button" className="hw-sm-object" onClick={() => onOpen(row.id)}>
                  <strong>{row.name}</strong>
                  {row.summary ? <p>{row.summary}</p> : null}
                </button>
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}

function ShelfMenu({
  name,
  count,
  onDelete,
  onDeleteEntries,
}: {
  name: string;
  count: number;
  onDelete: (name: string) => void;
  onDeleteEntries: (name: string) => void;
}) {
  return (
    <details className="hw-sm-menu hw-sm-card-menu">
      <summary aria-label={`Actions for ${name}`}>Actions</summary>
      <div>
        <button type="button" onClick={() => onDelete(name)}>Delete shelf</button>
        <button type="button" onClick={() => onDeleteEntries(name)} disabled={count === 0}>
          Delete {count === 1 ? "entry" : "entries"} inside
        </button>
      </div>
    </details>
  );
}

export function NotesGrid({ notes, onOpen, onCreate }: { notes: NoteRow[]; onOpen: (id: number) => void; onCreate: () => void }) {
  return (
    <section>
      <div className="hw-sm-group-head">
        <div>
          <h2>Notes</h2>
          <p className="hw-sm-meta">Loose ideas. A note is not a chapter until you decide to write it.</p>
        </div>
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onCreate}>New note</button>
      </div>
      {notes.length === 0 ? <p className="hw-sm-meta">Loose ideas can live here without a structure.</p> : null}
      <ul className="hw-sm-cards">
        {notes.map((note) => (
          <li key={note.id}>
            <button type="button" className="hw-sm-object" onClick={() => onOpen(note.id)}>
              <strong>{note.title}</strong>
              {note.body ? <p>{note.body.replace(/<[^>]+>/g, "").slice(0, 140)}</p> : null}
              <small>{note.updated_at ? `Edited ${relativeTime(note.updated_at)}` : note.category}</small>
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}

export function EntityDetail({
  entity,
  chapters,
  entities,
  notes,
  links,
  stages,
  onBack,
  onOpen,
  onSave,
  onDelete,
  onLink,
  onUnlink,
  onUpload,
  onConvert,
  onAddPlot,
}: {
  entity: EntityRow;
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  stages: EntityRow[];
  onBack: () => void;
  onOpen: Open;
  onSave: (entity: EntityRow) => void;
  onDelete: () => void;
  onLink: (toKind: string, toId: number, role: string) => void;
  onUnlink: (id: number) => void;
  onUpload: (file: File) => void;
  onConvert: () => void;
  onAddPlot: (name: string) => void;
}) {
  const [draft, setDraft] = useState(entity);
  const [relId, setRelId] = useState(0);
  const [relRole, setRelRole] = useState("");
  const [chapterId, setChapterId] = useState(0);
  const [plotName, setPlotName] = useState("");
  const [plotId, setPlotId] = useState(0);
  useEffect(() => setDraft(entity), [entity]);
  const refs = linkedTo(links, "entity", entity.id, chapters, entities, notes);
  const linked = refs.filter((ref) => {
    if (entity.entity_type !== "character") return true;
    if (ref.kind === "plot_thread") return false;
    return !(ref.kind === "character" && ref.role && ref.role !== "appears" && ref.role !== "related");
  });
  const others = entities.filter((row) => row.entity_type === "character" && row.id !== entity.id);
  const label = kindLabel(entity.entity_type);

  return (
    <article className="hw-sm-detail">
      <button type="button" className="hw-sm-btn" onClick={onBack}>Back</button>
      <p className="hw-sm-kicker">{label}</p>
      <Portrait entity={draft} />
      {entity.entity_type === "character" || entity.entity_type === "location" ? (
        <label className="hw-sm-field">
          <span>Image</span>
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            onChange={(event) => {
              const file = event.target.files?.[0];
              if (file) onUpload(file);
            }}
          />
        </label>
      ) : null}
      <label className="hw-sm-field">
        <span>Name</span>
        <input value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
      </label>
      {entity.entity_type === "character" ? (
        <label className="hw-sm-field">
          <span>Role</span>
          <input value={draft.attrs.role || ""} onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, role: event.target.value } })} />
        </label>
      ) : null}
      {entity.entity_type === "location" ? (
        <label className="hw-sm-field">
          <span>Kind of place</span>
          <input value={draft.attrs.kind || ""} onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, kind: event.target.value } })} />
        </label>
      ) : null}
      {entity.entity_type === "timeline_event" ? (
          <>
            <label className="hw-sm-field">
              <span>Marker kind</span>
              <select
                value={draft.attrs.kind === "span" ? "span" : "point"}
                onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, kind: event.target.value } })}
              >
                <option value="point">Point</option>
                <option value="span">Span</option>
              </select>
            </label>
            <label className="hw-sm-field">
              <span>Time label</span>
              <input
                value={draft.attrs.label || draft.attrs.when || ""}
                placeholder="Day 1, Year 3, Act II"
                onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, label: event.target.value, when: event.target.value } })}
              />
            </label>
            {draft.attrs.kind === "span" ? (
              <label className="hw-sm-field">
                <span>End time label</span>
                <input
                  value={draft.attrs.label_end || ""}
                  placeholder="Act II ends"
                  onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, label_end: event.target.value } })}
                />
              </label>
            ) : null}
            <div className="hw-sm-inline">
              <label className="hw-sm-field">
                <span>Axis start</span>
                <input
                  type="number"
                  min={0}
                  max={100}
                  step={0.1}
                  value={draft.attrs.axis_start || ""}
                  onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, axis_start: event.target.value } })}
                />
              </label>
              {draft.attrs.kind === "span" ? (
                <label className="hw-sm-field">
                  <span>Axis end</span>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    step={0.1}
                    value={draft.attrs.axis_end || ""}
                    onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, axis_end: event.target.value } })}
                  />
                </label>
              ) : null}
            </div>
          </>
        ) : null}
      {entity.entity_type === "world_entry" ? (
        <label className="hw-sm-field">
          <span>Category</span>
          <input value={draft.attrs.category || ""} onChange={(event) => setDraft({ ...draft, attrs: { ...draft.attrs, category: event.target.value } })} />
        </label>
      ) : null}
      {entity.entity_type === "outline_item" ? (
        <label className="hw-sm-field">
          <span>Stage</span>
          <select value={String(draft.parent_id || 0)} onChange={(event) => setDraft({ ...draft, parent_id: Number(event.target.value) || 0 })}>
            <option value="0">No stage</option>
            {stages.map((stage) => (
              <option key={stage.id} value={stage.id}>{stage.name}</option>
            ))}
          </select>
        </label>
      ) : null}
      {entity.entity_type === "outline_item" || entity.entity_type === "plot_thread" ? (
        <label className="hw-sm-field">
          <span>Status</span>
          <select value={draft.status} onChange={(event) => setDraft({ ...draft, status: event.target.value })}>
            {entity.entity_type === "plot_thread" ? (
              <>
                <option value="open">Open</option>
                <option value="developing">Developing</option>
                <option value="resolved">Resolved</option>
              </>
            ) : (
              <>
                <option value="planned">Planned</option>
                <option value="drafting">Drafting</option>
                <option value="complete">Complete</option>
              </>
            )}
          </select>
        </label>
      ) : null}
      <label className="hw-sm-field">
        <span>Summary</span>
        <textarea rows={3} value={draft.summary} onChange={(event) => setDraft({ ...draft, summary: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>{entity.entity_type === "outline_item" ? "Purpose" : "Notes"}</span>
        <textarea rows={5} value={draft.body} onChange={(event) => setDraft({ ...draft, body: event.target.value })} />
      </label>
      <div className="hw-sm-inline">
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => onSave(draft)}>Save</button>
        {entity.entity_type === "outline_item" && !refs.some((ref) => ref.kind === "chapter") ? (
          <button type="button" className="hw-sm-btn" onClick={onConvert}>Convert to chapter</button>
        ) : null}
        <button type="button" className="hw-sm-btn hw-sm-btn--danger" onClick={onDelete}>Delete</button>
      </div>

      {entity.entity_type === "plot_thread" ? (
        <section>
          <h3>Where it appears</h3>
          <ol className="hw-sm-plan">
            {refs.filter((ref) => ref.kind === "chapter").length === 0 ? <li className="hw-sm-meta">No chapters linked yet.</li> : null}
            {chapters
              .filter((chapter) => refs.some((ref) => ref.kind === "chapter" && ref.id === chapter.id))
              .map((chapter) => (
                <li key={chapter.id}>
                  <button type="button" className="hw-sm-plan-title" onClick={() => onOpen("chapter", chapter.id)}>
                    {chapter.chapter_number ? `Chapter ${chapter.chapter_number} â€” ` : ""}
                    {chapter.title || "Untitled chapter"}
                  </button>
                </li>
              ))}
          </ol>
        </section>
      ) : null}

      {entity.entity_type === "character" ? (
        <section>
          <h3>Plot threads</h3>
          <p className="hw-sm-meta">A plot thread is a conflict or question this person is part of. It is not a chapter.</p>
          <ul className="hw-sm-plan">
            {refs.filter((ref) => ref.kind === "plot_thread").length === 0 ? <li className="hw-sm-meta">No plot threads yet.</li> : null}
            {refs.filter((ref) => ref.kind === "plot_thread").map((ref) => (
              <li key={ref.id}>
                <button type="button" className="hw-sm-plan-title" onClick={() => onOpen("plot_thread", ref.id)}>
                  <span>Plot thread</span>
                  <strong>{ref.title}</strong>
                </button>
              </li>
            ))}
          </ul>
          <form
            className="hw-sm-inline"
            onSubmit={(event) => {
              event.preventDefault();
              const name = plotName.trim();
              if (!name) return;
              onAddPlot(name);
              setPlotName("");
            }}
          >
            <input value={plotName} aria-label="New plot thread" placeholder="Name the conflict or question" onChange={(event) => setPlotName(event.target.value)} />
            <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Add plot thread</button>
          </form>
          {entities.some((row) => row.entity_type === "plot_thread" && !refs.some((ref) => ref.kind === "plot_thread" && ref.id === row.id)) ? (
            <form
              className="hw-sm-inline"
              onSubmit={(event) => {
                event.preventDefault();
                if (!plotId) return;
                onLink("entity", plotId, "plot");
                setPlotId(0);
              }}
            >
              <select value={plotId} aria-label="Existing plot thread" onChange={(event) => setPlotId(Number(event.target.value))}>
                <option value="0">Attach an existing plot thread</option>
                {entities.filter((row) => row.entity_type === "plot_thread" && !refs.some((ref) => ref.kind === "plot_thread" && ref.id === row.id)).map((row) => (
                  <option key={row.id} value={row.id}>{row.name}</option>
                ))}
              </select>
              <button type="submit" className="hw-sm-btn">Attach</button>
            </form>
          ) : null}
        </section>
      ) : null}

      {entity.entity_type === "character" ? (
        <section>
          <h3>Relationships</h3>
          <p className="hw-sm-meta">How this person is tied to someone else, such as sister or rival.</p>
          <ul className="hw-sm-plan">
            {refs.filter((ref) => ref.kind === "character" && ref.role && ref.role !== "appears" && ref.role !== "related").map((ref) => (
              <li key={`${ref.id}-${ref.role}`}>
                <span>{entity.name} â†’ {ref.role} â†’ {ref.title}</span>
                <button type="button" onClick={() => onOpen("character", ref.id)}>{ref.title}</button>
              </li>
            ))}
          </ul>
          <form
            className="hw-sm-inline"
            onSubmit={(event) => {
              event.preventDefault();
              if (!relId || !relRole.trim()) return;
              onLink("entity", relId, relRole.trim());
              setRelRole("");
            }}
          >
            <select value={relId} aria-label="Related character" onChange={(event) => setRelId(Number(event.target.value))}>
              <option value="0">Character</option>
              {others.map((row) => (
                <option key={row.id} value={row.id}>{row.name}</option>
              ))}
            </select>
            <input value={relRole} aria-label="Relationship" placeholder="Brother" onChange={(event) => setRelRole(event.target.value)} />
            <button type="submit" className="hw-sm-btn">Add relationship</button>
          </form>
        </section>
      ) : null}

      <section>
        <h3>{entity.entity_type === "character" ? "Chapters and other links" : "Connected"}</h3>
        <p className="hw-sm-meta">
          {entity.entity_type === "character"
            ? "Link a chapter when this character appears in it."
            : "Open a linked name, or attach a chapter."}
        </p>
        {linked.length === 0 ? <p className="hw-sm-meta">Nothing is linked yet.</p> : null}
        <ul className="hw-sm-plan">
          {linked.map((ref) => (
            <li key={`${ref.kind}-${ref.id}-${ref.role}`}>
              <button type="button" className="hw-sm-plan-title" onClick={() => onOpen(ref.kind, ref.id)}>
                <span>{kindLabel(ref.kind)}</span>
                <strong>{ref.title}</strong>
              </button>
              {links.filter((link) => linkInvolves(link, entity.id) && linkMentions(link, ref)).slice(0, 1).map((link) => (
                <button key={link.id} type="button" className="hw-sm-text-btn" onClick={() => onUnlink(link.id)}>Unlink</button>
              ))}
            </li>
          ))}
        </ul>
        <form
          className="hw-sm-inline"
          onSubmit={(event) => {
            event.preventDefault();
            if (!chapterId) return;
            onLink("chapter", chapterId, "appears");
            setChapterId(0);
          }}
        >
          <select value={chapterId} aria-label="Link a chapter" onChange={(event) => setChapterId(Number(event.target.value))}>
            <option value="0">Link a chapter</option>
            {chapters.map((chapter) => (
              <option key={chapter.id} value={chapter.id}>{chapter.title || "Untitled chapter"}</option>
            ))}
          </select>
          <button type="submit" className="hw-sm-btn">Link</button>
        </form>
      </section>
    </article>
  );
}

function linkInvolves(link: StoryLink, entityId: number) {
  return (link.from_kind === "entity" && link.from_id === entityId) || (link.to_kind === "entity" && link.to_id === entityId);
}

function linkMentions(link: StoryLink, ref: { kind: string; id: number }) {
  const kind = ref.kind === "chapter" || ref.kind === "note" ? ref.kind : "entity";
  return (link.from_kind === kind && link.from_id === ref.id) || (link.to_kind === kind && link.to_id === ref.id);
}

export function NoteDetail({
  note,
  onBack,
  onSave,
  onDelete,
}: {
  note: NoteRow;
  onBack: () => void;
  onSave: (note: NoteRow) => Promise<void>;
  onDelete: () => void;
}) {
  const [draft, setDraft] = useState(note);
  const [state, setState] = useState<"saved" | "saving" | "failed">("saved");
  useEffect(() => setDraft(note), [note.id, note.updated_at]);
  const dirty = draft.title !== note.title || draft.body !== note.body || draft.category !== note.category;

  return (
    <article className="hw-sm-detail">
      <button type="button" className="hw-sm-btn" disabled={state === "saving"} onClick={() => {
        if (!dirty || window.confirm("Discard unsaved changes to this note?")) onBack();
      }}>Back to Index</button>
      <p className="hw-sm-kicker">Note · {state === "saving" ? "Saving" : state === "failed" ? "Not saved" : dirty ? "Unsaved" : "Saved"}</p>
      <label className="hw-sm-field">
        <span>Title</span>
        <input value={draft.title} disabled={state === "saving"} onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>Body</span>
        <textarea rows={10} value={draft.body} disabled={state === "saving"} onChange={(event) => setDraft({ ...draft, body: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>Category</span>
        <select value={draft.category || "general"} disabled={state === "saving"} onChange={(event) => setDraft({ ...draft, category: event.target.value })}>
          {NOTE_CATEGORIES.map((category) => (
            <option key={category} value={category}>{category.replace("_", " ")}</option>
          ))}
        </select>
      </label>
      <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={!dirty || state === "saving" || (!draft.title.trim() && !draft.body.trim())} onClick={() => {
        setState("saving");
        void onSave(draft).then(() => setState("saved")).catch(() => setState("failed"));
      }}>Save note</button>
      <button type="button" className="hw-sm-btn hw-sm-btn--danger" disabled={state === "saving"} onClick={onDelete}>Delete</button>
    </article>
  );
}

function Portrait({ entity }: { entity: EntityRow }) {
  if (entity.media_url) return <img className="hw-sm-portrait" src={entity.media_url} alt="" />;
  return <span className="hw-sm-portrait hw-sm-portrait--empty" aria-hidden="true">{entity.name.slice(0, 1) || ""}</span>;
}
