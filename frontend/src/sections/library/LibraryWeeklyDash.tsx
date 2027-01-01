import { LIBRARY_DASH_COLORS } from "../../tokens/palettes/libraryScenes";
import { useEffect, useId, useState } from "react";
import { BadgeSeal } from "../../shared/h3/BadgeSeal";
import type { BadgeTier } from "../../shared/h3/badgeSymbols";
import type { LibraryWeeklyStatsDTO } from "../../types/library";

function parseReaderPathTier(tierLabel: string): BadgeTier {
  const upper = (tierLabel || "").toUpperCase();
  if (/\bIV\b|\bV\b|\b4\b|\b5\b/.test(upper)) return 4;
  if (/\bIII\b|\b3\b/.test(upper)) return 3;
  if (/\bII\b|\b2\b/.test(upper)) return 2;
  return 1;
}

type StreakTierId = "dormant" | "kindling" | "flame" | "blaze" | "wildfire";

type StreakTier = {
  id: StreakTierId;
  label: string;
  nextLabel: string;
  milestoneTarget: number;
};

function getStreakTier(days: number): StreakTier {
  if (days >= 30) {
    return { id: "wildfire", label: "Wildfire", nextLabel: "Wildfire Crown", milestoneTarget: 30 };
  }
  if (days >= 14) {
    return { id: "blaze", label: "Blazing Hearth", nextLabel: "Next: Wildfire", milestoneTarget: 30 };
  }
  if (days >= 7) {
    return { id: "flame", label: "Steady Flame", nextLabel: "Next: Blazing Hearth", milestoneTarget: 14 };
  }
  if (days >= 1) {
    return { id: "kindling", label: "Kindling", nextLabel: "Next: Steady Flame", milestoneTarget: 7 };
  }
  return { id: "dormant", label: "Unlit", nextLabel: "Next: Kindling", milestoneTarget: 1 };
}

