import { Text } from "../primitives/Text";
import type { CardDTO } from "../types/card";
import { roomUiEnabled } from "../lib/roomUi";
import { Vessel } from "../visual";
import "./story-card.css";
import "./room-cards.css";

export type StoryCardDensity = "default" | "compact" | "ranked";
export type StoryCardLayout = "rail" | "grid";

type StoryCardProps = {
  story: CardDTO;
  density?: StoryCardDensity;
  /** `rail` = fixed min width for horizontal strips; `grid` = fill DiscoveryGrid cell. */
  layout?: StoryCardLayout;
  rank?: number;
  /** When set (and story is real), show Want to Read bookmark control. */
  wantToRead?: boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  bookmarkBusy?: boolean;
  /**
   * When set, click opens a detail surface instead of navigating.
   * Explore uses this on mobile only (≤720px); desktop keeps href + hover blurbs.
   */
  onActivate?: (story: CardDTO, origin: DOMRect) => void;
  /** When set, force hover blurb on/off. Default: true if no onActivate, false if onActivate (Explore). Explicit true keeps LARGE Popular blurbs with click-modal. */
  hoverReveal?: boolean;
  /** 0–100. When set, a read-progress bar sits on the cover (Continue). */
  progress?: number;
};

function formatRating(rating: number): string {
  if (rating <= 0) return "";
  return rating.toFixed(1);
}

function BookmarkIcon({ saved }: { saved: boolean }) {
  if (saved) {
    return (
      <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
        <path
          fill="currentColor"
          d="M9.2 16.6 4.8 12.2l1.4-1.4 3 3 8-8 1.4 1.4z"
        />
      </svg>
    );
  }
  return (
    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
      <path
        fill="currentColor"
        d="M6 3.75A1.75 1.75 0 0 1 7.75 2h8.5A1.75 1.75 0 0 1 18 3.75v17.1a.75.75 0 0 1-1.18.62L12 17.72l-4.82 3.75A.75.75 0 0 1 6 20.85V3.75Zm1.75-.25a.25.25 0 0 0-.25.25v15.3l4.07-3.17a.75.75 0 0 1 .92 0l4.07 3.17V3.75a.25.25 0 0 0-.25-.25h-8.56Z"
      />
    </svg>
  );
}

