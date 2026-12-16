import { useEffect, useMemo, useState } from "react";
import { BadgeSeal } from "../../shared/h3/BadgeSeal";
import type { BadgeSymbolKey, BadgeTier } from "../../shared/h3/badgeSymbols";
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
}

type SessionMode = "count" | "timed";

function formatTime(secs: number): string {
  const s = Math.max(0, Math.floor(secs));
  const m = Math.floor(s / 60);
  const r = s % 60;
  return `${String(m).padStart(2, "0")}:${String(r).padStart(2, "0")}`;
}

export function CraftStudiesApp({ boot }: { boot: CraftStudiesBootstrap }) {
  const [families, setFamilies] = useState<CraftFamily[]>(boot.families);
  const [verifiedTotal, setVerifiedTotal] = useState<number>(boot.verifiedTotal);

  const [selectedFamily, setSelectedFamily] = useState<CraftFamily | null>(null);
  const [mode, setMode] = useState<SessionMode>("count");
  const [targetCount, setTargetCount] = useState<number>(5);
  const [targetMinutes, setTargetMinutes] = useState<number>(2);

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
  const [studyAnswers, setStudyAnswers] = useState<Record<string, Record<string, number>>>({});

  const activeFamily = useMemo(() => {
    if (!selectedFamily) return null;
    return families.find((f) => f.slug === selectedFamily.slug) ?? selectedFamily;
  }, [families, selectedFamily]);

  // Countdown timer for Timed Sprint mode
  useEffect(() => {
    if (phase !== "stage" || mode !== "timed") return;
    if (secondsLeft <= 0) {
      const done = window.setTimeout(() => setPhase("summary"), 0);
      return () => window.clearTimeout(done);
    }
    const id = window.setInterval(() => {
      setSecondsLeft((prev) => {
        if (prev <= 1) {
          window.clearInterval(id);
          setPhase("summary");
          return 0;
        }
        return prev - 1;
      });
    }, 1000);
    return () => window.clearInterval(id);
  }, [phase, mode, secondsLeft]);

  function openStartModal(fam: CraftFamily) {
    setSelectedFamily(fam);
  }

  function startSession() {
    if (!activeFamily) return;
    const pool = boot.questions.filter((q) => q.family === activeFamily.slug);
    const source = pool.length > 0 ? pool : boot.questions;
    const needed = mode === "count" ? targetCount : Math.max(12, source.length * 2);
    const built: CraftQuestion[] = [];
    let cursor = 0;
    while (built.length < needed && source.length > 0) {
      const batch = [...source];
      if (cursor > 0) {
        // Shuffle subsequent cycles deterministically for timed sets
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
    setStudyAnswers({});
    if (mode === "timed") {
      setSecondsLeft(targetMinutes * 60);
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
        data?: { passed?: boolean; xp_granted?: number };
      };
      if (json.success && json.data) {
        const xp = Number(json.data.xp_granted ?? 0);
        if (xp > 0) {
          setXpEarned((prev) => prev + xp);
          setVerifiedTotal((prev) => Math.min(boot.verifiedMax, prev + 1));
          if (activeFamily) {
            setFamilies((prev) =>
              prev.map((f) =>
                f.slug === activeFamily.slug
                  ? { ...f, count: f.count + 1, locked: false }
                  : f,
              ),
            );
          }
        }
      }
    } catch {
      // Non-blocking: UI still advances smoothly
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
        return next;
      });
    } else {
      setStreak(0);
    }

    // Track per-study answers and submit whenever all questions of a study are answered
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
      setPhase("summary");
      return;
    }
    setIndex((i) => i + 1);
    setPicked(null);
  }

  const currentQuestion = deck[index];
  const letters = ["A", "B", "C", "D"];

  if (phase === "stage" && currentQuestion && activeFamily) {
    const totalShown = mode === "count" ? deck.length : index + 1;
    const pct = mode === "count" ? Math.round(((index + (picked !== null ? 1 : 0)) / Math.max(1, deck.length)) * 100) : Math.round(((targetMinutes * 60 - secondsLeft) / Math.max(1, targetMinutes * 60)) * 100);

    return (
      <section className="hw-cs" aria-label="Craft Study Session">
        <div className="hw-cs__stage">
          <div className="hw-cs__stage-bar">
            <button type="button" className="hw-cs__btn-clay" onClick={() => setPhase("hub")}>
              ← Exit Study
            </button>
            <div className="hw-cs__stage-prog">
              <BadgeSeal
                symbol={activeFamily.slug as BadgeSymbolKey}
                shape="hex"
                tier={Math.max(1, Math.min(4, activeFamily.tier ?? (activeFamily.count || 1))) as BadgeTier}
                locked={activeFamily.locked}
                size={44}
              />
              <div className="hw-cs__stage-prog-col">
                <div className="hw-cs__stage-prog-labels">
                  <span>{activeFamily.label}</span>
                  <span>
                    {mode === "count"
                      ? `Question ${index + 1} of ${deck.length}`
                      : `Question ${totalShown}`}
                  </span>
                </div>
                <div className="hw-cs__bar">
                  <div className="hw-cs__bar-fill" style={{ width: `${Math.min(100, Math.max(6, pct))}%` }} />
                </div>
              </div>
            </div>
            <div className="hw-cs__hud">
              <span>Streak <b>{streak}</b></span>
              {mode === "timed" && (
                <>
                  <span className="hw-cs__hud-sep" />
                  <b>{formatTime(secondsLeft)}</b>
                </>
              )}
            </div>
          </div>

          <div className="hw-cs__excerpt-well">
            <blockquote className="hw-cs__excerpt">“{currentQuestion.excerpt}”</blockquote>
          </div>

          <h2 className="hw-cs__prompt">{currentQuestion.prompt}</h2>

          <div className="hw-cs__choices">
            {currentQuestion.options.map((opt, idx) => {
              const revealed = picked !== null;
              const isCorrect = idx === currentQuestion.correct;
              const isWrong = revealed && idx === picked && !isCorrect;
              const cls = [
                "hw-cs__choice",
                revealed && isCorrect ? "is-correct" : "",
                isWrong ? "is-wrong" : "",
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
                  <span>{opt}</span>
                </button>
              );
            })}
          </div>

          {picked !== null && (
            <div className="hw-cs__feedback" role="status" aria-live="polite">
              <div className="hw-cs__feedback-copy">
                <span className={`hw-cs__feedback-tag ${picked === currentQuestion.correct ? "is-ok" : "is-bad"}`}>
                  {picked === currentQuestion.correct ? "Exact." : "Look closer."}
                </span>
                {currentQuestion.explanation}
              </div>
              <button type="button" className="hw-cs__btn-pri" onClick={handleNext}>
                {index + 1 >= deck.length ? "View Summary →" : "Next Question →"}
              </button>
            </div>
          )}

          {mode === "count" && (
            <div className="hw-cs__pips" aria-hidden="true">
              {deck.map((_, i) => {
                const state =
                  i < results.length
                    ? results[i] === "ok"
                      ? "is-ok"
                      : "is-bad"
                    : i === index
                      ? "is-current"
                      : "";
                return <span key={i} className={`hw-cs__pip ${state}`} />;
              })}
            </div>
          )}
        </div>
      </section>
    );
  }

  if (phase === "summary" && activeFamily) {
    const correctCount = results.filter((r) => r === "ok").length;
    const answered = results.length;
    const accuracy = answered > 0 ? Math.round((correctCount / answered) * 100) : 0;

    return (
      <section className="hw-cs" aria-label="Craft Study Summary">
        <div className="hw-cs__summary">
          <div className="hw-cs__well" style={{ display: "grid", gap: "22px" }}>
            <div className="hw-cs__modal-head">
              <BadgeSeal
                symbol={activeFamily.slug as BadgeSymbolKey}
                shape="hex"
                tier={Math.max(1, Math.min(4, activeFamily.tier ?? (activeFamily.count || 1))) as BadgeTier}
                locked={activeFamily.locked}
                size={68}
              />
              <div>
                <h2 className="hw-cs__modal-title">{activeFamily.label}</h2>
                <div className="hw-cs__tile-meta">
                  {activeFamily.tierName} · {xpEarned > 0 ? `+${xpEarned} Lifetime XP` : "Session Complete"}
                </div>
              </div>
            </div>
            <div className="hw-cs__summary-stats">
              <div className="hw-cs__stat-slab">
                <span className="hw-cs__stat-val">{correctCount}/{answered}</span>
                <span className="hw-cs__stat-lbl">Correct</span>
              </div>
              <div className="hw-cs__stat-slab">
                <span className="hw-cs__stat-val">{accuracy}%</span>
                <span className="hw-cs__stat-lbl">Accuracy</span>
              </div>
              <div className="hw-cs__stat-slab">
                <span className="hw-cs__stat-val">{bestStreak}</span>
                <span className="hw-cs__stat-lbl">Best Streak</span>
              </div>
            </div>
            <div className="hw-cs__modal-actions">
              <button type="button" className="hw-cs__btn-clay" onClick={() => setPhase("hub")}>
                All Categories
              </button>
              <button type="button" className="hw-cs__btn-pri" onClick={startSession}>
                Study Again →
              </button>
            </div>
          </div>
        </div>
      </section>
    );
  }

  return (
    <section className="hw-cs" aria-label="Craft Studies">
      <div className="hw-cs__topbar">
        <div className="hw-cs__hud">
          <span>Verified Proofs <b>{verifiedTotal} / {boot.verifiedMax}</b></span>
        </div>
      </div>

      <div className="hw-cs__well">
        <div className="hw-cs__grid">
          {families.map((fam) => {
            const pct = Math.min(100, Math.round((fam.count / Math.max(1, fam.totalDrills)) * 100));
            return (
              <div
                key={fam.slug}
                className="hw-cs__tile"
                role="button"
                tabIndex={0}
                onClick={() => openStartModal(fam)}
                onKeyDown={(e) => {
                  if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    openStartModal(fam);
                  }
                }}
              >
                <div className="hw-cs__seal-box">
                  <BadgeSeal
                    symbol={fam.slug as BadgeSymbolKey}
                    shape="hex"
                    tier={Math.max(1, Math.min(4, fam.tier ?? (fam.count || 1))) as BadgeTier}
                    locked={fam.locked}
                    size={76}
                  />
                </div>
                <div>
                  <h3 className="hw-cs__tile-title">{fam.label}</h3>
                  <div className="hw-cs__tile-meta">
                    {fam.tierName} · {fam.count} / {fam.totalDrills}
                  </div>
                </div>
                <div className="hw-cs__bar">
                  <div className="hw-cs__bar-fill" style={{ width: `${pct}%` }} />
                </div>
                <span className="hw-cs__btn-clay">Start Study</span>
              </div>
            );
          })}
        </div>
      </div>

      {activeFamily && phase === "hub" && (
        <div className="hw-cs__backdrop" onClick={() => setSelectedFamily(null)}>
          <div
            className="hw-cs__modal"
            role="dialog"
            aria-modal="true"
            aria-label={activeFamily.label}
            onClick={(e) => e.stopPropagation()}
          >
            <div className="hw-cs__modal-head">
              <BadgeSeal
                symbol={activeFamily.slug as BadgeSymbolKey}
                shape="hex"
                tier={Math.max(1, Math.min(4, activeFamily.tier ?? (activeFamily.count || 1))) as BadgeTier}
                locked={activeFamily.locked}
                size={68}
              />
              <div>
                <h2 className="hw-cs__modal-title">{activeFamily.label}</h2>
                <div className="hw-cs__tile-meta">
                  {activeFamily.tierName} · {activeFamily.count} / {activeFamily.totalDrills} Verified
                </div>
              </div>
            </div>

            <div className="hw-cs__mode-grid">
              <div
                className={`hw-cs__mode-card ${mode === "count" ? "is-active" : ""}`}
                onClick={() => setMode("count")}
              >
                <div className="hw-cs__mode-name">Set Count</div>
                <div className="hw-cs__chips">
                  {[3, 5, 10].map((n) => (
                    <button
                      key={n}
                      type="button"
                      className={`hw-cs__chip ${mode === "count" && targetCount === n ? "is-active" : ""}`}
                      onClick={(e) => {
                        e.stopPropagation();
                        setMode("count");
                        setTargetCount(n);
                      }}
                    >
                      {n} Qs
                    </button>
                  ))}
                </div>
              </div>

              <div
                className={`hw-cs__mode-card ${mode === "timed" ? "is-active" : ""}`}
                onClick={() => setMode("timed")}
              >
                <div className="hw-cs__mode-name">Timed Sprint</div>
                <div className="hw-cs__chips">
                  {[2, 5, 8].map((m) => (
                    <button
                      key={m}
                      type="button"
                      className={`hw-cs__chip ${mode === "timed" && targetMinutes === m ? "is-active" : ""}`}
                      onClick={(e) => {
                        e.stopPropagation();
                        setMode("timed");
                        setTargetMinutes(m);
                      }}
                    >
                      {m}m
                    </button>
                  ))}
                </div>
              </div>
            </div>

            <div className="hw-cs__modal-actions">
              <button type="button" className="hw-cs__btn-clay" onClick={() => setSelectedFamily(null)}>
                Cancel
              </button>
              <button type="button" className="hw-cs__btn-pri" onClick={startSession}>
                Begin Study →
              </button>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}
