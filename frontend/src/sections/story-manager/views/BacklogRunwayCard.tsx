import { useMemo, useState } from "react";
import "./backlog-runway.css";

export type PaceStatus = "growing" | "steady" | "burning" | "none";

export type BacklogRunwayInput = {
  draftedChapters: number;
  draftedWords?: number;
  chaptersPerWeek: number;
  dailyWordGoal?: number;
  avgChapterWords?: number;
  now?: Date;
};

export type BacklogRunwayResult = {
  draftedChapters: number;
  draftedWords: number;
  chaptersPerWeek: number;
  runwayWeeks: number;
  runwayDays: number;
  runwayDateLabel: string;
  netWordsPerWeek: number;
  paceStatus: PaceStatus;
};

const SHORT_MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const DAY_MS = 86_400_000;
const FALLBACK_CHAPTER_WORDS = 2000;
const MIN_CADENCE = 1;
const MAX_CADENCE = 7;

function cleanNonNegative(value: number | undefined, fallback = 0): number {
  if (typeof value !== "number" || !Number.isFinite(value)) return fallback;
  return Math.max(0, value);
}

function formatRunwayDate(base: Date, runwayDays: number): string {
  const target = new Date(base.getTime() + runwayDays * DAY_MS);
  const month = SHORT_MONTHS[target.getUTCMonth()];
  const day = target.getUTCDate();
  if (runwayDays >= 365) {
    return `${month} ${day}, ${target.getUTCFullYear()}`;
  }
  return `${month} ${day}`;
}

// eslint-disable-next-line react-refresh/only-export-components
export function computeBacklogRunway(input: BacklogRunwayInput): BacklogRunwayResult {
  const draftedChapters = cleanNonNegative(input.draftedChapters);
  const draftedWords = cleanNonNegative(input.draftedWords);
  const chaptersPerWeek = cleanNonNegative(input.chaptersPerWeek);
  const dailyWordGoal = cleanNonNegative(input.dailyWordGoal);
  const inferredAvg =
    draftedChapters > 0 && draftedWords > 0
      ? Math.round(draftedWords / draftedChapters)
      : FALLBACK_CHAPTER_WORDS;
  const avgChapterWords =
    input.avgChapterWords !== undefined
      ? cleanNonNegative(input.avgChapterWords)
      : inferredAvg;

  const weeklyOutput = dailyWordGoal * 7;
  const weeklyBurn = chaptersPerWeek * avgChapterWords;
  const netWordsPerWeek = Math.round(weeklyOutput - weeklyBurn);

  if (draftedChapters <= 0 || chaptersPerWeek <= 0) {
    return {
      draftedChapters,
      draftedWords,
      chaptersPerWeek,
      runwayWeeks: 0,
      runwayDays: 0,
      runwayDateLabel: "—",
      netWordsPerWeek,
      paceStatus: "none",
    };
  }

  const rawWeeks = draftedChapters / chaptersPerWeek;
  const runwayWeeks = Math.round(rawWeeks * 10) / 10;
  const runwayDays = Math.max(1, Math.round(rawWeeks * 7));
  const now = input.now instanceof Date && !Number.isNaN(input.now.getTime()) ? input.now : new Date();
  const runwayDateLabel = formatRunwayDate(now, runwayDays);

  let paceStatus: PaceStatus;
  if (weeklyBurn <= 0) {
    paceStatus = weeklyOutput > 0 ? "growing" : "steady";
  } else {
    const steadyBand = Math.max(250, Math.round(weeklyBurn * 0.1));
    if (netWordsPerWeek > steadyBand) paceStatus = "growing";
    else if (netWordsPerWeek < -steadyBand) paceStatus = "burning";
    else paceStatus = "steady";
  }

  return {
    draftedChapters,
    draftedWords,
    chaptersPerWeek,
    runwayWeeks,
    runwayDays,
    runwayDateLabel,
    netWordsPerWeek,
    paceStatus,
  };
}

function paceLabel(status: PaceStatus): string {
  if (status === "growing") return "Growing";
  if (status === "steady") return "Steady";
  if (status === "burning") return "Burning";
  return "";
}

function clampCadence(value: number): number {
  if (!Number.isFinite(value) || value <= 0) return 2;
  return Math.min(MAX_CADENCE, Math.max(MIN_CADENCE, Math.round(value)));
}

