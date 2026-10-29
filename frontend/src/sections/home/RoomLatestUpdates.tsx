import { useId, useMemo, useState, useLayoutEffect, useRef } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import { usePhone } from "../../phone";
import { RoomTitleCover } from "./RoomTitleCover";
import { chapterDisplayName, decodeTitle, updateDayBucket } from "./roomFormat";
import { useRoomWall } from "./roomWallContext";

/* Wall: two columns of six paper slips beside the Gems window. */
const WALL_ROWS = 12;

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
  const wall = useRoomWall();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  /* Desk: as many rows as fit beside Gems + Popular tags, so both columns end together. */
  const [fit, setFit] = useState(6);
  const ceiling = useRef(99);
  const sectionRef = useRef<HTMLElement | null>(null);
  useLayoutEffect(() => {
    if (phone || wall) return undefined;
    const section = sectionRef.current;
    const stack = section?.closest(".hw-home-mid-pair")?.querySelector<HTMLElement>(".hw-home-mid-stack");
    if (!section || !stack) return undefined;
    let lastAvail = -1;
    const measure = () => {
      const availNow = Math.round(stack.getBoundingClientRect().height);
      if (Math.abs(availNow - lastAvail) > 2) {
        lastAvail = availNow;
        ceiling.current = 99;
      }
      const items = section.querySelectorAll<HTMLElement>(".hw-room-latest__item");
      const list = section.querySelector<HTMLElement>(".hw-room-latest__list");
      const all = section.querySelector<HTMLElement>(".hw-room-latest__all");
      if (!items.length || !list || !all) return;
      const rowH = items[0].getBoundingClientRect().height || 1;
      const natural = list.getBoundingClientRect().bottom - section.getBoundingClientRect().top + all.offsetHeight + 12;
      const avail = stack.getBoundingClientRect().height;
      setFit((n) => {
        if (natural > avail + 1) {
          ceiling.current = Math.min(ceiling.current, n - 1);
          return Math.max(4, n - 1);
        }
        const extra = Math.floor((avail - natural) / rowH);
        if (extra < 1) return n;
        return Math.max(4, Math.min(n + extra, 14, ceiling.current));
      });
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(stack);
    return () => ro.disconnect();
  });

  const rows = useMemo(() => {
    const source = mode === "follow" ? followed : latest.length ? latest : followed;
    return source.filter((story) => story && !story.is_dummy && story.id > 0).slice(0, phone ? 6 : wall ? WALL_ROWS : fit);
  }, [mode, latest, followed, phone, wall, fit]);

  const groups = useMemo(() => {
    /* Wall: one run of slips, newest first; the slip carries its own date line. */
    if (wall) return rows.length ? [{ day: "", rows }] : [];
    const buckets: Record<(typeof DAY_ORDER)[number], CardDTO[]> = {
      Today: [],
      Yesterday: [],
      Earlier: [],
    };
    for (const story of rows) buckets[updateDayBucket(story.updated_label)].push(story);
    return DAY_ORDER.filter((day) => buckets[day].length > 0).map((day) => ({ day: day as string, rows: buckets[day] }));
  }, [rows, wall]);

  const emptyCopy =
    mode === "follow"
      ? "Follow a serial and new chapters will land here."
      : "New chapters will land here when they publish.";

  return (
    <section ref={sectionRef} className="hw-room-latest" data-hw-section="home.latest" aria-labelledby={titleId}>
      <header className="hw-room-latest__head">
        <div>
          <h2 id={titleId} className="hw-room-title">
            Latest updates
          </h2>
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
          ) : wall ? (
            <a className="hw-room-viewall hw-room-viewall--arrow" href={exploreUrl}>
              All updates
            </a>
          ) : null}
        </div>
      </header>

      {rows.length === 0 ? (
        <p className="hw-room-empty">{emptyCopy}</p>
      ) : (
        <div className="hw-room-latest__list">
          {groups.map((group) => (
            <div key={group.day || "all"}>
              {group.day ? <p className="hw-room-latest__day">{group.day}</p> : null}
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
                        {(() => {
                          const chapter = chapterDisplayName(decodeTitle(story.last_chapter || ""), null, { ifNumericOnly: "arabic" });
                          return chapter ? <span className="hw-room-latest__chapter">{chapter}</span> : null;
                        })()}
                        <span className="hw-room-latest__meta">
                          {story.author ? <span>{story.author}</span> : null}
                          {story.author && story.updated_label ? <b aria-hidden="true">Â·</b> : null}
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
      {wall && rows.length > 0 && rows.length < WALL_ROWS ? (
        <p className="hw-room-latest__end">That&rsquo;s everything new for now.</p>
      ) : null}
      {phone || wall ? null : (
        <a className="hw-room-viewall hw-room-latest__all" href={exploreUrl}>
          View all
        </a>
      )}
    </section>
  );
}
