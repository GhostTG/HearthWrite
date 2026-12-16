import { useCallback, useEffect, useEffectEvent, useId, useMemo, useRef, useState, type ReactNode } from "react";
import { createPortal } from "react-dom";
import { CoverFace } from "../h3/shelf";
import { BadgeSeal } from "../h3/BadgeSeal";
import type { BadgeShape, BadgeSymbolKey, BadgeTier } from "../h3/badgeSymbols";
import { HwPackIcon } from "../hw-icons/HwPackIcon";
import { genrePackIconOrFallback } from "../hw-icons/packNames";
import { useWantToReadKit } from "../h3/wantToReadKit";
import { decode } from "../../sections/home/h3/h3data";
import { exploreUrl } from "../../sections/home/h3/homeH3Urls";
import type { CardDTO } from "../../types/card";
import { resolveStoryModalProgress, type StoryModalProgress } from "./storyModalProgress";
import "../../tokens/hw-clay-modal.css";

const TAB_SELECTOR =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

type StorySealSpec = {
  label: string;
  symbol: BadgeSymbolKey;
  shape: BadgeShape;
  tier: BadgeTier;
};

/**
 * Map story achievement keys to Gamification v5 Unified Satin-Heirloom 3D Badge Seals.
 * Mirrors PHP hw_story_clay_badge_seal_spec() in HearthWriteStoryClayTabs.php.
 */
const STORY_BADGE_SEALS: Record<string, StorySealSpec> = {
  "badge-chapter-10": { label: "Chapter 10", symbol: "author_chapters", shape: "circle", tier: 2 },
  "badge-chapter-100": { label: "Chapter 100", symbol: "author_chapters", shape: "oct", tier: 4 },
  "badge-wordsmith": { label: "Wordsmith", symbol: "author_prompts", shape: "hex", tier: 3 },
  "badge-early-ember": { label: "Early Ember", symbol: "reader_streak", shape: "circle", tier: 3 },
  "badge-hearth-keeper": { label: "Hearth Keeper", symbol: "reader_community", shape: "circle", tier: 3 },
  "badge-first-follow": { label: "First Follow", symbol: "author_followers", shape: "circle", tier: 1 },
  "badge-streak-7": { label: "7-Day Streak", symbol: "author_writing_streak", shape: "circle", tier: 2 },
  "badge-streak-30": { label: "30-Day Streak", symbol: "author_writing_streak", shape: "oct", tier: 4 },
  "badge-genre-hopper": { label: "Genre Hopper", symbol: "reader_explorer", shape: "circle", tier: 2 },
  "badge-night-owl": { label: "Night Owl", symbol: "author_readers", shape: "circle", tier: 2 },
};

