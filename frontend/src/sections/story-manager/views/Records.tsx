import { useEffect, useState } from "react";
import { linkedTo, relativeTime } from "../format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink } from "../types";
import { NOTE_CATEGORIES } from "../types";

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

export function NoteDetail({
  note,
  onBack,
  onSave,
  onDelete,
}: {
  note: NoteRow;
  onBack: () => void;
  onSave: (note: NoteRow) => void;
  onDelete: () => void;
}) {
  const [draft, setDraft] = useState(note);
  const [state, setState] = useState<"saved" | "saving" | "unsaved">("saved");
  useEffect(() => setDraft(note), [note.id, note.updated_at]);

  useEffect(() => {
    if (draft.title.trim() === "" || (draft.title === note.title && draft.body === note.body && draft.category === note.category)) return;
    setState("unsaved");
    const timer = window.setTimeout(() => {
      setState("saving");
      onSave(draft);
      setState("saved");
    }, 900);
    return () => window.clearTimeout(timer);
  }, [draft.title, draft.body, draft.category]);

  return (
    <article className="hw-sm-detail">
      <button type="button" className="hw-sm-btn" onClick={onBack}>Back</button>
      <p className="hw-sm-kicker">Note Â· {state === "saving" ? "Saving" : state === "unsaved" ? "Unsaved" : "Saved"}</p>
      <label className="hw-sm-field">
        <span>Title</span>
        <input value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>Body</span>
        <textarea rows={10} value={draft.body} onChange={(event) => setDraft({ ...draft, body: event.target.value })} />
      </label>
      <label className="hw-sm-field">
        <span>Category</span>
        <select value={draft.category || "general"} onChange={(event) => setDraft({ ...draft, category: event.target.value })}>
          {NOTE_CATEGORIES.map((category) => (
            <option key={category} value={category}>{category.replace("_", " ")}</option>
          ))}
        </select>
      </label>
      <button type="button" className="hw-sm-btn hw-sm-btn--danger" onClick={onDelete}>Delete</button>
    </article>
  );
}

function Portrait({ entity }: { entity: EntityRow }) {
  if (entity.media_url) return <img className="hw-sm-portrait" src={entity.media_url} alt="" />;
  return <span className="hw-sm-portrait hw-sm-portrait--empty" aria-hidden="true">{entity.name.slice(0, 1) || ""}</span>;
}
