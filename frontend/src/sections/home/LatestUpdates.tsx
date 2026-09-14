import { useMemo, useState } from "react";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import type { CardDTO } from "../../types/card";
import "./latest-updates.css";

type LatestUpdatesProps = {
  latest: CardDTO[];
  followed: CardDTO[];
};

type LatestMode = "all" | "follow";

export function LatestUpdates({ latest, followed }: LatestUpdatesProps) {
  const [mode, setMode] = useState<LatestMode>("all");
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");

  const rows = useMemo(() => {
    const source = mode === "follow" ? followed : latest.length ? latest : followed;
    return source.slice(0, 9);
  }, [mode, latest, followed]);

  const emptyCopy =
    mode === "follow" ? "No updates from followed stories yet." : "No recent chapters yet.";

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
          <Text variant="meta" as="p" className="hw-latest-updates__empty">
            {emptyCopy}
          </Text>
        ) : (
          <ul className="hw-latest-updates__list">
            {rows.map((story) => {
              const href = story.chapter_url || story.url;
              const dummy = Boolean(story.is_dummy);
              const chapter = story.last_chapter || story.genre || "";
              const when = story.updated_label || "";
              const body = (
                <>
                  <span
                    className="hw-latest-updates__cover"
                    style={{ backgroundImage: story.cover ? `url(${story.cover})` : undefined }}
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
                </>
              );

              return (
                <li key={`${mode}-${story.id}`} className="hw-latest-updates__item">
                  {dummy ? (
                    <div className="hw-latest-updates__row hw-latest-updates__row--dummy" aria-hidden="true">
                      {body}
                    </div>
                  ) : (
                    <a className="hw-latest-updates__row" href={href}>
                      {body}
                    </a>
                  )}
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </section>
  );
}
