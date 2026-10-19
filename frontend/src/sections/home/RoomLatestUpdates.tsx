import { useId, useMemo, useState } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import { usePhone } from "../../phone";
import { RoomFollowButton } from "./RoomFollowButton";

type RoomLatestUpdatesProps = {
  latest: CardDTO[];
  followed: CardDTO[];
};

type LatestMode = "all" | "follow";

export function RoomLatestUpdates({ latest, followed }: RoomLatestUpdatesProps) {
  const titleId = useId();
  const [mode, setMode] = useState<LatestMode>("all");
  const phone = usePhone();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const followedIds = useMemo(() => new Set(followed.map((story) => story.id)), [followed]);

  const rows = useMemo(() => {
    const source = mode === "follow" ? followed : latest.length ? latest : followed;
    return source.filter((story) => story && !story.is_dummy && story.id > 0).slice(0, phone ? 6 : 9);
  }, [mode, latest, followed, phone]);

  const emptyCopy =
    mode === "follow"
      ? "Follow a serial and new chapters will land here."
      : "New chapters will land here when they publish.";

  return (
    <section className="hw-room-latest" data-hw-section="home.latest" aria-labelledby={titleId}>
      <header className="hw-room-latest__head">
        <div>
          <p className="hw-room-kicker">Fresh ink</p>
          <h2 id={titleId} className="hw-room-title">
            Latest updates
          </h2>
          <p className="hw-room-sub">Newest chapters first</p>
        </div>
        <div className="hw-room-latest__switch" role="group" aria-label="Update source">
          <button
            type="button"
            className={`hw-room-chip${mode === "all" ? " is-on" : ""}`}
            aria-pressed={mode === "all"}
            onClick={() => setMode("all")}
          >
            All
          </button>
          <button
            type="button"
            className={`hw-room-chip${mode === "follow" ? " is-on" : ""}`}
            aria-pressed={mode === "follow"}
            onClick={() => setMode("follow")}
          >
            Following
          </button>
        </div>
      </header>

      <div className="hw-room-latest__card">
        {rows.length === 0 ? (
          <p className="hw-room-empty">{emptyCopy}</p>
        ) : (
          <ul className="hw-room-latest__list">
            {rows.map((story) => {
              const href = story.chapter_url || story.url;
              const chapter = story.last_chapter || "";
              const when = story.updated_label || "";
              return (
                <li key={`${mode}-${story.id}`} className="hw-room-latest__item">
                  <a className="hw-room-latest__main" href={href}>
                    {story.cover ? (
                      <img className="hw-room-latest__cover" src={story.cover} alt="" width={42} height={63} />
                    ) : (
                      <span className="hw-room-latest__cover hw-room-latest__cover--empty" aria-hidden="true" />
                    )}
                    <span className="hw-room-latest__copy">
                      <span className="hw-room-latest__story">{story.title}</span>
                      {chapter ? <span className="hw-room-latest__chapter">{chapter}</span> : null}
                      {story.author ? <span className="hw-room-latest__author">{story.author}</span> : null}
                    </span>
                  </a>
                  {when ? <span className="hw-room-latest__when">{when}</span> : null}
                  <RoomFollowButton storyId={story.id} title={story.title} initial={followedIds.has(story.id)} />
                </li>
              );
            })}
          </ul>
        )}
        <a className="hw-room-viewall hw-room-latest__all" href={exploreUrl}>
          View all
        </a>
      </div>
    </section>
  );
}
