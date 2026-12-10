import { useState, type FormEvent, type ReactNode } from "react";
import { storyStatusLabel } from "../format";
import { StructureTree, type MoveTarget } from "../StructureTree";
import type { ChapterRow, StoryProgress, PublishStrip } from "../types";
import type { Slot } from "../treeOps";

type OverviewProps = {
  storyTitle: string;
  author: string;
  coverUrl: string;
  synopsis: string;
  genres: string[];
  storyStatus: string;
  formatLabel: string;
  progress: StoryProgress;
  strip: PublishStrip;
  chapters: ChapterRow[];
  continueChapter: ChapterRow | null;
  lastChapterId: number | null;
  release?: { every_days: number; time: string };
  onOpenChapter: (id: number) => void;
  onOpenEditor?: (id: number) => void;
  onAddChapter: (title: string, slot: Slot | null) => Promise<void>;
  onMode: (mode: "outline") => void;
  onMove: (id: number, target: MoveTarget) => void;
  onCadence: (everyDays: number, time: string) => void;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  onPieces: () => void;
  onDetails: () => void;
  onImport: () => void;
  notice?: string;
  search: ReactNode;
};

function ExpandIcon() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
      <path d="M3 6V3h3M10 3h3v3M13 10v3h-3M6 13H3v-3" />
      <path d="M6 6h4v4H6z" />
    </svg>
  );
}

