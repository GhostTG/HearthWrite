import { useCallback, useId, useMemo, useState } from "react";
import { StoryBook } from "../../components/StoryBook";
import { getWpBootstrap } from "../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../lib/cardToExploreItem";
import { hwBootUrl } from "../../lib/siteHref";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";
import type { ExploreItem } from "../../types/explore";
import { ExploreRoomModal } from "../explore/room/ExploreRoomModal";
import { RoomFollowButton } from "./RoomFollowButton";
import { RoomLamp, RoomSconce } from "./RoomLamp";
import { countLabel, decodeTitle } from "./roomFormat";
import { useRoomWall } from "./roomWallContext";
import "../explore/room/explore-room.css";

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
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);
  const closePreview = useCallback(() => setPreview(null), []);
  const homeBoot = useMemo(() => getWpBootstrap(), []);
  const modalBoot = useMemo(
    () => ({
      ajaxUrl: homeBoot.ajaxUrl,
      nonce: homeBoot.nonce,
      restUrl: homeBoot.restUrl,
      restNonce: homeBoot.restNonce,
      restStories: storiesPreviewUrl(homeBoot.restUrl),
    }),
    [homeBoot],
  );

  return (
    <section className="hw-room-popular" data-hw-section="home.popular" aria-labelledby={titleId}>
      <header className="hw-room-popular__head">
        <div>
          <h2 id={titleId} className="hw-room-title">
            Popular this week
          </h2>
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
                    <div className="hw-room-popular__cover">
                      <StoryBook
                        className="hw-room-face"
                        title={story.title}
                        url={story.url}
                        cover={story.cover}
                        ctaLabel="Open"
                      />
                      <span className="hw-room-popular__dim" aria-hidden="true" />
                      <div className="hw-exr__overlay hw-room-popular__overlay">
                      {(story.tags && story.tags.length ? story.tags : story.genres || []).length ? (
                        <div className="hw-exr__otags">
                          {(story.tags && story.tags.length ? story.tags : story.genres || [])
                            .slice(0, 3)
                            .map((tag) => (
                              <span key={tag} className="hw-exr__otag">
                                {tag}
                              </span>
                            ))}
                        </div>
                      ) : null}
                      {story.excerpt ? (
                        <p className="hw-exr__ox">{decodeTitle(story.excerpt)}</p>
                      ) : (
                        <span className="hw-exr__ox" />
                      )}
                      <p className="hw-exr__ost">
                        {[story.genre || "", story.rating > 0 ? story.rating.toFixed(1) : ""]
                          .filter(Boolean)
                          .join(" · ")}
                      </p>
                      <div className="hw-exr__acts">
                        <button
                          type="button"
                          className="hw-room-read hw-exr__more"
                          onClick={(event) =>
                            setPreview({ item: cardToExploreItem(story), opener: event.currentTarget })
                          }
                        >
                          View more
                          <span className="hw-room-sr">{` about ${decodeTitle(story.title)}`}</span>
                        </button>
                        <RoomFollowButton
                          storyId={story.id}
                          title={story.title}
                          className="hw-exr__follow"
                          variant="icon"
                        />
                        </div>
                      </div>
                    </div>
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
      {preview ? (
        <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={closePreview} />
      ) : null}
    </section>
  );
}
