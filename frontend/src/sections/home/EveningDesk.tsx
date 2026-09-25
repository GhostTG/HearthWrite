import { useMemo, type CSSProperties } from "react";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import { ContinueCard } from "../../components/ContinueCard";
import { hwBootUrl } from "../../lib/siteHref";
import { usePhone } from "../../phone";
import { EmberCore, Vessel } from "../../visual";
import type {
  ContinueDTO,
  HeroSlideDTO,
  PromptDTO,
  ReadingRitualDTO,
} from "../../types/home";
import { PromptDoorArt } from "./WeeklyPromptPanel";
import { ContinueNightWindow } from "./ContinueNightWindow";
import "./evening-desk.css";

type EveningDeskProps = {
  slides: HeroSlideDTO[];
  ritual?: ReadingRitualDTO | null;
  prompt: PromptDTO;
  continueItems?: ContinueDTO[];
};

const DAY_LABELS = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

function shortChapter(label?: string): string {
  const raw = (label || "").trim();
  if (!raw) return "";
  const match = raw.match(/ch(?:apter)?\.?\s*(\d+)/i);
  if (match) return `Ch. ${match[1]}`;
  return raw.length > 18 ? `${raw.slice(0, 16)}…` : raw;
}

function streakTier(days: number): { key: string; label: string } {
  if (days >= 30) return { key: "inferno", label: "Inferno" };
  if (days >= 14) return { key: "blaze", label: "Blaze" };
  if (days >= 7) return { key: "hearth", label: "Hearth" };
  if (days >= 3) return { key: "ember", label: "Ember" };
  if (days >= 1) return { key: "kindling", label: "Kindling" };
  return { key: "cold", label: "Cold" };
}

function streakHeat(days: number): number {
  if (days <= 0) return 0;
  return Math.min(1, days / 30);
}

/**
 * Flat geometric poster art — two books leaning on the right edge,
 * charcoal/cream faces with an ember pool that CSS intensity drives.
 * Same language as PromptDoorArt / GenreStageArt (filled shapes, not outlines).
 */
function StreakBooksArt() {
  return (
    <svg
      className="hw-evening-desk__streak-books"
      viewBox="0 0 200 160"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
      focusable="false"
      preserveAspectRatio="xMaxYMid meet"
    >
      <path
        d="M58 6 H186 Q196 6 196 16 V138 Q196 148 186 148 H68
           C92 112 88 42 58 6 Z"
        fill="rgba(33, 27, 22, 0.1)"
      />

      <ellipse cx="142" cy="148" rx="54" ry="6" fill="rgba(33, 27, 22, 0.22)" />
      <path d="M38 146 H190 Q198 146 198 151 V156 Q198 160 190 160 H38 Z" fill="rgba(33, 27, 22, 0.3)" />
      <path
        d="M46 146 H190"
        fill="none"
        stroke="rgba(252, 250, 247, 0.36)"
        strokeWidth="1.5"
        strokeLinecap="square"
      />

      <g className="hw-evening-desk__streak-flame">
        <ellipse cx="142" cy="138" rx="44" ry="9" fill="rgba(196, 90, 34, 0.4)" />
        <ellipse cx="142" cy="134" rx="28" ry="6" fill="rgba(251, 146, 60, 0.52)" />
        <path
          d="M120 136
             C112 112 124 94 136 86
             C142 98 148 98 154 86
             C166 94 176 112 166 136
             Z"
          fill="#8b2e0a"
        />
        <path
          d="M126 136
             C120 118 128 104 140 96
             C144 106 150 106 154 96
             C164 104 170 118 164 136
             Z"
          fill="#c45a22"
        />
        <path
          d="M132 136
             C128 122 134 112 142 104
             C146 114 152 114 156 104
             C164 112 168 122 164 136
             Z"
          fill="#f59e0b"
        />
        <path
          d="M138 136
             C136 126 140 118 146 112
             C150 120 154 120 158 112
             C162 118 166 126 164 136
             Z"
          fill="#fde68a"
        />
      </g>

      <g transform="rotate(-7 168 148)">
        <rect x="146" y="2" width="44" height="146" fill="#1c1612" />
        <rect x="146" y="2" width="10" height="146" fill="#c45a22" />
        <rect x="156" y="2" width="4" height="146" fill="rgba(252, 250, 247, 0.82)" />
        <rect x="160" y="2" width="30" height="146" fill="#2a2118" />
        <rect x="165" y="16" width="18" height="7" fill="rgba(252, 250, 247, 0.18)" />
        <rect x="165" y="30" width="14" height="2.5" fill="rgba(252, 250, 247, 0.12)" />
        <rect x="165" y="38" width="11" height="2.5" fill="rgba(252, 250, 247, 0.1)" />
      </g>

      <g transform="rotate(6 118 148)">
        <rect x="84" y="28" width="48" height="120" fill="#14110e" />
        <rect x="84" y="28" width="10" height="120" fill="#8b3a12" />
        <rect x="94" y="28" width="4" height="120" fill="rgba(252, 250, 247, 0.88)" />
        <rect x="98" y="28" width="34" height="120" fill="#221a14" />
        <rect x="104" y="42" width="22" height="6" fill="rgba(252, 250, 247, 0.2)" />
        <rect x="104" y="54" width="17" height="2.5" fill="rgba(252, 250, 247, 0.12)" />
        <path
          d="M108 92 H130 M108 100 H124"
          fill="none"
          stroke="rgba(196, 90, 34, 0.7)"
          strokeWidth="2"
          strokeLinecap="square"
        />
      </g>

      <g className="hw-evening-desk__streak-sparks">
        <circle cx="104" cy="100" r="1.9" fill="#fb923c" />
        <circle cx="120" cy="82" r="1.5" fill="#fbbf24" />
        <circle cx="136" cy="68" r="1.7" fill="#fb923c" />
        <circle cx="152" cy="52" r="1.2" fill="#ef4444" />
        <circle cx="144" cy="90" r="1.5" fill="#f59e0b" />
        <circle cx="160" cy="74" r="1.1" fill="#fde68a" />
      </g>
    </svg>
  );
}