/** Map streak days smoothly onto the 4-node ember trail (Kindling 1d -> Steady 7d -> Blazing 14d -> Wildfire 30d). */
function getEmberTrailPct(days: number): number {
  if (days <= 0) return 0;
  if (days < 7) return ((days - 1) / 6) * 33.33;
  if (days < 14) return 33.33 + ((days - 7) / 7) * 33.33;
  if (days < 30) return 66.66 + ((days - 14) / 16) * 33.34;
  return 100;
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

const TRAIL_NODES = [
  { id: "kindling" as const, label: "Kindling", threshold: 1 },
  { id: "flame" as const, label: "Steady Flame", threshold: 7 },
  { id: "blaze" as const, label: "Blazing · 14d", threshold: 14 },
  { id: "wildfire" as const, label: "Wildfire · 30d", threshold: 30 },
];

function StreakFlameSvg({ tier, uid }: { tier: StreakTierId; uid: string }) {
  const bedId = `hw-fbed-${uid}`;
  const outerId = `hw-fout-${uid}`;
  const midId = `hw-fmid-${uid}`;
  const coreId = `hw-fcore-${uid}`;
  const wildId = `hw-fwild-${uid}`;

  const bedRx = tier === "wildfire" ? 42 : tier === "blaze" ? 36 : 30;

  return (
    <svg
      viewBox="0 0 120 116"
      className={`hw-lib-flame__svg hw-lib-flame__svg--${tier}`}
      aria-hidden="true"
    >
      <defs>
        <radialGradient id={bedId} cx="50%" cy="50%" r="50%">
          <stop
            offset="0%"
            stopColor={tier === "dormant" ? LIBRARY_DASH_COLORS.c32 : tier === "wildfire" ? LIBRARY_DASH_COLORS.c24 : LIBRARY_DASH_COLORS.c33}
            stopOpacity={tier === "dormant" ? 0.45 : 0.95}
          />
          <stop
            offset="55%"
            stopColor={tier === "dormant" ? LIBRARY_DASH_COLORS.c34 : LIBRARY_DASH_COLORS.c35}
            stopOpacity={tier === "dormant" ? 0.3 : 0.6}
          />
          <stop offset="100%" stopColor={LIBRARY_DASH_COLORS.c01} stopOpacity={0} />
        </radialGradient>
        <linearGradient id={outerId} x1="60" y1="12" x2="60" y2="104" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stopColor={LIBRARY_DASH_COLORS.c02} />
          <stop offset="28%" stopColor={LIBRARY_DASH_COLORS.c03} />
          <stop offset="68%" stopColor={LIBRARY_DASH_COLORS.c04} />
          <stop offset="100%" stopColor={LIBRARY_DASH_COLORS.c05} />
        </linearGradient>
        <linearGradient id={midId} x1="60" y1="26" x2="60" y2="100" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stopColor={LIBRARY_DASH_COLORS.c06} />
          <stop offset="42%" stopColor={LIBRARY_DASH_COLORS.c07} />
          <stop offset="85%" stopColor={LIBRARY_DASH_COLORS.c08} />
          <stop offset="100%" stopColor={LIBRARY_DASH_COLORS.c09} />
        </linearGradient>
        <linearGradient id={coreId} x1="60" y1="48" x2="60" y2="96" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stopColor={LIBRARY_DASH_COLORS.c10} />
          <stop offset="55%" stopColor={LIBRARY_DASH_COLORS.c11} />
          <stop offset="100%" stopColor={LIBRARY_DASH_COLORS.c12} />
        </linearGradient>
        <linearGradient id={wildId} x1="60" y1="4" x2="60" y2="104" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stopColor={LIBRARY_DASH_COLORS.c13} />
          <stop offset="22%" stopColor={LIBRARY_DASH_COLORS.c14} />
          <stop offset="55%" stopColor={LIBRARY_DASH_COLORS.c15} />
          <stop offset="88%" stopColor={LIBRARY_DASH_COLORS.c16} />
          <stop offset="100%" stopColor={LIBRARY_DASH_COLORS.c17} />
        </linearGradient>
      </defs>

      {/* Ambient heat halo (replaces live feGaussianBlur on animated flame group) */}
      {tier === "kindling" ? (
        <ellipse cx="60" cy="82" rx="28" ry="26" fill={`url(#${bedId})`} opacity="0.32" />
      ) : null}
      {tier === "flame" ? (
        <ellipse cx="60" cy="74" rx="36" ry="34" fill={`url(#${bedId})`} opacity="0.38" />
      ) : null}
      {tier === "blaze" ? (
        <ellipse cx="60" cy="68" rx="44" ry="42" fill={`url(#${bedId})`} opacity="0.48" />
      ) : null}
      {tier === "wildfire" ? (
        <ellipse cx="60" cy="62" rx="52" ry="48" fill={`url(#${bedId})`} opacity="0.65" />
      ) : null}

      {/* Sculpted obsidian-and-coal ember bed */}
      <ellipse cx="60" cy="103" rx={bedRx} ry="9" fill={`url(#${bedId})`} />
      <path
        d="M38 103 Q49 97 60 99 Q71 97 82 103 Q70 108 60 107 Q50 108 38 103 Z"
        fill={LIBRARY_DASH_COLORS.c18}
        stroke={tier === "dormant" ? LIBRARY_DASH_COLORS.c36 : LIBRARY_DASH_COLORS.c37}
        strokeWidth="0.9"
      />
      {tier === "dormant" ? (
        <>
          <path d="M51 102 L58 100 L64 103 L69 101" stroke={LIBRARY_DASH_COLORS.c19} strokeWidth="1.2" strokeLinecap="round" opacity="0.65" />
          <circle cx="58" cy="100" r="1.4" fill={LIBRARY_DASH_COLORS.c20} opacity="0.5" />
          {/* Faint curling ash wisp */}
          <path d="M59 95 C56 86 64 81 60 72 C58 67 61 63 63 59" fill="none" stroke={LIBRARY_DASH_COLORS.c21} strokeWidth="1.6" strokeLinecap="round" opacity="0.42" />
          <path d="M64 96 C67 89 62 84 65 78" fill="none" stroke={LIBRARY_DASH_COLORS.c22} strokeWidth="1.2" strokeLinecap="round" opacity="0.32" />
        </>
      ) : (
        <>
          <path d="M46 102 Q53 98 60 101 Q67 98 74 102" stroke={LIBRARY_DASH_COLORS.c23} strokeWidth="1.6" strokeLinecap="round" opacity="0.75" />
          <ellipse cx="60" cy="101" rx={tier === "wildfire" ? 18 : 13} ry="3.2" fill={LIBRARY_DASH_COLORS.c24} opacity={tier === "kindling" ? 0.45 : 0.75} />
        </>
      )}

      {/* Tier 1: Kindling (1-6d) */}
      {tier === "kindling" ? (
        <g className="hw-lib-flame__tongue">
          <path
            d="M60 54 C62 65 72 71 73 84 C73.5 93 67.5 100 60 100 C52.5 100 46.5 93 47 84 C48 75 53 70 55 63 C56.5 67 57.5 68 57.5 68 C57.5 68 58.2 60 60 54 Z"
            fill={`url(#${outerId})`}
          />
          <path
            d="M60 65 C62.5 73 68 78 68.2 86.5 C68.4 93 64.5 97.5 60 97.5 C55.5 97.5 51.6 93 51.8 86.5 C52 79.5 56.5 74 60 65 Z"
            fill={`url(#${midId})`}
          />
          <polygon points="60,76 64.2,86 60,94 55.8,86" fill={`url(#${coreId})`} />
        </g>
      ) : null}

      {/* Tier 2: Steady Flame (7-13d) */}
      {tier === "flame" ? (
        <g className="hw-lib-flame__tongue">
          <path d="M44 72 C40 80 41 91 48 97 C45 90 46 82 50 76 Z" fill={`url(#${outerId})`} opacity="0.88" />
          <path
            d="M61 32 C64 47 78 57 79 76 C79.5 90 71 100 60 100 C49 100 40.5 90 41 76 C42 62 51 54 53.5 43 C56 49 58 51 58 51 C58 51 58.5 40 61 32 Z"
            fill={`url(#${outerId})`}
          />
          <path
            d="M60 47 C64 59 73 66 73.5 80 C73.8 90 67.5 97.5 60 97.5 C52.5 97.5 46.2 90 46.5 80 C47 69 54.5 60 60 47 Z"
            fill={`url(#${midId})`}
          />
          <polygon points="60,64 66.5,80 60,93 53.5,80" fill={`url(#${coreId})`} />
          <polygon points="60,64 66.5,80 60,80" fill={LIBRARY_DASH_COLORS.c10} opacity="0.5" />
        </g>
      ) : null}

      {/* Tier 3: Blazing Hearth (14-29d) */}
      {tier === "blaze" ? (
        <g className="hw-lib-flame__tongue">
          <path d="M34 52 C29 66 32 84 44 96 C41 84 42 73 48 64 C42 66 38 61 34 52 Z" fill={`url(#${outerId})`} />
          <path d="M87 48 C91 63 87 83 75 96 C79 84 78 72 72 62 C78 65 83 59 87 48 Z" fill={`url(#${outerId})`} />
          <path
            d="M58 14 C63 32 81 44 83 68 C84 86 74 100 60 100 C46 100 36 86 37 68 C38 52 49 41 51 27 C54 34 56 37 56 37 C56 37 55.5 23 58 14 Z"
            fill={`url(#${outerId})`}
          />
          <path d="M68 24 C72 37 78 46 77 62 C74 53 69 47 65 40 C67 34 67.5 29 68 24 Z" fill={`url(#${midId})`} opacity="0.9" />
          <path
            d="M60 35 C66 50 76 60 76.5 76 C77 89 69.5 97.5 60 97.5 C50.5 97.5 43 89 43.5 76 C44 62 53 51 60 35 Z"
            fill={`url(#${midId})`}
          />
          <polygon points="60,55 68.5,76 60,92 51.5,76" fill={`url(#${coreId})`} />
          <polygon points="60,55 68.5,76 60,76" fill={LIBRARY_DASH_COLORS.c10} opacity="0.55" />
        </g>
      ) : null}

      {/* Tier 4: Wildfire (30+d) */}
      {tier === "wildfire" ? (
        <g className="hw-lib-flame__tongue">
          <path d="M22 44 C18 62 24 84 40 97 C34 83 34 70 41 58 C33 61 27 54 22 44 Z" fill={`url(#${wildId})`} />
          <path d="M98 40 C102 59 95 83 79 97 C85 83 86 69 78 56 C86 60 93 52 98 40 Z" fill={`url(#${wildId})`} />
          <path d="M36 22 C35 38 42 49 44 64 C37 54 32 45 31 35 C33 30 34.5 26 36 22 Z" fill={`url(#${wildId})`} />
          <path d="M84 20 C86 36 79 48 76 63 C83 53 88 44 89 33 C87 28 85.5 24 84 20 Z" fill={`url(#${wildId})`} />
          <path
            d="M62 4 C68 25 87 39 89 65 C90 86 77 101 60 101 C43 101 30 86 31 65 C33 45 47 33 50 16 C54 25 57 29 57 29 C57 29 58 14 62 4 Z"
            fill={`url(#${wildId})`}
          />
          <path
            d="M60 22 C68 41 81 53 81.5 73 C82 88 72 98 60 98 C48 98 38 88 38.5 73 C39 55 51 42 60 22 Z"
            fill={`url(#${midId})`}
          />
          <path d="M44 48 C48 59 51 67 50 78 C44 70 42 60 44 48 Z" fill={LIBRARY_DASH_COLORS.c25} opacity="0.65" />
          <path d="M76 46 C72 58 69 66 70 78 C76 69 78 59 76 46 Z" fill={LIBRARY_DASH_COLORS.c25} opacity="0.65" />
          <polygon points="60,44 71,72 60,92 49,72" fill={`url(#${coreId})`} />
          <polygon points="60,44 71,72 60,72" fill={LIBRARY_DASH_COLORS.c10} opacity="0.72" />
        </g>
      ) : null}

      {/* Static accent sparks scaled by tier (animated CSS cinders float on top) */}
      {tier === "kindling" ? (
        <>
          <circle cx="50" cy="52" r="1.7" fill={LIBRARY_DASH_COLORS.c26} opacity="0.85" />
          <circle cx="71" cy="46" r="1.4" fill={LIBRARY_DASH_COLORS.c27} opacity="0.7" />
        </>
      ) : null}
      {tier === "flame" ? (
        <>
          <circle cx="43" cy="46" r="2" fill={LIBRARY_DASH_COLORS.c26} opacity="0.9" />
          <circle cx="78" cy="39" r="1.8" fill={LIBRARY_DASH_COLORS.c28} opacity="0.8" />
          <circle cx="54" cy="24" r="1.5" fill={LIBRARY_DASH_COLORS.c29} opacity="0.85" />
          <polygon points="73,54 75,56.5 73,59 71,56.5" fill={LIBRARY_DASH_COLORS.c26} opacity="0.75" />
        </>
      ) : null}
      {tier === "blaze" ? (
        <>
          <polygon points="36,36 38.5,39.5 36,43 33.5,39.5" fill={LIBRARY_DASH_COLORS.c26} opacity="0.95" />
          <polygon points="84,32 86.5,35 84,38 81.5,35" fill={LIBRARY_DASH_COLORS.c30} opacity="0.9" />
          <circle cx="48" cy="18" r="2.1" fill={LIBRARY_DASH_COLORS.c31} opacity="0.9" />
          <circle cx="75" cy="16" r="1.7" fill={LIBRARY_DASH_COLORS.c26} opacity="0.8" />
          <circle cx="28" cy="64" r="1.6" fill={LIBRARY_DASH_COLORS.c03} opacity="0.75" />
          <circle cx="92" cy="60" r="1.8" fill={LIBRARY_DASH_COLORS.c26} opacity="0.8" />
        </>
      ) : null}
      {tier === "wildfire" ? (
        <>
          <polygon points="24,26 27,30 24,34 21,30" fill={LIBRARY_DASH_COLORS.c29} />
          <polygon points="96,22 99,26 96,30 93,26" fill={LIBRARY_DASH_COLORS.c26} />
          <polygon points="44,10 46.5,13.5 44,17 41.5,13.5" fill={LIBRARY_DASH_COLORS.c10} opacity="0.95" />
          <polygon points="78,10 80.5,13 78,16 75.5,13" fill={LIBRARY_DASH_COLORS.c14} />
          <circle cx="16" cy="58" r="2.2" fill={LIBRARY_DASH_COLORS.c28} opacity="0.9" />
          <circle cx="104" cy="54" r="2.2" fill={LIBRARY_DASH_COLORS.c26} opacity="0.9" />
          <circle cx="32" cy="14" r="1.8" fill={LIBRARY_DASH_COLORS.c03} opacity="0.85" />
          <circle cx="88" cy="14" r="1.6" fill={LIBRARY_DASH_COLORS.c31} opacity="0.9" />
        </>
      ) : null}
    </svg>
  );
}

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
  const flameUid = useId().replace(/:/g, "");
  const [badgeReady, setBadgeReady] = useState(
    () => typeof window !== "undefined" && typeof (window as { hwRenderBadgeSvg?: unknown }).hwRenderBadgeSvg === "function",
  );
  useEffect(() => {
    if (badgeReady) return;
    const check = () => {
      if (typeof (window as { hwRenderBadgeSvg?: unknown }).hwRenderBadgeSvg === "function") {
        setBadgeReady(true);
        return true;
      }
      return false;
    };
    if (check()) return;
    window.addEventListener("load", check, { once: true });
    const timer = window.setInterval(() => {
      if (check()) window.clearInterval(timer);
    }, 120);
    const stop = window.setTimeout(() => window.clearInterval(timer), 4000);
    return () => {
      window.removeEventListener("load", check);
      window.clearInterval(timer);
      window.clearTimeout(stop);
    };
  }, [badgeReady]);

  const s = stats ?? DEFAULT_STATS;
  const readerPathTier = (
    s.reader_path.tier && s.reader_path.tier >= 1 && s.reader_path.tier <= 4
      ? s.reader_path.tier
      : parseReaderPathTier(s.reader_path.tier_label)
  ) as BadgeTier;
  const maxMin = Math.max(1, ...s.minutes_by_day.map((d) => d.minutes));
  const peakIdx = s.minutes_by_day.reduce(
    (best, d, i, arr) => (d.minutes > arr[best].minutes ? i : best),
    0,
  );

  const tier = getStreakTier(s.streak_current);
  const trailPct = getEmberTrailPct(s.streak_current);
  const sealPct = Math.max(
    0,
    Math.min(100, Math.round((s.reader_path.seal_current / Math.max(1, s.reader_path.seal_target)) * 100)),
  );

  const trailReadout =
    tier.id === "wildfire"
      ? `${s.streak_current} days`
      : `${s.streak_current} / ${tier.milestoneTarget} ${tier.milestoneTarget === 1 ? "day" : "days"}`;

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

        {/* Center (1.65fr): Living 5-Tier Flame, Ember Milestone Trail & Hairline Volume Stack */}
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
            <div className="hw-lib-streak__left">
              <div className="hw-lib-streak__hero">
                <div
                  className="hw-lib-flame"
                  role="img"
                  aria-label={`${s.streak_current} day reading streak (${tier.label})`}
                >
                  <span className="hw-lib-flame__aura" aria-hidden="true" />
                  <StreakFlameSvg tier={tier.id} uid={flameUid} />
                  {tier.id !== "dormant" ? (
                    <span className="hw-lib-flame__sparks" aria-hidden="true">
                      <i className="hw-streak-ember hw-streak-ember--1" />
                      <i className="hw-streak-ember hw-streak-ember--2" />
                      {tier.id !== "kindling" ? (
                        <i className="hw-streak-ember hw-streak-ember--3" />
                      ) : null}
                      {tier.id === "blaze" || tier.id === "wildfire" ? (
                        <>
                          <i className="hw-streak-ember hw-streak-ember--4" />
                          <i className="hw-streak-ember hw-streak-ember--5" />
                        </>
                      ) : null}
                      {tier.id === "wildfire" ? (
                        <i className="hw-streak-ember hw-streak-ember--6" />
                      ) : null}
                    </span>
                  ) : null}
                </div>

                <div className="hw-lib-streak__readout">
                  <div className="hw-lib-streak__numline">
                    <b className="hw-lib-streak__num">{s.streak_current}</b>
                    <span className="hw-lib-streak__unit">{s.streak_current === 1 ? "day" : "days"}</span>
                  </div>
                  <div className="hw-lib-streak__subrow">
                    <span className="hw-lib-streak__meta-chip hw-lib-streak__meta-chip--best">
                      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.45" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <path d="M5 2.5h6v4.2a3 3 0 0 1-6 0V2.5Z" />
                        <path d="M5 4H3a1.5 1.5 0 0 0 0 3h2M11 4h2a1.5 1.5 0 0 1 0 3h-2M8 9.7V13M5.5 13h5" />
                      </svg>
                      Best <b>{s.streak_best}</b>
                    </span>
                    <span className="hw-lib-streak__meta-chip hw-lib-streak__meta-chip--freeze" title="Streak freezes available">
                      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" aria-hidden="true">
                        <path d="M8 2v12M2.8 5l10.4 6M13.2 5L2.8 11" />
                      </svg>
                      <b>{s.streak_freezes}</b>
                    </span>
                  </div>
                </div>
              </div>

              <div className="hw-lib-trail">
                <div className="hw-lib-trail__top">
                  <b>{trailReadout}</b>
                </div>
                <div
                  className="hw-lib-trail__rail"
                  role="progressbar"
                  aria-label="Reading streak tier progress"
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-valuenow={Math.round(trailPct)}
                >
                  <span className="hw-lib-trail__bg" aria-hidden="true" />
                  <span
                    className="hw-lib-trail__fill"
                    style={{ width: `${trailPct}%` }}
                    aria-hidden="true"
                  />
                  <div className="hw-lib-trail__nodes" aria-hidden="true">
                    {TRAIL_NODES.map((node) => {
                      const isActive = tier.id === node.id;
                      const isLit = s.streak_current >= node.threshold;
                      return (
                        <span
                          key={node.id}
                          className={`hw-lib-trail__node${isActive ? " is-active" : isLit ? " is-lit" : ""}`}
                        />
                      );
                    })}
                  </div>
                </div>
                <div className="hw-lib-trail__labels">
                  {TRAIL_NODES.map((node) => {
                    const isActive = tier.id === node.id;
                    const isLit = s.streak_current >= node.threshold;
                    return (
                      <span
                        key={node.id}
                        className={isActive ? "is-active" : isLit ? "is-lit" : undefined}
                      >
                        {node.label}
                      </span>
                    );
                  })}
                </div>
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

        {/* Right (0.96fr): Reader Path */}
        <article className="md-well hw-lib-stat-card hw-lib-path">
          <div className="hw-lib-stat-card__top">
            <span className="hw-lib-stat-card__lbl">Reader Path</span>
            <span className="hw-lib-path__tier">{s.reader_path.tier_label}</span>
          </div>

          <div className="hw-lib-path__head">
            <span className="hw-lib-path__seal">
              <BadgeSeal
                key={badgeReady ? "r" : "p"}
                symbol="reader_chapters"
                tier={readerPathTier}
                size={74}
                label={`${s.reader_path.rank_name} — ${s.reader_path.tier_label} badge`}
              />
            </span>
            <div className="hw-lib-path__copy">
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
