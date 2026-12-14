import { useEffect, useMemo, useState } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";
import { kindLabel, noteTitle } from "../format";
import type { ChapterRow, EntityRow, NoteRow } from "../types";
import { FeatureTag } from "../views/FeatureTag";

type SplitReferencePaneProps = {
  boot: StoryManagerBoot;
  currentChapterId: number;
  chapters: ChapterRow[];
  entities: EntityRow[];
  notes: NoteRow[];
  onOpenDossier: (kind: string, id: number) => void;
  onClose: () => void;
};

const HIDDEN_TYPES = new Set(["timeline_event", "map", "map_marker", "outline_stage", "outline_item"]);
const TRAIT_KEYS: [string, string][] = [
  ["role", "Role"],
  ["age", "Age"],
  ["pronouns", "Pronouns"],
  ["appearance", "Appearance"],
  ["motivation", "Motivation"],
  ["flaw", "Flaw"],
];

export function SplitReferencePane({
  boot,
  currentChapterId,
  chapters,
  entities,
  notes,
  onOpenDossier,
  onClose,
}: SplitReferencePaneProps) {
  const indexEntries = useMemo(
    () => entities.filter((row) => row.attrs?.kind !== "axis_scale" && !HIDDEN_TYPES.has(row.entity_type)),
    [entities],
  );
  const otherChapters = useMemo(
    () => chapters.filter((row) => row.id !== currentChapterId),
    [chapters, currentChapterId],
  );

  const defaultKey = useMemo(() => {
    if (indexEntries[0]) return `entity:${indexEntries[0].id}`;
    if (notes[0]) return `note:${notes[0].id}`;
    if (otherChapters[0]) return `chapter:${otherChapters[0].id}`;
    return "";
  }, [indexEntries, notes, otherChapters]);

  const [selected, setSelected] = useState(defaultKey);
  const [chapterBody, setChapterBody] = useState<{ id: number; html: string } | null>(null);

  const activeKey = selected || defaultKey;
  const [kind, rawId] = activeKey.split(":");
  const targetId = Number(rawId || 0);

  const activeEntity = kind === "entity" ? indexEntries.find((row) => row.id === targetId) || null : null;
  const activeNote = kind === "note" ? notes.find((row) => row.id === targetId) || null : null;
  const activeChapter = kind === "chapter" ? otherChapters.find((row) => row.id === targetId) || null : null;

  const loading = Boolean(activeChapter && chapterBody?.id !== activeChapter.id);

  useEffect(() => {
    if (!activeChapter) return;
    let cancelled = false;
    void postManager(boot, "hw_ad_chapter_get", { chapter_id: String(activeChapter.id) }, "chapters")
      .then((data) => {
        if (!cancelled) setChapterBody({ id: activeChapter.id, html: String(data.content || "") });
      })
      .catch(() => {
        if (!cancelled) setChapterBody({ id: activeChapter.id, html: "" });
      });
    return () => { cancelled = true; };
  }, [boot, activeChapter]);

  return (
    <aside className="hw-sm-ref-pane" aria-label="Reference">
      <div className="hw-sm-ref-head">
        <select aria-label="Reference item" value={activeKey} onChange={(event) => setSelected(event.target.value)}>
          {indexEntries.length > 0 && (
            <optgroup label="Index">
              {indexEntries.map((row) => (
                <option key={row.id} value={`entity:${row.id}`}>
                  {row.name || "Untitled"} · {row.entity_type === "location" ? "Place" : kindLabel(row.entity_type)}
                </option>
              ))}
            </optgroup>
          )}
          {notes.length > 0 && (
            <optgroup label="Notes">
              {notes.map((row) => (
                <option key={row.id} value={`note:${row.id}`}>{noteTitle(row)}</option>
              ))}
            </optgroup>
          )}
          {otherChapters.length > 0 && (
            <optgroup label="Chapters">
              {otherChapters.map((row) => (
                <option key={row.id} value={`chapter:${row.id}`}>{row.title || "Untitled chapter"}</option>
              ))}
            </optgroup>
          )}
        </select>
        {activeEntity && (
          <button type="button" className="hw-sm-btn" onClick={() => onOpenDossier(activeEntity.entity_type, activeEntity.id)}>
            Dossier
          </button>
        )}
        <button type="button" className="hw-sm-btn" aria-label="Close reference" onClick={onClose}>Close</button>
      </div>
      <div className="hw-sm-ref-body">
        {activeEntity ? (
          <>
            <div className="hw-sm-pieces-line">
              <h3>{activeEntity.name || "Untitled"}</h3>
              <FeatureTag attrs={activeEntity.attrs} />
            </div>
            {activeEntity.summary ? <p className="hw-sm-ref-summary">{activeEntity.summary}</p> : null}
            {activeEntity.entity_type === "character" && (
              <dl className="hw-sm-ref-traits">
                {TRAIT_KEYS.filter(([key]) => activeEntity.attrs[key]).map(([key, label]) => (
                  <div key={key} style={{ display: "contents" }}>
                    <dt>{label}</dt>
                    <dd>{activeEntity.attrs[key]}</dd>
                  </div>
                ))}
              </dl>
            )}
            {activeEntity.body ? <div className="hw-sm-ref-prose"><p>{activeEntity.body}</p></div> : null}
          </>
        ) : activeNote ? (
          <>
            <h3>{noteTitle(activeNote)}</h3>
            <div className="hw-sm-ref-prose" dangerouslySetInnerHTML={{ __html: activeNote.body || "" }} />
          </>
        ) : activeChapter ? (
          <>
            <h3>{activeChapter.title || "Untitled chapter"}</h3>
            {activeChapter.summary ? <p className="hw-sm-ref-summary">{activeChapter.summary}</p> : null}
            {loading ? (
              <p className="hw-sm-meta" role="status">Loading chapter…</p>
            ) : (
              <div
                className="hw-sm-ref-prose"
                dangerouslySetInnerHTML={{ __html: chapterBody?.id === activeChapter.id ? chapterBody.html : "" }}
              />
            )}
          </>
        ) : (
          <p className="hw-sm-meta">No reference entries yet.</p>
        )}
      </div>
    </aside>
  );
}
