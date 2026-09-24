import { useEffect, useId, useMemo, useRef, useState, type CSSProperties } from "react";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { GenreIcon, genreBucketFromSlug } from "../../components/GenreIcon";
import { hwBootUrl } from "../../lib/siteHref";
import type { GenreBucket } from "../../types/genre";
import type { GenreTileDTO } from "../../types/home";
import { GENRE_EXPLORER_COPY } from "./genreExplorerCopy";
import { GenreStageArt } from "../../components/GenreStageArt";
import "./genre-explorer.css";

type GenreExplorerProps = {
  genres: GenreTileDTO[];
};

type ExplorerItem = GenreTileDTO & {
  bucket: GenreBucket;
};

export function GenreExplorer({ genres }: GenreExplorerProps) {
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const titleId = useId();
  const railRef = useRef<HTMLDivElement>(null);

  const items = useMemo<ExplorerItem[]>(() => {
    const seen = new Set<string>();
    const next: ExplorerItem[] = [];
    for (const genre of genres ?? []) {
      if (!genre?.slug || seen.has(genre.slug)) continue;
      seen.add(genre.slug);
      next.push({
        ...genre,
        bucket: genreBucketFromSlug(genre.slug, genre.bucket),
      });
    }
    return next;
  }, [genres]);

  const [activeSlug, setActiveSlug] = useState(items[0]?.slug ?? "");

  useEffect(() => {
    if (!items.length) {
      setActiveSlug("");
      return;
    }
    if (!items.some((item) => item.slug === activeSlug)) {
      setActiveSlug(items[0].slug);
    }
  }, [items, activeSlug]);

  useEffect(() => {
    const rail = railRef.current;
    if (!rail) return;
    const activeTab = rail.querySelector<HTMLElement>(".hw-genre-explorer__rail-btn.is-active");
    activeTab?.scrollIntoView({
      behavior: "smooth",
      inline: "center",
      block: "nearest",
    });
  }, [activeSlug]);

  if (!items.length) return null;

  const active = items.find((item) => item.slug === activeSlug) ?? items[0];
  const copy = GENRE_EXPLORER_COPY[active.bucket];
  const browseUrl = active.url || exploreUrl;

  return (
    <section
      data-hw-section="home.discovery"
      className="hw-genre-explorer"
      aria-labelledby={titleId}
      style={{ "--hw-genre-explorer-accent": copy.railTone } as CSSProperties}
    >
      <header className="hw-genre-explorer__header">
        <Text variant="label" as="h2" id={titleId} className="hw-genre-explorer__title">
          Explore Genres
        </Text>
        <a className="hw-genre-explorer__all" href={exploreUrl}>
          View all →
        </a>
      </header>

      <div className="hw-genre-explorer__shell">
        <div
          className={`hw-genre-explorer__stage hw-genre-explorer__stage--${active.bucket}`}
          key={active.slug}
          aria-live="polite"
        >
          <div className="hw-genre-explorer__art" aria-hidden="true">
            <GenreStageArt bucket={active.bucket} />
            <span className="hw-genre-explorer__grain" />
            <span className="hw-genre-explorer__scrim" />
          </div>

          <div className="hw-genre-explorer__copy">
            <Text variant="hero" as="h3" className="hw-genre-explorer__name">
              {active.name}
            </Text>
            <p className="hw-genre-explorer__tagline">{copy.tagline}</p>
            <p className="hw-genre-explorer__blurb">{copy.blurb}</p>
            <Button href={browseUrl} variant="ghost" size="lg" className="hw-genre-explorer__cta">
              Browse {active.name}
              <Icon name="chevron" />
            </Button>
          </div>
        </div>

        <div
          className="hw-genre-explorer__orbit"
          style={
            {
              "--hw-genre-explorer-accent": copy.railTone,
            } as CSSProperties
          }
          data-hw-genre-accent={active.bucket}
        >
          <span className="hw-genre-explorer__orbit-glow" aria-hidden="true" />
          <span className="hw-genre-explorer__orbit-track" aria-hidden="true" />
          <div className="hw-genre-explorer__rail" role="tablist" aria-label="Genres" ref={railRef}>
            {items.map((item) => {
              const selected = item.slug === active.slug;
              const tone = GENRE_EXPLORER_COPY[item.bucket].railTone;
              return (
                <button
                  key={item.slug}
                  type="button"
                  role="tab"
                  aria-selected={selected}
                  className={`hw-genre-explorer__rail-btn${selected ? " is-active" : ""}`}
                  style={{ "--hw-genre-rail-tone": tone } as CSSProperties}
                  onClick={() => setActiveSlug(item.slug)}
                >
                  <span className="hw-genre-explorer__rail-icon" aria-hidden="true">
                    <GenreIcon bucket={item.bucket} size="sm" className="hw-genre-explorer__rail-mark" />
                  </span>
                  <span className="hw-genre-explorer__rail-label">{item.name}</span>
                </button>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );
}
