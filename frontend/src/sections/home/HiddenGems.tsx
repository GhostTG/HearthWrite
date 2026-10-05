import { useEffect, useId, useMemo, useState } from "react";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import { Vessel } from "../../visual";
import { hwBootUrl } from "../../lib/siteHref";
import { useMediaMax } from "../../lib/useSwipeNav";
import type { CardDTO } from "../../types/card";
import { useHomeStoryModal } from "./useHomeStoryModal";
import "./hidden-gems.css";

type HiddenGemsProps = {
  stories: CardDTO[];
};

function formatReaders(n: number): string {
  if (n <= 0) return "";
  if (n >= 1000) return `${(n / 1000).toFixed(n >= 10000 ? 0 : 1).replace(/\.0$/, "")}K readers`;
  return `${n} readers`;
}

export function HiddenGems({ stories }: HiddenGemsProps) {
  const labelId = useId();
  const realStories = useMemo(
    () => stories.filter((s) => s && !s.is_dummy).slice(0, 8),
    [stories],
  );
  const [activeIndex, setActiveIndex] = useState(0);
  // Laptop/desktop/tablet (>720): feature cover click opens the Home story-detail
  // modal (same surface as Popular). Phone (<=720) keeps cover tap -> story page.
  const compact = useMediaMax(720);
  const { openStory, modal } = useHomeStoryModal();

  useEffect(() => {
    setActiveIndex((i) => (realStories.length ? Math.min(i, realStories.length - 1) : 0));
  }, [realStories.length]);

  const active = realStories[activeIndex] ?? null;
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/?sort_by=hidden_gem");
  const readUrl = active?.chapter_url || active?.url || exploreUrl;

  const shuffle = () => {
    if (realStories.length < 2) return;
    setActiveIndex((current) => {
      let next = current;
      while (next === current) {
        next = Math.floor(Math.random() * realStories.length);
      }
      return next;
    });
  };

  if (!realStories.length) {
    return (
      <section
        data-hw-section="home.gems"
        className="hw-hidden-gems"
        aria-labelledby={labelId}
      >
        <header className="hw-hidden-gems__head">
          <Text variant="label" as="p">
            Quiet finds
          </Text>
          <Text variant="title" as="h2" id={labelId}>
            Hidden Gems
          </Text>
        </header>
        <div className="hw-hidden-gems__panel hw-hidden-gems__panel--empty">
        <div className="hw-hidden-gems__sparkles" aria-hidden="true">
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
        </div>
          <Vessel motif="orbit" label="Hidden gems are still warming. Explore while the shelf fills." />
          <Button href={exploreUrl} size="md">
            Browse Explore
          </Button>
        </div>
      </section>
    );
  }

  return (
    <section
      data-hw-section="home.gems"
      className="hw-hidden-gems"
      aria-labelledby={labelId}
    >
      <header className="hw-hidden-gems__head hw-hidden-gems__head--shuffle">
        <Text variant="label" as="p">
          Quiet finds
        </Text>
        <Text variant="title" as="h2" id={labelId}>
          Hidden Gems
        </Text>
        {/* Batch J: Shuffle lives top-right in the section head, outside the story-details panel (phone only). */}
        <button
          type="button"
          className="hw-hidden-gems__shuffle"
          onClick={shuffle}
          disabled={realStories.length < 2}
          aria-label="Shuffle hidden gem"
        >
          Shuffle
        </button>
      </header>

      <div className="hw-hidden-gems__panel">
        <div className="hw-hidden-gems__sparkles" aria-hidden="true">
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
          <span className="hw-hidden-gems__sparkle" />
        </div>
        <a
          className="hw-hidden-gems__feature"
          href={active?.url || readUrl}
          aria-label={active ? `Open ${active.title}` : "Selected story"}
          aria-haspopup={!compact && active ? "dialog" : undefined}
          onClick={(event) => {
            if (compact || !active) return;
            event.preventDefault();
            openStory(active, event.currentTarget.getBoundingClientRect());
          }}
        >
          <span
            className="hw-hidden-gems__feature-cover"
            style={{ backgroundImage: active?.cover ? `url("${active.cover}")` : undefined }}
            role="img"
            aria-hidden="true"
          />
        </a>

        <div className="hw-hidden-gems__main">
          <div
            className="hw-hidden-gems__thumbs"
            role="listbox"
            aria-label="Hidden gem stories"
            aria-activedescendant={active ? `hw-gem-thumb-${active.id}` : undefined}
            onKeyDown={(event) => {
              if (event.key === "ArrowRight" || event.key === "ArrowDown") {
                event.preventDefault();
                setActiveIndex((i) => (i + 1) % realStories.length);
              } else if (event.key === "ArrowLeft" || event.key === "ArrowUp") {
                event.preventDefault();
                setActiveIndex((i) => (i - 1 + realStories.length) % realStories.length);
              }
            }}
          >
            {realStories.map((story, index) => {
              const selected = index === activeIndex;
              return (
                <button
                  key={story.id}
                  id={`hw-gem-thumb-${story.id}`}
                  type="button"
                  role="option"
                  aria-selected={selected}
                  className={`hw-hidden-gems__thumb${selected ? " is-active" : ""}`}
                  onClick={() => setActiveIndex(index)}
                  title={story.title}
                >
                  <span
                    className="hw-hidden-gems__thumb-cover"
                    style={{ backgroundImage: story.cover ? `url("${story.cover}")` : undefined }}
                    aria-hidden="true"
                  />
                </button>
              );
            })}
          </div>

          {active ? (
            <div className="hw-hidden-gems__details">
              <Text variant="title" as="h3" className="hw-hidden-gems__title">
                <a href={active.url}>{active.title}</a>
              </Text>
              <p className="hw-hidden-gems__meta">
                {[active.author, active.genre].filter(Boolean).join(" · ")}
              </p>
              {active.excerpt ? (
                <p className="hw-hidden-gems__excerpt">{active.excerpt}</p>
              ) : null}
              <p className="hw-hidden-gems__stats">
                {[
                  active.rating > 0 ? `${active.rating.toFixed(1)} rating` : "",
                  formatReaders(active.readers),
                ]
                  .filter(Boolean)
                  .join(" · ")}
              </p>
              <div className="hw-hidden-gems__actions">
                <Button href={readUrl} size="md">
                  Read this gem
                </Button>
                <a className="hw-hidden-gems__more" href={active.url}>
                  Story page →
                </a>
              </div>
            </div>
          ) : null}
        </div>
      </div>
      {modal}
    </section>
  );
}
