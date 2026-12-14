import { useEffect, useMemo, useState, type ReactNode } from "react";
import type { StoryManagerBoot } from "../../../islands/story-manager/bootstrap";
import { postManager } from "../api";
import { useDesk } from "../deskContext";
import type { ChapterRow, EntityRow, StoryLink, StoryTree } from "../types";
import {
  computePacingSummary,
  EDITORIAL_STAGES,
  type ChapterCraft,
  type ChapterCraftMap,
  type EditorialStage,
} from "./pacingMetrics";
import "./outline-board.css";

type OutlineMode = "tree" | "pacing";

type OutlineBoardProps = {
  boot: StoryManagerBoot;
  chapters: ChapterRow[];
  tree: StoryTree;
  entities: EntityRow[];
  links: StoryLink[];
  treeView: ReactNode;
  onOpenChapter: (id: number) => void;
};

function readLocalCraft(storyId: number): ChapterCraftMap {
  try {
    const raw = window.localStorage.getItem(`hw-sm-craft-${storyId}`);
    return raw ? (JSON.parse(raw) as ChapterCraftMap) : {};
  } catch {
    return {};
  }
}

function writeLocalCraft(storyId: number, map: ChapterCraftMap) {
  try {
    window.localStorage.setItem(`hw-sm-craft-${storyId}`, JSON.stringify(map));
  } catch {
    /* ignore */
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
  const desk = useDesk();
  const [view, setView] = useState<OutlineMode>("tree");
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
        setCraftMap((prev) => {
          const merged = { ...prev, ...incoming };
          writeLocalCraft(boot.storyId, merged);
          return merged;
        });
      })
      .catch(() => { /* local fallback kept */ });
    return () => { cancelled = true; };
  }, [boot]);

  function updateCraft(chapterId: number, patch: Partial<ChapterCraft>) {
    setCraftMap((prev) => {
      const current = prev[chapterId] ?? { stage: "", pov_id: 0 };
      const next: ChapterCraft = { ...current, ...patch };
      const updated = { ...prev, [chapterId]: next };
      writeLocalCraft(boot.storyId, updated);
      void postManager(boot, "hw_story_manager_chapter_craft_save", {
        chapter_id: String(chapterId),
        stage: next.stage,
        pov_id: String(next.pov_id),
      }).catch(() => { /* local fallback kept */ });
      return updated;
    });
  }

  const summary = useMemo(
    () => computePacingSummary(chapters, tree, craftMap, entities, links),
    [chapters, tree, craftMap, entities, links],
  );

  const volumeOptions = useMemo(() => {
    const names = new Set<string>();
    for (const row of summary.rows) {
      if (row.volumeTitle) names.add(row.volumeTitle);
    }
    return [...names];
  }, [summary.rows]);

  const filteredRows = useMemo(() => {
    return summary.rows.filter((row) => {
      if (volumeFilter !== "all" && row.volumeTitle !== volumeFilter) return false;
      if (stageFilter !== "all" && row.stage !== stageFilter) return false;
      if (threadFilter !== "all" && !row.threadIds.includes(Number(threadFilter))) return false;
      return true;
    });
  }, [summary.rows, volumeFilter, stageFilter, threadFilter]);

  const groupedSections = useMemo(() => {
    const groups = new Map<string, typeof filteredRows>();
    for (const row of filteredRows) {
      const list = groups.get(row.sectionLabel) ?? [];
      list.push(row);
      groups.set(row.sectionLabel, list);
    }
    return [...groups.entries()];
  }, [filteredRows]);

  const totalEvents = useMemo(
    () => filteredRows.reduce((sum, r) => sum + r.events.length, 0),
    [filteredRows],
  );

  return (
    <section className="hw-sm-outline-board" aria-label="Outline">
      <header className="hw-sm-outline-head hw-sm-outline-bar">
        <h2>Outline</h2>
        <div className="seg" role="tablist" aria-label="Outline view">
          {([["tree", "Tree"], ["pacing", "Pacing"]] as const).map(([id, label]) => (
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
        {view === "pacing" && chapters.length > 0 && (
          <>
            <span className="hw-sm-outline-totals">
              {filteredRows.length} {filteredRows.length === 1 ? "chapter" : "chapters"} · {summary.totalWords.toLocaleString()} words · {summary.totalReadMinutes} min{totalEvents > 0 ? ` · ${totalEvents} ${totalEvents === 1 ? "event" : "events"}` : ""}
            </span>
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
          </>
        )}
      </header>

      {chapters.length === 0 ? (
        <div className="hw-sm-outline-tree-well">
          <p className="hw-sm-meta">Outline shows the volumes, arcs, and chapters of this story.</p>
          {treeView}
        </div>
      ) : view === "tree" ? (
        <div className="hw-sm-outline-tree-well">{treeView}</div>
      ) : (
        <div className="hw-sm-pacing-spine">
          {groupedSections.length === 0 ? (
            <p className="hw-sm-meta">No chapters match the current filter.</p>
          ) : groupedSections.map(([section, items]) => {
            const sectionWords = items.reduce((s, r) => s + r.words, 0);
            const sectionEvents = items.reduce((s, r) => s + r.events.length, 0);
            return (
              <section key={section} className="hw-sm-arc-block" aria-label={section}>
                <header className="hw-sm-arc-head">
                  <h3>{section}</h3>
                  <span>
                    {items.length} {items.length === 1 ? "chapter" : "chapters"} · {sectionWords.toLocaleString()} words
                    {sectionEvents > 0 ? ` · ${sectionEvents} ${sectionEvents === 1 ? "event" : "events"}` : ""}
                  </span>
                </header>
                <ol className="hw-sm-arc-chapters">
                  {items.map((row) => {
                    const summaryText = (row.chapter.summary || row.chapter.purpose || "").trim();
                    return (
                      <li key={row.chapter.id} className="hw-sm-spine-item">
                        <div className="hw-sm-spine-rail" aria-hidden="true">
                          <span className="hw-sm-spine-num">{row.order}</span>
                          <i className="hw-sm-spine-line" />
                        </div>
                        <article className="hw-sm-spine-card">
                          <div className="hw-sm-spine-top">
                            <button
                              type="button"
                              className="hw-sm-spine-title"
                              onClick={() => onOpenChapter(row.chapter.id)}
                            >
                              {row.chapter.title || "Untitled chapter"}
                            </button>
                            <div className="hw-sm-spine-meta">
                              <span className="hw-sm-spine-words">{row.words.toLocaleString()} words · {row.readMinutes} min</span>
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
                          </div>

                          {summaryText ? (
                            <p className="hw-sm-spine-summary">{summaryText}</p>
                          ) : (
                            <p className="hw-sm-spine-summary is-empty">No chapter summary yet.</p>
                          )}

                          {(row.events.length > 0 || row.tags.length > 0) && (
                            <div className="hw-sm-spine-tags">
                              {row.events.map((ev) => (
                                <button
                                  key={`ev-${ev.id}`}
                                  type="button"
                                  className="hw-sm-spine-chip is-event"
                                  title={`Timeline event · ${ev.name}${ev.era ? ` (${ev.era})` : ""}`}
                                  onClick={() => {
                                    desk.goMode("timeline", { entityId: ev.id });
                                    desk.openRecord("timeline_event", ev.id);
                                  }}
                                >
                                  <i aria-hidden="true" />
                                  <span>{ev.name}</span>
                                  {ev.era ? <small>{ev.era}</small> : null}
                                </button>
                              ))}
                              {row.tags.map((tag) => (
                                <button
                                  key={`tag-${tag.id}`}
                                  type="button"
                                  className={`hw-sm-spine-chip is-${tag.kind}`}
                                  onClick={() => {
                                    desk.goMode("pieces", { railTab: "codex" });
                                    desk.openRecord(tag.kind, tag.id);
                                  }}
                                >
                                  <span>{tag.name}</span>
                                  {tag.featureTag ? <small>{tag.featureTag}</small> : null}
                                </button>
                              ))}
                            </div>
                          )}
                        </article>
                      </li>
                    );
                  })}
                </ol>
              </section>
            );
          })}
        </div>
      )}
    </section>
  );
}
