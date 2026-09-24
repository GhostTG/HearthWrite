import { useEffect, useId, useRef, useState, type CSSProperties } from "react";
import { GENRE_ICON_ART } from "../../components/genreIconAssets";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import type { GenreBucket } from "../../types/genre";
import type { CardDTO } from "../../types/card";
import type { GenreTileDTO } from "../../types/home";
import "./genre-spine-showcase.css";

type GenreSpineShowcaseProps = {
  genres: GenreTileDTO[];
};

type OpenState = {
  genre: GenreTileDTO;
  bucket: GenreBucket;
  story: CardDTO | null;
  origin: DOMRect;
};

export function GenreSpineShowcase({ genres }: GenreSpineShowcaseProps) {
  const titleId = useId();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const [open, setOpen] = useState<OpenState | null>(null);
  const [entered, setEntered] = useState(false);
  const dialogRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) {
      setEntered(false);
      return undefined;
    }
    const frame = window.requestAnimationFrame(() => setEntered(true));
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(null);
    };
    document.addEventListener("keydown", onKey);
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      window.cancelAnimationFrame(frame);
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = prevOverflow;
    };
  }, [open]);

  if (!genres.length) return null;

  const openSpine = (genre: GenreTileDTO, button: HTMLButtonElement) => {
    const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
    setOpen({
      genre,
      bucket,
      story: genre.story ?? null,
      origin: button.getBoundingClientRect(),
    });
  };

  const close = () => {
    setEntered(false);
    window.setTimeout(() => setOpen(null), 220);
  };

  const story = open?.story ?? null;
  const readUrl = story?.chapter_url || story?.url || open?.genre.url || exploreUrl;
  const browseUrl = open?.genre.url || exploreUrl;

  return (
    <section data-hw-section="home.discovery" className="hw-genre-spine-showcase" aria-labelledby={titleId}>
      <header className="hw-genre-spine-showcase__header">
        <Text variant="label" as="h2" id={titleId} className="hw-genre-spine-showcase__title">
          Genre Showcase
        </Text>
        <a className="hw-genre-spine-showcase__all" href={exploreUrl}>
          View all genres
          <Icon name="chevron" />
        </a>
      </header>

      <div className="hw-genre-spine-showcase__case" role="list">
        {genres.map((genre) => {
          const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
          const icon = GENRE_ICON_ART[bucket];
          return (
            <button
              key={genre.slug}
              type="button"
              role="listitem"
              className={`hw-genre-spine hw-genre-spine--${bucket}`}
              style={{ "--hw-spine-bg": genreColorToken(bucket) } as CSSProperties}
              aria-label={`${genre.name}. Open a featured story from this shelf.`}
              onClick={(event) => openSpine(genre, event.currentTarget)}
            >
              <span className="hw-genre-spine__icon-wrap" aria-hidden="true">
                <img className="hw-genre-spine__icon" src={icon} alt="" />
              </span>
              <span className="hw-genre-spine__label">{genre.name}</span>
            </button>
          );
        })}
        <div className="hw-genre-spine-showcase__shelf" aria-hidden="true" />
      </div>

      {open ? (
        <div
          className={`hw-genre-spine-modal${entered ? " hw-genre-spine-modal--open" : ""}`}
          role="presentation"
          onClick={close}
        >
          <div
            ref={dialogRef}
            className="hw-genre-spine-modal__dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby={`${titleId}-modal`}
            style={
              {
                "--hw-spine-origin-x": `${open.origin.left + open.origin.width / 2}px`,
                "--hw-spine-origin-y": `${open.origin.top + open.origin.height / 2}px`,
                "--hw-spine-bg": genreColorToken(open.bucket),
              } as CSSProperties
            }
            onClick={(event) => event.stopPropagation()}
          >
            <button type="button" className="hw-genre-spine-modal__close" onClick={close} aria-label="Close">
              ×
            </button>

            <div className="hw-genre-spine-modal__body">
              <div className="hw-genre-spine-modal__book" aria-hidden={!story}>
                <div className="hw-genre-spine-modal__book-inner">
                  <div
                    className="hw-genre-spine-modal__page hw-genre-spine-modal__page--inside"
                  >
                    <span className="hw-genre-spine-modal__page-kicker">{open.genre.name}</span>
                    <span className="hw-genre-spine-modal__page-title">
                      {story?.title || open.genre.name}
                    </span>
                  </div>
                  <div
                    className="hw-genre-spine-modal__page hw-genre-spine-modal__page--cover"
                    style={{ backgroundImage: story?.cover ? `url(${story.cover})` : undefined }}
                  />
                </div>
              </div>
              <div className="hw-genre-spine-modal__copy">
                <Text variant="label" as="p" className="hw-genre-spine-modal__genre">
                  {open.genre.name}
                </Text>
                <Text variant="title" as="h3" id={`${titleId}-modal`} className="hw-genre-spine-modal__story-title">
                  {story?.title || `Browse ${open.genre.name}`}
                </Text>
                {story?.author ? (
                  <Text variant="meta" as="p" className="hw-genre-spine-modal__author">
                    {story.author}
                  </Text>
                ) : null}
                {story?.excerpt ? (
                  <Text variant="body" as="p" className="hw-genre-spine-modal__excerpt">
                    {story.excerpt}
                  </Text>
                ) : (
                  <Text variant="body" as="p" className="hw-genre-spine-modal__excerpt">
                    Pull a story from the {open.genre.name} shelf and keep reading on Explore.
                  </Text>
                )}
                <div className="hw-genre-spine-modal__actions">
                  {story && !story.is_dummy ? (
                    <Button href={readUrl} variant="primary" size="lg">
                      Read story
                      <Icon name="chevron" />
                    </Button>
                  ) : null}
                  <Button href={browseUrl} variant={story && !story.is_dummy ? "ghost" : "primary"} size="lg">
                    Browse {open.genre.name}
                    <Icon name="chevron" />
                  </Button>
                </div>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </section>
  );
}
