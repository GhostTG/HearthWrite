import { useEffect, useEffectEvent, useId, useMemo, useRef, type ReactNode } from "react";
import { createPortal } from "react-dom";
import { CoverFace } from "../h3/shelf";
import { HwPackIcon } from "../hw-icons/HwPackIcon";
import { hwPackIconUrl } from "../hw-icons/packAssets";
import {
  genrePackIconOrFallback,
  hwPackBadgeMinPx,
  type HwPackIconName,
} from "../hw-icons/packNames";
import { useWantToReadKit } from "../h3/wantToReadKit";
import { decode } from "../../sections/home/h3/h3data";
import type { CardDTO } from "../../types/card";
import { resolveStoryModalProgress, type StoryModalProgress } from "./storyModalProgress";
import "../../tokens/hw-clay-modal.css";

const TAB_SELECTOR =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

const BADGE_LABELS: Record<string, string> = {
  "badge-chapter-10": "Chapter 10",
  "badge-chapter-100": "Chapter 100",
  "badge-wordsmith": "Wordsmith",
  "badge-early-ember": "Early Ember",
  "badge-hearth-keeper": "Hearth Keeper",
  "badge-first-follow": "First Follow",
  "badge-streak-7": "7-day streak",
  "badge-streak-30": "30-day streak",
  "badge-genre-hopper": "Genre Hopper",
  "badge-night-owl": "Night Owl",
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

/** Earned badge-* keys from the card (may include keys with no pack SVG). */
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

/** Only keys that resolve to a real pack SVG — unknown keys must not take a strip slot. */
function packBadgesWithIcons(earned: string[]): HwPackIconName[] {
  const out: HwPackIconName[] = [];
  for (const name of earned) {
    if (!hwPackIconUrl(name)) continue;
    out.push(name as HwPackIconName);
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

export function StoryModalM1c({ card, open, onClose, progress, theme }: StoryModalM1cProps) {
  const titleId = useId();
  const dialogRef = useRef<HTMLDivElement>(null);
  const closeRef = useRef<HTMLButtonElement>(null);
  const wtr = useWantToReadKit();
  const onCloseEvent = useEffectEvent(onClose);

  const title = decode(card.title);
  const author = decode(card.author);
  const blurb = decode(card.excerpt || "");
  const genre = decode(card.genre || "");
  const genreIcon = genrePackIconOrFallback(card.genre || card.genres?.[0]);
  const prog = progress || resolveStoryModalProgress(card);
  const { shown, extra } = useMemo(() => {
    const earned = earnedBadges(card);
    const withIcons = packBadgesWithIcons(earned);
    const visible = withIcons.slice(0, 4);
    // +N counts earned badges not shown (including earned keys with no icon).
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
    <div className="hw-sm-root" data-hw-theme={palette}>
      {/* div (not button): Kadence/DesignTokens `body button:hover` would clear the scrim tint */}
      <div
        className="hw-sm-scrim"
        role="button"
        tabIndex={-1}
        aria-label="Close story preview"
        onClick={onClose}
        onKeyDown={(e) => {
          if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            onClose();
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
        <button ref={closeRef} type="button" className="hw-sm-x" aria-label="Close" onClick={onClose}>
          <CloseGlyph />
        </button>
        <div className="hw-sm-cover">
          <div className="hw-sm-well">
            <div className="hw-sm-well-inner">
              <CoverFace s={card} w={210} />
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
                <span className="hw-sm-chip">
                  {genreIcon ? <HwPackIcon name={genreIcon} size={18} /> : null}
                  {genre}
                </span>
              ) : null}
              <div className="hw-sm-stats" aria-label="Story stats">
                {rating > 0 ? (
                  <span className="cap-stat" title="Rating">
                    <HwPackIcon name="stat-rating" size={17} className="cap-stat__icon" />
                    <b>{rating.toFixed(1)}</b>
                  </span>
                ) : null}
                <span className="cap-stat" title="Views">
                  <HwPackIcon name="stat-readers" size={17} className="cap-stat__icon" />
                  <b>{formatCompact(views)}</b> views
                </span>
                <span className="cap-stat" title="Chapters">
                  <HwPackIcon name="stat-chapters" size={17} className="cap-stat__icon" />
                  <b>{chapters}</b> chapters
                </span>
              </div>
            </div>
            {shown.length > 0 ? (
              <div className="hw-sm-achs" aria-label="Story badges">
                {shown.map((name) => {
                  const label = BADGE_LABELS[name] || name.replace(/^badge-/, "").replace(/-/g, " ");
                  const tall = name.startsWith("badge-chapter-") || name.startsWith("badge-streak-");
                  return (
                    <HwPackIcon
                      key={name}
                      name={name}
                      size={tall ? hwPackBadgeMinPx(name) : 32}
                      width="auto"
                      className={`hw-sm-ach${tall ? " is-num" : ""}`}
                      title={label}
                    />
                  );
                })}
                {extra > 0 ? (
                  <span className="hw-sm-more" aria-label={`${extra} more badges`}>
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
                className="hw-sm-btn pri"
                disabled={wtrBusy}
                onClick={() => {
                  if (wtr) {
                    wtr.toggle(card);
                    return;
                  }
                  // No kit (legacy Room desk without HubWantToRead) — send guests to login.
                  window.location.href = "/wp-login.php";
                }}
              >
                {saved ? "In Want to Read" : "+ Want to Read"}
              </button>
            </div>
            {card.url ? (
              <a className="hw-sm-link" href={card.url}>
                View story page
              </a>
            ) : null}
          </div>
        </div>
      </div>
    </div>
  );

  return createPortal(node, document.body);
}
