import { useId, useMemo, useState } from "react";
import { StoryBook } from "../../components/StoryBook";
import { hwBootUrl } from "../../lib/siteHref";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";
import { RoomFollowButton } from "./RoomFollowButton";
import { RoomLamp, RoomSconce } from "./RoomLamp";
import { countLabel, decodeTitle } from "./roomFormat";
import { useRoomWall } from "./roomWallContext";

type RoomPopularRailProps = {
  stories: CardDTO[];
};

function Bracket({ className }: { className: string }) {
  return (
    <svg className={className} viewBox="0 0 30 40" aria-hidden="true">
      <path d="M2 0 H28 V6 Q10 8 6 40 H2 Z" fill="var(--hw-room-near)" />
      <path d="M4 2 H26" stroke="var(--hw-room-lamp-mid)" strokeWidth="1" opacity="0.5" />
      <circle cx="8" cy="10" r="1.6" fill="var(--hw-room-wood)" />
    </svg>
  );
}

export function RoomPopularRail({ stories }: RoomPopularRailProps) {
  const titleId = useId();
  const [genreFilter, setGenreFilter] = useState("all");
  const phone = usePhone();
  const wall = useRoomWall();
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
    const next = genreFilter === "all"
      ? real
      : real.filter((story) => (story.genre || "").trim().toLowerCase() === genreFilter);
    return phone ? next.slice(0, 6) : next;
  }, [real, genreFilter, phone]);

  return (
    <section className="hw-room-popular" data-hw-section="home.popular" aria-labelledby={titleId}>
      <header className="hw-room-popular__head">
        <div>
          <p className="hw-room-kicker">Heating up</p>
          <h2 id={titleId} className="hw-room-title">
            Popular this week
          </h2>
          <p className="hw-room-sub">What the hearth is reading tonight</p>
        </div>
        <div className="hw-room-popular__tools">
          <div className="hw-room-popular__genres" role="group" aria-label="Filter popular stories by genre">
            <button
              type="button"
              className={`hw-room-chip${genreFilter === "all" ? " is-on" : ""}`}
              aria-pressed={genreFilter === "all"}
              onClick={() => setGenreFilter("all")}
            >
              This week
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
          <a className="hw-room-viewall" href={exploreUrl}>
            See all
          </a>
        </div>
      </header>

      {shown.length ? (
        <div className="hw-room-popular__stage">
          {wall ? null : (
            <div className="hw-room-popular__sconce" aria-hidden="true">
              <RoomSconce />
            </div>
          )}
          <div className="hw-room-popular__scroll">
            <div className="hw-room-popular__row" role="list">
              {shown.map((story, index) => {
                const far = shown.length <= 1 ? 0 : index / (shown.length - 1);
                return (
                  <div
                    key={story.id}
                    className="hw-room-popular__item"
                    role="listitem"
                    style={{
                      ["--hw-pop-lit" as string]: (0.07 * (1 - far) * (1 - far)).toFixed(3),
                      ["--hw-pop-dk" as string]: (0.08 + 0.34 * far).toFixed(3),
                    }}
                  >
                    <StoryBook
                      className="hw-room-face"
                      title={story.title}
                      url={story.chapter_url || story.url}
                      cover={story.cover}
                      ctaLabel="Read"
                    />
                    <span className="hw-room-popular__dim" aria-hidden="true" />
                    <article className="hw-room-popular__card">
                      <span className="hw-room-popular__cord hw-room-popular__cord--l" aria-hidden="true" />
                      <span className="hw-room-popular__cord hw-room-popular__cord--r" aria-hidden="true" />
                      <p className="hw-room-popular__card-kicker">
                        <span>{[story.genre, "Ongoing"].filter(Boolean).join(" · ") || "Story"}</span>
                        <span>{`No. ${index + 1} this week`}</span>
                      </p>
                      <h3 className="hw-room-popular__card-title">{decodeTitle(story.title)}</h3>
                      {story.author ? <p className="hw-room-popular__card-author">by {story.author}</p> : null}
                      {story.excerpt ? <p className="hw-room-popular__blurb">{decodeTitle(story.excerpt)}</p> : null}
                      <div className="hw-room-popular__actions">
                        <p className="hw-room-popular__stats">
                          {[
                            story.rating > 0 ? `${story.rating.toFixed(1)} rating` : "",
                            countLabel(story.readers, "read"),
                          ]
                            .filter(Boolean)
                            .join(" · ")}
                        </p>
                        <span className="hw-room-popular__acts">
                          <RoomFollowButton storyId={story.id} title={story.title} />
                          <a className="hw-room-read" href={story.chapter_url || story.url}>
                            Read
                            <span className="hw-room-sr">{` ${decodeTitle(story.title)}`}</span>
                          </a>
                        </span>
                      </div>
                    </article>
                  </div>
                );
              })}
              {wall ? null : (
                <div className="hw-room-popular__lampslot" aria-hidden="true">
                  <RoomLamp className="hw-room-popular__lamp" />
                </div>
              )}
            </div>
            <div className="hw-room-plank hw-room-popular__plank" aria-hidden="true">
              <span className="hw-room-woodgrain" />
              {wall ? null : (
                <>
                  <Bracket className="hw-room-popular__bracket hw-room-popular__bracket--a" />
                  <Bracket className="hw-room-popular__bracket hw-room-popular__bracket--b" />
                  <Bracket className="hw-room-popular__bracket hw-room-popular__bracket--c" />
                </>
              )}
            </div>
            <div className="hw-room-popular__ranks">
              {shown.map((story, index) => (
                <p
                  key={story.id}
                  className="hw-room-popular__rank"
                  aria-label={`Rank ${index + 1}, ${countLabel(story.readers, "read")}`}
                >
                  {wall ? (
                    <>
                      <span className="hw-room-popular__num">{`No. ${index + 1}`}</span>
                      <span className="hw-room-popular__name">{decodeTitle(story.title)}</span>
                      <span className="hw-room-popular__reads">{countLabel(story.readers, "read")}</span>
                    </>
                  ) : (
                    <>
                      <span className="hw-room-popular__num">{index + 1}</span>
                      <span className="hw-room-popular__ember" aria-hidden="true" />
                      <span>{countLabel(story.readers, "read")}</span>
                    </>
                  )}
                </p>
              ))}
              {wall ? null : <span className="hw-room-popular__rank-gap" aria-hidden="true" />}
            </div>
          </div>
        </div>
      ) : (
        <p className="hw-room-empty">No popular stories in this genre yet.</p>
      )}
    </section>
  );
}
