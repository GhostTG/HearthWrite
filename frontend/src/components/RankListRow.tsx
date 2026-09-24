import { Text } from "../primitives/Text";
import type { CardDTO } from "../types/card";
import type { RankedCardDTO } from "../types/collections";
import "./rank-list-row.css";

type RankListRowProps = {
  story: RankedCardDTO;
  wantToRead?: boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  bookmarkBusy?: boolean;
};

function formatReaders(n: number): string {
  if (n <= 0) return "—";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1).replace(/\.0$/, "")}K`;
  return String(n);
}

function formatViews(n: number): string {
  if (n <= 0) return "";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1).replace(/\.0$/, "")}K views`;
  return `${n} views`;
}

function BookmarkIcon({ saved }: { saved: boolean }) {
  if (saved) {
    return (
      <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
        <path
          fill="currentColor"
          d="M9.2 16.6 4.8 12.2l1.4-1.4 3 3 8-8 1.4 1.4z"
        />
      </svg>
    );
  }
  return (
    <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
      <path
        fill="currentColor"
        d="M6 3.75A1.75 1.75 0 0 1 7.75 2h8.5A1.75 1.75 0 0 1 18 3.75v17.1a.75.75 0 0 1-1.18.62L12 17.72l-4.82 3.75A.75.75 0 0 1 6 20.85V3.75Zm1.75-.25a.25.25 0 0 0-.25.25v15.3l4.07-3.17a.75.75 0 0 1 .92 0l4.07 3.17V3.75a.25.25 0 0 0-.25-.25h-8.56Z"
      />
    </svg>
  );
}

export function RankListRow({
  story,
  wantToRead = false,
  onToggleWantToRead,
  bookmarkBusy = false,
}: RankListRowProps) {
  const views = formatViews(story.views);
  const metaBits = [
    story.genre || null,
    story.rating > 0 ? `${story.rating.toFixed(1)}★` : null,
    formatReaders(story.readers) !== "—" ? `${formatReaders(story.readers)} readers` : null,
    views || null,
  ].filter(Boolean);
  const canBookmark =
    Boolean(onToggleWantToRead) && story.id > 0 && !story.is_dummy;

  const row = (
    <a
      className={[
        "hw-rank-list-row",
        story.is_dummy ? "hw-rank-list-row--dummy" : "",
      ]
        .filter(Boolean)
        .join(" ")}
      href={story.url}
      aria-label={`#${story.rank} ${story.title} by ${story.author}`}
    >
      <Text variant="label" as="span" className="hw-rank-list-row__rank">
        {story.rank}
      </Text>
      <span
        className="hw-rank-list-row__cover"
        style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
        role="img"
        aria-hidden="true"
      />
      <span className="hw-rank-list-row__meta">
        <Text variant="title" as="span" className="hw-rank-list-row__title">
          {story.title}
        </Text>
        <Text variant="meta" as="span" className="hw-rank-list-row__author">
          By {story.author}
        </Text>
        {metaBits.length ? (
          <Text variant="meta" as="span" className="hw-rank-list-row__detail">
            {metaBits.join(" · ")}
          </Text>
        ) : null}
      </span>
    </a>
  );

  if (!canBookmark) return row;

  return (
    <div className="hw-rank-list-row-frame">
      {row}
      <button
        type="button"
        className={`hw-rank-list-row__bookmark${wantToRead ? " is-active" : ""}`}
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
  );
}