function CoverFace({
  title,
  cover,
}: {
  title: string;
  cover?: string;
}) {
  const style = cover
    ? ({ backgroundImage: `url("${cover}")` } as CSSProperties)
    : undefined;
  return (
    <span
      className="hw-evening-desk__face"
      style={style}
      role="img"
      aria-label={title}
    />
  );
}

export function EveningDesk({
  slides,
  ritual,
  prompt,
  continueItems = [],
}: EveningDeskProps) {
  const phone = usePhone();
  const queue = useMemo(() => continueItems.slice(0, 4), [continueItems]);
  const primaryContinue = queue[0] ?? null;
  const alsoItems = queue.slice(1);

  const featured = useMemo(
    () => slides.find((slide) => !slide.story.is_dummy) ?? slides[0] ?? null,
    [slides],
  );

  const days = ritual?.streak_days ?? 0;
  const marks = (
    ritual?.week_marks?.length === 7
      ? ritual.week_marks
      : Array.from({ length: 7 }, (_, i) => (i < Math.min(7, Math.max(0, days)) ? 1 : 0))
  ).map((v) => (v ? 1 : 0));
  const tier = streakTier(days);
  const heat = streakHeat(days);

  const fromContinue = Boolean(primaryContinue);
  const cover = fromContinue ? primaryContinue?.cover : featured?.story.cover;
  const title = fromContinue ? primaryContinue?.title : featured?.story.title;
  const excerpt = fromContinue
    ? primaryContinue?.chapter_preview
    : featured?.story.excerpt;
  const readUrl = fromContinue
    ? primaryContinue?.url || "#"
    : featured?.read_now_url || featured?.story.chapter_url || featured?.story.url || "#";
  const storyUrl = fromContinue
    ? primaryContinue?.url || readUrl
    : featured?.story.url || readUrl;
  const chapterLabel = shortChapter(
    fromContinue
      ? primaryContinue?.last_chapter
      : featured?.story.last_chapter || featured?.status,
  );
  const continueCta = chapterLabel ? `Continue ${chapterLabel}` : "Continue reading";
  const hasPrimary = Boolean(title);
  const streakAria =
    days <= 0 ? "Reading streak" : days === 1 ? "1-day streak" : `${days}-day streak`;

  const weekMarks = (
    <div className="hw-evening-desk__week" aria-hidden="true">
      {DAY_LABELS.map((label, i) => (
        <div key={`${label}-${i}`} className="hw-evening-desk__day">
          <span
            className={`hw-evening-desk__ember${marks[i] ? " is-on" : ""}`}
            style={
              marks[i]
                ? ({
                    animationDelay: `${i * 0.08}s`,
                    ["--hw-ember-delay" as string]: `${i * 0.14}s`,
                  } as CSSProperties)
                : undefined
            }
          >
            {marks[i] ? (
              <>
                <EmberCore heat={Math.max(0.38, heat)} className="hw-ember-core--well" />
                <span className="hw-evening-desk__ember-speck hw-evening-desk__ember-speck--a" />
                <span className="hw-evening-desk__ember-speck hw-evening-desk__ember-speck--b" />
              </>
            ) : null}
          </span>
          <span className="hw-evening-desk__day-label">{label}</span>
        </div>
      ))}
    </div>
  );

  const promptUrl = prompt.url || hwBootUrl("arenaUrl", "/writing-arena/");
  const promptTitle = prompt.title?.trim() || "This week's invitation";
  const promptQuote =
    prompt.excerpt?.trim() ||
    "A new Weekly Prompt will appear here soon.";
  const libraryUrl = ritual?.library_url || hwBootUrl("libraryUrl", "/library/");
  const streakHref = phone
    ? (ritual?.continue_url || ritual?.library_url || "").trim()
    : "";
  const streakIsLink = streakHref !== "" && streakHref !== "#";
  const streakClass = `hw-evening-desk__streak hw-evening-desk__streak--${tier.key}${days <= 0 ? " is-empty" : ""}`;
  const streakStyle = {
    ["--hw-streak-heat" as string]: heat.toFixed(3),
  } as CSSProperties;
  const streakInner = (
    <>
      <div className="hw-evening-desk__streak-glow" aria-hidden="true" />
      <div className="hw-evening-desk__streak-art" aria-hidden="true">
        <StreakBooksArt />
      </div>
      {days >= 3 ? (
        <div className="hw-evening-desk__streak-rise" aria-hidden="true">
          <span className="hw-evening-desk__streak-coal hw-evening-desk__streak-coal--1" />
          <span className="hw-evening-desk__streak-coal hw-evening-desk__streak-coal--2" />
          <span className="hw-evening-desk__streak-coal hw-evening-desk__streak-coal--3" />
          {days >= 7 ? (
            <span className="hw-evening-desk__streak-coal hw-evening-desk__streak-coal--4" />
          ) : null}
          {days >= 14 ? (
            <span className="hw-evening-desk__streak-coal hw-evening-desk__streak-coal--5" />
          ) : null}
          {days >= 30 ? (
            <span className="hw-evening-desk__streak-coal hw-evening-desk__streak-coal--6" />
          ) : null}
        </div>
      ) : null}
      <div className="hw-evening-desk__streak-body">
        <Text variant="label" as="p" className="hw-evening-desk__side-kicker">
          Reading streak
        </Text>
        <div className="hw-evening-desk__streak-row">
          {days > 0 ? (
            <div className="hw-evening-desk__streak-metric">
              <strong className="hw-evening-desk__streak-days">{days}</strong>
              <div className="hw-evening-desk__streak-meta">
                <span className="hw-evening-desk__streak-unit">
                  {days === 1 ? "day lit" : "days lit"}
                </span>
                <span className="hw-evening-desk__streak-tier">{tier.label}</span>
              </div>
            </div>
          ) : (
            <p className="hw-evening-desk__streak-cold">Light a coal tonight</p>
          )}
          {weekMarks}
        </div>
      </div>
    </>
  );

  return (
    <section data-hw-section="home.evening-desk" className="hw-evening-desk" aria-label="Evening desk">
      <div className="hw-evening-desk__table">
        <article className="hw-evening-desk__book">
          {hasPrimary ? (
            <div className="hw-evening-desk__continue-stack">
              <a className="hw-evening-desk__cover" href={storyUrl} aria-label={title}>
                <CoverFace title={title || ""} cover={cover} />
              </a>
              <div className="hw-evening-desk__book-copy">
                <div className="hw-evening-desk__night-inset" aria-hidden="true">
                  <ContinueNightWindow
                    preserveAspectRatio={phone ? "xMidYMid meet" : "xMaxYMax meet"}
                  />
                </div>
                <Text variant="title" as="h2" className="hw-evening-desk__title">
                  {title}
                </Text>
                <p className="hw-evening-desk__kicker">Open on the table</p>
                {excerpt ? <p className="hw-evening-desk__deck">{excerpt}</p> : null}
                <div className="hw-evening-desk__ctas">
                  <Button href={readUrl} size="small" className="hw-evening-desk__continue">
                    {continueCta}
                  </Button>
                </div>
              </div>
            </div>
          ) : (
            <Vessel
              motif="orbit"
              label="Pick up a serial and it will wait here."
              className="hw-evening-desk__vessel"
            />
          )}
        </article>

        <div className="hw-evening-desk__side">
          {streakIsLink ? (
            <a
              className={streakClass}
              href={streakHref}
              data-streak-tier={tier.key}
              data-streak-days={String(days)}
              style={streakStyle}
              aria-label={streakAria}
            >
              {streakInner}
            </a>
          ) : (
            <aside
              className={streakClass}
              data-streak-tier={tier.key}
              data-streak-days={String(days)}
              style={streakStyle}
              aria-label={streakAria}
            >
              {streakInner}
            </aside>
          )}

          <aside className="hw-evening-desk__prompt" aria-label="Weekly prompt">
            <div className="hw-evening-desk__prompt-art" aria-hidden="true">
              <PromptDoorArt />
            </div>
            <div className="hw-evening-desk__prompt-body">
              <Text variant="label" as="p" className="hw-evening-desk__side-kicker">
                Weekly prompt
              </Text>
              <Text variant="title" as="h3" className="hw-evening-desk__side-title">
                {promptTitle}
              </Text>
              <blockquote className="hw-evening-desk__quote">“{promptQuote}”</blockquote>
              <a className="hw-evening-desk__invite-link" href={promptUrl}>
                Submit to the arena →
              </a>
            </div>
          </aside>
        </div>

        <div className="hw-evening-desk__also" aria-label="More continue reading">
          <p className="hw-evening-desk__also-title">Continue Reading</p>
          {alsoItems.length ? (
            <div className="hw-evening-desk__also-rail">
              {alsoItems.map((item, index) => (
                <ContinueCard
                  key={item.id ?? `${item.url}-${index}`}
                  item={item}
                />
              ))}
            </div>
          ) : (
            <div className="hw-evening-desk__also-empty">
              <a className="hw-evening-desk__also-link" href={libraryUrl}>
                Open library
              </a>
              <span className="hw-evening-desk__also-hint">Stories you start will gather here</span>
            </div>
          )}
        </div>
      </div>
    </section>
  );
}
