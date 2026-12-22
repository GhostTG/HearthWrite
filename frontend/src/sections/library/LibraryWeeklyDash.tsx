import type { LibraryWeeklyStatsDTO } from "../../types/library";

type StreakTier = {
  id: "dormant" | "kindling" | "flame" | "blaze" | "wildfire";
  label: string;
  milestoneTarget: number;
};

function getStreakTier(days: number): StreakTier {
  if (days >= 30) return { id: "wildfire", label: "Wildfire", milestoneTarget: Math.max(60, Math.ceil(days / 30) * 30) };
  if (days >= 14) return { id: "blaze", label: "Blazing Hearth", milestoneTarget: 30 };
  if (days >= 7) return { id: "flame", label: "Steady Flame", milestoneTarget: 14 };
  if (days >= 1) return { id: "kindling", label: "Kindling", milestoneTarget: 7 };
  return { id: "dormant", label: "Unlit", milestoneTarget: 7 };
}

function formatCompactWords(words: number): string {
  if (words >= 10000) return `${(words / 1000).toFixed(1)}k`;
  return words.toLocaleString();
}

const DEFAULT_STATS: LibraryWeeklyStatsDTO = {
  minutes_total: 0,
  minutes_delta_pct: null,
  minutes_by_day: [
    { label: "Mon", minutes: 0, active: false },
    { label: "Tue", minutes: 0, active: false },
    { label: "Wed", minutes: 0, active: false },
    { label: "Thu", minutes: 0, active: false },
    { label: "Fri", minutes: 0, active: false },
    { label: "Sat", minutes: 0, active: false },
    { label: "Sun", minutes: 0, active: false },
  ],
  streak_current: 0,
  streak_best: 0,
  streak_freezes: 0,
  chapters_week: 0,
  words_week: 0,
  stories_completed: 0,
  reader_path: {
    tier_label: "Hearthside · Tier I",
    rank_name: "Wayfarer",
    xp: 0,
    next_rank_name: "Page Turner",
    xp_to_next: 500,
    seal_label: "Next Seal: Page Turner",
    seal_current: 0,
    seal_target: 25,
  },
};

