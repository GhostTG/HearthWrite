import { useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { PhoneRail } from "../../phone";
import { GenreIcon, genreBucketFromSlug } from "../../components/GenreIcon";
import { GenreStageArt } from "../../components/GenreStageArt";
import { StoryCard } from "../../components/StoryCard";
import { useMediaMax, useSwipeNav } from "../../lib/useSwipeNav";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import type { GenreSpotlightDTO, GenreSpotlightGenreDTO } from "../../types/collections";
import { GENRE_EXPLORER_COPY } from "../home/genreExplorerCopy";
import "./genre-spotlight.css";

type GenreSpotlightProps = {
  spotlight: GenreSpotlightDTO;
  isWantToRead?: (id: number) => boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  isBookmarkBusy?: (id: number) => boolean;
};

const DESKTOP_VISIBLE = 4;
const TABLET_VISIBLE = 3;
const MOBILE_VISIBLE = 2;
const GAP_PX = 14;

function pageStep(visibleCount: number): number {
  return Math.max(2, visibleCount - 1);
}

function useVisibleCount(): number {
  const [count, setCount] = useState(DESKTOP_VISIBLE);
  useEffect(() => {
    const update = () => {
      const w = window.innerWidth;
      if (w <= 720) setCount(MOBILE_VISIBLE);
      else if (w <= 1100) setCount(TABLET_VISIBLE);
      else setCount(DESKTOP_VISIBLE);
    };
    update();
    window.addEventListener("resize", update);
    return () => window.removeEventListener("resize", update);
  }, []);
  return count;
}

function formatCompact(n: number): string {
  if (n >= 1000000) return `${(n / 1000000).toFixed(1).replace(/\.0$/, "")}M`;
  if (n >= 1000) return `${(n / 1000).toFixed(1).replace(/\.0$/, "")}K`;
  return String(Math.max(0, Math.round(n)));
}

function ShuffleIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <polyline
        points="16 3 21 3 21 8"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
      <line
        x1="4"
        y1="20"
        x2="21"
        y2="3"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
      />
      <polyline
        points="21 16 21 21 16 21"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
      <line
        x1="15"
        y1="15"
        x2="21"
        y2="21"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
      />
      <line
        x1="4"
        y1="4"
        x2="9"
        y2="9"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
      />
    </svg>
  );
}

