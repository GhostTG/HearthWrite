import type { CSSProperties } from "react";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { useMediaMax } from "../../lib/useSwipeNav";
import type { ReadingRitualDTO } from "../../types/home";
import { EmberCore } from "../../visual";
import "./reading-streak-section.css";

type ReadingStreakSectionProps = {
  ritual?: ReadingRitualDTO | null;
};

const DAY_LABELS = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

function streakTier(days: number): { key: string; label: string } {
  if (days >= 30) return { key: "inferno", label: "Inferno" };
  if (days >= 14) return { key: "blaze", label: "Blaze" };
  if (days >= 7) return { key: "hearth", label: "Hearth" };
  if (days >= 3) return { key: "ember", label: "Ember" };
  return { key: "kindling", label: "Kindling" };
}

/** 0–1 heat used for continuous glow / particle intensity (caps at 30 days). */
function streakHeat(days: number): number {
  if (days <= 0) return 0;
  return Math.min(1, days / 30);
}

export function ReadingStreakSection({ ritual }: ReadingStreakSectionProps) {
  const compact = useMediaMax(900);
  const days = ritual?.streak_days ?? 0;
  const marks = (
    ritual?.week_marks?.length === 7
      ? ritual.week_marks
      : Array.from({ length: 7 }, () => 0)
  ).map((v) => (v ? 1 : 0));
  const continueUrl = ritual?.continue_url || ritual?.library_url || "/library/";
  const countLabel =
    days <= 0
      ? compact
        ? "Start streak"
        : "Start a streak"
      : days === 1
        ? compact
          ? "1 day"
          : "1-day streak"
        : compact
          ? `${days} days`
          : `${days}-day streak`;
  const ctaLabel = days > 0 ? (compact ? "Keep lit" : "Keep it lit") : compact ? "Begin" : "Begin today";
  const tier = streakTier(days);
  const heat = streakHeat(days);
  const litCount = marks.filter(Boolean).length;
  const showEmbers = days >= 5;
  const showSparks = days >= 5;
  const showFlare = days >= 10;
  const showInfernoAura = days >= 21;

  return (
    <section
      data-hw-section="home.streak"
      data-streak-tier={tier.key}
      data-streak-days={String(days)}
      className={`hw-reading-streak hw-reading-streak--banner hw-reading-streak--${tier.key}${days <= 0 ? " hw-reading-streak--empty" : ""}`}
      style={
        {
          ["--hw-streak-heat" as string]: heat.toFixed(3),
          ["--hw-streak-days" as string]: String(days),
        } as CSSProperties
      }
      aria-label={`Reading streak: ${days <= 0 ? "Start a streak" : days === 1 ? "1-day streak" : `${days}-day streak`}`}
    >
      <div className="hw-reading-streak__glow" aria-hidden="true" />
      <div className="hw-reading-streak__heat-wash" aria-hidden="true" />
      {showEmbers ? (
        <div className="hw-reading-streak__embers" aria-hidden="true">
          <span className="hw-reading-streak__ember hw-reading-streak__ember--1" />
          <span className="hw-reading-streak__ember hw-reading-streak__ember--2" />
          <span className="hw-reading-streak__ember hw-reading-streak__ember--3" />
          {showFlare ? <span className="hw-reading-streak__ember hw-reading-streak__ember--4" /> : null}
          {showInfernoAura ? <span className="hw-reading-streak__ember hw-reading-streak__ember--5" /> : null}
        </div>
      ) : null}
      {showFlare ? <div className="hw-reading-streak__flare" aria-hidden="true" /> : null}

      <div className="hw-reading-streak__metric">
        <span className="hw-reading-streak__flame" aria-hidden="true">
          <span className="hw-reading-streak__flame-ring" />
          {showInfernoAura ? <span className="hw-reading-streak__flame-halo" /> : null}
          <span className="hw-reading-streak__flame-core">
            <Icon name="flame" />
          </span>
          {showSparks ? (
            <>
              <span className="hw-reading-streak__spark hw-reading-streak__spark--a" />
              <span className="hw-reading-streak__spark hw-reading-streak__spark--b" />
              {showFlare ? <span className="hw-reading-streak__spark hw-reading-streak__spark--c" /> : null}
              {showInfernoAura ? <span className="hw-reading-streak__spark hw-reading-streak__spark--d" /> : null}
            </>
          ) : null}
        </span>
        <div className="hw-reading-streak__copy">
          <Text variant="title" as="p" className="hw-reading-streak__count">
            <strong>{countLabel}</strong>
          </Text>
          <span className="hw-reading-streak__tier">{tier.label}</span>
        </div>
      </div>

      <div className={`hw-reading-streak__week-wrap${days <= 0 ? " hw-reading-streak__week-wrap--vessel" : ""}`}>
        <div
          className="hw-reading-streak__heat-rail"
          aria-hidden="true"
          style={{ ["--hw-streak-week-fill" as string]: String(litCount / 7) }}
        />
        <div className="hw-reading-streak__week" aria-label={`This week: ${litCount} of 7 days`}>
          {DAY_LABELS.map((dayLabel, index) => (
            <span
              key={`${dayLabel}-${index}`}
              className={`hw-reading-streak__day${marks[index] ? " hw-reading-streak__day--lit" : ""}`}
              style={{ ["--hw-streak-i" as string]: String(index) }}
            >
              <span className="hw-reading-streak__day-label">{dayLabel}</span>
              <span className="hw-reading-streak__dot" aria-hidden="true">
                {marks[index] ? (
                  <EmberCore heat={Math.max(0.38, heat)} className="hw-ember-core--well" />
                ) : null}
              </span>
            </span>
          ))}
        </div>
      </div>

      <Button href={continueUrl} variant="ghost" size="small" className="hw-reading-streak__cta">
        {ctaLabel}
        <Icon name="chevron" />
      </Button>
    </section>
  );
}
