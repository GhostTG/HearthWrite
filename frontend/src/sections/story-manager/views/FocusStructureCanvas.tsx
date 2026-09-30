import { useMemo, useState, type FormEvent } from "react";
import { chapterStatusLabel } from "../format";
import type { ArcNode, ChapterRow, StoryTree, VolumeNode } from "../types";
import type { StructureDraft } from "./ChaptersView";

type FocusStructureCanvasProps = {
  tree: StoryTree;
  chapters: ChapterRow[];
  creatingChapterActive?: boolean;
  onWrite: (id: number) => void;
  onNewChapter: () => void;
  onReorderChapter: (id: number, direction: -1 | 1) => void;
  onSaveVolume: (draft: StructureDraft) => void;
  onSaveArc: (draft: StructureDraft) => void;
  onMoveChapter: (row: ChapterRow, volumeId: number, arcId: number) => void;
};

type DraftState = StructureDraft | null;

export function FocusStructureCanvas({
  tree,
  chapters,
  creatingChapterActive = false,
  onWrite,
  onNewChapter,
  onReorderChapter,
  onSaveVolume,
  onSaveArc,
  onMoveChapter,
}: FocusStructureCanvasProps) {
  const [draft, setDraft] = useState<DraftState>(null);
  const volumes = tree.volumes || [];
  const ungrouped = tree.ungrouped || [];
  const hasStructure = volumes.length > 0 || chapters.length > 0;

  const numbers = useMemo(() => {
    return new Map(chapters.map((row, index) => [row.id, index + 1]));
  }, [chapters]);

  function startVolume() {
    setDraft({
      kind: "volume",
      id: 0,
      volumeId: 0,
      title: "",
      number: volumes.length + 1,
      description: "",
    });
  }

  function startArc(volume: VolumeNode) {
    setDraft({
      kind: "arc",
      id: 0,
      volumeId: volume.id,
      title: "",
      number: (volume.arcs || []).length + 1,
      description: "",
    });
  }

  function renameVolume(volume: VolumeNode) {
    setDraft({
      kind: "volume",
      id: volume.id,
      volumeId: 0,
      title: volume.title || "",
      number: volume.number || 1,
      description: volume.description || "",
    });
  }

  function renameArc(arc: ArcNode) {
    setDraft({
      kind: "arc",
      id: arc.id,
      volumeId: arc.volume_id,
      title: arc.title || "",
      number: arc.number || 1,
      description: arc.description || "",
    });
  }

  function submitDraft(event: FormEvent) {
    event.preventDefault();
    if (!draft || !draft.title.trim()) return;
    const next = { ...draft, title: draft.title.trim() };
    if (next.kind === "volume") onSaveVolume(next);
    else onSaveArc(next);
    setDraft(null);
  }

  function renderChapter(row: ChapterRow, volumeId: number, arcId: number) {
    const n = numbers.get(row.id);
    return (
      <li key={row.id} className="hw-sm-canvas-chapter">
        <div className="hw-sm-canvas-chapter__main">
          <span className="hw-sm-canvas-chapter__num" aria-hidden="true">{n != null ? n : "·"}</span>
          <div className="hw-sm-canvas-chapter__copy">
            <strong>{row.title || "Untitled chapter"}</strong>
            <span className={`hw-sm-status is-${row.status || "draft"}`}>{chapterStatusLabel(row.status)}</span>
          </div>
        </div>
        <div className="hw-sm-canvas-chapter__actions">
          <button type="button" className="hw-sm-btn hw-sm-btn--ember" onClick={() => onWrite(row.id)}>
            Write
          </button>
          <button
            type="button"
            className="hw-sm-btn"
            aria-label={`Move ${row.title || "chapter"} up`}
            onClick={() => onReorderChapter(row.id, -1)}
          >
            ↑
          </button>
          <button
            type="button"
            className="hw-sm-btn"
            aria-label={`Move ${row.title || "chapter"} down`}
            onClick={() => onReorderChapter(row.id, 1)}
          >
            ↓
          </button>
          {volumes.length > 0 ? (
            <label className="hw-sm-canvas-move">
              <span className="hw-sm-sr">Place in structure</span>
              <select
                value={`${volumeId}:${arcId}`}
                aria-label={`Move ${row.title || "chapter"} into volume or arc`}
                onChange={(event) => {
                  const [nextVolume, nextArc] = event.target.value.split(":").map((part) => Number(part) || 0);
                  if (nextVolume === volumeId && nextArc === arcId) return;
                  onMoveChapter(row, nextVolume, nextArc);
                }}
              >
                <option value="0:0">Ungrouped</option>
                {volumes.map((volume) => (
                  <optgroup key={volume.id} label={volume.title || "Volume"}>
                    <option value={`${volume.id}:0`}>{volume.title || "Volume"} (loose)</option>
                    {(volume.arcs || []).map((arc) => (
                      <option key={arc.id} value={`${volume.id}:${arc.id}`}>
                        {arc.title || "Arc"}
                      </option>
                    ))}
                  </optgroup>
                ))}
              </select>
            </label>
          ) : null}
        </div>
      </li>
    );
  }

  return (
    <section className="hw-sm-canvas" aria-label="Storyline planning canvas">
      <header className="hw-sm-canvas__head">
        <div>
          <p className="hw-sm-canvas__eyebrow">Storyline</p>
          <h2>Structure your story</h2>
          <p className="hw-sm-meta">
            Build volumes → arcs → chapters here. Open a chapter to write. This canvas uses the full workspace — not a cramped admin table.
          </p>
        </div>
        <div className="hw-sm-canvas__cta">
          <button type="button" className="hw-sm-btn" onClick={startVolume}>
            Add volume
          </button>
          <button type="button" className={`hw-sm-btn${creatingChapterActive ? " is-active" : ""}`} onClick={onNewChapter}>
            Add chapter
          </button>
        </div>
      </header>

      {draft ? (
        <form className="hw-sm-canvas-draft" onSubmit={submitDraft}>
          <label className="hw-sm-field">
            <span>
              {draft.id
                ? draft.kind === "volume"
                  ? "Rename volume"
                  : "Rename arc"
                : draft.kind === "volume"
                  ? "New volume title"
                  : "New arc title"}
            </span>
            <input
              value={draft.title}
              onChange={(event) => setDraft({ ...draft, title: event.target.value })}
              placeholder={draft.kind === "volume" ? "Volume 1" : "Arc title"}
              required
              autoFocus
            />
          </label>
          <div className="hw-sm-inline">
            <button type="submit" className="hw-sm-btn hw-sm-btn--primary">
              Save
            </button>
            <button type="button" className="hw-sm-btn" onClick={() => setDraft(null)}>
              Cancel
            </button>
          </div>
        </form>
      ) : null}

      {!hasStructure ? (
        <div className="hw-sm-canvas-empty">
          <div className="hw-sm-canvas-empty__card">
            <h3>Start your storyline here</h3>
            <p>
              Add a volume when you want books or parts. Skip volumes and jump straight to a chapter if you prefer a flat manuscript.
              Either path is first-class — pick one and keep writing.
            </p>
            <div className="hw-sm-canvas-empty__actions">
              <button type="button" className="hw-sm-btn hw-sm-btn--ember" onClick={startVolume}>
                Add volume
              </button>
              <button type="button" className={`hw-sm-btn${creatingChapterActive ? " is-active" : ""}`} onClick={onNewChapter}>
                Add chapter
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {hasStructure ? (
        <div className="hw-sm-canvas-board">
          {volumes.map((volume) => (
            <article key={volume.id} className="hw-sm-canvas-volume">
              <header className="hw-sm-canvas-volume__head">
                <div>
                  <p className="hw-sm-canvas__eyebrow">Volume</p>
                  <h3>{volume.title || "Untitled volume"}</h3>
                </div>
                <div className="hw-sm-inline">
                  <button type="button" className="hw-sm-btn" onClick={() => renameVolume(volume)}>
                    Rename
                  </button>
                  <button type="button" className="hw-sm-btn" onClick={() => startArc(volume)}>
                    Add arc
                  </button>
                  <button type="button" className={`hw-sm-btn${creatingChapterActive ? " is-active" : ""}`} onClick={onNewChapter}>
                    Add chapter
                  </button>
                </div>
              </header>

              {(volume.arcs || []).map((arc) => (
                <div key={arc.id} className="hw-sm-canvas-arc">
                  <header className="hw-sm-canvas-arc__head">
                    <div>
                      <p className="hw-sm-canvas__eyebrow">Arc</p>
                      <h4>{arc.title || "Untitled arc"}</h4>
                    </div>
                    <button type="button" className="hw-sm-btn" onClick={() => renameArc(arc)}>
                      Rename
                    </button>
                  </header>
                  {(arc.chapters || []).length ? (
                    <ul className="hw-sm-canvas-chapters">{(arc.chapters || []).map((row) => renderChapter(row, volume.id, arc.id))}</ul>
                  ) : (
                    <p className="hw-sm-canvas-hint">No chapters in this arc yet. Add a chapter, then place it here from the chapter row.</p>
                  )}
                </div>
              ))}

              {(volume.volume_only || []).length ? (
                <div className="hw-sm-canvas-loose">
                  <p className="hw-sm-canvas__eyebrow">In this volume</p>
                  <ul className="hw-sm-canvas-chapters">
                    {(volume.volume_only || []).map((row) => renderChapter(row, volume.id, 0))}
                  </ul>
                </div>
              ) : null}

              {!(volume.arcs || []).length && !(volume.volume_only || []).length ? (
                <p className="hw-sm-canvas-hint">Empty volume. Add an arc to group chapters, or add a chapter and place it here.</p>
              ) : null}
            </article>
          ))}

          {ungrouped.length || (!volumes.length && chapters.length) ? (
            <article className="hw-sm-canvas-volume hw-sm-canvas-volume--flat">
              <header className="hw-sm-canvas-volume__head">
                <div>
                  <p className="hw-sm-canvas__eyebrow">{volumes.length ? "Ungrouped" : "Manuscript"}</p>
                  <h3>{volumes.length ? "Chapters outside volumes" : "Chapters"}</h3>
                </div>
                <button type="button" className={`hw-sm-btn${creatingChapterActive ? " is-active" : ""}`} onClick={onNewChapter}>
                  Add chapter
                </button>
              </header>
              <ul className="hw-sm-canvas-chapters">
                {(ungrouped.length ? ungrouped : chapters).map((row) => renderChapter(row, 0, 0))}
              </ul>
            </article>
          ) : null}
        </div>
      ) : null}
    </section>
  );
}
