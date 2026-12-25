import { useMemo, useRef, useState } from "react";
import { BadgeSeal } from "../../shared/h3/BadgeSeal";
import type { BadgeSymbolKey, BadgeTier } from "../../shared/h3/badgeSymbols";
import { playStudioCue } from "../../shared/h3/studioCueEngine";

export interface CraftStudiesStats {
  allTime: {
    accuracy: number;
    bestStreak: number;
    passedStudies: number;
    verifiedTotal: number;
    verifiedMax: number;
    activeSeals: number;
  };
  averages: {
    accuracy: number;
    passRate: number;
    avgScore: number;
    totalAttempts: number;
  };
}

export interface LeaderboardEntry {
  rank: number;
  userId: number;
  name: string;
  sub: string;
  score: string;
  sealSymbol: string;
  sealTier: number;
  isMe: boolean;
}

export interface LeaderboardBundle {
  rows: LeaderboardEntry[];
  me: LeaderboardEntry | null;
}

export interface StudioRecords {
  counts: Record<string, number>;
  flow_sprint: {
    sessions: number;
    peakWpm: number;
    avgWpm: number;
    longestStreak: number;
    totalWords: number;
    history: number[];
  };
  cut_room: {
    sessions: number;
    bestTrimPct: number;
    totalWordsCut: number;
  };
  remix_room: {
    sessions: number;
    rulesCleared: number;
  };
  character_crucible: {
    sessions: number;
  };
  epistolary_desk: {
    sessions: number;
    totalLines: number;
  };
  piece_distiller: {
    sessions: number;
    totalTerms: number;
  };
}

interface StatsLeaderboardTabProps {
  craftStats?: CraftStudiesStats;
  craftLeaderboard?: LeaderboardBundle;
  studioRecords?: StudioRecords;
  studioLeaderboards?: Record<string, LeaderboardBundle>;
}

const STUDIO_GALLERY = [
  { key: "flow_sprint", label: "Writing Sprint" },
  { key: "cut_room", label: "Tighten Up" },
  { key: "remix_room", label: "Scene Remix" },
  { key: "character_crucible", label: "Tough Spot" },
  { key: "epistolary_desk", label: "Back & Forth" },
  { key: "piece_distiller", label: "Word Match" },
] as const;

const LEADERBOARD_FILTERS = [
  { key: "writing_sprint", label: "Writing Sprint" },
  { key: "tighten_up", label: "Tighten Up" },
  { key: "craft_studies", label: "Craft Studies" },
  { key: "scene_remix", label: "Scene Remix" },
] as const;

type BoardKey = (typeof LEADERBOARD_FILTERS)[number]["key"];