export function Overview({
  storyTitle,
  author,
  coverUrl,
  synopsis,
  genres,
  storyStatus,
  formatLabel,
  progress,
  strip,
  chapters,
  continueChapter,
  lastChapterId,
  release,
  onOpenChapter,
  onOpenEditor,
  onAddChapter,
  onMode,
  onMove,
  onCadence,
  onSchedule,
  onClearSchedule,
  onPieces,
  onDetails,
  onImport,
  notice = "",
  search,
}: OverviewProps) {
  const continueRow =
    (lastChapterId ? chapters.find((row) => row.id === lastChapterId) : null) ||
    continueChapter ||
    chapters[0] ||
    null;
  const [open, setOpen] = useState(false);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  const [everyDays, setEveryDays] = useState(release?.every_days ? String(release.every_days) : "");
  const [releaseTime, setReleaseTime] = useState(release?.time || "");
  const [editId, setEditId] = useState<number | null>(null);

  function submitAdd(event: FormEvent) {
    event.preventDefault();
    const title = value.trim();
    if (!title || busy) return;
    setBusy(true);
    void onAddChapter(title, null).finally(() => {
      setBusy(false);
      setOpen(false);
      setValue("");
    });
  }

  const pills = [
    ...genres.filter(Boolean),
    storyStatusLabel(storyStatus),
    formatLabel,
  ].filter(Boolean);
  const showStats = progress.published > 0 || progress.words > 0 || progress.total_chapters > 0;
  const checks = (strip.items || []).filter((item) => item.label);
  const checklistLabels = new Set(checks.map((item) => item.label));
  const blockers = (strip.blockers || []).filter((line) => line && !checklistLabels.has(line));
  const warnings = (strip.warnings || []).filter((line) => line && !checklistLabels.has(line));
  const showChecklist = checks.length > 0 || blockers.length > 0 || warnings.length > 0;

  return (
    <div className="hw-sm-home">
      <section className="hw-sm-home-identity" aria-label={storyTitle || "Story"}>
        <div className={`hw-sm-home-cover${coverUrl ? "" : " is-empty"}`}>
          <span className="hw-sm-home-glow" aria-hidden="true" />
          {coverUrl ? <img src={coverUrl} alt="" /> : null}
        </div>
        <div className="hw-sm-home-id-head">
          <h2>{storyTitle || "Untitled story"}</h2>
          {author ? <p className="hw-sm-home-by">{author}</p> : null}
          {pills.length ? (
            <div className="hw-sm-home-pills">
              {pills.map((label) => (
                <span className="pill" key={label}>{label}</span>
              ))}
            </div>
          ) : null}
        </div>
        {synopsis ? <p className="hw-sm-home-synopsis">{synopsis}</p> : null}
        {showStats ? (
          <p className="hw-sm-home-stats" aria-label="Progress">
            <b>{progress.published}</b> published
            <span aria-hidden="true"> · </span>
            <b>{progress.words.toLocaleString()}</b> {progress.words === 1 ? "word" : "words"}
            <span aria-hidden="true"> · </span>
            <b>{progress.total_chapters}</b> {progress.total_chapters === 1 ? "chapter" : "chapters"}
          </p>
        ) : null}
        <div className="hw-sm-home-id-actions">
          {continueRow ? (
            <button
              type="button"
              className="btn pri"
              data-open-editor=""
              onClick={() => (onOpenEditor ? onOpenEditor(continueRow.id) : onOpenChapter(continueRow.id))}
            >
              <ExpandIcon />
              Open in editor
            </button>
          ) : null}
        </div>
      </section>

      <div className="hw-sm-home-lower">
        <section className="hw-sm-home-chapters" aria-label="Chapters">
          <div className="hw-sm-home-ch-head">
            <h2>Chapters</h2>
            <div className="hw-sm-home-search">{search}</div>
          </div>
          {!chapters.length ? (
            <div className="hw-sm-desk-empty">
              <p>This story has no chapters yet.</p>
              {open ? (
                <form className="hw-sm-tree-addform" onSubmit={submitAdd}>
                  <input autoFocus value={value} placeholder="Chapter title" aria-label="Chapter title" onChange={(event) => setValue(event.target.value)} />
                  <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !value.trim()}>Add chapter</button>
                </form>
              ) : (
                <div className="hw-sm-home-actions">
                  <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setOpen(true)}>Add chapter</button>
                  <button type="button" className="hw-sm-textbtn" onClick={() => onMode("outline")}>Open Outline</button>
                </div>
              )}
            </div>
          ) : (
            <StructureTree
              tree={{ volumes: [], ungrouped: chapters }}
              variant="binder"
              showRelease
              currentId={continueRow?.id ?? null}
              onOpen={onOpenChapter}
              onMove={onMove}
              onAddChapter={(title) => onAddChapter(title, null)}
              scheduleEditId={editId}
              onEditSchedule={(id) => setEditId((current) => (current === id ? null : id))}
              onSchedule={(id, when) => { onSchedule(id, when); setEditId(null); }}
              onClearSchedule={(id) => { onClearSchedule(id); setEditId(null); }}
            />
          )}
        </section>
        <div className="hw-sm-home-tools">
            <section className="hw-sm-home-rhythm" aria-label="Release rhythm">
              <h2>Release rhythm</h2>
              <form
                className="hw-sm-home-cadence"
                onSubmit={(event) => {
                  event.preventDefault();
                  const days = Number(everyDays);
                  if (!Number.isFinite(days) || days < 1) return;
                  onCadence(days, releaseTime || "09:00");
                }}
              >
                <span>Every</span>
                <input
                  id="hw-sm-release-days"
                  type="number"
                  min={1}
                  max={90}
                  value={everyDays}
                  aria-label="Days between releases"
                  onChange={(event) => setEveryDays(event.target.value)}
                />
                <span>days at</span>
                <input
                  type="time"
                  value={releaseTime}
                  aria-label="Release time"
                  onChange={(event) => setReleaseTime(event.target.value)}
                />
                <button type="submit" className="btn">Apply to unpublished</button>
              </form>
              <p className="hw-sm-home-note">Sets dates on unpublished chapters.</p>
              {notice ? <p className="hw-sm-home-note">{notice}</p> : null}
              <div className="hw-sm-home-links">
                <button type="button" className="hw-sm-textbtn" onClick={onPieces}>Notes and pieces</button>
                <button type="button" className="hw-sm-textbtn" onClick={onDetails}>Story details</button>
                <button type="button" className="hw-sm-textbtn" onClick={onImport}>Import</button>
              </div>
            </section>
            {showChecklist ? (
              <section className="hw-sm-home-check" aria-label="Publish checklist">
                <div className="hw-sm-home-check-head">
                  <h2>Publish checklist</h2>
                  {strip.checklist_total > 0 ? <b>{strip.checklist_done} of {strip.checklist_total}</b> : null}
                </div>
                {checks.length ? (
                  <ul>
                    {checks.map((item) => (
                      <li key={item.label} className={item.done ? "is-done" : ""}>
                        <i aria-hidden="true">{item.done ? "✓" : ""}</i>
                        {item.label}
                      </li>
                    ))}
                  </ul>
                ) : null}
                {blockers.map((line) => <p key={line} className="hw-sm-home-note">{line}</p>)}
                {warnings.map((line) => <p key={line} className="hw-sm-home-note">{line}</p>)}
              </section>
            ) : null}
        </div>
      </div>
    </div>
  );
}
