import { useEffect, useMemo, useRef, useState, type FocusEvent } from "react";
import { chapterNoteIds, noteChapterId, noteTitle, relativeTime } from "../format";
import type { ChapterRow, NoteRow, StoryLink } from "../types";

const FILTER_AFTER = 8;

type ChapterNotesProps = {
  chapter: ChapterRow | null;
  chapters: ChapterRow[];
  notes: NoteRow[];
  links: StoryLink[];
  addToken: number;
  focusNoteId: number | null;
  onSave: (note: Partial<NoteRow> & { title: string; body: string }, chapterId: number) => Promise<NoteRow | undefined>;
  onDelete: (note: NoteRow) => void;
  onJump: (chapterId: number, noteId: number) => void;
};

function NoteEditor({
  note,
  autoFocus,
  focused = false,
  onSave,
  onDelete,
  onCancelBlank,
}: {
  note: NoteRow | null;
  autoFocus: boolean;
  focused?: boolean;
  onSave: (title: string, body: string) => Promise<void>;
  onDelete?: () => void;
  onCancelBlank?: () => void;
}) {
  const [title, setTitle] = useState(note?.title || "");
  const [body, setBody] = useState(note?.body || "");
  const [state, setState] = useState<"" | "saving" | "failed">("");
  const bodyRef = useRef<HTMLTextAreaElement | null>(null);
  const rowRef = useRef<HTMLLIElement | null>(null);
  const stamp = `${note?.id ?? 0}:${note?.updated_at ?? ""}`;
  const [seen, setSeen] = useState(stamp);
  if (stamp !== seen) {
    setSeen(stamp);
    setTitle(note?.title || "");
    setBody(note?.body || "");
  }
  useEffect(() => {
    if (autoFocus) bodyRef.current?.focus();
  }, [autoFocus]);
  useEffect(() => {
    const el = bodyRef.current;
    if (!el) return;
    el.style.height = "auto";
    el.style.height = `${el.scrollHeight}px`;
  }, [body]);

  const dirty = title !== (note?.title || "") || body !== (note?.body || "");

  function commit(event: FocusEvent) {
    if (rowRef.current && event.relatedTarget instanceof Node && rowRef.current.contains(event.relatedTarget)) return;
    if (!note && !title.trim() && !body.trim()) {
      onCancelBlank?.();
      return;
    }
    if (!dirty || state === "saving") return;
    if (!title.trim() && !body.trim()) return;
    setState("saving");
    void onSave(title.trim(), body).then(() => setState("")).catch(() => setState("failed"));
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

export function ChapterNotes({ chapter, chapters, notes, links, addToken, focusNoteId, onSave, onDelete, onJump }: ChapterNotesProps) {
  const [all, setAll] = useState(!chapter);
  const [blank, setBlank] = useState(false);
  const [filter, setFilter] = useState("");
  const [seenToken, setSeenToken] = useState(addToken);
  const chapterId = chapter?.id ?? 0;
  const [seenChapter, setSeenChapter] = useState(chapterId);
  if (addToken !== seenToken) {
    setSeenToken(addToken);
    if (addToken) {
      setAll(false);
      setBlank(true);
    }
  }
  if (chapterId !== seenChapter) {
    setSeenChapter(chapterId);
    setBlank(false);
    setFilter("");
    setAll(!chapterId);
  }

  const mine = useMemo(() => {
    if (!chapter) return [];
    const ids = chapterNoteIds(links, chapter.id);
    return notes.filter((row) => ids.has(row.id)).sort((a, b) => (b.updated_at || "").localeCompare(a.updated_at || ""));
  }, [notes, links, chapter]);

  const list = all ? notes.slice().sort((a, b) => (b.updated_at || "").localeCompare(a.updated_at || "")) : mine;
  const needle = filter.trim().toLowerCase();
  const shown = needle ? list.filter((row) => `${row.title} ${row.body}`.toLowerCase().includes(needle)) : list;

  if (focusNoteId && chapter && !all && !mine.some((row) => row.id === focusNoteId)) setAll(true);

  useEffect(() => {
    if (!focusNoteId) return;
    window.setTimeout(() => {
      document.getElementById(`hw-sm-note-${focusNoteId}`)?.scrollIntoView({ block: "nearest" });
    }, 60);
  }, [focusNoteId, chapter, mine]);

  return (
    <div className="hw-sm-chapter-notes">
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
      {list.length > FILTER_AFTER ? (
        <label className="field">
          <span>Find</span>
          <input type="search" value={filter} aria-label="Find a note" onChange={(event) => setFilter(event.target.value)} />
        </label>
      ) : null}
      {all ? (
        list.length === 0 ? <p className="empty-note">No notes in this story yet.</p> : (
          <ul className="hw-sm-notes-all">
            {shown.map((row) => {
              const home = noteChapterId(links, row.id);
              const homeChapter = chapters.find((item) => item.id === home);
              return (
                <li key={row.id} id={`hw-sm-note-${row.id}`} className={row.id === focusNoteId ? "is-focus" : ""}>
                  <button
                    type="button"
                    onClick={() => {
                      if (!home) return;
                      setAll(false);
                      onJump(home, row.id);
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
        <p className="empty-note">Open a chapter to keep notes on it.</p>
      ) : (
        <>
          {mine.length === 0 && !blank ? (
            <p className="empty-note">No notes on this chapter.</p>
          ) : null}
          <ul className="hw-sm-notes" aria-label={`Notes on ${chapter.title || "Untitled chapter"}`}>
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
          {!blank ? (
            <button type="button" className="hw-sm-textbtn" onClick={() => setBlank(true)}>Add note</button>
          ) : null}
        </>
      )}
    </div>
  );
}