export function StatsLeaderboardTab({
  craftStats,
  craftLeaderboard,
  studioRecords,
  studioLeaderboards,
}: StatsLeaderboardTabProps) {
  const [craftMode, setCraftMode] = useState<"allTime" | "averages">("allTime");
  const [galleryIdx, setGalleryIdx] = useState<number>(0);
  const [boardKey, setBoardKey] = useState<BoardKey>("writing_sprint");
  const filterTrackRef = useRef<HTMLDivElement | null>(null);

  const csAll = craftStats?.allTime ?? {
    accuracy: 0,
    bestStreak: 0,
    passedStudies: 0,
    verifiedTotal: 0,
    verifiedMax: 20,
    activeSeals: 0,
  };
  const csAvg = craftStats?.averages ?? {
    accuracy: 0,
    passRate: 0,
    avgScore: 0,
    totalAttempts: 0,
  };

  const activeBoard: LeaderboardBundle = useMemo(() => {
    if (boardKey === "craft_studies") {
      return craftLeaderboard ?? { rows: [], me: null };
    }
    return studioLeaderboards?.[boardKey] ?? { rows: [], me: null };
  }, [boardKey, craftLeaderboard, studioLeaderboards]);

  const currentGallery = STUDIO_GALLERY[galleryIdx % STUDIO_GALLERY.length];

  function stepGallery(delta: number) {
    playStudioCue("tick");
    setGalleryIdx((prev) => (prev + delta + STUDIO_GALLERY.length) % STUDIO_GALLERY.length);
  }

  function stepBoard(delta: number) {
    playStudioCue("tick");
    const cur = LEADERBOARD_FILTERS.findIndex((f) => f.key === boardKey);
    const next = (cur + delta + LEADERBOARD_FILTERS.length) % LEADERBOARD_FILTERS.length;
    setBoardKey(LEADERBOARD_FILTERS[next].key);
    if (filterTrackRef.current) {
      filterTrackRef.current.scrollBy({ left: delta * 110, behavior: "smooth" });
    }
  }

  // WPM sparkline geometry for Writing Sprint
  const sparkPoints = useMemo(() => {
    const hist = studioRecords?.flow_sprint.history ?? [];
    const vals = hist.length >= 2 ? hist : [0, studioRecords?.flow_sprint.peakWpm ?? 0];
    const maxV = Math.max(40, ...vals);
    const pts = vals.map((v, i) => {
      const x = 10 + (i / Math.max(1, vals.length - 1)) * 616;
      const y = 92 - (v / maxV) * 74;
      return [x, y] as const;
    });
    const lineD = pts.map(([x, y], i) => `${i === 0 ? "M" : "L"} ${x.toFixed(1)} ${y.toFixed(1)}`).join(" ");
    const areaD = `${lineD} L ${pts[pts.length - 1][0].toFixed(1)} 92 L ${pts[0][0].toFixed(1)} 92 Z`;
    const last = pts[pts.length - 1];
    return { lineD, areaD, last };
  }, [studioRecords?.flow_sprint]);

  const meOutsideTop =
    activeBoard.me && !activeBoard.rows.some((r) => r.userId === activeBoard.me?.userId);

  return (
    <div className="hw-sl">
      <div className="hw-sl__left">
        {/* Craft Studies Personal Bests with All-Time | Averages toggle */}
        <div className="hw-sl__section">
          <div className="hw-sl__head">
            <h2 className="hw-sl__title">Craft Studies</h2>
            <div className="hw-sl__seg" role="tablist" aria-label="Craft Studies view">
              <button
                type="button"
                role="tab"
                aria-selected={craftMode === "allTime"}
                className={craftMode === "allTime" ? "is-active" : ""}
                onClick={() => {
                  playStudioCue("tick");
                  setCraftMode("allTime");
                }}
              >
                All-Time
              </button>
              <button
                type="button"
                role="tab"
                aria-selected={craftMode === "averages"}
                className={craftMode === "averages" ? "is-active" : ""}
                onClick={() => {
                  playStudioCue("tick");
                  setCraftMode("averages");
                }}
              >
                Averages
              </button>
            </div>
          </div>

          {craftMode === "allTime" ? (
            <div className="hw-sl__cs-grid">
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val is-ok">{csAll.accuracy}%</span>
                <span className="hw-sl__lbl">Accuracy</span>
                <span className="hw-sl__sub">All disciplines</span>
              </div>
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val is-warm">{csAll.bestStreak}</span>
                <span className="hw-sl__lbl">Best Streak</span>
                <span className="hw-sl__sub">Consecutive correct</span>
              </div>
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val">{csAll.passedStudies}</span>
                <span className="hw-sl__lbl">Passed Studies</span>
                <span className="hw-sl__sub">Completed sessions</span>
              </div>
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val is-gold">
                  {csAll.verifiedTotal} / {csAll.verifiedMax}
                </span>
                <span className="hw-sl__lbl">Verified Proofs</span>
                <span className="hw-sl__sub">{csAll.activeSeals} / 5 seals</span>
              </div>
            </div>
          ) : (
            <div className="hw-sl__cs-grid">
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val is-ok">{csAvg.accuracy}%</span>
                <span className="hw-sl__lbl">Avg Accuracy</span>
                <span className="hw-sl__sub">Per question</span>
              </div>
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val is-warm">{csAvg.passRate}%</span>
                <span className="hw-sl__lbl">Pass Rate</span>
                <span className="hw-sl__sub">Across studies</span>
              </div>
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val">{csAvg.avgScore}</span>
                <span className="hw-sl__lbl">Avg Score</span>
                <span className="hw-sl__sub">Correct per study</span>
              </div>
              <div className="hw-sl__stat-card">
                <span className="hw-sl__val is-gold">{csAvg.totalAttempts}</span>
                <span className="hw-sl__lbl">Total Attempts</span>
                <span className="hw-sl__sub">Logged sessions</span>
              </div>
            </div>
          )}
        </div>

        {/* Solo Studio Single-Panel Activity Gallery */}
        <div className="hw-sl__section">
          <div className="hw-sl__head">
            <h2 className="hw-sl__title">Solo Studio</h2>
            <div className="hw-sl__gal-nav">
              <span className="hw-sl__gal-count">
                {galleryIdx + 1} / {STUDIO_GALLERY.length}
              </span>
              <button
                type="button"
                className="hw-sl__icon-btn"
                aria-label="Previous activity"
                onClick={() => stepGallery(-1)}
              >
                ‹
              </button>
              <button
                type="button"
                className="hw-sl__icon-btn"
                aria-label="Next activity"
                onClick={() => stepGallery(1)}
              >
                ›
              </button>
            </div>
          </div>

          <div className="hw-sl__gal-panel">
            {currentGallery.key === "flow_sprint" && (
              <>
                <div className="hw-sl__gal-head">
                  <h3 className="hw-sl__gal-name">Writing Sprint</h3>
                  <span className="hw-sl__gal-meta">
                    {studioRecords?.flow_sprint.sessions ?? 0} sprints completed
                  </span>
                </div>
                <div className="hw-sl__gal-metrics">
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-warm">
                      {studioRecords?.flow_sprint.peakWpm ?? 0} WPM
                    </span>
                    <span className="hw-sl__lbl">Peak Speed</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">
                      {studioRecords?.flow_sprint.longestStreak ?? 0}w
                    </span>
                    <span className="hw-sl__lbl">Longest Streak</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">
                      {(studioRecords?.flow_sprint.totalWords ?? 0).toLocaleString()}
                    </span>
                    <span className="hw-sl__lbl">Total Words</span>
                  </div>
                </div>
                <div className="hw-sl__trend">
                  <div className="hw-sl__trend-top">
                    <span>Last 10 Sprints</span>
                    <span className="hw-sl__trend-accent">
                      Avg {studioRecords?.flow_sprint.avgWpm ?? 0} WPM · Peak{" "}
                      {studioRecords?.flow_sprint.peakWpm ?? 0} WPM
                    </span>
                  </div>
                  <svg viewBox="0 0 640 104" width="100%" height="104" fill="none" aria-hidden="true">
                    <defs>
                      <linearGradient id="hwSlWpmFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="var(--cbtn-hi)" stopOpacity="0.34" />
                        <stop offset="100%" stopColor="var(--cbtn)" stopOpacity="0" />
                      </linearGradient>
                    </defs>
                    <line x1="0" y1="18" x2="640" y2="18" stroke="var(--cline)" strokeDasharray="3 6" />
                    <line x1="0" y1="54" x2="640" y2="54" stroke="var(--cline)" strokeDasharray="3 6" />
                    <line x1="0" y1="92" x2="640" y2="92" stroke="var(--cline)" />
                    <path d={sparkPoints.areaD} fill="url(#hwSlWpmFill)" />
                    <path
                      d={sparkPoints.lineD}
                      stroke="var(--ember)"
                      strokeWidth="2.6"
                      strokeLinecap="round"
                      strokeLinejoin="round"
                    />
                    <circle
                      cx={sparkPoints.last[0]}
                      cy={sparkPoints.last[1]}
                      r="5"
                      fill="var(--gold)"
                      stroke="var(--room)"
                      strokeWidth="2"
                    />
                  </svg>
                </div>
              </>
            )}

            {currentGallery.key === "cut_room" && (
              <>
                <div className="hw-sl__gal-head">
                  <h3 className="hw-sl__gal-name">Tighten Up</h3>
                  <span className="hw-sl__gal-meta">
                    {studioRecords?.cut_room.sessions ?? 0} trims saved
                  </span>
                </div>
                <div className="hw-sl__gal-metrics">
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-ok">
                      -{studioRecords?.cut_room.bestTrimPct ?? 0}%
                    </span>
                    <span className="hw-sl__lbl">Best Trim</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">
                      {studioRecords?.cut_room.totalWordsCut ?? 0}
                    </span>
                    <span className="hw-sl__lbl">Words Cut</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">{studioRecords?.cut_room.sessions ?? 0}</span>
                    <span className="hw-sl__lbl">Passages Trimmed</span>
                  </div>
                </div>
              </>
            )}

            {currentGallery.key === "remix_room" && (
              <>
                <div className="hw-sl__gal-head">
                  <h3 className="hw-sl__gal-name">Scene Remix</h3>
                  <span className="hw-sl__gal-meta">
                    {studioRecords?.remix_room.sessions ?? 0} remixes saved
                  </span>
                </div>
                <div className="hw-sl__gal-metrics">
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-warm">
                      {studioRecords?.remix_room.rulesCleared ?? 0} / 5
                    </span>
                    <span className="hw-sl__lbl">Rules Cleared</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">{studioRecords?.remix_room.sessions ?? 0}</span>
                    <span className="hw-sl__lbl">Completed Scenes</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-ok">5</span>
                    <span className="hw-sl__lbl">Total Rules</span>
                  </div>
                </div>
              </>
            )}

            {currentGallery.key === "character_crucible" && (
              <>
                <div className="hw-sl__gal-head">
                  <h3 className="hw-sl__gal-name">Tough Spot</h3>
                  <span className="hw-sl__gal-meta">
                    {studioRecords?.character_crucible.sessions ?? 0} cards completed
                  </span>
                </div>
                <div className="hw-sl__gal-metrics">
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-warm">
                      {studioRecords?.character_crucible.sessions ?? 0}
                    </span>
                    <span className="hw-sl__lbl">Scenarios Saved</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">8</span>
                    <span className="hw-sl__lbl">Deck Size</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-gold">
                      {Math.min(100, Math.round(((studioRecords?.character_crucible.sessions ?? 0) / 8) * 100))}%
                    </span>
                    <span className="hw-sl__lbl">Deck Progress</span>
                  </div>
                </div>
              </>
            )}

            {currentGallery.key === "epistolary_desk" && (
              <>
                <div className="hw-sl__gal-head">
                  <h3 className="hw-sl__gal-name">Back &amp; Forth</h3>
                  <span className="hw-sl__gal-meta">
                    {studioRecords?.epistolary_desk.sessions ?? 0} exchanges saved
                  </span>
                </div>
                <div className="hw-sl__gal-metrics">
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-warm">
                      {studioRecords?.epistolary_desk.totalLines ?? 0}
                    </span>
                    <span className="hw-sl__lbl">Lines Written</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">
                      {studioRecords?.epistolary_desk.sessions ?? 0}
                    </span>
                    <span className="hw-sl__lbl">Dialogues Saved</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">
                      {(studioRecords?.epistolary_desk.sessions ?? 0) > 0
                        ? Math.round(
                            (studioRecords?.epistolary_desk.totalLines ?? 0) /
                              Math.max(1, studioRecords?.epistolary_desk.sessions ?? 1),
                          )
                        : 0}
                    </span>
                    <span className="hw-sl__lbl">Avg Lines</span>
                  </div>
                </div>
              </>
            )}

            {currentGallery.key === "piece_distiller" && (
              <>
                <div className="hw-sl__gal-head">
                  <h3 className="hw-sl__gal-name">Word Match</h3>
                  <span className="hw-sl__gal-meta">
                    {studioRecords?.piece_distiller.sessions ?? 0} cards saved
                  </span>
                </div>
                <div className="hw-sl__gal-metrics">
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val is-warm">
                      {studioRecords?.piece_distiller.totalTerms ?? 0}
                    </span>
                    <span className="hw-sl__lbl">Terms Picked</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">
                      {studioRecords?.piece_distiller.sessions ?? 0}
                    </span>
                    <span className="hw-sl__lbl">Definition Cards</span>
                  </div>
                  <div className="hw-sl__gal-stat">
                    <span className="hw-sl__val">12</span>
                    <span className="hw-sl__lbl">Lexicon Axes</span>
                  </div>
                </div>
              </>
            )}
          </div>

          <div className="hw-sl__dots" role="tablist" aria-label="Solo Studio activity selector">
            {STUDIO_GALLERY.map((item, i) => (
              <button
                key={item.key}
                type="button"
                aria-label={item.label}
                aria-selected={i === galleryIdx}
                className={`hw-sl__dot ${i === galleryIdx ? "is-active" : ""}`}
                onClick={() => {
                  playStudioCue("tick");
                  setGalleryIdx(i);
                }}
              />
            ))}
          </div>
        </div>
      </div>

      {/* Right Column: Leaderboard with Single-Row Activity-Only Filter Gallery */}
      <aside className="hw-sl__board">
        <div className="hw-sl__head">
          <h2 className="hw-sl__title">Leaderboard</h2>
          <span className="hw-sl__gal-meta">All-Time</span>
        </div>

        <div className="hw-sl__filter-row">
          <button
            type="button"
            className="hw-sl__icon-btn"
            aria-label="Previous leaderboard"
            onClick={() => stepBoard(-1)}
          >
            ‹
          </button>
          <div className="hw-sl__filter-track" ref={filterTrackRef}>
            {LEADERBOARD_FILTERS.map((f) => (
              <button
                key={f.key}
                type="button"
                className={`hw-sl__chip ${boardKey === f.key ? "is-active" : ""}`}
                onClick={() => {
                  playStudioCue("tick");
                  setBoardKey(f.key);
                }}
              >
                {f.label}
              </button>
            ))}
          </div>
          <button
            type="button"
            className="hw-sl__icon-btn"
            aria-label="Next leaderboard"
            onClick={() => stepBoard(1)}
          >
            ›
          </button>
        </div>

        <div className="hw-sl__list">
          {activeBoard.rows.length === 0 ? (
            <div className="hw-sl__empty">No scores recorded yet.</div>
          ) : (
            activeBoard.rows.map((row) => (
              <div
                key={`${row.userId}-${row.rank}`}
                className={`hw-sl__row ${row.rank === 1 ? "is-top1" : ""} ${row.isMe ? "is-me" : ""}`}
              >
                <span
                  className={`hw-sl__rank ${row.rank === 1 ? "r1" : row.rank === 2 ? "r2" : row.rank === 3 ? "r3" : ""}`}
                >
                  {row.rank}
                </span>
                <BadgeSeal
                  symbol={row.sealSymbol as BadgeSymbolKey}
                  shape="hex"
                  tier={Math.max(1, Math.min(4, row.sealTier)) as BadgeTier}
                  size={28}
                />
                <div className="hw-sl__user">
                  <div className="hw-sl__name">{row.name}</div>
                  <div className="hw-sl__user-sub">{row.sub}</div>
                </div>
                <span className="hw-sl__score">{row.score}</span>
              </div>
            ))
          )}

          {meOutsideTop && activeBoard.me && (
            <>
              <div className="hw-sl__sep" />
              <div className="hw-sl__row is-me">
                <span className="hw-sl__rank">{activeBoard.me.rank}</span>
                <BadgeSeal
                  symbol={activeBoard.me.sealSymbol as BadgeSymbolKey}
                  shape="hex"
                  tier={Math.max(1, Math.min(4, activeBoard.me.sealTier)) as BadgeTier}
                  size={28}
                />
                <div className="hw-sl__user">
                  <div className="hw-sl__name">{activeBoard.me.name}</div>
                  <div className="hw-sl__user-sub">{activeBoard.me.sub}</div>
                </div>
                <span className="hw-sl__score">{activeBoard.me.score}</span>
              </div>
            </>
          )}
        </div>
      </aside>
    </div>
  );
}
