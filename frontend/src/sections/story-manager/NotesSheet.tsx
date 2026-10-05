import { useEffect, useMemo, useRef, useState, type FocusEvent } from "react";
import { chapterNoteIds, noteChapterId, noteTitle, relativeTime } from "./format";
import type { ChapterRow, NoteRow, StoryLink } from "./types";

/** Notes hold up to this many before a filter field earns its place. */
const FILTER_AFTER = 8;

type NotesSheetProps = {
  chapter: ChapterRow | null;
  chapters: ChapterRow[];
  notes: NoteRow[];
  links: StoryLink[];
  /** Bumped by every Add note press; opens a blank note with the caret in it. */
  addToken: number;
  /** A note to bring into view (e.g. opened from the map). */
  focusNoteId: number | null;
  onSave: (note: Partial<NoteRow> & { title: string; body: string }, chapterId: number) => Promise<NoteRow | undefined>;
  onDelete: (note: NoteRow) => void;
  onJump: (chapterId: number, noteId: number) => void;
  onClose: () => void;
};

function NoteEditor({ note, autoFocus, focused = false, onSave, onDelete, onCancelBlank }: { note: NoteRow | null; autoFocus: boolean; focused?: boolean; onSave: (title: string, body: string) => Promise<void>; onDelete?: () => void; onCancelBlank?: () => void }) {
  const [title, setTitle] = useState(note?.title || "");
  const [body, setBody] = useState(note?.body || "");
  const [state, setState] = useState<"" | "saving" | "failed">("");
  const bodyRef = useRef<HTMLTextAreaElement | null>(null);
  const rowRef = useRef<HTMLLIElement | null>(null);
  useEffect(() => {
    setTitle(note?.title || "");
    setBody(note?.body || "");
  }, [note?.id, note?.updated_at]);
  useEffect(() => {
    if (autoFocus) bodyRef.current?.focus();
  }, [autoFocus]);
  useEffect(() => {
    const el = bodyRef.current;
    if (!el) return;
    el.style.height = "auto";
    el.style.height = `${el.scrollHeight}px`;
  }, [body]);

  const dirty = (title !== (note?.title || "")) || (body !== (note?.body || ""));

  function commit(event: FocusEvent) {
    // Moving between the title and the body of the same note is not a save.
    if (rowRef.current && event.relatedTarget instanceof Node && rowRef.current.contains(event.relatedTarget)) return;
    if (!note && !title.trim() && !body.trim()) {
      onCancelBlank?.();
      return;
    }
    if (!dirty || state === "saving") return;
    if (!title.trim() && !body.trim()) return;
    setState("saving");
    void onSave(title.trim(), body)
      .then(() => setState(""))
      .catch(() => setState("failed"));
  }

  return (
    <li ref={rowRef} id={note ? `hw-sm-note-${note.id}` : undefined} className={`hw-sm-note${note ? "" : " is-blank"}${focused ? " is-focus" : ""}`}>
      <input
        className="hw-sm-note-title"
        value={title}
        placeholder="Title (optional)"
        aria-label="Note title"
        onChange={(event) => setTitle(event.target.value)}
        onBlur={commit}
      />
      <textarea
        ref={bodyRef}
        className="hw-sm-note-body"
        value={body}
        rows={2}
        placeholder="Write the note"
        aria-label="Note"
        onChange={(event) => setBody(event.target.value)}
        onBlur={commit}
        onKeyDown={(event) => {
          if (event.key === "Escape" && !note && !title.trim() && !body.trim()) {
            event.stopPropagation();
            onCancelBlank?.();
          }
        }}
      />
      <div className="hw-sm-note-foot">
        <span className="hw-sm-note-meta">
          {state === "saving" ? "Saving…" : state === "failed" ? "Not saved. Click away to retry." : note?.updated_at ? `Edited ${relativeTime(note.updated_at)}` : ""}
        </span>
        {note && onDelete ? (
          <button type="button" className="hw-sm-textbtn" onClick={onDelete}>Delete</button>
        ) : null}
      </div>
    </li>
  );
}

