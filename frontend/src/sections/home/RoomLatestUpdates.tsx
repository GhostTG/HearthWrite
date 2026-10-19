import { useId, useMemo, useState } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import { usePhone } from "../../phone";
import { RoomTitleCover } from "./RoomTitleCover";
import { decodeTitle, updateDayBucket } from "./roomFormat";

type RoomLatestUpdatesProps = {
  latest: CardDTO[];
  followed: CardDTO[];
};

type LatestMode = "all" | "follow";

const DAY_ORDER = ["Today", "Yesterday", "Earlier"] as const;

export function RoomLatestUpdates({ latest, followed }: RoomLatestUpdatesProps) {
  const titleId = useId();
  const [mode, setMode] = useState<LatestMode>("all");
  const phone = usePhone();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");

  const rows = useMemo(() => {
    const source = mode === "follow" ? followed : latest.length ? latest : followed;
    return source.filter((story) => story && !story.is_dummy && story.id > 0).slice(0, phone ? 6 : 11);
  }, [mode, latest, followed, phone]);

  const groups = useMemo(() => {
    const buckets: Record<(typeof DAY_ORDER)[number], CardDTO[]> = {
      Today: [],
      Yesterday: [],
      Earlier: [],
    };
    for (const story of rows) buckets[updateDayBucket(story.updated_label)].push(story);
    return DAY_ORDER.filter((day) => buckets[day].length > 0).map((day) => ({ day, rows: buckets[day] }));
  }, [rows]);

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
        <div className="hw-room-latest__tools">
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
          {phone ? (
            <a className="hw-room-viewall" href={exploreUrl}>
              All
            </a>
          ) : null}
        </div>
      </header>

      {rows.length === 0 ? (
        <p className="hw-room-empty">{emptyCopy}</p>
      ) : (
        <div className="hw-room-latest__list">
          {groups.map((group) => (
            <div key={group.day}>
              <p className="hw-room-latest__day">{group.day}</p>
              <ul>
                {group.rows.map((story) => {
                  const href = story.chapter_url || story.url;
                  return (
                    <li key={`${mode}-${story.id}`} className="hw-room-latest__item">
                      <span className="hw-room-latest__thumb" aria-hidden="true">
                        {story.cover ? (
                          <img src={story.cover} alt="" width={40} height={60} />
                        ) : (
                          <RoomTitleCover title={story.title} genre={story.genre} />
                        )}
                      </span>
                      <span className="hw-room-latest__copy">
                        <span className="hw-room-latest__story">{decodeTitle(story.title)}</span>
                        {story.last_chapter ? (
                          <span className="hw-room-latest__chapter">{decodeTitle(story.last_chapter)}</span>
                        ) : null}
                        <span className="hw-room-latest__meta">
                          {story.author ? <span>{story.author}</span> : null}
                          {story.author && story.updated_label ? <b aria-hidden="true">·</b> : null}
                          {story.updated_label ? <span>{story.updated_label}</span> : null}
                        </span>
                      </span>
                      <a className="hw-room-read hw-room-read--xs hw-room-read--ol" href={href}>
                        Read
                        <span className="hw-room-sr">{` ${decodeTitle(story.title)}`}</span>
                      </a>
                    </li>
                  );
                })}
              </ul>
            </div>
          ))}
        </div>
      )}
      {phone ? null : (
        <a className="hw-room-viewall hw-room-latest__all" href={exploreUrl}>
          All updates
        </a>
      )}
    </section>
  );
}