export function StoryCard({
  story,
  density = "default",
  layout = "rail",
  rank,
  wantToRead = false,
  onToggleWantToRead,
  bookmarkBusy = false,
  onActivate,
  hoverReveal,
  progress,
}: StoryCardProps) {
  const ratingLabel = formatRating(story.rating);
  const excerpt = (story.excerpt || "").trim();
  const tags = (story.tags ?? []).map((t) => t.trim()).filter(Boolean).slice(0, 4);
  // Explicit hoverReveal wins so Popular LARGE can keep blurbs while always using onActivate (click→modal).
  const allowHoverBlurb = hoverReveal !== undefined ? hoverReveal : !onActivate;
  const hasStats = Boolean(ratingLabel) || (story.recommend_percent ?? 0) > 0 || (story.readers ?? 0) > 0;
  const showBlurb = (Boolean(excerpt || tags.length) || hasStats) && allowHoverBlurb;
  const pct =
    typeof progress === "number" && Number.isFinite(progress)
      ? Math.max(0, Math.min(100, progress))
      : null;
  const canBookmark =
    Boolean(onToggleWantToRead) && story.id > 0 && !story.is_dummy;
  const room = roomUiEnabled();

  if (room && story.is_dummy) {
    const slot = (
      <div
        className={`hw-card-vessel-slot hw-story-card--layout-${layout}`}
        role="img"
        aria-label="Open slot"
      >
        <Vessel variant="portrait" motif="diamond" decorative />
      </div>
    );
    if (layout === "grid") {
      return (
        <div className="hw-story-card-slot" role="listitem">
          {slot}
        </div>
      );
    }
    return slot;
  }

  const coverLabel = room ? `Cover of ${story.title}` : story.title;

  const card = (
    <a
      className={`hw-story-card hw-story-card--${density} hw-story-card--layout-${layout}${onActivate && !allowHoverBlurb ? " hw-story-card--activate" : ""}${!allowHoverBlurb && !onActivate ? " hw-story-card--no-hover" : ""}`}
      href={story.url}
      data-hw-story-id={story.id}
      onClick={(event) => {
        if (!onActivate) return;
        event.preventDefault();
        onActivate(story, event.currentTarget.getBoundingClientRect());
      }}
    >
      <div className="hw-story-card__media">
        <div
          className="hw-story-card__cover"
          style={{ backgroundImage: story.cover ? `url("${story.cover}")` : undefined }}
          role="img"
          aria-label={coverLabel}
        >
          {room && !story.cover ? (
            <span className="hw-story-card__imprint" aria-hidden="true">
              {story.title}
            </span>
          ) : null}
        </div>
        {pct != null ? (
          <span className="hw-story-card__progress" aria-hidden="true">
            <span style={{ width: `${pct}%` }} />
          </span>
        ) : null}
        {showBlurb ? (
          <div className="hw-story-card__blurb" aria-hidden="true">
            {tags.length ? (
              <div className="hw-story-card__tags">
                {tags.map((tag) => (
                  <span key={tag} className="hw-story-card__tag">
                    {tag}
                  </span>
                ))}
              </div>
            ) : null}
            {excerpt ? <p className="hw-story-card__excerpt">{excerpt}</p> : null}
            {ratingLabel || (story.recommend_percent ?? 0) > 0 || (story.readers ?? 0) > 0 ? (
              <div className="hw-story-card__stats">
                {ratingLabel ? (
                  <Text variant="meta" as="span" className="hw-story-card__stat">
                    ★ {ratingLabel}
                  </Text>
                ) : null}
                {(story.readers ?? 0) > 0 ? (
                  <Text variant="meta" as="span" className="hw-story-card__stat">
                    {story.readers} {story.readers === 1 ? "read" : "reads"}
                  </Text>
                ) : null}
                {(story.recommend_percent ?? 0) > 0 ? (
                  <Text variant="meta" as="span" className="hw-story-card__stat">
                    {Math.round(story.recommend_percent!)}% recommend
                  </Text>
                ) : null}
              </div>
            ) : null}
          </div>
        ) : null}
      </div>
      <div className="hw-story-card__body">
        {typeof rank === "number" ? (
          <Text variant="label" as="span" className="hw-story-card__rank">
            {rank}
          </Text>
        ) : null}
        <Text variant="title" as="h3" className="hw-story-card__title" title={story.title}>
          {story.title}
        </Text>
        {story.author ? (
          <Text variant="meta" as="p" className="hw-story-card__meta">
            {story.author}
          </Text>
        ) : null}
      </div>
    </a>
  );

  const framed = canBookmark ? (
    <div className="hw-story-card-frame">
      {card}
      <button
        type="button"
        className={`hw-story-card__bookmark${wantToRead ? " is-active" : ""}`}
        aria-pressed={wantToRead}
        aria-label={wantToRead ? "Remove from Want to Read" : "Add to Want to Read"}
        disabled={bookmarkBusy}
        onClick={(e) => {
          e.preventDefault();
          e.stopPropagation();
          if (bookmarkBusy) return;
          onToggleWantToRead?.(story);
        }}
      >
        <BookmarkIcon saved={wantToRead} />
      </button>
    </div>
  ) : (
    card
  );

  // listitem must not sit on <a> (axe aria-allowed-role); wrap for DiscoveryGrid role=list.
  if (layout === "grid") {
    return (
      <div className="hw-story-card-slot" role="listitem">
        {framed}
      </div>
    );
  }

  return framed;
}
