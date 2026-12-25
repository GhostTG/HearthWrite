import { useEffect, useMemo, useState } from "react";
import { BadgeSeal } from "../../shared/h3/BadgeSeal";
import type { BadgeSymbolKey, BadgeTier } from "../../shared/h3/badgeSymbols";
import { playStudioCue } from "../../shared/h3/studioCueEngine";
import type { CraftStudiesStats, LeaderboardBundle } from "./StatsLeaderboardTab";
import "./craft-studies.css";

export interface CraftFamily {
  slug: string;
  label: string;
  count: number;
  totalDrills: number;
  tier?: number;
  tierName: string;
  locked: boolean;
}

export interface CraftQuestion {
  studySlug: string;
  studyTitle: string;
  family: string;
  qid: string;
  excerpt: string;
  prompt: string;
  options: string[];
  correct: number;
  explanation: string;
}

export interface CraftStudiesBootstrap {
  ajaxUrl: string;
  nonce: string;
  verifiedTotal: number;
  verifiedMax: number;
  families: CraftFamily[];
  questions: CraftQuestion[];
  stats?: CraftStudiesStats;
  leaderboard?: LeaderboardBundle;
  initialTab?: "craft" | "studio" | "stats";
  soloStudio?: unknown;
}

type SessionPreset =
  | { mode: "count"; count: number; label: string }
  | { mode: "timed"; minutes: number; label: string };

const PRESETS: SessionPreset[] = [
  { mode: "count", count: 5, label: "5 Qs" },
  { mode: "count", count: 10, label: "10 Qs" },
  { mode: "timed", minutes: 2, label: "2m Sprint" },
  { mode: "timed", minutes: 5, label: "5m Sprint" },
];

const TIER_STEPS = ["Bronze", "Silver", "Gold", "Ember"] as const;

function formatTime(secs: number): string {
  const s = Math.max(0, Math.floor(secs));
  const m = Math.floor(s / 60);
  const r = s % 60;
  return `${String(m).padStart(2, "0")}:${String(r).padStart(2, "0")}`;
}

function AudioWaveIcon() {
  return (
    <svg className="hw-cs__wave" viewBox="0 0 36 16" width="32" height="14" fill="none" aria-hidden="true">
      <rect x="2" y="6" width="2.5" height="4" rx="1.2" fill="currentColor" opacity="0.5" />
      <rect x="8" y="3" width="2.5" height="10" rx="1.2" fill="currentColor" opacity="0.85" />
      <rect x="14" y="1" width="2.5" height="14" rx="1.2" fill="currentColor" />
      <rect x="20" y="4" width="2.5" height="8" rx="1.2" fill="currentColor" opacity="0.8" />
      <rect x="26" y="6" width="2.5" height="4" rx="1.2" fill="currentColor" opacity="0.45" />
    </svg>
  );
}

interface CraftStudiesAppProps {
  boot: CraftStudiesBootstrap;
  onSessionActiveChange?: (active: boolean) => void;
  onVerifiedTotalChange?: (total: number) => void;
}

