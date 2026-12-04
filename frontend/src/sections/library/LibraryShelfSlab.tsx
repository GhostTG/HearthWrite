import { useMemo, type Ref } from "react";
import { Cap, CoverFace } from "../../shared/h3/shelf";
import { decode } from "../home/h3/h3data";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO, LibraryTabId } from "../../types/library";
import { LibraryCarousel } from "./LibraryCarousel";
import { BookOpenIcon, ChevronDownIcon, CloseIcon } from "./libraryIcons";
import {
  DESKTOP_TAB_IDS,
  SORT_OPTIONS,
  TAB_META,
  isRemovableTab,
  type SortId,
} from "./libraryShelfData";

type LibraryShelfSlabProps = {
  tab: LibraryTabId;
  onTab: (tab: LibraryTabId) => void;
  panelPhase: "in" | "out";
  counts: Partial<Record<LibraryTabId, number>>;
  stories: CardDTO[];
  lists: LibraryListDTO[];
  sort: SortId;
  onSort: (sort: SortId) => void;
  onRemove: (story: CardDTO) => void;
  loggedIn: boolean;
  exploreUrl: string;
  slabRef?: Ref<HTMLElement>;
};

const DESKTOP_TABS = DESKTOP_TAB_IDS.map((id) => TAB_META.find((t) => t.id === id)).filter(
  (t): t is (typeof TAB_META)[number] => Boolean(t),
);

function realStories(stories: CardDTO[]): CardDTO[] {
  return stories.filter((s) => s.id > 0 && !s.is_dummy);
}

type LedgeProps = {
  label: string;
  stories: CardDTO[];
  removable: boolean;
  onRemove: (story: CardDTO) => void;
};

/** Cover grid on a ledge: covers sit on the plank, title + CapStats hang below (no author). */
function Ledge({ label, stories, removable, onRemove }: LedgeProps) {
  return (
    <LibraryCarousel
      label={label}
      as="ul"
      className="hw-library-app__ledge"
      trackClassName="hw-library-app__shelf md-well"
    >
      {stories.map((story) => {
        const title = decode(story.title);
        return (
          <li key={story.id} className="hw-library-app__book">
            <div className="hw-library-app__cov">
              <a className="hw-library-app__cov-link" href={story.url || "#"} aria-label={title}>
                <CoverFace s={story} w={120} />
              </a>
              {removable ? (
                <button
                  type="button"
                  className="hw-library-app__rm"
                  aria-label={`Remove ${title} from this shelf`}
                  onClick={() => onRemove(story)}
                >
                  <CloseIcon size={12} />
                </button>
              ) : null}
              <a
                className="hw-library-app__open"
                href={story.chapter_url || story.url || "#"}
                aria-label={`Open ${title}`}
              >
                <BookOpenIcon size={16} />
              </a>
            </div>
            <div className="hw-library-app__plank" aria-hidden="true" />
            <Cap card={story} className="hw-library-app__cap" />
          </li>
        );
      })}
    </LibraryCarousel>
  );
}

export function LibraryShelfSlab({
  tab,
  onTab,
  panelPhase,
  counts,
  stories,
  lists,
  sort,
  onSort,
  onRemove,
  loggedIn,
  exploreUrl,
  slabRef,
}: LibraryShelfSlabProps) {
  const active = TAB_META.find((row) => row.id === tab) ?? DESKTOP_TABS[0];
  const shelf = useMemo(() => realStories(stories), [stories]);

  let body;
  if (tab === "lists") {
    body = lists.length ? (
      <div className="hw-library-app__lists">
        {lists.map((list) => {
          const items = realStories(list.stories ?? []);
          return (
            <div key={list.id} className="hw-library-app__list-block">
              <h3 className="hw-library-app__list-title">{list.title || "Untitled list"}</h3>
              {items.length ? (
                <Ledge
                  label={list.title || "List"}
                  stories={items}
                  removable={false}
                  onRemove={onRemove}
                />
              ) : (
                <p className="hw-library-app__hint">This list is empty.</p>
              )}
            </div>
          );
        })}
      </div>
    ) : (
      <div className="hw-library-app__empty md-well">
        <p>
          {loggedIn ? active.empty : "Custom lists stay with your account. Sign in to see them here."}
        </p>
      </div>
    );
  } else if (shelf.length) {
    body = (
      <Ledge
        label={active.label}
        stories={shelf}
        removable={isRemovableTab(tab)}
        onRemove={onRemove}
      />
    );
  } else {
    body = (
      <div className="hw-library-app__empty md-well">
        <p>{active.empty}</p>
        <a className="cbtn" href={exploreUrl}>
          Browse stories
        </a>
      </div>
    );
  }

  return (
    <section
      ref={slabRef}
      className="hw-library-app__slab lib-slab"
      data-hw-section={tab === "lists" ? "library.lists" : tab === "history" ? "library.history" : "library.shelves"}
    >
      <div className="hw-library-app__shelf-bar">
        <div className="lib-tabs" role="tablist" aria-label="Shelves">
          {DESKTOP_TABS.map((def) => {
            const selected = tab === def.id;
            return (
              <button
                key={def.id}
                type="button"
                role="tab"
                id={`hw-lib-tab-${def.id}`}
                aria-selected={selected}
                aria-controls="hw-lib-panel"
                className={`lib-tab${selected ? " is-active" : ""}`}
                onClick={() => onTab(def.id)}
              >
                <span className="lt">{def.label}</span>
                <span className="ln">{counts[def.id] ?? 0}</span>
              </button>
            );
          })}
        </div>
        <label className="hw-library-app__sort">
          <span className="hw-library-app__sort-label">Sort</span>
          <span className="cbtn hw-library-app__sort-box">
            <select
              value={sort}
              disabled={tab === "lists"}
              onChange={(event) => onSort(event.target.value as SortId)}
            >
              {SORT_OPTIONS.map((opt) => (
                <option key={opt.id} value={opt.id}>
                  {opt.label}
                </option>
              ))}
            </select>
            <ChevronDownIcon size={14} />
          </span>
        </label>
      </div>
      <div
        key={tab}
        id="hw-lib-panel"
        role="tabpanel"
        aria-labelledby={`hw-lib-tab-${tab}`}
        className={`hw-library-app__panel hw-library-app__panel--${panelPhase}`}
      >
        {body}
      </div>
    </section>
  );
}
