import { lazy, Suspense, useState, type ReactNode } from "react";
import { storyStatusLabel } from "../format";
import { StructureTree, type MoveTarget } from "../StructureTree";
import type { ChapterRow, StoryProgress, PublishStrip, StoryTree } from "../types";
import type { Slot } from "../treeOps";

const LazyBacklogRunwayCard = lazy(() =>
  import("./BacklogRunwayCard").then((m) => ({ default: m.BacklogRunwayCard })),
);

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
  tree: StoryTree;
  continueChapter: ChapterRow | null;
  lastChapterId: number | null;
  release?: { every_days: number; time: string };
  onOpenChapter: (id: number) => void;
  onOpenEditor?: (id: number) => void;
  onAddChapter: (title: string, slot: Slot | null) => Promise<void>;
  onAddVolume: (title: string) => Promise<void>;
  onAddArc: (volumeId: number, title: string) => Promise<void>;
  onMode: (mode: "outline") => void;
  onMove: (id: number, target: MoveTarget) => void;
  onCadence: (everyDays: number, time: string) => void;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  onPieces?: () => void;
  onDetails?: () => void;
  onImport: () => void;
  onExport?: () => void;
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

function ImportIcon() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M8 2.5v7.5" />
      <path d="M5.25 7.25 8 10l2.75-2.75" />
      <path d="M2.5 10.5v2a1 1 0 0 0 1 1h9a1 1 0 0 0 1-1v-2" />
    </svg>
  );
}

function ExportHealthIcon() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M8 10V2.5" />
      <path d="M5.25 5.25 8 2.5l2.75 2.75" />
      <path d="M2.5 10.5v2a1 1 0 0 0 1 1h9a1 1 0 0 0 1-1v-2" />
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
  tree,
  continueChapter,
  lastChapterId,
  release,
  onOpenChapter,
  onOpenEditor,
  onAddChapter,
  onAddVolume,
  onAddArc,
  onMode,
  onMove,
  onCadence,
  onSchedule,
  onClearSchedule,
  onImport,
  onExport,
  notice = "",
  search,
}: OverviewProps) {
  const continueRow =
    (lastChapterId ? chapters.find((row) => row.id === lastChapterId) : null) ||
    continueChapter ||
    chapters[0] ||
    null;
  const [everyDays, setEveryDays] = useState(release?.every_days ? String(release.every_days) : "");
  const [releaseTime, setReleaseTime] = useState(release?.time || "");
  const [editId, setEditId] = useState<number | null>(null);

  const pills = [
    ...genres.filter(Boolean),
    storyStatusLabel(storyStatus),
    formatLabel,
  ].filter(Boolean);
  const showStats = progress.published > 0 || progress.words > 0 || progress.total_chapters > 0;
  const blockers = (strip.blockers || []).filter(Boolean);
  const warnings = (strip.warnings || []).filter(Boolean);
  const showBlockers = blockers.length > 0 || warnings.length > 0;
  const backlogChapters = chapters.filter((row) => row.status !== "publish");
  const draftedChapters = chapters.length > 0
    ? backlogChapters.length
    : Math.max(0, (progress.draft || 0) + (progress.scheduled || 0));
  const draftedWords = backlogChapters.reduce((sum, row) => sum + Math.max(0, row.word_count || 0), 0);
  const countedChapters = chapters.filter((row) => (row.word_count || 0) > 0);
  const avgChapterWords = countedChapters.length > 0
    ? Math.round(countedChapters.reduce((sum, row) => sum + (row.word_count || 0), 0) / countedChapters.length)
    : progress.total_chapters > 0 && progress.words > 0
      ? Math.round(progress.words / progress.total_chapters)
      : undefined;
  const initialChaptersPerWeek = release?.every_days && release.every_days > 0
    ? Math.min(7, Math.max(1, Math.round(7 / release.every_days)))
    : 3;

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
              className="cbtn pri"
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
              <button type="button" className="hw-sm-textbtn" onClick={() => onMode("outline")}>Open Outline</button>
            </div>
          ) : null}
          <StructureTree
            tree={tree}
            variant="binder"
            showRelease
            currentId={continueRow?.id ?? null}
            onOpen={onOpenChapter}
            onMove={onMove}
            onAddChapter={onAddChapter}
            onAddVolume={onAddVolume}
            onAddArc={onAddArc}
            scheduleEditId={editId}
            onEditSchedule={(id) => setEditId((current) => (current === id ? null : id))}
            onSchedule={(id, when) => { onSchedule(id, when); setEditId(null); }}
            onClearSchedule={(id) => { onClearSchedule(id); setEditId(null); }}
          />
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
                <div className="hw-sm-home-cadence-row">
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
                  <span>days</span>
                </div>
                <div className="hw-sm-home-cadence-row hw-sm-home-cadence-row--time">
                  <span>at</span>
                  <input
                    type="time"
                    value={releaseTime}
                    aria-label="Release time"
                    onChange={(event) => setReleaseTime(event.target.value)}
                  />
                </div>
                <button type="submit" className="cbtn hw-sm-home-apply">Apply to unpublished</button>
              </form>
              {notice ? <p className="hw-sm-home-note" role="status">{notice}</p> : null}
            </section>
            <Suspense fallback={null}>
              <LazyBacklogRunwayCard
                draftedChapters={draftedChapters}
                draftedWords={draftedWords}
                avgChapterWords={avgChapterWords}
                initialChaptersPerWeek={initialChaptersPerWeek}
              />
            </Suspense>
            <section className="hw-sm-home-actions" aria-label="Story actions">
              <h2>Story actions</h2>
              <div className="hw-sm-home-links">
                <button type="button" className="cbtn hw-sm-home-action-btn" onClick={onImport}>
                  <ImportIcon />
                  <span>Import</span>
                </button>
                {onExport ? (
                  <button type="button" className="cbtn hw-sm-home-action-btn" onClick={onExport}>
                    <ExportHealthIcon />
                    <span>Export &amp; health</span>
                  </button>
                ) : null}
              </div>
            </section>
            {showBlockers ? (
              <section className="hw-sm-home-check" aria-label="Publish blockers">
                <h2>Publish blockers</h2>
                <ul className="hw-sm-home-alerts">
                  {blockers.map((line) => (
                    <li key={line} className="is-blocker">{line}</li>
                  ))}
                  {warnings.map((line) => (
                    <li key={line} className="is-warning">{line}</li>
                  ))}
                </ul>
              </section>
            ) : null}
        </div>
      </div>
    </div>
  );
}
