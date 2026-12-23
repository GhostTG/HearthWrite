import { useCallback, useEffect, useId, useLayoutEffect, useRef } from "react";
import { createPortal } from "react-dom";
import { HwPackIcon } from "../hw-icons/HwPackIcon";
import { genrePackIconOrFallback } from "../hw-icons/packNames";
import { useWantToReadKit } from "../h3/wantToReadKit";
import { decode } from "../../sections/home/h3/h3data";
import { exploreUrl } from "../../sections/home/h3/homeH3Urls";
import type { CardDTO } from "../../types/card";
import { resolveStoryModalProgress, type StoryModalProgress } from "./storyModalProgress";
import "./story-popover-dialogue.css";

function formatCompact(n: number): string {
  const v = Math.max(0, Math.round(n));
  if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(v >= 10_000_000 ? 0 : 1).replace(/\.0$/, "")}M`;
  if (v >= 1_000) return `${(v / 1_000).toFixed(v >= 10_000 ? 0 : 1).replace(/\.0$/, "")}k`;
  return String(v);
}

function CloseGlyph() {
  return (
    <svg viewBox="0 0 14 14" aria-hidden="true" focusable="false">
      <path d="M2 2l10 10M12 2L2 12" />
    </svg>
  );
}

function BookmarkGlyph({ filled }: { filled: boolean }) {
  return (
    <svg viewBox="0 0 16 16" className="hw-spd__btn-icon" aria-hidden="true" focusable="false">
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
    <svg viewBox="0 0 16 16" className="hw-spd__link-arrow" aria-hidden="true" focusable="false">
      <path
        d="M3.5 8h9M8.5 4l4 4-4 4"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.6"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

type StoryPopoverDialogueProps = {
  card: CardDTO;
  anchorEl: HTMLElement | null;
  open: boolean;
  onClose: () => void;
  progress?: StoryModalProgress;
  theme?: "dark" | "light";
};

const POPOVER_GAP = 16;
const VIEWPORT_MARGIN = 16;
const NAV_CLEARANCE = 76;
const DEFAULT_POP_W = 460;
const DEFAULT_POP_H = 356;

export function StoryPopoverDialogue({
  card,
  anchorEl,
  open,
  onClose,
  progress,
  theme,
}: StoryPopoverDialogueProps) {
  const titleId = useId();
  const popRef = useRef<HTMLDivElement>(null);
  const wtr = useWantToReadKit();

  const applyPosition = useCallback((): boolean => {
    const pop = popRef.current;
    if (!pop || !anchorEl || typeof window === "undefined") return false;
    // Prefer anchoring to the book cover (.cov) if the trigger was a caption link or card wrapper.
    const visualAnchor =
      anchorEl.closest(".bk")?.querySelector<HTMLElement>(".cov") ||
      anchorEl.closest(".hw-e7-card")?.querySelector<HTMLElement>(".bk .cov") ||
      anchorEl;
    const rect = visualAnchor.getBoundingClientRect();
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    // Close automatically if the anchored book scrolls completely out of view.
    if (rect.bottom < 32 || rect.top > vh - 32 || rect.width === 0) {
      return false;
    }

    // Scale popover width proportionally to the clicked cover's rendered width.
    const proportionalW = Math.round(Math.min(580, Math.max(460, rect.width * 2.55)));
    pop.style.width = `${Math.min(proportionalW, vw - VIEWPORT_MARGIN * 2)}px`;

    const measuredW = pop.offsetWidth || proportionalW || DEFAULT_POP_W;
    const measuredH = pop.offsetHeight || DEFAULT_POP_H;
    const popW = Math.min(measuredW, vw - VIEWPORT_MARGIN * 2);
    const popH = measuredH;

    const spaceRight = vw - rect.right - POPOVER_GAP - VIEWPORT_MARGIN;
    const spaceLeft = rect.left - POPOVER_GAP - VIEWPORT_MARGIN;
    const cardCenterX = rect.left + rect.width / 2;
    const preferRight = cardCenterX < vw / 2;

    let side: "left" | "right";
    let left: number;

    if (preferRight && spaceRight >= popW) {
      side = "right";
      left = rect.right + POPOVER_GAP;
    } else if (!preferRight && spaceLeft >= popW) {
      side = "left";
      left = rect.left - POPOVER_GAP - popW;
    } else if (spaceRight >= spaceLeft) {
      side = "right";
      left = Math.min(vw - popW - VIEWPORT_MARGIN, rect.right + POPOVER_GAP);
    } else {
      side = "left";
      left = Math.max(VIEWPORT_MARGIN, rect.left - POPOVER_GAP - popW);
    }

    const idealTop = rect.top - 10;
    const maxTop = Math.max(NAV_CLEARANCE, vh - popH - VIEWPORT_MARGIN);
    const top = Math.min(Math.max(NAV_CLEARANCE, idealTop), maxTop);

    const anchorMidY = rect.top + Math.min(rect.height * 0.34, 72);
    const beakY = Math.min(Math.max(28, anchorMidY - top), Math.max(28, popH - 28));

    pop.dataset.side = side;
    pop.style.top = `${Math.round(top)}px`;
    pop.style.left = `${Math.round(left)}px`;
    pop.style.setProperty("--spd-beak-y", `${Math.round(beakY)}px`);
    pop.style.visibility = "visible";
    return true;
  }, [anchorEl]);

  useLayoutEffect(() => {
    if (!open || !anchorEl) return;
    if (!applyPosition()) {
      onClose();
    }
  }, [open, anchorEl, card.id, applyPosition, onClose]);

  useEffect(() => {
    if (!open || !anchorEl) return undefined;
    let raf = 0;
    const schedule = () => {
      if (raf) return;
      raf = window.requestAnimationFrame(() => {
        raf = 0;
        if (!applyPosition()) {
          onClose();
        }
      });
    };
    window.addEventListener("scroll", schedule, { capture: true, passive: true });
    window.addEventListener("resize", schedule, { passive: true });
    return () => {
      if (raf) window.cancelAnimationFrame(raf);
      window.removeEventListener("scroll", schedule, { capture: true });
      window.removeEventListener("resize", schedule);
    };
  }, [open, anchorEl, applyPosition, onClose]);

  useEffect(() => {
    if (!open) return undefined;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        e.preventDefault();
        onClose();
      }
    };
    const onPointerDown = (e: PointerEvent) => {
      const target = e.target instanceof Node ? e.target : null;
      if (!target) return;
      if (popRef.current?.contains(target)) return;
      if (anchorEl?.contains(target)) return;
      // Let cover/caption triggers handle their own toggle/switch without double-firing.
      if (target instanceof Element && target.closest(".bk .cvl, .cap .t a, .hw-e7-cap .t a")) return;
      onClose();
    };
    window.addEventListener("keydown", onKey);
    document.addEventListener("pointerdown", onPointerDown, true);
    return () => {
      window.removeEventListener("keydown", onKey);
      document.removeEventListener("pointerdown", onPointerDown, true);
    };
  }, [open, anchorEl, onClose]);

  if (!open || !anchorEl || typeof document === "undefined") return null;

  const palette =
    theme ||
    (document.documentElement.getAttribute("data-hw-palette") === "light" ||
    document.documentElement.getAttribute("data-theme") === "light"
      ? "light"
      : "dark");

  const title = decode(card.title);
  const author = decode(card.author);
  const blurb = decode((card.excerpt || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim());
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
  const extraTags = (card.tags ?? [])
    .map((t) => decode(String(t || "")))
    .filter((t) => Boolean(t) && t.toLowerCase() !== genre.toLowerCase())
    .slice(0, 2);

  const prog = progress || resolveStoryModalProgress(card);
  const rating = Number(card.rating) || 0;
  const views = Math.max(0, Math.round(Number(card.views) || 0));
  const chapters = Math.max(0, Math.round(Number(card.chapters) || 0));
  const saved = Boolean(wtr?.isSaved(card.id));
  const wtrBusy = Boolean(wtr?.isBusy(card.id));

  return createPortal(
    <div
      ref={popRef}
      key={card.id}
      className="hw-spd"
      role="dialog"
      aria-modal="false"
      aria-labelledby={titleId}
      data-hw-theme={palette}
      data-side="right"
      style={{ visibility: "hidden" }}
    >
      <span className="hw-spd__beak" aria-hidden="true" />
      <button
        type="button"
        className="hw-spd__close"
        aria-label="Close story details"
        onClick={onClose}
      >
        <CloseGlyph />
      </button>

      <div className="hw-spd__head">
        <h2 id={titleId} className="hw-spd__title" title={title}>
          {title}
        </h2>
        {author ? <p className="hw-spd__author">by {author}</p> : null}
      </div>

      <div className="hw-spd__stats" aria-label="Story stats">
        {rating > 0 ? (
          <span className="hw-spd__stat hw-spd__stat--rating" title="Rating">
            <HwPackIcon name="stat-rating" size={15} />
            <b>{rating.toFixed(1)}</b>
          </span>
        ) : null}
        <span className="hw-spd__stat" title="Chapters">
          <HwPackIcon name="stat-chapters" size={15} />
          <b>{chapters}</b> {chapters === 1 ? "chapter" : "chapters"}
        </span>
        <span className="hw-spd__stat" title="Views">
          <HwPackIcon name="stat-readers" size={15} />
          <b>{formatCompact(views)}</b> views
        </span>
      </div>

      {genre || extraTags.length > 0 ? (
        <div className="hw-spd__tags">
          {genre ? (
            <a className="hw-spd__tag" href={genreHref}>
              {genreIcon ? <HwPackIcon name={genreIcon} size={14} /> : null}
              <span>{genre}</span>
            </a>
          ) : null}
          {extraTags.map((tag) => (
            <span key={tag} className="hw-spd__tag">
              {tag}
            </span>
          ))}
        </div>
      ) : null}

      {blurb ? <p className="hw-spd__blurb">{blurb}</p> : null}

      <div className="hw-spd__actions">
        <a className="hw-spd__btn hw-spd__btn--pri" href={prog.readUrl || card.url || "#"}>
          {prog.hasProgress ? "Continue reading" : "Start reading"}
        </a>
        <button
          type="button"
          className={`hw-spd__btn hw-spd__btn--sec${saved ? " is-saved" : ""}`}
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
        {card.url ? (
          <a className="hw-spd__link" href={card.url}>
            <span>Story page</span>
            <ArrowGlyph />
          </a>
        ) : null}
      </div>
    </div>,
    document.body,
  );
}