function GenreRail({
  genre,
  visibleCount,
  isWantToRead,
  onToggleWantToRead,
  isBookmarkBusy,
}: {
  genre: GenreSpotlightGenreDTO;
  visibleCount: number;
  isWantToRead?: (id: number) => boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  isBookmarkBusy?: (id: number) => boolean;
}) {
  const stories = genre.stories;
  const nativeRail = useMediaMax(720);
  const maxIndex = Math.max(0, stories.length - visibleCount);
  const [index, setIndex] = useState(0);
  const viewportRef = useRef<HTMLDivElement>(null);
  const [cardPx, setCardPx] = useState(0);

  useEffect(() => {
    setIndex((prev) => Math.min(prev, maxIndex));
  }, [maxIndex, genre.slug]);

  useEffect(() => {
    if (nativeRail) return;
    const el = viewportRef.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    const measure = () => {
      const width = el.clientWidth;
      setCardPx(Math.max(0, (width - GAP_PX * (visibleCount - 1)) / visibleCount));
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, [visibleCount, genre.slug, nativeRail]);

  const showNav = !nativeRail && stories.length > visibleCount;
  const step = cardPx + GAP_PX;
  const page = pageStep(visibleCount);

  useSwipeNav(viewportRef, {
    enabled: showNav,
    onPrev: () => setIndex((i) => Math.max(0, i - page)),
    onNext: () => setIndex((i) => Math.min(maxIndex, i + page)),
  });

  if (nativeRail) {
    const phoneStories = stories.filter((story) => story.id > 0 && !story.is_dummy).slice(0, 8);
    if (!phoneStories.length) return null;
    return (
      <PhoneRail label={genre.label} seeAllHref={genre.browse_url} seeAllLabel="Browse">
        {phoneStories.map((story) => (
          <StoryCard
            key={story.id}
            story={story}
            density="compact"
            layout="rail"
            wantToRead={isWantToRead?.(story.id) ?? false}
            onToggleWantToRead={onToggleWantToRead}
            bookmarkBusy={isBookmarkBusy?.(story.id) ?? false}
          />
        ))}
      </PhoneRail>
    );
  }

  return (
    <div className="hw-genre-spotlight__rail-wrap">
      {showNav ? (
        <button
          type="button"
          className="hw-genre-spotlight__rail-nav hw-genre-spotlight__rail-nav--prev"
          aria-label={`Scroll ${genre.label} left`}
          disabled={index <= 0}
          onClick={() => setIndex((i) => Math.max(0, i - page))}
        >
          <Icon name="chevron" />
        </button>
      ) : null}
      <div className="hw-genre-spotlight__viewport" ref={viewportRef}>
        {stories.length ? (
          <div
            className="hw-genre-spotlight__track"
            style={{
              gap: GAP_PX,
              transform: !nativeRail && cardPx ? `translate3d(${-index * step}px, 0, 0)` : undefined,
            }}
            role="list"
          >
            {stories.map((story) => (
              <div
                key={`${genre.slug}-${story.id}`}
                className="hw-genre-spotlight__item"
                style={!nativeRail && cardPx ? { width: cardPx, flexBasis: cardPx } : undefined}
                role="listitem"
              >
                <StoryCard
                  story={story}
                  layout="rail"
                  wantToRead={isWantToRead?.(story.id) ?? false}
                  onToggleWantToRead={onToggleWantToRead}
                  bookmarkBusy={isBookmarkBusy?.(story.id) ?? false}
                />
              </div>
            ))}
          </div>
        ) : (
          <Text variant="body" as="p" className="hw-genre-spotlight__empty">
            No stories in this genre shelf yet.
          </Text>
        )}
      </div>
      {showNav ? (
        <button
          type="button"
          className="hw-genre-spotlight__rail-nav hw-genre-spotlight__rail-nav--next"
          aria-label={`Scroll ${genre.label} right`}
          disabled={index >= maxIndex}
          onClick={() => setIndex((i) => Math.min(maxIndex, i + page))}
        >
          <Icon name="chevron" />
        </button>
      ) : null}
    </div>
  );
}

export function GenreSpotlight({
  spotlight,
  isWantToRead,
  onToggleWantToRead,
  isBookmarkBusy,
}: GenreSpotlightProps) {
  const genres = spotlight.genres ?? [];
  const initial = useMemo(() => {
    const match = genres.find((g) => g.slug === spotlight.active_genre);
    return match?.slug ?? genres[0]?.slug ?? "";
  }, [genres, spotlight.active_genre]);
  const [activeSlug, setActiveSlug] = useState(initial);
  const visibleCount = useVisibleCount();
  const tabsRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!genres.some((g) => g.slug === activeSlug) && genres[0]) {
      setActiveSlug(genres[0].slug);
    }
  }, [genres, activeSlug]);

  useEffect(() => {
    const tabs = tabsRef.current;
    const activeTab = tabs?.querySelector<HTMLElement>(".hw-genre-spotlight__tab.is-active");
    if (!tabs || !activeTab) return;
    const left = activeTab.offsetLeft - (tabs.clientWidth - activeTab.offsetWidth) / 2;
    tabs.scrollTo({
      left: Math.max(0, left),
      behavior: "smooth",
    });
  }, [activeSlug]);

  if (!genres.length) return null;

  const active = genres.find((g) => g.slug === activeSlug) ?? genres[0];
  const stats = active.stats;
  const activeBucket = genreBucketFromSlug(active.slug, active.bucket);
  const explorerCopy = GENRE_EXPLORER_COPY[activeBucket];

  const shuffle = () => {
    if (genres.length < 2) return;
    const others = genres.filter((g) => g.slug !== active.slug);
    const pick = others[Math.floor(Math.random() * others.length)];
    if (pick) setActiveSlug(pick.slug);
  };

  return (
    <section
      className="hw-genre-spotlight"
      data-hw-section="collections.genre_spotlight"
      aria-labelledby="hw-genre-spotlight-heading"
      style={{ "--hw-genre-spotlight-accent": explorerCopy.railTone } as CSSProperties}
    >
      <div className="hw-genre-spotlight__head">
        <Text variant="hero" as="h2" id="hw-genre-spotlight-heading">
          Genre Spotlight
        </Text>
        <Text variant="body" as="p" className="hw-genre-spotlight__sub">
          One rich band per genre — same story cards as the rest of Collections.
        </Text>
      </div>

      <div className="hw-genre-spotlight__toolbar">
        <div className="hw-genre-spotlight__tabs" role="tablist" aria-label="Genres" ref={tabsRef}>
          {genres.map((genre) => {
            const selected = genre.slug === active.slug;
            const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
            return (
              <button
                key={genre.slug}
                type="button"
                role="tab"
                id={`hw-genre-tab-${genre.slug}`}
                aria-selected={selected}
                className={`hw-genre-spotlight__tab${selected ? " is-active" : ""}`}
                onClick={() => setActiveSlug(genre.slug)}
              >
                <GenreIcon bucket={bucket} size="sm" className="hw-genre-spotlight__tab-icon" />
                <span className="hw-genre-spotlight__tab-label">{genre.label}</span>
              </button>
            );
          })}
        </div>
        <button type="button" className="hw-genre-spotlight__shuffle" onClick={shuffle}>
          <span className="hw-genre-spotlight__shuffle-icon" aria-hidden="true">
            <ShuffleIcon />
          </span>
          <span>Shuffle genre</span>
        </button>
      </div>

      <div
        className="hw-genre-spotlight__panel"
        role="tabpanel"
        aria-labelledby={`hw-genre-tab-${active.slug}`}
      >
        {/*
          Remount the stage on genre change. Do not put the same key on both
          aside + rail siblings — duplicate keys leave old asides stacked in the DOM.
        */}
        <div className="hw-genre-spotlight__stage" key={active.slug}>
          <aside className={`hw-genre-spotlight__aside hw-genre-spotlight__aside--${activeBucket}`}>
            <div className="hw-genre-spotlight__art" aria-hidden="true">
              <GenreStageArt bucket={activeBucket} />
              <span className="hw-genre-spotlight__grain" />
              <span className="hw-genre-spotlight__scrim" />
            </div>
            <div className="hw-genre-spotlight__copy">
              <Text variant="label" as="p" className="hw-genre-spotlight__kicker">
                Spotlight on
              </Text>
              <Text variant="hero" as="h3" className="hw-genre-spotlight__name">
                {active.label}
              </Text>
              <Text variant="body" as="p" className="hw-genre-spotlight__tagline">
                {explorerCopy.tagline}
              </Text>
              <Text variant="body" as="p" className="hw-genre-spotlight__desc">
                {active.blurb || explorerCopy.blurb}
              </Text>
              <Button
                variant="primary"
                size="md"
                href={active.browse_url}
                className="hw-genre-spotlight__cta"
              >
                {`Browse ${active.label}`}
                <Icon name="chevron" />
              </Button>
            </div>
          </aside>

          <GenreRail
            genre={active}
            visibleCount={visibleCount}
            isWantToRead={isWantToRead}
            onToggleWantToRead={onToggleWantToRead}
            isBookmarkBusy={isBookmarkBusy}
          />
        </div>

        <div className="hw-genre-spotlight__stats" aria-label={`${active.label} stats`}>
          <div className="hw-genre-spotlight__stat">
            <span className="hw-genre-spotlight__stat-label">Total readers</span>
            <strong className="hw-genre-spotlight__stat-value">{formatCompact(stats.readers)}</strong>
          </div>
          <div className="hw-genre-spotlight__stat">
            <span className="hw-genre-spotlight__stat-label">7d new readers</span>
            <strong className="hw-genre-spotlight__stat-value">{formatCompact(stats.growth_7d)}</strong>
          </div>
          <div className="hw-genre-spotlight__stat">
            <span className="hw-genre-spotlight__stat-label">Avg. rating</span>
            <strong className="hw-genre-spotlight__stat-value">
              {stats.avg_rating > 0 ? stats.avg_rating.toFixed(2) : "—"}
            </strong>
          </div>
          <div className="hw-genre-spotlight__stat">
            <span className="hw-genre-spotlight__stat-label">Chapters (7 days)</span>
            <strong className="hw-genre-spotlight__stat-value">{formatCompact(stats.chapters_7d)}</strong>
          </div>
        </div>
      </div>
    </section>
  );
}
