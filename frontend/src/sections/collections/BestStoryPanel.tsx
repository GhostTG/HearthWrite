import { PhoneRow, usePhone } from "../../phone";
import { Button } from "../../primitives/Button";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import "./best-story-panel.css";

type BestStoryPanelProps = {
  story: CardDTO | null;
  exploreUrl: string;
  wantToRead?: boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  bookmarkBusy?: boolean;
};

function formatReaders(n: number): string {
  if (n <= 0) return "—";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1).replace(/\.0$/, "")}K`;
  return String(n);
}

function StarRow({ rating }: { rating: number }) {
  const filled = Math.max(0, Math.min(5, Math.round(rating)));
  return (
    <span className="hw-best-story__stars" aria-label={`${rating > 0 ? rating.toFixed(1) : "No"} rating`}>
      {Array.from({ length: 5 }, (_, i) => (
        <span
          key={i}
          className={`hw-best-story__star${i < filled ? " hw-best-story__star--on" : ""}`}
          aria-hidden="true"
        >
          ★
        </span>
      ))}
    </span>
  );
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

export function BestStoryPanel({
  story,
  exploreUrl,
  wantToRead = false,
  onToggleWantToRead,
  bookmarkBusy = false,
}: BestStoryPanelProps) {
  const phone = usePhone();
  if (phone && story && story.id > 0 && !story.is_dummy) {
    const meta = [story.author, story.genre].filter(Boolean).join(" · ");
    return (
      <section data-hw-section="collections.best_story" className="hw-best-story hw-best-story--phone" aria-labelledby="hw-best-story-heading">
        <h2 id="hw-best-story-heading" className="hw-phone-rail__label">Best Story</h2>
        <PhoneRow
          href={story.url}
          title={story.title}
          meta={meta}
          cover={story.cover ? <img src={story.cover} alt="" /> : undefined}
        />
      </section>
    );
  }

  if (!story) {
    return (
      <section
        data-hw-section="collections.best_story"
        className="hw-best-story"
        aria-labelledby="hw-best-story-heading"
      >
        <Surface tone="hearth" embers="hearth" className="hw-best-story__surface">
          <Text variant="title" as="h2" id="hw-best-story-heading" className="hw-best-story__section-title">
            Best Story
          </Text>
          <Text variant="body" as="p" className="hw-best-story__empty">
            Popular rankings are warming up. Check Explore in the meantime.
          </Text>
          <Button variant="primary" size="lg" href={exploreUrl}>
            Explore stories
          </Button>
        </Surface>
      </section>
    );
  }

  const canBookmark =
    Boolean(onToggleWantToRead) && story.id > 0 && !story.is_dummy;

  return (
    <section
      data-hw-section="collections.best_story"
      className="hw-best-story"
      aria-labelledby="hw-best-story-heading"
    >
      <Surface tone="hearth" embers="hearth" className="hw-best-story__surface">
        <Text variant="title" as="h2" className="hw-best-story__section-title">
          Best Story
        </Text>
        <div className="hw-best-story__layout">
          <div className="hw-best-story__cover-wrap">
            <a
              className={[
                "hw-best-story__cover",
                story.is_dummy ? "hw-best-story__cover--dummy" : "",
              ]
                .filter(Boolean)
                .join(" ")}
              href={story.url}
              style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
              aria-label={story.title}
            />
            {canBookmark ? (
              <button
                type="button"
                className={`hw-best-story__bookmark${wantToRead ? " is-active" : ""}`}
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
            ) : null}
          </div>
          <div className="hw-best-story__copy">
            <Text variant="title" as="h3" id="hw-best-story-heading" className="hw-best-story__title">
              <a href={story.url}>{story.title}</a>
            </Text>
            <Text variant="meta" as="p" className="hw-best-story__author">
              {story.author} — Author
            </Text>
            <StarRow rating={story.rating} />
            {story.excerpt ? (
              <Text variant="body" as="p" className="hw-best-story__excerpt">
                {story.excerpt}
              </Text>
            ) : null}
            <div className="hw-best-story__stats" aria-label="Story stats">
              <Text variant="meta" as="span">
                {story.rating > 0 ? story.rating.toFixed(1) : "—"} rating
              </Text>
              <span className="hw-best-story__stat-sep" aria-hidden="true">
                ·
              </span>
              <Text variant="meta" as="span">
                {formatReaders(story.readers)} readers
              </Text>
              {story.genre ? (
                <>
                  <span className="hw-best-story__stat-sep" aria-hidden="true">
                    ·
                  </span>
                  <Text variant="meta" as="span">
                    {story.genre}
                  </Text>
                </>
              ) : null}
            </div>
            <div className="hw-best-story__actions">
              <Button variant="ghost" size="md" href={story.url} className="hw-best-story__read-more">
                Read more
              </Button>
            </div>
          </div>
        </div>
      </Surface>
    </section>
  );
}
