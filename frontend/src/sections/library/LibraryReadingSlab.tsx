import { useState } from "react";
import { CapStats, CoverFace } from "../../shared/h3/shelf";
import { decode } from "../home/h3/h3data";
import { LibraryCarousel } from "./LibraryCarousel";
import { ArrowRightIcon, BookOpenIcon } from "./libraryIcons";
import { formatChapterProgress, type ReadingEntry } from "./libraryShelfData";

type LibraryReadingSlabProps = {
  entries: ReadingEntry[];
  exploreUrl: string;
};

function ReadingCard({ entry }: { entry: ReadingEntry }) {
  const { story } = entry;
  const title = decode(story.title);
  const pct = Math.max(0, Math.min(100, Math.round(entry.progress)));
  const href = story.url || entry.href;
  return (
    <article className="rail-item pcard">
      <div className="pc-well">
        <a className="ccv" href={href} aria-label={title}>
          <CoverFace s={story} w={118} />
        </a>
      </div>
      <div className="pc-body">
        <h3 className="pc-t">
          <a href={href}>{title}</a>
        </h3>
        {entry.statsless ? null : <CapStats card={story} />}
        <div className="pc-meter">
          <span className="pc-ch">{formatChapterProgress(decode(entry.chapterLabel), story.chapters)}</span>
          <b className="pc-pct">{pct}%</b>
        </div>
        <div
          className="lib-bar"
          role="progressbar"
          aria-label={`${title} progress`}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={pct}
        >
          <i style={{ width: `${pct}%` }} />
        </div>
        <div className="pc-act">
          <a className="cbtn pri" href={entry.href}>
            <BookOpenIcon />
            Continue
          </a>
        </div>
      </div>
    </article>
  );
}

export function LibraryReadingSlab({ entries, exploreUrl }: LibraryReadingSlabProps) {
  const [expanded, setExpanded] = useState(false);
  return (
    <section className="lib-slab lib-hero" data-hw-section="library.continue" aria-label="Currently reading">
      <header className="csh">
        <h2 className="cst">Currently reading</h2>
        <div className="cshr">
          <span className="clay-pill lib-count" aria-label={`${entries.length} stories`}>
            {entries.length}
          </span>
          {entries.length ? (
            <button
              type="button"
              className="clay-pill section-link"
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
        <LibraryCarousel label="Currently reading" expanded={expanded} className="lib-prog-rail" slots={3}>
          {entries.map((entry) => (
            <ReadingCard key={entry.story.id} entry={entry} />
          ))}
        </LibraryCarousel>
      ) : (
        <div className="hw-library-app__empty">
          <p>Nothing in progress yet. Open a chapter to light this shelf.</p>
          <a className="cbtn pri" href={exploreUrl}>
            Browse stories
          </a>
        </div>
      )}
    </section>
  );
}
