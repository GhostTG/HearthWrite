import { useRef, useState, type FormEvent, type PointerEvent as ReactPointerEvent, type ReactNode } from "react";
import { chapterReleaseLabel, chapterStatusLabel, storyStatusLabel } from "../format";
import type { ChapterRow, StoryProgress, PublishStrip } from "../types";
import type { MoveTarget } from "../StructureTree";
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
  const [dragId, setDragId] = useState<number | null>(null);
  const [insertAt, setInsertAt] = useState(0);
  const insertRef = useRef(0);
  const [editId, setEditId] = useState<number | null>(null);
  const [when, setWhen] = useState("");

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

  function startDrag(event: ReactPointerEvent<HTMLLIElement>, id: number) {
    if (event.button !== 0 || (event.target as HTMLElement).closest("input, form, .hw-sm-home-count, .hw-sm-home-schedule")) return;
    const list = event.currentTarget.parentElement;
    if (!list) return;
    const y0 = event.clientY;
    let mids: number[] | null = null;
    const move = (ev: PointerEvent) => {
      if (!mids) {
        if (Math.abs(ev.clientY - y0) < 5) return;
        mids = [...list.querySelectorAll<HTMLElement>("li[data-chapter]")].flatMap((row) => {
          if (Number(row.dataset.chapter) === id) return [];
          const rect = row.getBoundingClientRect();
          return [rect.top + rect.height / 2];
        });
        window.addEventListener("click", (click) => { click.preventDefault(); click.stopPropagation(); }, { capture: true, once: true });
      }
      let index = 0;
      for (const mid of mids) if (ev.clientY > mid) index += 1;
      insertRef.current = index;
      setDragId(id);
      setInsertAt(index);
    };
    const end = () => {
      window.removeEventListener("pointermove", move);
      window.removeEventListener("pointerup", end);
      window.removeEventListener("pointercancel", end);
      if (!mids) return;
      const from = chapters.findIndex((row) => row.id === id);
      const rest = chapters.filter((row) => row.id !== id);
      const index = Math.min(insertRef.current, rest.length);
      setDragId(null);
      if (index === from || !rest.length) return;
      onMove(id, index >= rest.length ? { afterId: rest[rest.length - 1].id } : { beforeId: rest[index].id });
    };
    window.addEventListener("pointermove", move);
    window.addEventListener("pointerup", end);
    window.addEventListener("pointercancel", end);
  }

  const shown = dragId == null ? chapters : chapters.flatMap((row) => row.id === dragId ? [] : [row]).toSpliced(Math.min(insertAt, chapters.length - 1), 0, chapters.find((row) => row.id === dragId)!);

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
            <ul className={`hw-sm-home-list${dragId ? " is-dragging" : ""}`}>
              {shown.map((row, index) => {
                const release = chapterReleaseLabel(row);
                const editing = editId === row.id;
                return (
                  <li
                    key={row.id}
                    data-chapter={row.id}
                    className={[
                      continueRow?.id === row.id ? "is-current" : "",
                      dragId === row.id ? "is-dragging" : "",
                    ].filter(Boolean).join(" ")}
                    onPointerDown={(event) => startDrag(event, row.id)}
                  >
                    <span className="hw-sm-home-grip" aria-hidden="true">⋮⋮</span>
                    <span className="hw-sm-home-no">{row.chapter_number || index + 1}</span>
                    <button type="button" className="hw-sm-home-title" onClick={() => onOpenChapter(row.id)}>
                      {row.title || "Untitled chapter"}
                    </button>
                    <span className="hw-sm-home-status">
                      <i className={row.status === "publish" ? "sdot" : "sdot draft"} />
                      {chapterStatusLabel(row.status)}
                    </span>
                    {row.status === "publish" ? (
                      <span className="hw-sm-home-count">{release}</span>
                    ) : (
                      <button
                        type="button"
                        className="hw-sm-home-count"
                        aria-expanded={editing}
                        onClick={() => {
                          setEditId(editing ? null : row.id);
                          setWhen(row.scheduled ? row.scheduled.slice(0, 16) : "");
                        }}
                      >
                        {release}
                      </button>
                    )}
                    {editing && row.status !== "publish" ? (
                      <form
                        className="hw-sm-home-schedule"
                        onSubmit={(event) => {
                          event.preventDefault();
                          if (!when) return;
                          onSchedule(row.id, when);
                          setEditId(null);
                        }}
                      >
                        <input type="datetime-local" aria-label="Release time" value={when} onChange={(event) => setWhen(event.target.value)} />
                        <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={!when}>Schedule</button>
                        {row.scheduled || row.status === "future" ? (
                          <button type="button" className="hw-sm-textbtn" onClick={() => { onClearSchedule(row.id); setEditId(null); }}>Clear</button>
                        ) : null}
                      </form>
                    ) : null}
                  </li>
                );
              })}
            </ul>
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
