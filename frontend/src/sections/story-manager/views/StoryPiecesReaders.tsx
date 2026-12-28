import { useState } from "react";
import { flattenChapters, noteChapterId, relativeTime } from "../format";
import { useDesk } from "../deskContext";
import type { NoteRow } from "../types";
import NoteBody, { type NoteFormat } from "./NoteBody";
import { chapterPiece, type Piece } from "./storyPiecesData";

const noteFormatting: NoteFormat[] = ["B", "I", "H2", "List", "Quote"];

export function FolderGlyph({ custom }: { custom?: boolean }) {
  return (
    <svg
      className={`hw-sm-folder-icon${custom ? " is-custom" : ""}`}
      viewBox="0 0 24 24"
      width="22"
      height="22"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <path d="M3 6.5A1.5 1.5 0 0 1 4.5 5h4.3a1.5 1.5 0 0 1 1.15.54l1.1 1.32a1.5 1.5 0 0 0 1.15.54h7.3A1.5 1.5 0 0 1 21 8.9v8.6a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Z" />
    </svg>
  );
}


export function PieceReader({
  piece,
  chapterHtml,
  chapterReady,
}: {
  piece: Piece | null;
  chapterHtml: string;
  chapterReady: boolean;
}) {
  const desk = useDesk();
  if (!piece) return null;
  if (piece.kind === "chapter") {
    const row = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === piece.id);
    return (
      <article className="hw-sm-pieces-read">
        <header className="hw-sm-chapter-sheet-head">
          <div className="hw-sm-chapter-sheet-copy">
            <h2>{row?.title || piece.title}</h2>
            <p className="hw-sm-pieces-meta">{row ? chapterPiece(row).blurb : piece.blurb}</p>
          </div>
          <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => desk.goMode("write")}>Edit Chapter</button>
        </header>
        <label className="hw-sm-field">
          <span>Summary</span>
          <textarea
            key={`${piece.id}:${row?.summary || ""}`}
            defaultValue={row?.summary || ""}
            aria-label="Chapter summary"
            onBlur={(event) => {
              if (!row || event.target.value === (row.summary || "")) return;
              void desk.saveChapterMeta(piece.id, event.target.value).catch(desk.fail);
            }}
          />
        </label>
        {chapterReady ? (
          <div className="hw-sm-page-preview">
            <article className="hw-sm-preview" dangerouslySetInnerHTML={{ __html: chapterHtml || "<p>This chapter is empty.</p>" }} />
          </div>
        ) : <p className="hw-sm-pieces-empty">Opening the chapter…</p>}
      </article>
    );
  }
  return null;
}

export function NoteReader({ note, pinned, onPin }: { note: NoteRow; pinned: boolean; onPin: () => void }) {
  const desk = useDesk();
  const [draft, setDraft] = useState(note);
  const [busy, setBusy] = useState(false);
  const [command, setCommand] = useState<{ format: NoteFormat }>();
  const attached = flattenChapters(desk.payload.tree).find((chapter) => chapter.id === noteChapterId(desk.payload.links, note.id));
  async function save() {
    setBusy(true);
    try {
      const saved = await desk.saveChapterNote(draft);
      if (!saved) throw new Error("The saved note could not be loaded.");
      setDraft(saved);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }
  return (
    <form className="hw-sm-pieces-read hw-sm-note-studio" onSubmit={(event) => { event.preventDefault(); void save(); }}>
      <div className="hw-sm-pieces-line hw-sm-note-bar">
        <div className="hw-sm-pieces-segments" role="group" aria-label="Note formatting">
          {noteFormatting.map((format) => (
            <button key={format} type="button" disabled={busy} aria-label={format === "B" ? "Bold" : format === "I" ? "Italic" : format === "H2" ? "Heading" : format}
              onMouseDown={(event) => event.preventDefault()} onClick={() => setCommand({ format })}>{format}</button>
          ))}
        </div>
        <div className="hw-sm-pieces-actions">
          <button type="button" className="hw-sm-btn" aria-pressed={pinned} onClick={onPin}>{pinned ? "Unpin" : "Pin"}</button>
          <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => desk.deleteNote(note)}>Delete</button>
          <button className="hw-sm-btn" disabled={busy || (draft.title === note.title && draft.body === note.body)}>{busy ? "Saving…" : "Save"}</button>
        </div>
      </div>
      <input className="hw-sm-pieces-title" aria-label="Note title" placeholder="Untitled note" readOnly={busy} value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
      <div className="hw-sm-pieces-meta">
        {attached && <span>{attached.title || "Untitled chapter"} · </span>}
        {note.updated_at && <span>Edited {relativeTime(note.updated_at)}</span>}
      </div>
      <div inert={busy}><NoteBody body={draft.body} command={command} onChange={(body) => setDraft((current) => ({ ...current, body }))} /></div>
    </form>
  );
}


