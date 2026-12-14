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
  const [view, setView] = useState<OutlineMode>("tree");
  const [stageFilter, setStageFilter] = useState("all");
  const [povFilter, setPovFilter] = useState("all");
  const [craftMap, setCraftMap] = useState<ChapterCraftMap>(() => readLocalCraft(boot.storyId));

  const characters = useMemo(
    () => entities.filter((e) => e.entity_type === "character").sort((a, b) => a.name.localeCompare(b.name)),
    [entities],
  );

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

  const filteredRows = useMemo(() => {
    return summary.rows.filter((row) => {
      if (stageFilter !== "all" && row.stage !== stageFilter) return false;
      if (povFilter !== "all" && String(row.povId) !== povFilter) return false;
      return true;
    });
  }, [summary.rows, stageFilter, povFilter]);

  const groupedBoard = useMemo(() => {
    const groups = new Map<string, typeof filteredRows>();
    for (const row of filteredRows) {
      const list = groups.get(row.sectionLabel) ?? [];
      list.push(row);
      groups.set(row.sectionLabel, list);
    }
    return [...groups.entries()];
  }, [filteredRows]);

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
          <div className="hw-sm-outline-filters">
            <select aria-label="Filter by stage" value={stageFilter} onChange={(e) => setStageFilter(e.target.value)}>
              <option value="all">All stages</option>
              {EDITORIAL_STAGES.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
              <option value="scheduled">Scheduled</option>
              <option value="published">Published</option>
            </select>
            <select aria-label="Filter by POV" value={povFilter} onChange={(e) => setPovFilter(e.target.value)}>
              <option value="all">All POVs</option>
              {characters.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
              <option value="0">Unassigned</option>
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
          {groupedBoard.length === 0 ? (
            <p className="hw-sm-meta">No chapters match the current filter.</p>
          ) : groupedBoard.map(([section, items]) => (
            <section key={section} className="hw-sm-board-section" aria-label={section}>
              <h3 className="hw-sm-board-sec-title">{section} <small>{items.length}</small></h3>
              <div className="hw-sm-board-grid">
                {items.map((row) => (
                  <article key={row.chapter.id} className="hw-sm-beat-card">
                    <div className="hw-sm-beat-top">
                      <span className="hw-sm-beat-num">Ch. {row.order}</span>
                      <button type="button" className="hw-sm-beat-title" onClick={() => onOpenChapter(row.chapter.id)}>
                        {row.chapter.title || "Untitled chapter"}
                      </button>
                    </div>
                    <div className="hw-sm-beat-controls">
                      {row.chapter.status === "publish" || row.chapter.status === "future" ? (
                        <span className={`hw-sm-stage-pill is-${row.stage}`}>{row.stageLabel}</span>
                      ) : (
                        <select
                          aria-label={`Stage for ${row.chapter.title || `Chapter ${row.order}`}`}
                          className={`hw-sm-stage-select is-${row.stage}`}
                          value={craftMap[row.chapter.id]?.stage || "draft"}
                          onChange={(e) => updateCraft(row.chapter.id, { stage: e.target.value as EditorialStage })}
                        >
                          {EDITORIAL_STAGES.map((s) => <option key={s.id} value={s.id}>{s.label}</option>)}
                        </select>
                      )}
                      <select
                        aria-label={`POV for ${row.chapter.title || `Chapter ${row.order}`}`}
                        className="hw-sm-pov-select"
                        value={String(row.povId)}
                        onChange={(e) => updateCraft(row.chapter.id, { pov_id: Number(e.target.value) })}
                      >
                        <option value="0">POV: Unassigned</option>
                        {characters.map((c) => <option key={c.id} value={String(c.id)}>POV: {c.name}</option>)}
                      </select>
                    </div>
                    {(row.chapter.summary || row.chapter.purpose) && (
                      <p className="hw-sm-beat-summary">{row.chapter.summary || row.chapter.purpose}</p>
                    )}
                    <div className="hw-sm-beat-foot">
                      <div className="hw-sm-beat-bar" aria-hidden="true">
                        <i style={{ width: `${row.wordRatio}%` }} />
                      </div>
                      <div className="hw-sm-beat-meta">
                        <span>{row.words.toLocaleString()} words</span>
                        <span>{row.readMinutes} min</span>
                        {row.entityLinks > 0 && <span>{row.entityLinks} Index</span>}
                        {row.eventLinks > 0 && <span>{row.eventLinks} Timeline</span>}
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

          <div className="hw-sm-pacing-panels">
            <section className="hw-sm-pacing-card" aria-label="POV balance">
              <h3>POV Balance</h3>
              <ul className="hw-sm-pov-list">
                {summary.povShares.map((share) => (
                  <li key={share.id}>
                    <div className="hw-sm-pov-row">
                      <strong>{share.name}</strong>
                      <small>{share.chapters} ch · {share.words.toLocaleString()}w ({share.pct}%)</small>
                    </div>
                    <div className="hw-sm-beat-bar" aria-hidden="true">
                      <i style={{ width: `${share.pct}%` }} />
                    </div>
                  </li>
                ))}
              </ul>
            </section>

            <section className="hw-sm-pacing-card" aria-label="Stage breakdown">
              <h3>Editorial Stages</h3>
              <ul className="hw-sm-stage-list">
                {[...EDITORIAL_STAGES.map((s) => [s.id, s.label] as const), ["scheduled", "Scheduled"] as const, ["published", "Published"] as const]
                  .filter(([id]) => (summary.stageCounts[id] ?? 0) > 0)
                  .map(([id, label]) => (
                    <li key={id}>
                      <span className={`hw-sm-stage-pill is-${id}`}>{label}</span>
                      <strong>{summary.stageCounts[id]}</strong>
                    </li>
                  ))}
              </ul>
            </section>
          </div>

          <div className="hw-sm-pacing-table-wrap">
            <table className="hw-sm-pacing-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Chapter</th>
                  <th>Section</th>
                  <th>Stage</th>
                  <th>POV</th>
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
                    <td>{row.povName}</td>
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