export function CraftStudiesApp({
  boot,
  onSessionActiveChange,
  onVerifiedTotalChange,
}: CraftStudiesAppProps) {
  const [families, setFamilies] = useState<CraftFamily[]>(boot.families);
  const [selectedSlug, setSelectedSlug] = useState<string>(boot.families[0]?.slug ?? "lds_pov");
  const [presetIdx, setPresetIdx] = useState<number>(0);

  // Active session state
  const [phase, setPhase] = useState<"hub" | "stage" | "summary">("hub");
  const [deck, setDeck] = useState<CraftQuestion[]>([]);
  const [index, setIndex] = useState<number>(0);
  const [picked, setPicked] = useState<number | null>(null);
  const [results, setResults] = useState<Array<"ok" | "bad">>([]);
  const [streak, setStreak] = useState<number>(0);
  const [bestStreak, setBestStreak] = useState<number>(0);
  const [secondsLeft, setSecondsLeft] = useState<number>(0);
  const [xpEarned, setXpEarned] = useState<number>(0);
  const [unlockedTier, setUnlockedTier] = useState<number | null>(null);
  const [studyAnswers, setStudyAnswers] = useState<Record<string, Record<string, number>>>({});

  const activeFamily = useMemo(() => {
    return families.find((f) => f.slug === selectedSlug) ?? families[0] ?? null;
  }, [families, selectedSlug]);

  const activePreset = PRESETS[presetIdx] ?? PRESETS[0];

  useEffect(() => {
    onSessionActiveChange?.(phase !== "hub");
  }, [phase, onSessionActiveChange]);

  // Countdown timer for Timed Sprint mode
  useEffect(() => {
    if (phase !== "stage" || activePreset.mode !== "timed") return;
    if (secondsLeft <= 0) {
      const done = window.setTimeout(() => {
        playStudioCue("complete");
        setPhase("summary");
      }, 0);
      return () => window.clearTimeout(done);
    }
    const id = window.setInterval(() => {
      setSecondsLeft((prev) => {
        if (prev <= 1) {
          window.clearInterval(id);
          playStudioCue("complete");
          setPhase("summary");
          return 0;
        }
        return prev - 1;
      });
    }, 1000);
    return () => window.clearInterval(id);
  }, [phase, activePreset.mode, secondsLeft]);

  function startSession() {
    if (!activeFamily) return;
    playStudioCue("deal");
    const pool = boot.questions.filter((q) => q.family === activeFamily.slug);
    const source = pool.length > 0 ? pool : boot.questions;
    const needed =
      activePreset.mode === "count" ? activePreset.count : Math.max(12, source.length * 2);
    const built: CraftQuestion[] = [];
    let cursor = 0;
    while (built.length < needed && source.length > 0) {
      const batch = [...source];
      if (cursor > 0) {
        batch.sort(() => Math.random() - 0.5);
      }
      for (const item of batch) {
        if (built.length >= needed) break;
        built.push(item);
      }
      cursor++;
    }
    setDeck(built);
    setIndex(0);
    setPicked(null);
    setResults([]);
    setStreak(0);
    setBestStreak(0);
    setXpEarned(0);
    setUnlockedTier(null);
    setStudyAnswers({});
    if (activePreset.mode === "timed") {
      setSecondsLeft(activePreset.minutes * 60);
    }
    setPhase("stage");
  }

  async function submitCompletedStudy(studySlug: string, answers: Record<string, number>) {
    try {
      const fd = new FormData();
      fd.append("action", "hw_lds_submit_attempt");
      fd.append("study_slug", studySlug);
      fd.append("answers", JSON.stringify(answers));
      fd.append("nonce", boot.nonce);
      const res = await fetch(boot.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd });
      const json = (await res.json()) as {
        success?: boolean;
        data?: {
          passed?: boolean;
          xp_granted?: number;
          newly_awarded?: Array<{ family: string; tier: number }>;
        };
      };
      if (json.success && json.data) {
        const xp = Number(json.data.xp_granted ?? 0);
        const awarded = json.data.newly_awarded ?? [];
        if (awarded.length > 0) {
          setUnlockedTier(awarded[awarded.length - 1].tier);
        }
        if (xp > 0) {
          setXpEarned((prev) => prev + xp);
          const nextTotal = Math.min(boot.verifiedMax, boot.verifiedTotal + 1);
          onVerifiedTotalChange?.(nextTotal);
          if (activeFamily) {
            setFamilies((prev) =>
              prev.map((f) => {
                if (f.slug !== activeFamily.slug) return f;
                const nextCount = f.count + 1;
                const nextTier = Math.max(1, Math.min(4, nextCount));
                return {
                  ...f,
                  count: nextCount,
                  tier: nextTier,
                  tierName: TIER_STEPS[nextTier - 1] ?? f.tierName,
                  locked: false,
                };
              }),
            );
          }
        }
      }
    } catch {
      // Non-blocking
    }
  }

  function handlePick(optionIdx: number) {
    if (picked !== null) return;
    const current = deck[index];
    if (!current) return;

    setPicked(optionIdx);
    const isCorrect = optionIdx === current.correct;
    setResults((prev) => [...prev, isCorrect ? "ok" : "bad"]);
    if (isCorrect) {
      setStreak((s) => {
        const next = s + 1;
        setBestStreak((b) => Math.max(b, next));
        if (next >= 3 && next % 3 === 0) {
          playStudioCue("streak");
        } else {
          playStudioCue("ok");
        }
        return next;
      });
    } else {
      playStudioCue("bad");
      setStreak(0);
    }

    const updatedForStudy = {
      ...(studyAnswers[current.studySlug] ?? {}),
      [current.qid]: optionIdx,
    };
    const nextStudyMap = { ...studyAnswers, [current.studySlug]: updatedForStudy };
    setStudyAnswers(nextStudyMap);

    const studyQs = boot.questions.filter((q) => q.studySlug === current.studySlug);
    if (studyQs.length > 0 && studyQs.every((q) => typeof updatedForStudy[q.qid] === "number")) {
      void submitCompletedStudy(current.studySlug, updatedForStudy);
    }
  }

  function handleNext() {
    if (index + 1 >= deck.length) {
      playStudioCue(unlockedTier !== null ? "forge" : "complete");
      setPhase("summary");
      return;
    }
    playStudioCue("deal");
    setIndex((i) => i + 1);
    setPicked(null);
  }

  const currentQuestion = deck[index];
  const letters = ["A", "B", "C", "D"];

  /* ============================================================
     ACTIVE STAGE (v2-03 — Two-Column Editorial Folio + Telemetry Rail)
  ============================================================ */
  if (phase === "stage" && currentQuestion && activeFamily) {
    const progFraction =
      activePreset.mode === "count"
        ? (index + (picked !== null ? 1 : 0)) / Math.max(1, deck.length)
        : (activePreset.minutes * 60 - secondsLeft) / Math.max(1, activePreset.minutes * 60);
    const ringCirc = 2 * Math.PI * 64;
    const ringDash = Math.max(12, ringCirc * Math.min(1, progFraction));
    const currentTier = Math.max(1, Math.min(4, activeFamily.tier ?? (activeFamily.count || 1))) as BadgeTier;

    return (
      <section className="hw-cs" aria-label="Craft Study Session">
        <div className="hw-cs__stage-top">
          <button
            type="button"
            className="hw-cs__btn-clay"
            onClick={() => {
              playStudioCue("tick");
              setPhase("hub");
            }}
          >
            ← Craft Studies
          </button>
          {activePreset.mode === "timed" && (
            <span className="hw-cs__timer-pill">{formatTime(secondsLeft)}</span>
          )}
        </div>

        <div className="hw-cs__stage-grid">
          <div className="hw-cs__folio-col">
            <div className="hw-cs__folio">
              <div className="hw-cs__folio-nums" aria-hidden="true">
                <span>01</span>
                <span>02</span>
                <span>03</span>
              </div>
              <blockquote className="hw-cs__excerpt">“{currentQuestion.excerpt}”</blockquote>
            </div>

            <h2 className="hw-cs__prompt">{currentQuestion.prompt}</h2>

            <div className="hw-cs__choices">
              {currentQuestion.options.map((opt, idx) => {
                const revealed = picked !== null;
                const isCorrect = idx === currentQuestion.correct;
                const isWrong = revealed && idx === picked && !isCorrect;
                const isMuted = revealed && !isCorrect && !isWrong;
                const cls = [
                  "hw-cs__choice",
                  revealed && isCorrect ? "is-correct" : "",
                  isWrong ? "is-wrong" : "",
                  isMuted ? "is-dim" : "",
                ]
                  .filter(Boolean)
                  .join(" ");
                return (
                  <button
                    key={idx}
                    type="button"
                    className={cls}
                    disabled={revealed}
                    onClick={() => handlePick(idx)}
                  >
                    <span className="hw-cs__choice-letter">
                      {revealed && isCorrect ? "✓" : isWrong ? "✕" : letters[idx] ?? String(idx + 1)}
                    </span>
                    <span className="hw-cs__choice-text">{opt}</span>
                    {revealed && isCorrect && (
                      <span className="hw-cs__choice-wave">
                        <AudioWaveIcon />
                      </span>
                    )}
                  </button>
                );
              })}
            </div>

            {picked !== null && (
              <div
                className={`hw-cs__feedback ${picked === currentQuestion.correct ? "is-ok" : "is-bad"}`}
                role="status"
                aria-live="polite"
              >
                <div className="hw-cs__feedback-copy">
                  <b className={`hw-cs__feedback-tag ${picked === currentQuestion.correct ? "is-ok" : "is-bad"}`}>
                    {picked === currentQuestion.correct ? "Exact." : "Look closer."}
                  </b>
                  {currentQuestion.explanation}
                </div>
                <button type="button" className="hw-cs__btn-pri" onClick={handleNext}>
                  {index + 1 >= deck.length ? "View Summary →" : "Next Question →"}
                </button>
              </div>
            )}
          </div>

          <aside className="hw-cs__rail">
            <div className="hw-cs__rail-ring">
              <div className="hw-cs__rail-glow" />
              <svg className="hw-cs__ring-svg" viewBox="0 0 148 148" width="148" height="148" aria-hidden="true">
                <circle cx="74" cy="74" r="64" fill="none" stroke="var(--surface)" strokeWidth="5" />
                <circle
                  cx="74"
                  cy="74"
                  r="64"
                  fill="none"
                  stroke="var(--gold)"
                  strokeWidth="5"
                  strokeDasharray={`${ringDash.toFixed(1)} ${ringCirc.toFixed(1)}`}
                  strokeLinecap="round"
                  transform="rotate(-90 74 74)"
                />
              </svg>
              <div className="hw-cs__rail-seal">
                <BadgeSeal
                  symbol={activeFamily.slug as BadgeSymbolKey}
                  shape="hex"
                  tier={currentTier}
                  locked={activeFamily.locked}
                  size={92}
                />
              </div>
            </div>

            <div className="hw-cs__rail-title">{activeFamily.label}</div>

            {activePreset.mode === "count" && (
              <div className="hw-cs__rail-nodes" aria-hidden="true">
                {deck.slice(0, 10).map((_, i) => {
                  const st =
                    i < results.length
                      ? results[i] === "ok"
                        ? "is-ok"
                        : "is-bad"
                      : i === index
                        ? "is-cur"
                        : "";
                  return <span key={i} className={`hw-cs__rnode ${st}`} />;
                })}
              </div>
            )}

            <div className="hw-cs__streak-box">
              <div>
                <div className="hw-cs__streak-lbl">Active Streak</div>
                <div className="hw-cs__streak-num">{streak}</div>
              </div>
              <svg viewBox="0 0 28 36" width="24" height="32" fill="none" aria-hidden="true">
                <path
                  d="M14 2C14 2 24 12 24 22C24 28.5 19.5 34 14 34C8.5 34 4 28.5 4 22C4 16 9 11 10 8C10 11 12 13 12 13C12 13 11 7 14 2Z"
                  fill="var(--flame)"
                  opacity={streak > 0 ? "0.92" : "0.3"}
                />
                <path
                  d="M14 14C14 14 19 19 19 24.5C19 28 16.8 31 14 31C11.2 31 9 28 9 24.5C9 21 12 17 14 14Z"
                  fill="var(--gold)"
                  opacity={streak > 0 ? "0.95" : "0.25"}
                />
              </svg>
            </div>

            {picked !== null && (
              <div className={`hw-cs__cue-status ${picked === currentQuestion.correct ? "is-ok" : "is-bad"}`}>
                <span>{picked === currentQuestion.correct ? "Chime · Verified" : "Review note"}</span>
                <AudioWaveIcon />
              </div>
            )}
          </aside>
        </div>
      </section>
    );
  }

  /* ============================================================
     OPEN-STAGE SEAL FORGE COMPLETION (v2-04 — Boxless Ceremony)
  ============================================================ */
  if (phase === "summary" && activeFamily) {
    const correctCount = results.filter((r) => r === "ok").length;
    const answered = results.length;
    const accuracy = answered > 0 ? Math.round((correctCount / answered) * 100) : 0;
    const displayTier = Math.max(
      1,
      Math.min(4, unlockedTier ?? activeFamily.tier ?? (activeFamily.count || 1)),
    ) as BadgeTier;

    return (
      <section className="hw-cs hw-cs--ceremony" aria-label="Craft Study Summary">
        <div className="hw-cs__stage-top">
          <button
            type="button"
            className="hw-cs__btn-clay"
            onClick={() => {
              playStudioCue("tick");
              setPhase("hub");
            }}
          >
            ← Craft Studies
          </button>
        </div>

        <div className="hw-cs__ceremony">
          <div className="hw-cs__forge-halo">
            <div className="hw-cs__halo-glow" />
            <svg className="hw-cs__ring-svg" viewBox="0 0 320 320" width="320" height="320" fill="none" aria-hidden="true">
              <circle cx="160" cy="160" r="152" stroke="var(--cline)" strokeWidth="1" strokeDasharray="2 8" />
              <circle cx="160" cy="160" r="132" stroke="var(--ember)" strokeWidth="2.5" opacity="0.75" />
              <circle cx="160" cy="160" r="118" stroke="var(--gold)" strokeWidth="1" opacity="0.35" />
              <line x1="160" y1="6" x2="160" y2="22" stroke="var(--ember)" strokeWidth="2" />
              <line x1="160" y1="298" x2="160" y2="314" stroke="var(--ember)" strokeWidth="2" />
              <line x1="6" y1="160" x2="22" y2="160" stroke="var(--ember)" strokeWidth="2" />
              <line x1="298" y1="160" x2="314" y2="160" stroke="var(--ember)" strokeWidth="2" />
            </svg>
            <span className="hw-cs__spark hw-cs__spark--a" aria-hidden="true" />
            <span className="hw-cs__spark hw-cs__spark--b" aria-hidden="true" />
            <span className="hw-cs__spark hw-cs__spark--c" aria-hidden="true" />
            <span className="hw-cs__spark hw-cs__spark--d" aria-hidden="true" />
            <div className="hw-cs__rail-seal">
              <BadgeSeal
                symbol={activeFamily.slug as BadgeSymbolKey}
                shape="hex"
                tier={displayTier}
                locked={false}
                size={174}
                fx={displayTier === 4 ? "molten" : "none"}
              />
            </div>
          </div>

          <div className="hw-cs__ceremony-head">
            <h1 className="hw-cs__ceremony-title">{activeFamily.label}</h1>
            <div className="hw-cs__ceremony-meta">
              <span>
                {unlockedTier !== null
                  ? `${TIER_STEPS[unlockedTier - 1]} Seal Unlocked`
                  : `${activeFamily.tierName} · Session Complete`}
              </span>
              {xpEarned > 0 && <span className="hw-cs__xp-ok">+{xpEarned} Lifetime XP</span>}
            </div>
          </div>

          <div className="hw-cs__plinth">
            <div className="hw-cs__plinth-cell">
              <span className="hw-cs__plinth-val is-ok">
                {correctCount} / {answered}
              </span>
              <span className="hw-cs__plinth-lbl">Correct</span>
            </div>
            <div className="hw-cs__plinth-cell">
              <span className="hw-cs__plinth-val">{accuracy}%</span>
              <span className="hw-cs__plinth-lbl">Accuracy</span>
            </div>
            <div className="hw-cs__plinth-cell">
              <span className="hw-cs__plinth-val is-warm">{bestStreak}</span>
              <span className="hw-cs__plinth-lbl">Best Streak</span>
            </div>
          </div>

          <div className="hw-cs__ceremony-actions">
            <button
              type="button"
              className="hw-cs__btn-clay"
              onClick={() => {
                playStudioCue("tick");
                setPhase("hub");
              }}
            >
              All Disciplines
            </button>
            <button type="button" className="hw-cs__btn-pri" onClick={startSession}>
              Study Again →
            </button>
          </div>
        </div>
      </section>
    );
  }

  /* ============================================================
     CRAFT STUDIES DASHBOARD HUB (v2-01 — Focal Crest + 5 Disciplines)
  ============================================================ */
  if (!activeFamily) return null;
  const activeTier = Math.max(1, Math.min(4, activeFamily.tier ?? (activeFamily.count || 1))) as BadgeTier;
  const dialCirc = 2 * Math.PI * 126;
  const dialDash = Math.max(
    activeFamily.count > 0 ? 24 : 0,
    dialCirc * Math.min(1, activeFamily.count / Math.max(1, activeFamily.totalDrills)),
  );

  return (
    <section className="hw-cs" aria-label="Craft Studies">
      <div className="hw-cs__focal">
        <div className="hw-cs__crest-dial">
          {!activeFamily.locked && <div className="hw-cs__crest-glow" />}
          <svg className="hw-cs__ring-svg" viewBox="0 0 300 300" width="300" height="300" aria-hidden="true">
            <circle cx="150" cy="150" r="142" fill="none" stroke="var(--cline)" strokeWidth="1" strokeDasharray="3 9" />
            <circle cx="150" cy="150" r="126" fill="none" stroke="var(--surface)" strokeWidth="6" />
            <circle
              cx="150"
              cy="150"
              r="126"
              fill="none"
              stroke={activeTier === 4 ? "var(--ember)" : activeTier === 3 ? "var(--gold)" : "var(--clink)"}
              strokeWidth="6"
              strokeDasharray={`${dialDash.toFixed(1)} ${dialCirc.toFixed(1)}`}
              strokeLinecap="round"
              transform="rotate(-90 150 150)"
            />
            <circle cx="150" cy="150" r="108" fill="none" stroke="var(--cline)" strokeWidth="1" />
          </svg>
          <div className="hw-cs__rail-seal">
            <BadgeSeal
              symbol={activeFamily.slug as BadgeSymbolKey}
              shape="hex"
              tier={activeTier}
              locked={activeFamily.locked}
              size={152}
              fx={activeTier === 4 ? "molten" : "none"}
            />
          </div>
        </div>

        <div className="hw-cs__focal-body">
          <div>
            <h1 className="hw-cs__focal-title">{activeFamily.label}</h1>
            <div className="hw-cs__focal-meta">
              <span>{activeFamily.tierName}</span>
              <span className="hw-cs__dim">·</span>
              <span className="hw-cs__dim">
                {activeFamily.count} / {activeFamily.totalDrills} Verified
              </span>
            </div>
          </div>

          <div className="hw-cs__tier-steps">
            {TIER_STEPS.map((name, i) => {
              const stepNum = i + 1;
              const isDone = activeFamily.count >= stepNum;
              const isNext = activeFamily.count + 1 === stepNum;
              return (
                <div
                  key={name}
                  className={`hw-cs__tstep ${isDone ? "is-done" : isNext ? "is-next" : ""}`}
                >
                  <span>{name}</span>
                  <span>{isDone ? "✓" : isNext ? "Next" : ""}</span>
                </div>
              );
            })}
          </div>

          <div className="hw-cs__launch-row">
            <div className="hw-cs__chips">
              {PRESETS.map((p, i) => (
                <button
                  key={p.label}
                  type="button"
                  className={`hw-cs__chip ${presetIdx === i ? "is-active" : ""}`}
                  onClick={() => {
                    playStudioCue("tick");
                    setPresetIdx(i);
                  }}
                >
                  {p.label}
                </button>
              ))}
            </div>
            <button type="button" className="hw-cs__btn-pri" onClick={startSession}>
              Begin Study →
            </button>
          </div>
        </div>
      </div>

      <div className="hw-cs__disc-grid">
        {families.map((fam) => {
          const pct = Math.min(100, Math.round((fam.count / Math.max(1, fam.totalDrills)) * 100));
          const tier = Math.max(1, Math.min(4, fam.tier ?? (fam.count || 1))) as BadgeTier;
          const isSel = fam.slug === activeFamily.slug;
          return (
            <button
              key={fam.slug}
              type="button"
              className={`hw-cs__disc-card ${isSel ? "is-selected" : ""}`}
              onClick={() => {
                playStudioCue("tick");
                setSelectedSlug(fam.slug);
              }}
            >
              <BadgeSeal
                symbol={fam.slug as BadgeSymbolKey}
                shape="hex"
                tier={tier}
                locked={fam.locked}
                size={72}
                fx={tier === 4 ? "molten" : "none"}
              />
              <div className="hw-cs__disc-text">
                <h2 className="hw-cs__disc-name">{fam.label}</h2>
                <div className="hw-cs__disc-tier">
                  {fam.tierName} · {fam.count} / {fam.totalDrills}
                </div>
              </div>
              <div className="hw-cs__mini-bar">
                <div className="hw-cs__mini-fill" style={{ width: `${pct}%` }} />
              </div>
            </button>
          );
        })}
      </div>
    </section>
  );
}
