import { useEffect, useId, useRef, useState, type ReactNode } from "react";
import { createPortal } from "react-dom";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import { storyStatusKey } from "../../../lib/storyStatus";
import type { ExploreItem, ExplorePreview } from "../../../types/explore";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { RoomTitleCover } from "../../home/RoomTitleCover";
import { chapterDisplayName, decodeTitle, formatCompact, isRealCover, stripLeadingNumeralLine } from "../../home/roomFormat";

export type RoomStoryModalBoot = {
  ajaxUrl: string;
  nonce: string;
  restUrl?: string;
  restNonce?: string;
  restStories?: string;
};

type ExploreRoomModalProps = {
  item: ExploreItem;
  opener: HTMLButtonElement | null;
  boot: WpExploreBootstrap | RoomStoryModalBoot;
  onClose: () => void;
};

function resolveStoriesUrl(boot: ExploreRoomModalProps["boot"]): string {
  if ("restStories" in boot && boot.restStories) return String(boot.restStories);
  const restUrl = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
  return `${restUrl}hw/v1/explore/stories`;
}

const FOCUSABLE = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])';

type ModalSkin = "hearth" | "ledger";

function readModalSkin(): ModalSkin {
  try {
    return window.sessionStorage.getItem("hw-modal-skin") === "ledger" ? "ledger" : "hearth";
  } catch {
    return "hearth";
  }
}

function readMinutes(words: number): string {
  if (words <= 0) return "";
  const minutes = Math.max(1, Math.ceil(words / 225));
  if (minutes < 90) return `${minutes} min`;
  return `${Math.max(1, Math.round(minutes / 60))} hr`;
}

function asPreview(raw: unknown): ExplorePreview | null {
  if (!raw || typeof raw !== "object") return null;
  const row = raw as Record<string, unknown>;
  const chapterRaw = row.chapter;
  let chapter: ExplorePreview["chapter"] = null;
  if (chapterRaw && typeof chapterRaw === "object") {
    const chapterRow = chapterRaw as Record<string, unknown>;
    const text = typeof chapterRow.text === "string" ? chapterRow.text.trim() : "";
    if (text) {
      chapter = {
        label: typeof chapterRow.label === "string" ? chapterRow.label : "Chapter 1",
        title: typeof chapterRow.title === "string" ? chapterRow.title : "",
        text,
      };
    }
  }
  return {
    id: typeof row.id === "number" ? row.id : 0,
    synopsis: typeof row.synopsis === "string" ? row.synopsis : "",
    author_url: typeof row.author_url === "string" ? row.author_url : "",
    continue_url: typeof row.continue_url === "string" ? row.continue_url : "",
    following: row.following === true || row.following === 1,
    chapter,
    status_label: typeof row.status_label === "string" ? row.status_label : "",
    status_slug: typeof row.status_slug === "string" ? row.status_slug : "",
    chapter_count: typeof row.chapter_count === "number" ? row.chapter_count : undefined,
    word_count: typeof row.word_count === "number" ? row.word_count : undefined,
    follow_count: typeof row.follow_count === "number" ? row.follow_count : undefined,
    rating_weighted: typeof row.rating_weighted === "number" ? row.rating_weighted : undefined,
    rating_count: typeof row.rating_count === "number" ? row.rating_count : undefined,
    readers: typeof row.readers === "number" ? row.readers : undefined,
  };
}

/**
 * Desktop story preview (option 1). Chapter opening is fetched when this opens.
 * Phone does not mount it: the cover overlay is hidden at â‰¤720px.
 */
