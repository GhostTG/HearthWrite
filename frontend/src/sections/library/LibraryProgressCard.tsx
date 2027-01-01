import { useEffect, useId, useRef, useState } from "react";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO } from "../../types/library";
import type { ShelfStatusId } from "./libraryActions";
import { SHELF_STATUS_OPTIONS, type LibraryBookmarkDTO } from "./libraryShelfData";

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
  currentShelf?: Exclude<ShelfStatusId, "none"> | null;
  unreadChapters?: number;
  nextUnreadUrl?: string;
  bookmark?: LibraryBookmarkDTO | null;
  lists?: LibraryListDTO[];
  onMoveStatus?: (story: CardDTO, status: Exclude<ShelfStatusId, "none">) => void;
  onRemove?: (story: CardDTO) => void;
  onToggleList?: (listId: string, story: CardDTO) => void;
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

/** Vertical phone Library card: cover + title/author/tags + terracotta progress + full action menu. */
export function LibraryProgressCard({
  story,
  progress,
  menuOpen,
  onOpenMenu,
  onCloseMenu,
  currentShelf = null,
  unreadChapters = 0,
  nextUnreadUrl,
  bookmark = null,
  lists = [],
  onMoveStatus,
  onRemove,
  onToggleList,
}: LibraryProgressCardProps) {
  const menuId = useId();
  const wrapRef = useRef<HTMLDivElement>(null);
  const [flipUp, setFlipUp] = useState(false);
  const pct = Math.max(0, Math.min(100, Math.floor(progress.progress)));
  const chips = genreChips(story);
  const href = (unreadChapters > 0 && nextUnreadUrl) || story.chapter_url || story.url || "#";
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
      setFlipUp(window.innerHeight - rect.bottom < 260);
    }
  }, [menuOpen]);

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
              <span className="hw-library-progress-card__title">
                {story.title}
                {unreadChapters > 0 ? (
                  <span className="hw-lib-unread-badge hw-lib-unread-badge--sm">
                    +{unreadChapters} new
                  </span>
                ) : null}
              </span>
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
              {bookmark?.chapter_url ? (
                <span className="hw-library-progress-card__chip hw-lib-bm-chip">
                  Bookmarked
                </span>
              ) : null}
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
              <>
                <a className="hw-library-progress-card__menu-item" role="menuitem" href={href}>
                  {unreadChapters > 0 ? `Read +${unreadChapters} new` : "Open story"}
                </a>
                {bookmark?.chapter_url ? (
                  <a
                    className="hw-library-progress-card__menu-item"
                    role="menuitem"
                    href={`${bookmark.chapter_url}#hw-resume-bookmark`}
                  >
                    Jump to bookmark
                  </a>
                ) : null}
                {onMoveStatus ? (
                  <>
                    <div className="hw-lib-menu-sep" role="separator" />
                    <span className="hw-lib-menu-heading">Move to shelf</span>
                    {SHELF_STATUS_OPTIONS.filter((o) => o.id !== currentShelf).map((opt) => (
                      <button
                        key={opt.id}
                        type="button"
                        role="menuitem"
                        className="hw-library-progress-card__menu-item"
                        onClick={() => {
                          onCloseMenu();
                          onMoveStatus(story, opt.id);
                        }}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </>
                ) : null}
                {onToggleList && lists.length > 0 ? (
                  <>
                    <div className="hw-lib-menu-sep" role="separator" />
                    <span className="hw-lib-menu-heading">Custom lists</span>
                    {lists.slice(0, 5).map((list) => {
                      const inList = (list.stories ?? []).some((s) => s.id === story.id);
                      return (
                        <button
                          key={list.id}
                          type="button"
                          role="menuitem"
                          className="hw-library-progress-card__menu-item"
                          onClick={() => {
                            onCloseMenu();
                            onToggleList(list.id, story);
                          }}
                        >
                          {inList ? `✓ ${list.title}` : `+ ${list.title}`}
                        </button>
                      );
                    })}
                  </>
                ) : null}
                {onRemove ? (
                  <>
                    <div className="hw-lib-menu-sep" role="separator" />
                    <button
                      type="button"
                      role="menuitem"
                      className="hw-library-progress-card__menu-item hw-lib-menu-danger"
                      onClick={() => {
                        onCloseMenu();
                        onRemove(story);
                      }}
                    >
                      Remove from shelf
                    </button>
                  </>
                ) : null}
              </>
            )}
          </div>
        ) : null}
      </div>
    </article>
  );
}
