import { useId, useMemo, useState } from "react";
import { StoryBook } from "../../components/StoryBook";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import { RoomFollowButton } from "./RoomFollowButton";
import { RoomLamp } from "./RoomLamp";
import { countLabel } from "./roomFormat";

type RoomPopularRailProps = {
  stories: CardDTO[];
};

export function RoomPopularRail({ stories }: RoomPopularRailProps) {
  const titleId = useId();
  const [genreFilter, setGenreFilter] = useState("all");
  const [activeId, setActiveId] = useState<number | null>(null);
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");

  const real = useMemo(() => stories.filter((story) => story && !story.is_dummy && story.id > 0), [stories]);
  const genres = useMemo(() => {
    const map = new Map<string, string>();
    for (const story of real) {
      const label = (story.genre || "").trim();
      if (!label) continue;
      const key = label.toLowerCase();
      if (!map.has(key)) map.set(key, label);
    }
    return [...map.entries()]
      .sort((a, b) => a[1].localeCompare(b[1]))
      .slice(0, 4)
      .map(([key, label]) => ({ key, label }));
  }, [real]);

  const shown = useMemo(() => {
    if (genreFilter === "all") return real;
    return real.filter((story) => (story.genre || "").trim().toLowerCase() === genreFilter);
  }, [real, genreFilter]);

  const active = shown.find((story) => story.id === activeId) ?? null;
  const activeRank = active ? shown.findIndex((story) => story.id === active.id) + 1 : 0;

  return (
    <section
      className="hw-room-popular"
      data-hw-section="home.popular"
      aria-labelledby={titleId}
      onMouseLeave={() => setActiveId(null)}
      onBlur={(event) => {
        const next = event.relatedTarget;
        if (!(next instanceof Node) || !event.currentTarget.contains(next)) setActiveId(null);
      }}
    >
      <header className="hw-room-popular__head">
        <div>
          <p className="hw-room-kicker">Heating up</p>
          <h2 id={titleId} className="hw-room-title">
            Popular this week
          </h2>
          <p className="hw-room-sub">What the hearth is reading tonight</p>
        </div>
        <div className="hw-room-popular__tools">
          {genres.length ? (
            <div className="hw-room-popular__genres" role="group" aria-label="Filter popular stories by genre">
              <button
                type="button"
                className={`hw-room-chip${genreFilter === "all" ? " is-on" : ""}`}
                aria-pressed={genreFilter === "all"}
                onClick={() => setGenreFilter("all")}
              >
                All
              </button>
              {genres.map((genre) => (
                <button
                  key={genre.key}
                  type="button"
                  className={`hw-room-chip${genreFilter === genre.key ? " is-on" : ""}`}
                  aria-pressed={genreFilter === genre.key}
                  onClick={() => setGenreFilter(genre.key)}
                >
                  {genre.label}
                </button>
              ))}
            </div>
          ) : null}
          <a className="hw-room-viewall" href={exploreUrl}>
            View all
          </a>
        </div>
      </header>

      <div className="hw-room-plank hw-room-popular__plank">
        <div className="hw-room-popular__row">
        {shown.length ? (
          <div className="hw-room-popular__track" role="list">
            {shown.map((story, index) => (
              <div
                key={story.id}
                className="hw-room-popular__item"
                role="listitem"
                onMouseEnter={() => setActiveId(story.id)}
                onFocus={() => setActiveId(story.id)}
              >
                <StoryBook
                  className="hw-room-face"
                  title={story.title}
                  url={story.chapter_url || story.url}
                  cover={story.cover}
                  ctaLabel="Read"
                />
                <p
                  className="hw-room-popular__rank"
                  aria-label={`Rank ${index + 1}, ${countLabel(story.readers, "read")}`}
                >
                  <span className="hw-room-popular__num">{index + 1}</span>
                  <span>{countLabel(story.readers, "read")}</span>
                </p>
              </div>
            ))}
          </div>
        ) : (
          <p className="hw-room-empty">No popular stories in this genre yet.</p>
        )}
          <div className="hw-room-popular__lampslot" aria-hidden="true">
            <RoomLamp className="hw-room-popular__lamp" />
          </div>
        </div>
        <div className="hw-room-plank__lip" aria-hidden="true" />
      </div>

      {active ? (
        <article className="hw-room-popular__card" aria-label={`${active.title} details`}>
          <p className="hw-room-popular__card-kicker">
            {[active.genre, activeRank ? `No. ${activeRank}` : ""].filter(Boolean).join(" · ")}
          </p>
          <h3 className="hw-room-popular__card-title">{active.title}</h3>
          {active.author ? <p className="hw-room-popular__card-author">by {active.author}</p> : null}
          {active.excerpt ? <p className="hw-room-popular__blurb">{active.excerpt}</p> : null}
          <p className="hw-room-popular__stats">
            {[
              active.rating > 0 ? `${active.rating.toFixed(1)} rating` : "",
              countLabel(active.readers, "read"),
            ]
              .filter(Boolean)
              .join(" · ")}
          </p>
          <div className="hw-room-popular__actions">
            <RoomFollowButton storyId={active.id} title={active.title} />
            <a className="hw-room-read" href={active.chapter_url || active.url}>
              Read
              <span className="hw-room-sr">{` ${active.title}`}</span>
            </a>
          </div>
        </article>
      ) : null}
    </section>
  );
}