export function NotesSheet({ chapter, chapters, notes, links, addToken, focusNoteId, onSave, onDelete, onJump, onClose }: NotesSheetProps) {
  const [all, setAll] = useState(false);
  const [blank, setBlank] = useState(false);
  const [filter, setFilter] = useState("");
  const lastToken = useRef(0);

  useEffect(() => {
    if (addToken && addToken !== lastToken.current) {
      lastToken.current = addToken;
      setAll(false);
      setBlank(true);
    }
  }, [addToken]);

  const lastChapter = useRef(chapter?.id ?? 0);
  useEffect(() => {
    const id = chapter?.id ?? 0;
    if (id === lastChapter.current) return;
    lastChapter.current = id;
    setBlank(false);
    setFilter("");
  }, [chapter?.id]);

  const mine = useMemo(() => {
    if (!chapter) return [];
    const ids = chapterNoteIds(links, chapter.id);
    return notes.filter((row) => ids.has(row.id)).sort((a, b) => (b.updated_at || "").localeCompare(a.updated_at || ""));
  }, [notes, links, chapter]);

  const list = all ? notes.slice().sort((a, b) => (b.updated_at || "").localeCompare(a.updated_at || "")) : mine;
  const needle = filter.trim().toLowerCase();
  const shown = needle
    ? list.filter((row) => `${row.title} ${row.body}`.toLowerCase().includes(needle))
    : list;

  useEffect(() => {
    if (!focusNoteId) return;
    if (!mine.some((row) => row.id === focusNoteId)) setAll(true);
    window.setTimeout(() => {
      document.getElementById(`hw-sm-note-${focusNoteId}`)?.scrollIntoView({ block: "nearest" });
    }, 60);
  }, [focusNoteId]);

  const chapterName = chapter ? chapter.title || "Untitled chapter" : "";

  return (
    <aside className="hw-sm-sheet hw-sm-sheet--notes" aria-label="Notes">
      <div className="hw-sm-sheet-head">
        <span className="hw-sm-sheet-title">{all ? "All notes" : "Notes"}</span>
        <button
          type="button"
          className="hw-sm-textbtn"
          aria-pressed={all}
          onClick={() => {
            setAll((value) => !value);
            setBlank(false);
          }}
        >
          {all ? "This chapter" : "All notes"}
        </button>
        <button type="button" className="hw-sm-iconbtn hw-sm-iconbtn--close" aria-label="Close notes" onClick={onClose} />
      </div>
      {list.length > FILTER_AFTER ? (
        <input
          className="hw-sm-sheet-filter"
          type="search"
          value={filter}
          placeholder="Find a note"
          aria-label="Find a note"
          onChange={(event) => setFilter(event.target.value)}
        />
      ) : null}

      {all ? (
        list.length === 0 ? (
          <p className="hw-sm-sheet-empty">No notes in this story yet.</p>
        ) : (
          <ul className="hw-sm-notes-all">
            {shown.map((row) => {
              const home = noteChapterId(links, row.id);
              const homeChapter = chapters.find((item) => item.id === home);
              return (
                <li key={row.id} id={`hw-sm-note-${row.id}`} className={row.id === focusNoteId ? "is-focus" : ""}>
                  <button
                    type="button"
                    onClick={() => {
                      if (home) {
                        setAll(false);
                        onJump(home, row.id);
                      }
                    }}
                    disabled={!home}
                  >
                    <strong>{noteTitle(row)}</strong>
                    <span>{homeChapter ? homeChapter.title || "Untitled chapter" : "Not on a chapter"}</span>
                  </button>
                </li>
              );
            })}
          </ul>
        )
      ) : !chapter ? (
        <p className="hw-sm-sheet-empty">Open a chapter to keep notes on it.</p>
      ) : (
        <>
          {mine.length === 0 && !blank ? (
            <div className="hw-sm-sheet-empty">
              <p>No notes on this chapter.</p>
              <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setBlank(true)}>Add note</button>
            </div>
          ) : null}
          <ul className="hw-sm-notes" aria-label={`Notes on ${chapterName}`}>
            {blank ? (
              <NoteEditor
                key={`blank-${addToken}`}
                note={null}
                autoFocus
                onCancelBlank={() => setBlank(false)}
                onSave={async (title, body) => {
                  await onSave({ title, body }, chapter.id);
                  setBlank(false);
                }}
              />
            ) : null}
            {shown.map((row) => (
              <NoteEditor
                key={row.id}
                note={row}
                autoFocus={false}
                focused={row.id === focusNoteId}
                onSave={async (title, body) => {
                  await onSave({ ...row, title, body }, chapter.id);
                }}
                onDelete={() => onDelete(row)}
              />
            ))}
          </ul>
          {mine.length > 0 && !blank ? (
            <button type="button" className="hw-sm-tree-add hw-sm-sheet-add" onClick={() => setBlank(true)}>Add note</button>
          ) : null}
        </>
      )}
    </aside>
  );
}