function formatCompact(n: number): string {
  const v = Math.max(0, Math.round(n));
  if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(v >= 10_000_000 ? 0 : 1).replace(/\.0$/, "")}M`;
  if (v >= 1_000) return `${(v / 1_000).toFixed(v >= 10_000 ? 0 : 1).replace(/\.0$/, "")}k`;
  return String(v);
}

function tabbables(root: HTMLElement): HTMLElement[] {
  return [...root.querySelectorAll<HTMLElement>(TAB_SELECTOR)].filter((el) => el.tabIndex >= 0);
}

/** Earned badge-* keys from the card that map to Gamification v5 seals. */
function earnedBadges(card: CardDTO): string[] {
  const raw = Array.isArray(card.badges) ? card.badges : [];
  const out: string[] = [];
  for (const key of raw) {
    const name = String(key || "").trim();
    if (!name.startsWith("badge-")) continue;
    if (out.includes(name)) continue;
    out.push(name);
  }
  return out;
}

type StoryModalM1cProps = {
  card: CardDTO;
  open: boolean;
  onClose: () => void;
  progress?: StoryModalProgress;
  /** Optional palette override when document attrs are unavailable (shots). */
  theme?: "dark" | "light";
};

function CloseGlyph() {
  return (
    <svg viewBox="0 0 14 14" aria-hidden="true" focusable="false">
      <path d="M2 2l10 10M12 2L2 12" />
    </svg>
  );
}

function BookmarkGlyph({ filled }: { filled: boolean }) {
  return (
    <svg viewBox="0 0 16 16" className="hw-sm-btn__icon" aria-hidden="true" focusable="false">
      <path
        d="M3.5 2.5h9a.5.5 0 0 1 .5.5v11l-5-3.2L3 14V3a.5.5 0 0 1 .5-.5z"
        fill={filled ? "currentColor" : "none"}
        stroke="currentColor"
        strokeWidth="1.6"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function ArrowGlyph() {
  return (
    <svg viewBox="0 0 16 16" className="hw-sm-link__arrow" aria-hidden="true" focusable="false">
      <path d="M3.5 8h9M8.5 4l4 4-4 4" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

export function StoryModalM1c({ card, open, onClose, progress, theme }: StoryModalM1cProps) {
  const titleId = useId();
  const dialogRef = useRef<HTMLDivElement>(null);
  const closeRef = useRef<HTMLButtonElement>(null);
  const closeTimerRef = useRef<number | null>(null);
  const [closing, setClosing] = useState(false);
  const wtr = useWantToReadKit();

  const requestClose = useCallback(() => {
    if (closing) return;
    const reduced =
      typeof window !== "undefined" &&
      typeof window.matchMedia === "function" &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reduced) {
      onClose();
      return;
    }
    setClosing(true);
    closeTimerRef.current = window.setTimeout(() => {
      closeTimerRef.current = null;
      setClosing(false);
      onClose();
    }, 170);
  }, [closing, onClose]);

  const onCloseEvent = useEffectEvent(requestClose);

  useEffect(() => {
    return () => {
      if (closeTimerRef.current !== null) {
        window.clearTimeout(closeTimerRef.current);
      }
    };
  }, []);

  const title = decode(card.title);
  const author = decode(card.author);
  const blurb = decode(card.excerpt || "");
  const genre = decode(card.genre || "");
  const genreSlug = genre
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
  const genreBase = exploreUrl();
  const genreHref = genreSlug
    ? `${genreBase}${genreBase.includes("?") ? "&" : "?"}genre=${encodeURIComponent(genreSlug)}`
    : genreBase;
  const genreIcon = genrePackIconOrFallback(card.genre || card.genres?.[0]);
  const prog = progress || resolveStoryModalProgress(card);
  const { shown, extra } = useMemo(() => {
    const earned = earnedBadges(card);
    const resolved = earned.filter((name) => Boolean(STORY_BADGE_SEALS[name]));
    const visible = resolved.slice(0, 4);
    return { shown: visible, extra: Math.max(0, earned.length - visible.length) };
  }, [card]);
  const rating = Number(card.rating) || 0;
  const views = Math.max(0, Math.round(Number(card.views) || 0));
  const chapters = Math.max(0, Math.round(Number(card.chapters) || 0));
  const saved = Boolean(wtr?.isSaved(card.id));
  const wtrBusy = Boolean(wtr?.isBusy(card.id));

  useEffect(() => {
    if (!open) return undefined;
    const root = document.documentElement;
    root.classList.add("hw-sm-open");
    const prev = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const t = window.setTimeout(() => closeRef.current?.focus(), 0);
    return () => {
      window.clearTimeout(t);
      root.classList.remove("hw-sm-open");
      prev?.focus?.();
    };
  }, [open]);

  useEffect(() => {
    if (!open) return undefined;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        e.preventDefault();
        onCloseEvent();
        return;
      }
      if (e.key !== "Tab") return;
      const dialog = dialogRef.current;
      if (!dialog) return;
      const nodes = tabbables(dialog);
      if (nodes.length === 0) return;
      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      const active = document.activeElement;
      if (e.shiftKey) {
        if (active === first || !dialog.contains(active)) {
          e.preventDefault();
          last?.focus();
        }
      } else if (active === last) {
        e.preventDefault();
        first?.focus();
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [open]);

  if (!open || typeof document === "undefined") return null;

  const palette =
    theme ||
    (document.documentElement.getAttribute("data-hw-palette") === "light" ||
    document.documentElement.getAttribute("data-theme") === "light"
      ? "light"
      : "dark");

  const node: ReactNode = (
    <div className={`hw-sm-root${closing ? " is-closing" : ""}`} data-hw-theme={palette}>
      {/* div (not button): Kadence/DesignTokens `body button:hover` would clear the scrim tint */}
      <div
        className="hw-sm-scrim"
        role="button"
        tabIndex={-1}
        aria-label="Close story preview"
        onClick={requestClose}
        onKeyDown={(e) => {
          if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            requestClose();
          }
        }}
      />
      <div
        ref={dialogRef}
        className="hw-sm"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
      >
        <button ref={closeRef} type="button" className="hw-sm-x" aria-label="Close" onClick={requestClose}>
          <CloseGlyph />
        </button>
        <div className="hw-sm-cover">
          <div className="hw-sm-cover-stage">
            <div className="hw-sm-cover-glow" aria-hidden="true" />
            <div className="hw-sm-book">
              <CoverFace s={card} w={216} />
            </div>
          </div>
        </div>
        <div className="hw-sm-body">
          <div className="hw-sm-head">
            <h2 id={titleId} className="hw-sm-t" title={title}>
              {title}
            </h2>
            {author ? <p className="hw-sm-a">{author}</p> : null}
            <div className="hw-sm-meta">
              {genre ? (
                <a className="hw-sm-chip" href={genreHref}>
                  {genreIcon ? <HwPackIcon name={genreIcon} size={16} /> : null}
                  {genre}
                </a>
              ) : null}
              <div className="hw-sm-stats" aria-label="Story stats">
                {rating > 0 ? (
                  <span className="cap-stat" title="Rating">
                    <HwPackIcon name="stat-rating" size={16} className="cap-stat__icon" />
                    <b>{rating.toFixed(1)}</b>
                  </span>
                ) : null}
                <span className="cap-stat" title="Views">
                  <HwPackIcon name="stat-readers" size={16} className="cap-stat__icon" />
                  <b>{formatCompact(views)}</b> views
                </span>
                <span className="cap-stat" title="Chapters">
                  <HwPackIcon name="stat-chapters" size={16} className="cap-stat__icon" />
                  <b>{chapters}</b> chapters
                </span>
              </div>
            </div>
            {shown.length > 0 ? (
              <div className="hw-sm-achs" aria-label="Story achievements">
                {shown.map((name) => {
                  const spec = STORY_BADGE_SEALS[name];
                  if (!spec) return null;
                  return (
                    <span key={name} className="hw-sm-seal-token" tabIndex={0}>
                      <BadgeSeal
                        symbol={spec.symbol}
                        shape={spec.shape}
                        tier={spec.tier}
                        size={38}
                        label={spec.label}
                      />
                      <span className="hw-sm-seal-tip" aria-hidden="true">
                        {spec.label}
                      </span>
                    </span>
                  );
                })}
                {extra > 0 ? (
                  <span className="hw-sm-more" aria-label={`${extra} more achievements`}>
                    +{extra}
                  </span>
                ) : null}
              </div>
            ) : null}
          </div>
          {blurb ? <p className="hw-sm-blurb">{blurb}</p> : <span className="hw-sm-blurb" />}
          <div className="hw-sm-acts">
            <div className="hw-sm-btns">
              <a className="hw-sm-btn pri" href={prog.readUrl || card.url || "#"}>
                {prog.hasProgress ? "Continue reading" : "Start reading"}
              </a>
              <button
                type="button"
                className={`hw-sm-btn sec${saved ? " is-saved" : ""}`}
                disabled={wtrBusy}
                aria-pressed={saved}
                onClick={() => {
                  if (wtr) {
                    wtr.toggle(card);
                    return;
                  }
                  window.location.href = "/wp-login.php";
                }}
              >
                <BookmarkGlyph filled={saved} />
                <span>{saved ? "In Want to Read" : "Want to Read"}</span>
              </button>
            </div>
            {card.url ? (
              <a className="hw-sm-link" href={card.url}>
                <span>View story page</span>
                <ArrowGlyph />
              </a>
            ) : null}
          </div>
        </div>
      </div>
    </div>
  );

  return createPortal(node, document.body);
}
