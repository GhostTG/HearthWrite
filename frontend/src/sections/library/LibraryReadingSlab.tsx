import { useState } from "react";
import { GenreIcon } from "../../components/GenreIcon";
import { CapStats, CoverFace } from "../../shared/h3/shelf";
import { decode } from "../home/h3/h3data";
import { LibraryCarousel } from "./LibraryCarousel";
import { ArrowRightIcon, BookOpenIcon } from "./libraryIcons";
import {
  formatChapterProgress,
  genreBucketFromLabel,
  type ReadingEntry,
} from "./libraryShelfData";

type LibraryReadingSlabProps = {
  entries: ReadingEntry[];
  exploreUrl: string;
};

function ReadingCard({ entry }: { entry: ReadingEntry }) {
  const { story } = entry;
  const title = decode(story.title);
  const pct = Math.max(0, Math.min(100, Math.round(entry.progress)));
  const bucket = story.genre ? genreBucketFromLabel(story.genre) : null;
  return (
    <article className="hw-library-app__read lib-slab">
      <a className="hw-library-app__read-cover md-well" href={story.url || entry.href} aria-label={title}>
        <span className="hw-library-app__read-cover-art">
          <CoverFace s={story} w={112} />
        </span>
      </a>
      <div className="hw-library-app__read-body">
        {story.genre ? (
          <span className="hw-library-app__genre">
            {bucket ? <GenreIcon bucket={bucket} size="sm" /> : null}
            {decode(story.genre)}
          </span>
        ) : null}
        <h3 className="hw-library-app__read-title">
          <a href={story.url || entry.href}>{title}</a>
        </h3>
        {entry.statsless ? null : <CapStats card={story} />}
        <div className="hw-library-app__read-meta">
          <span>{formatChapterProgress(decode(entry.chapterLabel), story.chapters)}</span>
          <b>{pct}%</b>
        </div>
        <div
          className="hw-library-app__bar"
          role="progressbar"
          aria-label={`${title} progress`}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={pct}
        >
          <span style={{ width: `${pct}%` }} />
        </div>
        <a className="cbtn pri hw-library-app__continue" href={entry.href}>
          <BookOpenIcon />
          Continue
        </a>
      </div>
    </article>
  );
}

export function LibraryReadingSlab({ entries, exploreUrl }: LibraryReadingSlabProps) {
  const [expanded, setExpanded] = useState(false);
  return (
    <section
      className="hw-library-app__slab lib-slab"
      data-hw-section="library.continue"
      aria-labelledby="hw-lib-reading-title"
    >
      <header className="hw-library-app__slab-head">
        <h2 id="hw-lib-reading-title" className="hw-library-app__slab-title">
          Currently reading
        </h2>
        <div className="lib-top-r">
          <span className="hw-library-app__count" aria-label={`${entries.length} in progress`}>
            {entries.length}
          </span>
          {entries.length > 1 ? (
            <button
              type="button"
              className="cbtn hw-library-app__view-all"
              aria-expanded={expanded}
              onClick={() => setExpanded((on) => !on)}
            >
              {expanded ? "Show less" : "View all"}
              <ArrowRightIcon />
            </button>
          ) : null}
        </div>
      </header>
      {entries.length ? (
        <LibraryCarousel
          label="Currently reading"
          expanded={expanded}
          trackClassName="hw-library-app__reading-well md-well"
        >
          {entries.map((entry) => (
            <ReadingCard key={entry.story.id} entry={entry} />
          ))}
        </LibraryCarousel>
      ) : (
        <div className="hw-library-app__empty md-well">
          <p>Nothing in progress yet. Open a chapter to light this shelf.</p>
          <a className="cbtn pri" href={exploreUrl}>
            Browse stories
          </a>
        </div>
      )}
    </section>
  );
}
