import { useEffect, useRef, useState, type DragEvent, type FormEvent } from "react";
import { chapterStatusLabel, storyStatusLabel } from "../format";
import type { AttentionItem, ChapterRow, RecentItem, StoryBrief, StoryProgress, PublishStrip } from "../types";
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
  brief: StoryBrief;
  attention: AttentionItem[];
  recent: RecentItem[];
  chapters: ChapterRow[];
  continueChapter: ChapterRow | null;
  lastChapterId: number | null;
  release?: { every_days: number; time: string };
  onOpenChapter: (id: number) => void;
  onAddChapter: (title: string, slot: Slot | null) => Promise<void>;
  onMode: (mode: "outline") => void;
  onMove: (id: number, target: MoveTarget) => void;
  onSchedule: (id: number, when: string) => void;
  onClearSchedule: (id: number) => void;
  onCadence: (everyDays: number, time: string) => void;
  onBrief: (brief: StoryBrief) => void;
  onAttention: (item: AttentionItem) => void;
  onOpenRecent: (item: RecentItem) => void;
};

function shortDate(value: string) {
  if (!value) return "";
  if (!value.includes("T") && !value.includes("-")) return value;
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "";
  return date.toLocaleDateString(undefined, { month: "short", day: "numeric" });
}

function rowWhen(row: ChapterRow) {
  if (row.status === "publish") return shortDate(row.released_at || row.created || "");
  if (row.scheduled) return shortDate(row.scheduled);
  return row.created || "";
}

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
  brief,
  attention,
  recent,
  chapters,
  continueChapter,
  lastChapterId,
  release,
  onOpenChapter,
  onAddChapter,
  onMode,
  onMove,
  onSchedule,
  onClearSchedule,
  onCadence,
  onBrief,
  onAttention,
  onOpenRecent,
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
  const [scheduleEditId, setScheduleEditId] = useState<number | null>(null);
  const [briefDraft, setBriefDraft] = useState(brief);
  const briefTimer = useRef(0);

  useEffect(() => () => window.clearTimeout(briefTimer.current), []);

  function editBrief(next: StoryBrief) {
    setBriefDraft(next);
    window.clearTimeout(briefTimer.current);
    briefTimer.current = window.setTimeout(() => onBrief(next), 700);
  }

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
  const showBrief = [briefDraft.premise, briefDraft.promise, briefDraft.ending].some((line) => line.trim() !== "");
  const recentRows = recent.filter((item) => item.kind !== "chapter" && item.title);
  const attentionRows = attention.filter((item) => item.id !== "synopsis" && item.id !== "cover");

  function dropOn(id: number, event: DragEvent) {
    event.preventDefault();
    if (dragId && dragId !== id) onMove(dragId, { beforeId: id });
    setDragId(null);
  }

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
            <button type="button" className="btn pri" onClick={() => onOpenChapter(continueRow.id)}>
              <ExpandIcon />
              Open in editor
            </button>
          ) : null}
        </div>
      </section>

      <div className={chapters.length ? "hw-sm-home-lower" : "hw-sm-home-lower is-empty"}>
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
          <section className="hw-sm-home-chapters" aria-label="Chapters">
            <h2>Chapters</h2>
            <ul className="hw-sm-home-list">
              {chapters.map((row, index) => {
                const when = rowWhen(row);
                const count = typeof row.word_count === "number" ? String(row.word_count) : "";
                const editing = scheduleEditId === row.id;
                return (
                  <li
                    key={row.id}
                    className={continueRow?.id === row.id ? "is-current" : ""}
                    onDragOver={(event) => event.preventDefault()}
                    onDrop={(event) => dropOn(row.id, event)}
                  >
                    <span
                      className="hw-sm-home-grip"
                      draggable
                      aria-hidden="true"
                      onDragStart={() => setDragId(row.id)}
                      onDragEnd={() => setDragId(null)}
                    >
                      ⋮⋮
                    </span>
                    <span className="hw-sm-home-no">{row.chapter_number || index + 1}</span>
                    <button type="button" className="hw-sm-home-title" onClick={() => onOpenChapter(row.id)}>
                      {row.title || "Untitled chapter"}
                    </button>
                    <span className="hw-sm-home-status">
                      <i className={row.status === "publish" ? "sdot" : "sdot draft"} />
                      {chapterStatusLabel(row.status)}
                    </span>
                    {row.excerpt ? <span className="hw-sm-home-lead">{row.excerpt}</span> : <span className="hw-sm-home-lead" />}
                    <span className="hw-sm-home-count">
                      {count || when ? (
                        <span>{[count, when].filter(Boolean).join(" · ")}</span>
                      ) : null}
                      {row.status !== "publish" ? (
                        <button
                          type="button"
                          className="hw-sm-textbtn"
                          onClick={() => setScheduleEditId((curr) => (curr === row.id ? null : row.id))}
                        >
                          {row.scheduled ? "Change date" : "Set date"}
                        </button>
                      ) : null}
                    </span>
                    {editing ? (
                      <form
                        className="hw-sm-home-date"
                        onSubmit={(event) => {
                          event.preventDefault();
                          const data = new FormData(event.currentTarget);
                          const whenValue = String(data.get("when") || "");
                          if (whenValue) onSchedule(row.id, whenValue);
                          setScheduleEditId(null);
                        }}
                      >
                        <input type="datetime-local" name="when" aria-label="Release date" defaultValue={row.scheduled ? row.scheduled.slice(0, 16) : ""} />
                        <button type="submit" className="btn">Save date</button>
                        {row.scheduled ? (
                          <button
                            type="button"
                            className="hw-sm-textbtn"
                            onClick={() => {
                              onClearSchedule(row.id);
                              setScheduleEditId(null);
                            }}
                          >
                            Clear date
                          </button>
                        ) : null}
                      </form>
                    ) : null}
                  </li>
                );
              })}
            </ul>
          </section>
        )}
        <div className="hw-sm-home-tools">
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
            {attentionRows.length ? (
              <section className="hw-sm-home-check" aria-label="Needs attention">
                <h2>Needs attention</h2>
                <ul>
                  {attentionRows.map((item) => (
                    <li key={item.id}>
                      <button type="button" className="hw-sm-textbtn" onClick={() => onAttention(item)}>
                        {item.label}
                      </button>
                    </li>
                  ))}
                </ul>
              </section>
            ) : null}
            {showBrief ? (
              <section className="hw-sm-home-check" aria-label="Story brief">
                <h2>Story brief</h2>
                <label className="field">
                  <span>Premise</span>
                  <textarea aria-label="Premise" value={briefDraft.premise} onChange={(event) => editBrief({ ...briefDraft, premise: event.target.value })} />
                </label>
                <label className="field">
                  <span>Promise</span>
                  <textarea aria-label="Promise" value={briefDraft.promise} onChange={(event) => editBrief({ ...briefDraft, promise: event.target.value })} />
                </label>
                <label className="field">
                  <span>Ending</span>
                  <textarea aria-label="Ending" value={briefDraft.ending} onChange={(event) => editBrief({ ...briefDraft, ending: event.target.value })} />
                </label>
              </section>
            ) : null}
            {recentRows.length ? (
              <section className="hw-sm-home-check" aria-label="Recent">
                <h2>Recent</h2>
                <ul>
                  {recentRows.map((item) => (
                    <li key={`${item.kind}-${item.id}`}>
                      <button type="button" className="hw-sm-textbtn" onClick={() => onOpenRecent(item)}>{item.title}</button>
                    </li>
                  ))}
                </ul>
              </section>
            ) : null}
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
            </section>
        </div>
      </div>
    </div>
  );
}
