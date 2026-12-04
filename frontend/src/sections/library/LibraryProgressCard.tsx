import { useEffect, useId, useRef, useState } from "react";
import type { CardDTO } from "../../types/card";
import { roomUiEnabled } from "../../lib/roomUi";
import { Vessel } from "../../visual";
import "../../components/room-cards.css";

export type LibraryProgressMeta = {
  progress: number;
  chapterLabel: string;
};

type LibraryProgressCardProps = {
  story: CardDTO;
  progress: LibraryProgressMeta;
  menuOpen: boolean;
  onOpenMenu: () => void;
  onCloseMenu: () => void;
};

function genreChips(story: CardDTO): string[] {
  const genres = (story.genres?.length ? story.genres : story.genre ? [story.genre] : [])
    .map((label) => label.trim())
    .filter(Boolean);
  const seen = new Set<string>();
  const out: string[] = [];
  for (const label of genres) {
    const key = label.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    out.push(label);
    if (out.length >= 3) break;
  }
  return out;
}

/** Vertical phone Library card: cover + title/author/tags + terracotta progress. */
export function LibraryProgressCard({
  story,
  progress,
  menuOpen,
  onOpenMenu,
  onCloseMenu,
}: LibraryProgressCardProps) {
  const menuId = useId();
  const wrapRef = useRef<HTMLDivElement>(null);
  const [flipUp, setFlipUp] = useState(false);
  const pct = Math.max(0, Math.min(100, Math.round(progress.progress)));
  const chips = genreChips(story);
  const href = story.chapter_url || story.url || "#";
  const dummy = Boolean(story.is_dummy) || story.id <= 0;

  useEffect(() => {
    if (!menuOpen) return undefined;
    const onPointer = (event: MouseEvent) => {
      if (!wrapRef.current?.contains(event.target as Node)) onCloseMenu();
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onCloseMenu();
    };
    document.addEventListener("mousedown", onPointer);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onPointer);
      document.removeEventListener("keydown", onKey);
    };
  }, [menuOpen, onCloseMenu]);

  useEffect(() => {
    if (!menuOpen) return;
    const btn = wrapRef.current?.querySelector("button");
    if (btn) {
      const rect = btn.getBoundingClientRect();
      setFlipUp(window.innerHeight - rect.bottom < 180);
    }
  }, [menuOpen]);

  if (story.is_dummy && roomUiEnabled()) {
    return (
      <div className="hw-card-vessel-slot" role="img" aria-label="Open slot">
        <Vessel variant="portrait" motif="diamond" decorative />
      </div>
    );
  }

  return (
    <article className={`hw-library-progress-card${menuOpen ? " is-menu-open" : ""}`}>
      <a
        className="hw-library-progress-card__link"
        href={dummy ? undefined : href}
        aria-disabled={dummy || undefined}
        onClick={(event) => {
          if (dummy) event.preventDefault();
        }}
      >
        <span
          className="hw-library-progress-card__cover"
          style={story.cover ? { backgroundImage: `url("${story.cover}")` } : undefined}
          aria-hidden="true"
        />
        <span className="hw-library-progress-card__body">
          <span className="hw-library-progress-card__head">
            <span className="hw-library-progress-card__titles">
              <span className="hw-library-progress-card__title">{story.title}</span>
              {story.author ? (
                <span className="hw-library-progress-card__author">{story.author}</span>
              ) : null}
            </span>
          </span>
          {chips.length ? (
            <span className="hw-library-progress-card__chips" aria-label="Genres">
              {chips.map((label) => (
                <span key={label} className="hw-library-progress-card__chip">
                  {label}
                </span>
              ))}
            </span>
          ) : null}
          <span className="hw-library-progress-card__progress">
            <span className="hw-library-progress-card__bar" aria-hidden="true">
              <span style={{ width: `${pct}%` }} />
            </span>
            <span className="hw-library-progress-card__meta">
              <span>{progress.chapterLabel}</span>
              <span>{pct}%</span>
            </span>
          </span>
        </span>
      </a>
      <div className="hw-library-progress-card__menu-wrap" ref={wrapRef}>
        <button
          type="button"
          className="hw-library-progress-card__kebab"
          aria-label={`Options for ${story.title}`}
          aria-haspopup="menu"
          aria-expanded={menuOpen}
          aria-controls={menuId}
          onClick={(event) => {
            event.preventDefault();
            event.stopPropagation();
            if (menuOpen) onCloseMenu();
            else onOpenMenu();
          }}
        >
          <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
            <circle cx="12" cy="5" r="1.6" fill="currentColor" />
            <circle cx="12" cy="12" r="1.6" fill="currentColor" />
            <circle cx="12" cy="19" r="1.6" fill="currentColor" />
          </svg>
        </button>
        {menuOpen ? (
          <div
            id={menuId}
            className={`hw-library-progress-card__menu${flipUp ? " is-up" : ""}`}
            role="menu"
            aria-label={`Options for ${story.title}`}
          >
            {dummy ? (
              <p className="hw-library-progress-card__menu-note">Preview only.</p>
            ) : (
              <a className="hw-library-progress-card__menu-item" role="menuitem" href={href}>
                Open story
              </a>
            )}
          </div>
        ) : null}
      </div>
    </article>
  );
}