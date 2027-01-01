import { LIBRARY_SLAB_COLORS } from "../../tokens/palettes/libraryScenes";
import { useMemo, useState } from "react";
import { Plank } from "../../shared/h3/icons";
import { ShelfSpine } from "../../shared/h3/spine";
import { decode, randInt, rng, type H3Story } from "../home/h3/h3data";
import { BookOpenIcon } from "./libraryIcons";
import { LibraryStudyNiche } from "./LibraryStudyNiche";
import { formatChapterProgress, type ReadingEntry } from "./libraryShelfData";
import "../../shared/h3/h3-components.css";
import "../../shared/h3/h3-components-responsive.css";

type LibraryReadingSlabProps = {
  entries: ReadingEntry[];
  exploreUrl: string;
};

const CLOTH_PALETTES: [string, string][] = [
  [LIBRARY_SLAB_COLORS.c01, LIBRARY_SLAB_COLORS.c02],
  [LIBRARY_SLAB_COLORS.c03, LIBRARY_SLAB_COLORS.c04],
  [LIBRARY_SLAB_COLORS.c05, LIBRARY_SLAB_COLORS.c06],
  [LIBRARY_SLAB_COLORS.c07, LIBRARY_SLAB_COLORS.c08],
  [LIBRARY_SLAB_COLORS.c09, LIBRARY_SLAB_COLORS.c10],
  [LIBRARY_SLAB_COLORS.c11, LIBRARY_SLAB_COLORS.c12],
];

function toH3Story(entry: ReadingEntry, idx: number): H3Story {
  const s = entry.story;
  const cover = s.cover || "";
  return {
    id: s.id,
    title: s.title,
    author: s.author || "",
    author_id: 0,
    url: s.url || entry.href,
    cover,
    genre: s.genre || "",
    genres: s.genre ? [{ slug: s.genre.toLowerCase(), name: s.genre }] : [],
    excerpt: s.excerpt || "",
    readers: Number(s.readers ?? 0),
    views: Number(s.views ?? 0),
    views_7d: 0,
    rating: typeof s.rating === "number" ? s.rating : undefined,
    chapters: typeof s.chapters === "number" ? s.chapters : undefined,
    words: 0,
    published_ts: 0,
    slug: String(s.id),
    spine: cover ? { img: cover, flat: cover, dom: LIBRARY_SLAB_COLORS.c13, panel: LIBRARY_SLAB_COLORS.c14, tc: "gilt", busy: 0 } : null,
    cloth: CLOTH_PALETTES[idx % CLOTH_PALETTES.length],
  };
}

export function LibraryReadingSlab({ entries, exploreUrl }: LibraryReadingSlabProps) {
  const [selectedId, setSelectedId] = useState<number>(() => entries[0]?.story.id ?? 0);

  const spineItems = useMemo(
    () =>
      entries.map((entry, idx) => {
        const s = toH3Story(entry, idx);
        const r = rng(s.id * 97 + 21);
        const w = randInt(r, 48, 62);
        const h = randInt(r, 218, 250);
        return { entry, s, w, h, cw: Math.round(h / 1.5) };
      }),
    [entries],
  );

  const selectedEntry =
    entries.find((e) => e.story.id === selectedId) ?? entries[0] ?? null;

  const selectedTitle = selectedEntry ? decode(selectedEntry.story.title) : "";
  const selectedPct = selectedEntry
    ? Math.max(0, Math.min(100, Math.floor(selectedEntry.progress)))
    : 0;
  const totalUnread = entries.reduce((sum, e) => sum + Math.max(0, e.unreadChapters || 0), 0);

  return (
    <section
      className="lib-slab lib-hero hw-lib-continue"
      data-hw-section="library.continue"
      aria-label="Continue Reading"
    >
      <header className="csh">
        <h2 className="cst">Continue Reading</h2>
        <div className="cshr">
          {totalUnread > 0 ? (
            <span className="clay-pill hw-lib-unread-badge">
              +{totalUnread} new
            </span>
          ) : null}
          <span className="clay-pill lib-count" aria-label={`${entries.length} stories`}>
            {entries.length}
          </span>
        </div>
      </header>

      {entries.length ? (
        <>
          <div className="hw-h3 hw-lib-shelf-stage">
            <div className="hw-lib-shelf-row">
              <div className="ssrow hw-lib-spines" role="listbox" aria-label="Stories in progress">
                {spineItems.map(({ entry, s, w, h, cw }) => {
                  const isSelected = selectedEntry?.story.id === entry.story.id;
                  return (
                    <ShelfSpine
                      key={entry.story.id}
                      s={s}
                      w={w}
                      h={h}
                      cw={cw}
                      isOpen={isSelected}
                      picked={isSelected}
                      rib={entry.progress > 0}
                      onOpen={() => setSelectedId(entry.story.id)}
                      onClose={() => setSelectedId(entry.story.id)}
                    />
                  );
                })}
              </div>

              <div className="hw-lib-niche-slot">
                <LibraryStudyNiche />
              </div>
            </div>

            <Plank l={1} lx="28%" className="cplank full hw-lib-shelf-plank" />
          </div>

          {selectedEntry ? (
            <div className="md-well hw-lib-selected-bar" aria-live="polite">
              <div className="hw-lib-selected-bar__info">
                <div className="hw-lib-selected-bar__head">
                  <h3 className="hw-lib-selected-bar__title">
                    <a href={selectedEntry.story.url || selectedEntry.href}>{selectedTitle}</a>
                  </h3>
                  {selectedEntry.unreadChapters > 0 ? (
                    <span className="clay-pill hw-lib-unread-badge">
                      +{selectedEntry.unreadChapters} new
                    </span>
                  ) : null}
                  {selectedEntry.bookmark?.chapter_url ? (
                    <a
                      className="clay-pill hw-lib-bm-pill"
                      href={`${selectedEntry.bookmark.chapter_url}#hw-resume-bookmark`}
                    >
                      Bookmark: {decode(selectedEntry.bookmark.chapter_title || "Saved spot")}
                    </a>
                  ) : null}
                </div>
                <div className="hw-lib-selected-bar__meta">
                  <span>
                    {formatChapterProgress(
                      decode(selectedEntry.chapterLabel),
                      selectedEntry.story.chapters,
                    )}
                  </span>
                  <span>·</span>
                  <b>{selectedPct}% complete</b>
                </div>
                <div
                  className="lib-bar hw-lib-selected-bar__meter"
                  role="progressbar"
                  aria-label={`${selectedTitle} progress`}
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-valuenow={selectedPct}
                >
                  <i style={{ width: `${selectedPct}%` }} />
                </div>
              </div>

              <div className="hw-lib-selected-bar__actions">
                <a className="cbtn" href={selectedEntry.story.url || selectedEntry.href}>
                  Story page
                </a>
                {selectedEntry.unreadChapters > 0 && selectedEntry.nextUnreadUrl ? (
                  <a className="cbtn pri" href={selectedEntry.nextUnreadUrl}>
                    <BookOpenIcon />
                    Read +{selectedEntry.unreadChapters} new
                  </a>
                ) : (
                  <a className="cbtn pri" href={selectedEntry.href}>
                    <BookOpenIcon />
                    Continue reading
                  </a>
                )}
              </div>
            </div>
          ) : null}
        </>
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
