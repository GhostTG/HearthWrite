import { useEffect, useMemo, useState, type ReactNode } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";
import type { ChapterRow, EntityRow, StoryLink, StoryTree } from "../types";
import {
  computePacingSummary,
  EDITORIAL_STAGES,
  type ChapterCraft,
  type ChapterCraftMap,
  type EditorialStage,
} from "./pacingMetrics";
import "./outline-board.css";

type OutlineMode = "tree" | "board" | "pacing";
type GraphScale = "fit" | "10" | "25" | "50";

type OutlineBoardProps = {
  boot: StoryManagerBoot;
  chapters: ChapterRow[];
  tree: StoryTree;
  entities: EntityRow[];
  links: StoryLink[];
  treeView: ReactNode;
  onOpenChapter: (id: number) => void;
};

function storageKey(storyId: number) {
  return `hw-sm-outline-craft-${storyId}`;
}

function readLocalCraft(storyId: number): ChapterCraftMap {
  try {
    const raw = window.localStorage.getItem(storageKey(storyId));
    return raw ? (JSON.parse(raw) as ChapterCraftMap) : {};
  } catch {
    return {};
  }
}

export function OutlineBoard({
  boot,
  chapters,
  tree,
  entities,
  links,
  treeView,
  onOpenChapter,
}: OutlineBoardProps) {
  const [view, setView] = useState<OutlineMode>("board");
  const [graphScale, setGraphScale] = useState<GraphScale>("fit");
  const [volumeFilter, setVolumeFilter] = useState("all");
  const [threadFilter, setThreadFilter] = useState("all");
  const [stageFilter, setStageFilter] = useState("all");
  const [craftMap, setCraftMap] = useState<ChapterCraftMap>(() => readLocalCraft(boot.storyId));

  useEffect(() => {
    let cancelled = false;
    void postManager(boot, "hw_story_manager_outline_meta", {})
      .then((data) => {
        if (cancelled || !data.chapters || typeof data.chapters !== "object") return;
        const incoming: ChapterCraftMap = {};
        for (const [k, v] of Object.entries(data.chapters as Record<string, Partial<ChapterCraft>>)) {
          const id = Number(k);
          if (!id) continue;
          incoming[id] = {
            stage: (v?.stage || "") as EditorialStage,
            pov_id: Number(v?.pov_id || 0),
          };
        }
        setCraftMap((prev) => ({ ...prev, ...incoming }));
      })
      .catch(() => { /* keep local fallback */ });
    return () => { cancelled = true; };
  }, [boot]);

  function updateCraft(chapterId: number, patch: Partial<ChapterCraft>) {
    setCraftMap((prev) => {
      const current = prev[chapterId] ?? { stage: "", pov_id: 0 };
      const next: ChapterCraft = { ...current, ...patch };
      const updated = { ...prev, [chapterId]: next };
      try { window.localStorage.setItem(storageKey(boot.storyId), JSON.stringify(updated)); } catch { /* ignore */ }
      return updated;
    });
    const fields: Record<string, string> = { chapter_id: String(chapterId) };
    if (patch.stage !== undefined) fields.stage = patch.stage;
    if (patch.pov_id !== undefined) fields.pov_id = String(patch.pov_id);
    void postManager(boot, "hw_story_manager_chapter_craft_save", fields).catch(() => { /* local fallback kept */ });
  }

  const summary = useMemo(
    () => computePacingSummary(chapters, tree, craftMap, entities, links),
    [chapters, tree, craftMap, entities, links],
  );

  const volumeOptions = useMemo(() => {
    const names = new Set<string>();
    for (const row of summary.rows) {
      names.add(row.volumeTitle || "Ungrouped");
    }
    return [...names];
  }, [summary.rows]);

  const filteredRows = useMemo(() => {
    return summary.rows.filter((row) => {
      if (volumeFilter !== "all" && (row.volumeTitle || "Ungrouped") !== volumeFilter) return false;
      if (stageFilter !== "all" && row.stage !== stageFilter) return false;
      if (threadFilter !== "all" && !row.threadIds.includes(Number(threadFilter))) return false;
      return true;
    });
  }, [summary.rows, volumeFilter, stageFilter, threadFilter]);

  const groupedBoard = useMemo(() => {
    const groups = new Map<string, typeof filteredRows>();
    for (const row of filteredRows) {
      const list = groups.get(row.sectionLabel) ?? [];
      list.push(row);
      groups.set(row.sectionLabel, list);
    }
    return [...groups.entries()];
  }, [filteredRows]);

  const avgPct = summary.maxWords > 0 ? Math.min(100, Math.round((summary.avgWords / summary.maxWords) * 100)) : 0;

  return (
    <section className="hw-sm-outline-board" aria-label="Outline">
      <header className="hw-sm-outline-head hw-sm-outline-bar">
        <h2>Outline</h2>
        <div className="seg" role="tablist" aria-label="Outline view">
          {([["tree", "Tree"], ["board", "Board"], ["pacing", "Pacing"]] as const).map(([id, label]) => (
            <button
              key={id}
              type="button"
              role="tab"
              aria-selected={view === id}
              className={view === id ? "on" : undefined}
              onClick={() => setView(id)}
            >
              {label}
            </button>
          ))}
        </div>
        {view !== "tree" && chapters.length > 0 && (
          <div className="seg" role="group" aria-label="Graph scale">
            {([["fit", "Fit all"], ["10", "10 ch"], ["25", "25 ch"], ["50", "50 ch"]] as const).map(([id, label]) => (
              <button
                key={id}
                type="button"
                aria-pressed={graphScale === id}
                className={graphScale === id ? "on" : undefined}
                onClick={() => setGraphScale(id)}
              >
                {label}
              </button>
            ))}
          </div>
        )}
        {view !== "tree" && chapters.length > 0 && (
          <div className="hw-sm-outline-filters">
            {volumeOptions.length > 1 && (
              <select aria-label="Filter by volume" value={volumeFilter} onChange={(e) => setVolumeFilter(e.target.value)}>
                <option value="all">All volumes</option>
                {volumeOptions.map((v) => <option key={v} value={v}>{v}</option>)}
              </select>
            )}
            {summary.threadTracks.length > 0 && (
              <select aria-label="Filter by plot thread" value={threadFilter} onChange={(e) => setThreadFilter(e.target.value)}>
                <option value="all">All threads</option>
                {summary.threadTracks.map((t) => <option key={t.id} value={String(t.id)}>{t.name}</option>)}
              </select>
            )}
            <select aria-label="Filter by stage" value={stageFilter} onChange={(e) => setStageFilter(e.target.value)}>
              <option value="all">All stages</option>
              {EDITORIAL_STAGES.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
              <option value="scheduled">Scheduled</option>
              <option value="published">Published</option>
            </select>
          </div>
        )}
      </header>

      {chapters.length === 0 ? (
        <>
          <p className="hw-sm-meta">Outline shows the volumes, arcs, and chapters of this story.</p>
          {treeView}
        </>
      ) : view === "tree" ? (
        treeView
      ) : view === "board" ? (
        <div className="hw-sm-board-groups">
          <div className="hw-sm-rhythm-grid">
            <section className="hw-sm-rhythm-well" aria-label="Chapter Word Rhythm">
              <div className="hw-sm-rhythm-head">
                <h3>Chapter Word Rhythm</h3>
                <small>{summary.totalChapters} chapters · {summary.totalWords.toLocaleString()} words · {summary.totalReadMinutes} min</small>
              </div>
              <div className={`hw-sm-rhythm-bars is-scale-${graphScale}`}>
                <div className="hw-sm-rhythm-avg" style={{ bottom: `${Math.max(16, Math.round(avgPct * 0.72) + 18)}px` }}>
                  <span>Avg {summary.avgWords.toLocaleString()}w</span>
                </div>
                {filteredRows.map((row) => (
                  <button
                    key={row.chapter.id}
                    type="button"
                    className="hw-sm-rhythm-col"
                    title={`${row.chapter.title || `Chapter ${row.order}`} · ${row.words.toLocaleString()} words`}
                    onClick={() => onOpenChapter(row.chapter.id)}
                  >
                    <span className="hw-sm-rhythm-bar" style={{ height: `${Math.max(6, Math.round(row.wordRatio * 0.72))}px` }} />
                    <small>Ch. {row.order}</small>
                  </button>
                ))}
              </div>
            </section>
            <section className="hw-sm-rhythm-well" aria-label="Plot Thread Weave">
              <div className="hw-sm-rhythm-head">
                <h3>Plot Thread Weave</h3>
                <small>Chapters 1–{filteredRows.length}</small>
              </div>
              {summary.threadTracks.length === 0 ? (
                <p className="hw-sm-meta">Link plot threads to chapters to see how they weave across your story.</p>
              ) : (
                <div className={`hw-sm-thread-matrix is-scale-${graphScale}`}>
                  {summary.threadTracks.slice(0, 5).map((track, idx) => (
                    <div key={track.id} className="hw-sm-tm-row">
                      <span>{track.name}</span>
                      <div className="hw-sm-tm-dots">
                        {filteredRows.map((row) => (
                          <i
                            key={row.chapter.id}
                            className={`hw-sm-tm-dot${track.chapterIds.has(row.chapter.id) ? ` is-on-${idx % 3}` : ""}`}
                            title={`${track.name} · Ch. ${row.order}`}
                          />
                        ))}
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </div>

          {groupedBoard.length === 0 ? (
            <p className="hw-sm-meta">No chapters match the current filter.</p>
          ) : groupedBoard.map(([section, items]) => (
            <section key={section} className="hw-sm-board-section" aria-label={section}>
              <div className="hw-sm-board-sec-head">
                <h3>{section}</h3>
                <span>{items.length} {items.length === 1 ? "chapter" : "chapters"} · {items.reduce((s, r) => s + r.words, 0).toLocaleString()} words</span>
              </div>
              <div className="hw-sm-board-grid">
                {items.map((row) => (
                  <article key={row.chapter.id} className="hw-sm-beat-card">
                    <div className="hw-sm-beat-top">
                      <span className="hw-sm-beat-num">Chapter {row.order}</span>
                      {row.chapter.status === "publish" || row.chapter.status === "future" ? (
                        <span className={`hw-sm-stage-pill is-${row.stage}`}>{row.stageLabel}</span>
                      ) : (
                        <select
                          aria-label={`Stage for ${row.chapter.title || `Chapter ${row.order}`}`}
                          className="hw-sm-stage-select"
                          value={craftMap[row.chapter.id]?.stage || "draft"}
                          onChange={(e) => updateCraft(row.chapter.id, { stage: e.target.value as EditorialStage })}
                        >
                          {EDITORIAL_STAGES.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
                        </select>
                      )}
                    </div>
                    <button type="button" className="hw-sm-beat-title" onClick={() => onOpenChapter(row.chapter.id)}>
                      {row.chapter.title || "Untitled chapter"}
                    </button>
                    {(row.chapter.summary || row.chapter.purpose) && (
                      <p className="hw-sm-beat-summary">{row.chapter.summary || row.chapter.purpose}</p>
                    )}
                    {row.threadNames.length > 0 && (
                      <div className="hw-sm-beat-threads">
                        {row.threadNames.map((name) => <span key={name} className="hw-sm-stage-pill is-ember">{name}</span>)}
                      </div>
                    )}
                    <div className="hw-sm-beat-foot">
                      <div className="hw-sm-beat-bar" aria-hidden="true">
                        <i style={{ width: `${row.wordRatio}%` }} />
                      </div>
                      <div className="hw-sm-beat-meta">
                        <span>{row.words.toLocaleString()} words · {row.readMinutes} min</span>
                        <span>{row.entityLinks} Index · {row.eventLinks} Events</span>
                      </div>
                    </div>
                  </article>
                ))}
              </div>
            </section>
          ))}
        </div>
      ) : (
        <div className="hw-sm-pacing">
          <div className="hw-sm-pacing-kpis">
            <div className="hw-sm-kpi"><span>Chapters</span><strong>{summary.totalChapters}</strong></div>
            <div className="hw-sm-kpi"><span>Total words</span><strong>{summary.totalWords.toLocaleString()}</strong></div>
            <div className="hw-sm-kpi"><span>Avg / chapter</span><strong>{summary.avgWords.toLocaleString()}</strong></div>
            <div className="hw-sm-kpi"><span>Read time</span><strong>{summary.totalReadMinutes} min</strong></div>
          </div>

          <div className="hw-sm-pacing-table-wrap">
            <table className="hw-sm-pacing-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Chapter</th>
                  <th>Section</th>
                  <th>Stage</th>
                  <th>Threads</th>
                  <th>Words</th>
                  <th>Links</th>
                </tr>
              </thead>
              <tbody>
                {filteredRows.map((row) => (
                  <tr key={row.chapter.id}>
                    <td>{row.order}</td>
                    <td>
                      <button type="button" className="hw-sm-textbtn" onClick={() => onOpenChapter(row.chapter.id)}>
                        {row.chapter.title || "Untitled chapter"}
                      </button>
                    </td>
                    <td>{row.sectionLabel}</td>
                    <td><span className={`hw-sm-stage-pill is-${row.stage}`}>{row.stageLabel}</span></td>
                    <td>{row.threadNames.join(", ") || "—"}</td>
                    <td>
                      <div className="hw-sm-table-words">
                        <span>{row.words.toLocaleString()}</span>
                        <span className="hw-sm-beat-bar" aria-hidden="true"><i style={{ width: `${row.wordRatio}%` }} /></span>
                      </div>
                    </td>
                    <td>{row.entityLinks + row.eventLinks}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </section>
  );
}
