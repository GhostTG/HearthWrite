import type { ContinueDTO } from "../types/home";
import type { CardDTO } from "../types/card";
import { roomUiEnabled } from "../lib/roomUi";
import { chapterDisplayName } from "../sections/home/roomFormat";
import { Vessel } from "../visual";
import "./story-book.css";
import "./room-cards.css";

type StoryBookProps = {
  title: string;
  url: string;
  cover?: string;
  /** Small chip on the cover (shelf label / progress). */
  badge?: string;
  /** Line under the title (chapter · progress, author, etc.). */
  subtitle?: string;
  ctaLabel?: string;
  className?: string;
  isDummy?: boolean;
};

function formatCompact(n: number): string {
  if (!Number.isFinite(n) || n <= 0) return "";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1)}k`;
  return String(Math.round(n));
}

export function StoryBook({
  title,
  url,
  cover = "",
  badge = "",
  subtitle = "",
  ctaLabel = "Open",
  className = "",
  isDummy = false,
}: StoryBookProps) {
  const hasCover = Boolean(cover);
  if (isDummy && roomUiEnabled()) {
    return (
      <div className={`hw-card-vessel-slot ${className}`.trim()} role="img" aria-label="Open slot">
        <Vessel variant="portrait" motif="diamond" decorative />
      </div>
    );
  }
  const rootClass = [
    "hw-story-book",
    isDummy ? "hw-story-book--dummy" : "",
    className.trim(),
  ]
    .filter(Boolean)
    .join(" ");

  const coverInner = (
    <>
      {hasCover ? (
        <img className="hw-story-book__image" src={cover} alt="" loading="lazy" width={400} height={600} />
      ) : (
        <div className="hw-story-book__placeholder" aria-hidden="true">
          <span className="hw-story-book__placeholder-label">No cover</span>
        </div>
      )}
      {badge ? <span className="hw-story-book__status">{badge}</span> : null}
      <span className="hw-story-book__overlay" aria-hidden="true" />
    </>
  );

  return (
    <article className={rootClass} aria-hidden={isDummy || undefined}>
      <div className="hw-story-book__shadow" aria-hidden="true" />
      <div className="hw-story-book__body">
        <div className="hw-story-book__spine" aria-hidden="true">
          <span className="hw-story-book__spine-line" />
        </div>
        {isDummy ? (
          <div className="hw-story-book__cover">{coverInner}</div>
        ) : (
          <a className="hw-story-book__cover" href={url} title={`${ctaLabel}: ${title}`}>
            {coverInner}
          </a>
        )}
        <div className="hw-story-book__pages" aria-hidden="true" />
      </div>
      <h3 className="hw-story-book__title">{title}</h3>
      {subtitle ? <p className="hw-story-book__subtitle">{subtitle}</p> : null}
    </article>
  );
}

export function StoryBookFromCard({
  story,
  ctaLabel = "Open",
  badge = "",
}: {
  story: CardDTO;
  ctaLabel?: string;
  badge?: string;
}) {
  const rating = story.rating > 0 ? story.rating.toFixed(1) : "";
  const readers = formatCompact(story.readers);
  const parts = [story.author, story.genre, rating ? `★ ${rating}` : "", readers ? `${readers} readers` : ""]
    .map((p) => p.trim())
    .filter(Boolean);
  return (
    <StoryBook
      title={story.title}
      url={story.url}
      cover={story.cover}
      badge={badge}
      subtitle={parts.slice(0, 2).join(" · ")}
      ctaLabel={ctaLabel}
      isDummy={Boolean(story.is_dummy)}
    />
  );
}

export function StoryBookFromContinue({
  item,
  lastReadLabel = "",
}: {
  item: ContinueDTO;
  lastReadLabel?: string;
}) {
  const pct = Math.max(0, Math.min(100, item.progress));
  const chapter = chapterDisplayName(item.last_chapter) || item.last_chapter || "Continue";
  const subtitle = [chapter, `${pct}%`, lastReadLabel].filter(Boolean).join(" · ");
  return (
    <StoryBook
      title={item.title}
      url={item.url}
      cover={item.cover}
      badge={pct > 0 ? `${pct}%` : ""}
      subtitle={subtitle}
      ctaLabel="Continue"
      isDummy={Boolean(item.is_dummy)}
    />
  );
}
