import { useMemo, useState } from "react";
import { roomUiEnabled } from "../../lib/roomUi";
import { Text } from "../../primitives/Text";
import { RoomLatestUpdates } from "./RoomLatestUpdates";
import { useMediaMax } from "../../lib/useSwipeNav";
import { hwBootUrl } from "../../lib/siteHref";
import { Vessel } from "../../visual";
import type { CardDTO } from "../../types/card";
import "./latest-updates.css";

type LatestUpdatesProps = {
  latest: CardDTO[];
  followed: CardDTO[];
};

type LatestMode = "all" | "follow";

export function LatestUpdates({ latest, followed }: LatestUpdatesProps) {
  if (roomUiEnabled()) return <RoomLatestUpdates latest={latest} followed={followed} />;
  return <LatestUpdatesDesk latest={latest} followed={followed} />;
}

function LatestUpdatesDesk({ latest, followed }: LatestUpdatesProps) {
  const [mode, setMode] = useState<LatestMode>("all");
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const compact = useMediaMax(720);

  const rows = useMemo(() => {
    const source = mode === "follow" ? followed : latest.length ? latest : followed;
    return source.slice(0, compact ? 5 : 9);
  }, [mode, latest, followed, compact]);

  const emptyCopy =
    mode === "follow" ? "Follow a serial and new chapters will land here." : "New chapters will land here when they publish.";

  return (
    <section data-hw-section="home.latest" className="hw-latest-updates">
      <div className="hw-latest-updates__panel">
        <header className="hw-latest-updates__header">
          <Text variant="label" as="h2" className="hw-latest-updates__title">
            Latest Updates
          </Text>
          <div className="hw-latest-updates__tools">
            <div className="hw-latest-updates__switch" role="group" aria-label="Update source">
              <button
                type="button"
                className={`hw-latest-updates__switch-btn${mode === "all" ? " is-active" : ""}`}
                aria-pressed={mode === "all"}
                onClick={() => setMode("all")}
              >
                All
              </button>
              <button
                type="button"
                className={`hw-latest-updates__switch-btn${mode === "follow" ? " is-active" : ""}`}
                aria-pressed={mode === "follow"}
                onClick={() => setMode("follow")}
              >
                Following
              </button>
            </div>
            <a className="hw-latest-updates__all" href={exploreUrl}>
              View all →
            </a>
          </div>
        </header>

        {rows.length === 0 ? (
          <Vessel motif="grid" variant="banner" label={emptyCopy} className="hw-latest-updates__vessel" />
        ) : (
          <ul className="hw-latest-updates__list">
            {rows.map((story) => {
              const href = story.chapter_url || story.url;
              const chapter = story.last_chapter || story.genre || "";
              const when = story.updated_label || "";
              return (
                <li key={`${mode}-${story.id}`} className="hw-latest-updates__item">
                  <a className="hw-latest-updates__row" href={href}>
                    <span
                      className="hw-latest-updates__cover"
                      style={{ backgroundImage: story.cover ? `url("${story.cover}")` : undefined }}
                      role="img"
                      aria-hidden="true"
                    />
                    <span className="hw-latest-updates__copy">
                      <Text variant="title" as="span" className="hw-latest-updates__story">
                        {story.title}
                      </Text>
                      <Text variant="meta" as="span" className="hw-latest-updates__meta">
                        {story.author}
                      </Text>
                    </span>
                    <span className="hw-latest-updates__aside">
                      {chapter ? <span className="hw-latest-updates__chapter">{chapter}</span> : null}
                      {when ? <span className="hw-latest-updates__when">{when}</span> : null}
                    </span>
                  </a>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </section>
  );
}
