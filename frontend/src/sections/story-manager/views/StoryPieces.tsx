import { flattenChapters, kindLabel, noteTitle } from "../format";
import { useDesk } from "../deskContext";
import "./story-pieces.css";

/** Every note and codex piece already on the story, read in one place. */
export function StoryPieces() {
  const desk = useDesk();
  const notes = desk.payload.notes.slice().sort((a, b) => (b.updated_at || "").localeCompare(a.updated_at || ""));
  const chapters = flattenChapters(desk.payload.tree);
  const pieces = desk.payload.entities.filter((row) => {
    if (row.attrs?.kind === "axis_scale") return false;
    return row.entity_type !== "timeline_event" && row.entity_type !== "map" && row.entity_type !== "map_marker";
  });

  return (
    <div className="hw-sm-pieces">
      <header className="hw-sm-pieces-head">
        <h2>Notes and pieces</h2>
        <p>Every note and every piece of this story, together. Open one to edit it.</p>
      </header>
      <section aria-label="Notes">
        <h3>Notes</h3>
        {notes.length === 0 ? <p className="hw-sm-pieces-empty">No notes yet. Add a note from the codex rail.</p> : (
          <ul>
            {notes.map((note) => (
              <li key={note.id}>
                <button type="button" onClick={() => desk.openRecord("note", note.id)}>
                  <strong>{noteTitle(note)}</strong>
                  {note.body ? <span>{note.body}</span> : <span>Empty note</span>}
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
      <section aria-label="Chapters">
        <h3>Chapters</h3>
        {chapters.length === 0 ? <p className="hw-sm-pieces-empty">No chapters yet.</p> : (
          <ul>
            {chapters.map((chapter) => (
              <li key={chapter.id}>
                <button type="button" onClick={() => void desk.openChapter(chapter.id).catch(desk.fail)}>
                  <strong>{chapter.title || "Untitled chapter"}</strong>
                  <span>{chapter.summary || chapter.purpose || "No summary yet."}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
      <section aria-label="Codex">
        <h3>Codex</h3>
        {pieces.length === 0 ? <p className="hw-sm-pieces-empty">No characters, places, or other pieces yet. Add them from the codex rail.</p> : (
          <ul>
            {pieces.map((row) => (
              <li key={row.id}>
                <button type="button" onClick={() => desk.openRecord(row.entity_type, row.id, row)}>
                  <strong>{row.name || "Untitled"}</strong>
                  <span>{kindLabel(row.entity_type)}{row.summary ? ` · ${row.summary}` : ""}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