export function ExploreRoomModal({ item, opener, boot, onClose }: ExploreRoomModalProps) {
  const titleId = useId();
  const synopsisId = useId();
  const dialogRef = useRef<HTMLDivElement>(null);
  const [detail, setDetail] = useState<ExplorePreview | null>(null);
  const [skin, setSkin] = useState<ModalSkin>(readModalSkin);
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const storyUrl = card?.url || item.url;
  const author = card?.author || "";
  const rating =
    (detail?.rating_weighted && detail.rating_weighted > 0
      ? detail.rating_weighted
      : item.rating_weighted > 0
        ? item.rating_weighted
        : card?.rating) ?? 0;
  const ratingCount = detail?.rating_count || item.rating_count || 0;
  const chapters = detail?.chapter_count || item.chapter_count || 0;
  const words = detail?.word_count || item.word_count || 0;
  const followers = detail?.follow_count || item.follow_count || 0;
  const reads = detail?.readers || item.readers || card?.readers || 0;
  const status = detail?.status_label || item.status_label || "";
  const statusKey = storyStatusKey(detail?.status_slug || item.status_slug || status);
  const tags = (card?.tags && card.tags.length ? card.tags : card?.genres || []).slice(0, 6);
  const synopsis = detail?.synopsis || (card?.excerpt ? decodeTitle(card.excerpt) : "");
  const authorUrl = detail?.author_url || "";
  const continueUrl = detail?.continue_url || card?.chapter_url || storyUrl;
  const chapter = detail?.chapter && detail.chapter.text ? detail.chapter : null;
  const readLabel = readMinutes(words);

  useEffect(() => {
    let cancelled = false;
    const url = new URL(resolveStoriesUrl(boot), window.location.href);
    url.searchParams.set("preview", String(item.id));
    const headers: Record<string, string> = { Accept: "application/json" };
    if (boot.restNonce) headers["X-WP-Nonce"] = boot.restNonce;
    fetch(url.toString(), { credentials: "include", headers })
      .then((res) => (res.ok ? res.json() : null))
      .then((data: unknown) => {
        if (!cancelled) setDetail(asPreview(data));
      })
      .catch(() => {
        if (!cancelled) setDetail(null);
      });
    return () => {
      cancelled = true;
    };
  }, [boot, item.id]);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return undefined;
    const root = document.documentElement;
    const prev = root.style.overflow;
    root.style.overflow = "hidden";
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
        return;
      }
      if (event.key !== "Tab") return;
      const nodes = Array.from(dialog.querySelectorAll<HTMLElement>(FOCUSABLE));
      if (!nodes.length) {
        event.preventDefault();
        return;
      }
      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      const active = document.activeElement;
      if (event.shiftKey && (active === first || active === dialog)) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
      }
    };
    document.addEventListener("keydown", onKey);
    dialog.focus();
    return () => {
      root.style.overflow = prev;
      document.removeEventListener("keydown", onKey);
      const target = opener;
      const overlay = target?.closest(".hw-exr__overlay");
      // Removing the focused dialog moves focus to the page after this
      // cleanup. The overlay stays visibility:hidden for the length of its
      // transition, so a button inside it cannot take focus until that
      // transition is cancelled.
      window.requestAnimationFrame(() => {
        if (overlay instanceof HTMLElement) {
          overlay.style.transition = "none";
          overlay.style.visibility = "visible";
          overlay.style.opacity = "1";
          void overlay.offsetHeight;
        }
        target?.focus();
        window.requestAnimationFrame(() => {
          if (!(overlay instanceof HTMLElement)) return;
          overlay.style.transition = "";
          overlay.style.visibility = "";
          overlay.style.opacity = "";
        });
      });
    };
  }, [onClose, opener]);

  const stats: Array<{ key: string; node: ReactNode }> = [];
  if (rating > 0) {
    stats.push({
      key: "rating",
      node: (
        <>
          <em>★</em> <b>{rating.toFixed(1)}</b>
          {ratingCount > 0 ? ` (${formatCompact(ratingCount)})` : ""}
        </>
      ),
    });
  }
  if (chapters > 0) {
    stats.push({
      key: "ch",
      node: (
        <>
          <b>{formatCompact(chapters)}</b>
          <span className="hw-exr-modal__unit"> {chapters === 1 ? "chapter" : "chapters"}</span>
        </>
      ),
    });
  }
  if (words > 0) {
    stats.push({
      key: "words",
      node: (
        <>
          <b>{formatCompact(words)}</b>
          <span className="hw-exr-modal__unit"> words</span>
        </>
      ),
    });
  }
  if (followers > 0) {
    stats.push({
      key: "followers",
      node: (
        <>
          <b>{formatCompact(followers)}</b>
          <span className="hw-exr-modal__unit"> {followers === 1 ? "follower" : "followers"}</span>
        </>
      ),
    });
  }
  if (reads > 0) {
    stats.push({
      key: "reads",
      node: (
        <>
          <b>{formatCompact(reads)}</b>
          <span className="hw-exr-modal__unit"> {reads === 1 ? "read" : "reads"}</span>
        </>
      ),
    });
  }
  if (readLabel) {
    stats.push({
      key: "time",
      node: (
        <>
          <b>{readLabel}</b>
          <span className="hw-exr-modal__unit"> read</span>
        </>
      ),
    });
  }

  return createPortal(
    <div className="hw-exr-modal">
      <button type="button" className="hw-exr-modal__scrim" tabIndex={-1} aria-label="Close preview" onClick={onClose} />
      <div
        ref={dialogRef}
        className={`hw-exr-modal__dialog hw-exr-modal__dialog--${skin}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={synopsis ? synopsisId : undefined}
        tabIndex={-1}
      >
        <button type="button" className="hw-exr-modal__x" onClick={onClose} aria-label="Close">
          <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false">
            <path
              d="M3.2 3.2 L12.8 12.8 M12.8 3.2 L3.2 12.8"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.7"
              strokeLinecap="round"
            />
          </svg>
        </button>
        <div className="hw-exr-modal__frame">
          <div className="hw-exr-modal__cover">
            {isRealCover(card?.cover) ? (
          <img src={card!.cover} alt="" width={440} height={660} />
        ) : (
          <RoomTitleCover title={title} author={card?.author || ""} genre={card?.genre || ""} />
        )}
          </div>
          <div className="hw-exr-modal__copy">
            <div className="hw-exr-modal__skins" role="radiogroup" aria-label="Preview layout">
              {(
                [
                  ["hearth", "Hearth"],
                  ["ledger", "Ledger"],
                ] as const
              ).map(([id, label]) => (
                <button
                  key={id}
                  type="button"
                  role="radio"
                  aria-checked={skin === id}
                  className={skin === id ? "on" : undefined}
                  onClick={() => {
                    setSkin(id);
                    try {
                      window.sessionStorage.setItem("hw-modal-skin", id);
                    } catch {
                      /* storage blocked */
                    }
                  }}
                >
                  {label}
                </button>
              ))}
            </div>
            <h2 className="hw-exr-modal__title" id={titleId}>
              {title}
            </h2>
            {author ? (
              <p className="hw-exr-modal__by">
                {authorUrl ? <a href={authorUrl}>{author}</a> : author}
              </p>
            ) : null}
            {status ? (
              <p className="hw-exr-modal__status" data-status={statusKey}>
                {status}
              </p>
            ) : null}
            {synopsis ? (
              <p className="hw-exr-modal__syn" id={synopsisId}>
                {synopsis}
              </p>
            ) : null}
            {tags.length ? (
              <div className="hw-exr-modal__tags">
                {tags.map((tag) => (
                  <span key={tag} className="hw-exr-modal__tag">
                    {tag}
                  </span>
                ))}
              </div>
            ) : null}
            {stats.length ? (
              <p className="hw-exr-modal__stats">
                {stats.map((stat, index) => (
                  <span key={stat.key} className="hw-exr-modal__si">
                    {index > 0 ? <span className="hw-exr-modal__sep" aria-hidden="true" /> : null}
                    {stat.node}
                  </span>
                ))}
              </p>
            ) : null}
            {chapter ? (() => {
              const chapterName = chapterDisplayName(chapter.title || chapter.label, null, { ifNumericOnly: "hide" });
              const prose = stripLeadingNumeralLine(chapter.text);
              return (
                <div className="hw-exr-modal__excerpt">
                  {chapterName ? <p className="hw-exr-modal__ch">{chapterName}</p> : null}
                  <div className="hw-exr-modal__prose">
                    <p>{prose}</p>
                  </div>
                </div>
              );
            })() : null}
          </div>
          <div className="hw-exr-modal__foot">
            <a className="hw-exr-modal__go" href={continueUrl}>
              Continue reading
            </a>
            <a className="hw-exr-modal__page" href={storyUrl}>
              View story page
            </a>
            <span className="hw-exr-modal__sp" />
            {item.id > 0 ? (
              <RoomFollowButton
                key={detail ? `${item.id}-${detail.following ? "1" : "0"}` : `${item.id}-wait`}
                storyId={item.id}
                title={title}
                boot={boot}
                initial={detail?.following ?? false}
                className="hw-exr-modal__follow"
              />
            ) : null}
          </div>
        </div>
      </div>
    </div>,
    document.body,
  );
}