export function LibraryWeeklyDash({
  stats,
  onOpenStats,
  onOpenActivity,
  onOpenReadingHistory,
}: {
  stats?: LibraryWeeklyStatsDTO;
  onOpenStats?: () => void;
  onOpenActivity?: () => void;
  onOpenReadingHistory?: () => void;
}) {
  const s = stats ?? DEFAULT_STATS;
  const maxMin = Math.max(1, ...s.minutes_by_day.map((d) => d.minutes));
  const peakIdx = s.minutes_by_day.reduce(
    (best, d, i, arr) => (d.minutes > arr[best].minutes ? i : best),
    0,
  );

  const tier = getStreakTier(s.streak_current);
  const ringR = 42;
  const ringC = 2 * Math.PI * ringR;
  const ringPct =
    s.streak_current <= 0
      ? 0
      : Math.min(1, Math.max(0.18, s.streak_current / tier.milestoneTarget));
  const ringOffset = ringC * (1 - ringPct);
  // Leading ember tip coordinates on the ring circumference (starting at -90deg top)
  const tipAngle = (ringPct * 360 - 90) * (Math.PI / 180);
  const tipX = 56 + ringR * Math.cos(tipAngle);
  const tipY = 56 + ringR * Math.sin(tipAngle);

  const sealPct = Math.max(
    0,
    Math.min(100, Math.round((s.reader_path.seal_current / Math.max(1, s.reader_path.seal_target)) * 100)),
  );

  return (
    <section className="lib-slab hw-lib-weekly" data-hw-section="library.weekly" aria-label="This Week">
      <header className="csh hw-lib-weekly__head">
        <h2 className="cst">This Week</h2>
        <div className="cshr">
          {onOpenStats ? (
            <button type="button" className="clay-pill section-link" onClick={onOpenStats}>
              Full stats
            </button>
          ) : null}
          {onOpenActivity ? (
            <button type="button" className="clay-pill section-link" onClick={onOpenActivity}>
              Activity history
            </button>
          ) : null}
        </div>
      </header>

      <div className="hw-lib-weekly__grid">
        {/* Left (0.92fr): Minutes read bar chart */}
        <article className="md-well hw-lib-stat-card hw-lib-minutes">
          <div className="hw-lib-stat-card__top">
            <span className="hw-lib-stat-card__lbl">Minutes read</span>
            {s.minutes_delta_pct !== null ? (
              <span className="hw-lib-stat-card__delta">
                {s.minutes_delta_pct >= 0 ? "+" : ""}
                {s.minutes_delta_pct}% vs last week
              </span>
            ) : null}
          </div>
          <div className="hw-lib-minutes__val">
            <b>{s.minutes_total.toLocaleString()}</b>
            <span>min</span>
          </div>
          <div className="hw-lib-bars" role="img" aria-label={`${s.minutes_total} minutes read this week`}>
            {s.minutes_by_day.map((day, idx) => {
              const hPct = day.minutes > 0 ? Math.max(18, Math.round((day.minutes / maxMin) * 100)) : 12;
              const isPeak = day.minutes > 0 && idx === peakIdx;
              return (
                <div key={day.label} className="hw-lib-bars__col">
                  <div className="hw-lib-bars__track">
                    <span
                      className={`hw-lib-bars__bar${isPeak ? " is-peak" : ""}${day.minutes > 0 ? " is-lit" : ""}`}
                      style={{ height: `${hPct}%` }}
                      title={`${day.label}: ${day.minutes} min`}
                    />
                  </div>
                  <span className="hw-lib-bars__day">{day.label}</span>
                </div>
              );
            })}
          </div>
        </article>

        {/* Center (1.6fr): Tiered Animated Reading Streak Ring + Hairline Weekly Volume Stack */}
        <article
          className={`md-well hw-lib-stat-card hw-lib-streak hw-lib-streak--${tier.id}`}
          data-streak-tier={tier.id}
        >
          <div className="hw-lib-stat-card__top">
            <span className="hw-lib-stat-card__lbl">Reading Streak</span>
            {onOpenReadingHistory ? (
              <button
                type="button"
                className="clay-pill section-link hw-lib-streak__hist-pill"
                onClick={onOpenReadingHistory}
              >
                Full reading history
              </button>
            ) : null}
          </div>

          <div className="hw-lib-streak__body">
            <div className="hw-lib-ring-wrap" aria-label={`${s.streak_current} day reading streak (${tier.label})`}>
              <span className="hw-lib-ring__aura" aria-hidden="true" />
              {tier.id === "blaze" || tier.id === "wildfire" ? (
                <span className="hw-lib-ring__corona" aria-hidden="true" />
              ) : null}
              <svg className="hw-lib-ring" viewBox="0 0 112 112" aria-hidden="true">
                <defs>
                  <linearGradient id="hwStreakGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                    <stop offset="0%" stopColor="var(--clink)" />
                    <stop offset="55%" stopColor="var(--cbtn)" />
                    <stop offset="100%" stopColor="var(--paper)" />
                  </linearGradient>
                  <linearGradient id="hwStreakWildGrad" x1="0%" y1="100%" x2="100%" y2="0%">
                    <stop offset="0%" stopColor="var(--cbtn)" />
                    <stop offset="50%" stopColor="var(--clink)" />
                    <stop offset="100%" stopColor="var(--paper)" />
                  </linearGradient>
                </defs>
                {/* Base recessed track */}
                <circle className="hw-lib-ring__track" cx="56" cy="56" r={ringR} fill="none" />
                {/* Soft under-glow arc */}
                {s.streak_current > 0 ? (
                  <circle
                    className="hw-lib-ring__glow-arc"
                    cx="56"
                    cy="56"
                    r={ringR}
                    fill="none"
                    stroke="url(#hwStreakGrad)"
                    strokeDasharray={ringC}
                    strokeDashoffset={ringOffset}
                    strokeLinecap="round"
                    transform="rotate(-90 56 56)"
                  />
                ) : null}
                {/* Crisp luminous progress arc */}
                <circle
                  className="hw-lib-ring__arc"
                  cx="56"
                  cy="56"
                  r={ringR}
                  fill="none"
                  stroke={tier.id === "wildfire" ? "url(#hwStreakWildGrad)" : "url(#hwStreakGrad)"}
                  strokeDasharray={ringC}
                  strokeDashoffset={ringOffset}
                  strokeLinecap="round"
                  transform="rotate(-90 56 56)"
                />
                {/* Bright leading ember spark at the tip of the arc */}
                {s.streak_current > 0 ? (
                  <g className="hw-lib-ring__tip">
                    <circle cx={tipX} cy={tipY} r="7" fill="var(--cbtn)" opacity="0.38" />
                    <circle cx={tipX} cy={tipY} r="3.8" fill="var(--paper)" />
                  </g>
                ) : null}
              </svg>
              {tier.id !== "dormant" ? (
                <span className="hw-lib-ring__sparks" aria-hidden="true">
                  <i className="hw-streak-ember hw-streak-ember--1" />
                  <i className="hw-streak-ember hw-streak-ember--2" />
                  <i className="hw-streak-ember hw-streak-ember--3" />
                  {tier.id === "blaze" || tier.id === "wildfire" ? (
                    <>
                      <i className="hw-streak-ember hw-streak-ember--4" />
                      <i className="hw-streak-ember hw-streak-ember--5" />
                    </>
                  ) : null}
                </span>
              ) : null}
              <div className="hw-lib-ring__center">
                <b className="hw-lib-ring__num">{s.streak_current}</b>
                <span className="hw-lib-ring__unit">{s.streak_current === 1 ? "day" : "days"}</span>
                <span className="hw-lib-ring__tier">{tier.label}</span>
              </div>
            </div>

            <dl className="hw-lib-vol">
              <div className="hw-lib-vol__row">
                <dt>Chapters read</dt>
                <dd>{s.chapters_week.toLocaleString()}</dd>
              </div>
              <div className="hw-lib-vol__row">
                <dt>Words read</dt>
                <dd>{formatCompactWords(s.words_week)}</dd>
              </div>
              <div className="hw-lib-vol__row">
                <dt>Stories completed</dt>
                <dd>{s.stories_completed.toLocaleString()}</dd>
              </div>
            </dl>
          </div>
        </article>

        {/* Right (0.98fr): Reader Path */}
        <article className="md-well hw-lib-stat-card hw-lib-path">
          <div className="hw-lib-stat-card__top">
            <span className="hw-lib-stat-card__lbl">Reader Path</span>
            <span className="hw-lib-path__tier">{s.reader_path.tier_label}</span>
          </div>

          <div className="hw-lib-path__head">
            <span className="hw-lib-path__seal" aria-hidden="true">
              <svg viewBox="0 0 40 40" width="38" height="38">
                <circle cx="20" cy="20" r="17" fill="none" stroke="currentColor" strokeWidth="1.4" opacity="0.65" />
                <polygon
                  points="20,6 23.8,16.2 34,20 23.8,23.8 20,34 16.2,23.8 6,20 16.2,16.2"
                  fill="currentColor"
                  opacity="0.9"
                />
                <circle cx="20" cy="20" r="3" fill="var(--well)" />
              </svg>
            </span>
            <div>
              <h3 className="hw-lib-path__rank">{s.reader_path.rank_name}</h3>
              <p className="hw-lib-path__xp">
                {s.reader_path.xp.toLocaleString()} XP · {s.reader_path.xp_to_next.toLocaleString()} XP to{" "}
                {s.reader_path.next_rank_name}
              </p>
            </div>
          </div>

          <div className="hw-lib-path__next">
            <div className="hw-lib-path__next-row">
              <span>{s.reader_path.seal_label}</span>
              <b>
                {s.reader_path.seal_current} / {s.reader_path.seal_target} ch
              </b>
            </div>
            <div
              className="lib-bar"
              role="progressbar"
              aria-label={s.reader_path.seal_label}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={sealPct}
            >
              <i style={{ width: `${sealPct}%` }} />
            </div>
          </div>
        </article>
      </div>
    </section>
  );
}