export type BacklogRunwayCardProps = {
  draftedChapters: number;
  draftedWords: number;
  avgChapterWords?: number;
  initialChaptersPerWeek?: number;
  initialDailyWordGoal?: number;
};

export function BacklogRunwayCard({
  draftedChapters,
  draftedWords,
  avgChapterWords,
  initialChaptersPerWeek = 3,
  initialDailyWordGoal = 1000,
}: BacklogRunwayCardProps) {
  const seedCadence = clampCadence(initialChaptersPerWeek);
  const [cadencePick, setCadencePick] = useState<{ seed: number; value: number }>({
    seed: seedCadence,
    value: seedCadence,
  });
  const chaptersPerWeek = cadencePick.seed === seedCadence ? cadencePick.value : seedCadence;
  const [dailyGoalText, setDailyGoalText] = useState(String(Math.max(0, Math.round(initialDailyWordGoal))));

  const dailyWordGoal = useMemo(() => {
    const parsed = Number(dailyGoalText);
    return Number.isFinite(parsed) && parsed >= 0 ? parsed : 0;
  }, [dailyGoalText]);

  const runway = useMemo(
    () =>
      computeBacklogRunway({
        draftedChapters,
        draftedWords,
        chaptersPerWeek,
        dailyWordGoal,
        avgChapterWords,
      }),
    [draftedChapters, draftedWords, chaptersPerWeek, dailyWordGoal, avgChapterWords],
  );

  const statusText = paceLabel(runway.paceStatus);
  const netSign = runway.netWordsPerWeek > 0 ? "+" : "";

  return (
    <section className="hw-sm-home-runway" aria-label="Backlog runway">
      <div className="hw-sm-runway-head">
        <h2>Backlog runway</h2>
        {statusText ? (
          <span className={`hw-sm-runway-pill is-${runway.paceStatus}`} role="status">
            {statusText}
          </span>
        ) : null}
      </div>

      <div className="hw-sm-runway-stats">
        <div className="hw-sm-runway-stat">
          <span className="hw-sm-runway-stat-label">Drafted</span>
          <b className="hw-sm-runway-stat-val">{runway.draftedChapters}</b>
          <span className="hw-sm-runway-stat-sub">
            {runway.draftedChapters === 1 ? "chapter" : "chapters"}
          </span>
        </div>
        <div className="hw-sm-runway-stat">
          <span className="hw-sm-runway-stat-label">Runway</span>
          <b className="hw-sm-runway-stat-val">{runway.runwayDateLabel}</b>
          <span className="hw-sm-runway-stat-sub">
            {runway.runwayWeeks > 0 ? `${runway.runwayWeeks} wk` : "No buffer"}
          </span>
        </div>
      </div>

      <div className="hw-sm-runway-row">
        <span>Cadence</span>
        <div className="hw-sm-runway-stepper" role="group" aria-label="Chapters per week">
          <button
            type="button"
            className="hw-sm-runway-step-btn"
            aria-label="Decrease weekly cadence"
            disabled={chaptersPerWeek <= MIN_CADENCE}
            onClick={() =>
              setCadencePick({ seed: seedCadence, value: Math.max(MIN_CADENCE, chaptersPerWeek - 1) })
            }
          >
            −
          </button>
          <span className="hw-sm-runway-step-val">{chaptersPerWeek} / wk</span>
          <button
            type="button"
            className="hw-sm-runway-step-btn"
            aria-label="Increase weekly cadence"
            disabled={chaptersPerWeek >= MAX_CADENCE}
            onClick={() =>
              setCadencePick({ seed: seedCadence, value: Math.min(MAX_CADENCE, chaptersPerWeek + 1) })
            }
          >
            +
          </button>
        </div>
      </div>

      <div className="hw-sm-runway-row">
        <label htmlFor="hw-sm-runway-daily-goal">Daily goal</label>
        <div className="hw-sm-runway-goal">
          <input
            id="hw-sm-runway-daily-goal"
            type="number"
            min={0}
            max={50000}
            step={100}
            inputMode="numeric"
            value={dailyGoalText}
            aria-label="Daily word goal"
            onChange={(event) => setDailyGoalText(event.target.value)}
          />
          <span>w/d</span>
        </div>
      </div>

      {runway.paceStatus !== "none" ? (
        <div className="hw-sm-runway-net">
          <span>Weekly net</span>
          <b>{`${netSign}${runway.netWordsPerWeek.toLocaleString()} words`}</b>
        </div>
      ) : null}
    </section>
  );
}
