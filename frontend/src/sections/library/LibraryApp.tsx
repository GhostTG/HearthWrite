import { useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { BookshelfBook, BookshelfRow } from "../../components/BookshelfRow";
import { EmberField } from "../../components/EmberField";
import {
  StoryBookFromCard,
  StoryBookFromContinue,
} from "../../components/StoryBook";
import type { WpLibraryBootstrap } from "../../islands/library/bootstrap";
import { PhoneSheet, usePhone } from "../../phone";
import { Button } from "../../primitives/Button";
import { Stage } from "../../primitives/Stage";
import { Text } from "../../primitives/Text";
import { booksPerShelf, chunkShelfItems } from "../../lib/chunkShelfItems";
import { formatContinueLastRead } from "../home/ContinueSection";
import type { CardDTO } from "../../types/card";
import type { ContinueDTO } from "../../types/home";
import type { LibraryListDTO, LibraryPayload, LibraryTabId } from "../../types/library";
import paperGrain from "../../assets/textures/paper-grain.webp";
import heroGrain from "../../assets/textures/hero-grain.webp";
import { LibraryListCta } from "./LibraryListCta";
import { LibraryProgressCard, type LibraryProgressMeta } from "./LibraryProgressCard";
import { LibraryShelfMark, type LibraryMarkId } from "./LibraryShelfMark";
import "./library-app.css";
import "./library-phone.css";

type LibraryAppProps = {
  payload: LibraryPayload;
  /** Optional WP boot for create-list AJAX (Storybook may omit). */
  boot?: WpLibraryBootstrap | null;
  /** Force phone composition in Storybook frames. */
  forcePhone?: boolean;
};

type TabDef = {
  id: LibraryTabId;
  label: string;
  empty: string;
};

type SortId = "default" | "title_asc" | "title_desc" | "progress";

const TAB_META: TabDef[] = [
  { id: "all", label: "All", empty: "Nothing on your shelves yet." },
  { id: "currently_reading", label: "Reading", empty: "Nothing on your reading shelf yet." },
  { id: "want_to_read", label: "Want to read", empty: "Your want-to-read list is empty." },
  { id: "completed", label: "Finished", empty: "No finished stories yet." },
  { id: "on_hold", label: "On hold", empty: "Nothing on hold." },
  { id: "dropped", label: "Dropped", empty: "No dropped stories." },
  { id: "history", label: "History", empty: "No recent opens tracked yet." },
  { id: "lists", label: "My lists", empty: "No custom lists yet." },
];

/** Phone pill tabs match the Library mockup (no All / On hold / Lists pills). */
const PHONE_TAB_IDS: LibraryTabId[] = [
  "currently_reading",
  "want_to_read",
  "completed",
  "dropped",
  "history",
];

const PHONE_BLURBS: Record<string, string> = {
  currently_reading: "Stories you're currently reading. Pick up where you left off.",
  want_to_read: "Stories saved for later. Start whenever the mood strikes.",
  completed: "Stories you've completed. Ready for a reread anytime.",
  dropped: "Stories you set aside. Return whenever you're ready.",
  history: "Recently opened stories, newest first.",
};

const PHONE_LABELS: Record<string, string> = {
  currently_reading: "Reading",
  want_to_read: "Want to Read",
  completed: "Finished",
  dropped: "Dropped",
  history: "History",
};

const SORT_OPTIONS: { id: SortId; label: string }[] = [
  { id: "default", label: "Shelf order" },
  { id: "title_asc", label: "Title A-Z" },
  { id: "title_desc", label: "Title Z-A" },
  { id: "progress", label: "Progress" },
];

function uniqueShelfStories(payload: LibraryPayload): CardDTO[] {
  const seen = new Set<number>();
  const out: CardDTO[] = [];
  for (const shelf of payload.shelves ?? []) {
    for (const story of shelf.stories ?? []) {
      if (!story?.id || seen.has(story.id)) continue;
      seen.add(story.id);
      out.push(story);
    }
  }
  return out;
}

function storiesForTab(payload: LibraryPayload, tab: LibraryTabId): CardDTO[] {
  if (tab === "all") return uniqueShelfStories(payload);
  if (tab === "history") return payload.history ?? [];
  if (tab === "lists") return [];
  const shelf = (payload.shelves ?? []).find((row) => row.id === tab);
  return shelf?.stories ?? [];
}

function tabLabel(payload: LibraryPayload, def: TabDef): string {
  if (def.id === "all" || def.id === "history" || def.id === "lists") {
    return def.label;
  }
  const shelf = (payload.shelves ?? []).find((row) => row.id === def.id);
  return shelf?.title || def.label;
}

function tabCount(payload: LibraryPayload, def: TabDef): number {
  if (def.id === "lists") return (payload.lists ?? []).length;
  return storiesForTab(payload, def.id).length;
}

function useShelfCapacity(size: "default" | "featured") {
  const [perRow, setPerRow] = useState(() =>
    typeof window === "undefined" ? 6 : booksPerShelf(window.innerWidth, size),
  );

  useEffect(() => {
    const update = () => setPerRow(booksPerShelf(window.innerWidth, size));
    update();
    window.addEventListener("resize", update);
    return () => window.removeEventListener("resize", update);
  }, [size]);

  return perRow;
}

function continueProgressMap(items: ContinueDTO[]): Map<number, ContinueDTO> {
  const map = new Map<number, ContinueDTO>();
  for (const item of items) {
    const id = Number(item.id);
    if (id > 0 && !map.has(id)) map.set(id, item);
  }
  return map;
}

function progressForStory(
  story: CardDTO,
  tab: LibraryTabId,
  continueById: Map<number, ContinueDTO>,
): LibraryProgressMeta {
  const cont = continueById.get(story.id);
  if (tab === "completed") {
    return {
      progress: 100,
      chapterLabel: story.last_chapter?.trim() || cont?.last_chapter?.trim() || "Finished",
    };
  }
  if (tab === "want_to_read") {
    if (cont && cont.progress > 0) {
      return {
        progress: cont.progress,
        chapterLabel: cont.last_chapter?.trim() || story.last_chapter?.trim() || "Saved for later",
      };
    }
    return {
      progress: 0,
      chapterLabel: "Not started yet",
    };
  }
  if (cont) {
    return {
      progress: cont.progress,
      chapterLabel: cont.last_chapter?.trim() || story.last_chapter?.trim() || "In progress",
    };
  }
  if (story.last_chapter?.trim()) {
    return { progress: 0, chapterLabel: story.last_chapter.trim() };
  }
  if (tab === "dropped") {
    return { progress: 0, chapterLabel: "Set aside" };
  }
  if (tab === "history") {
    return { progress: 0, chapterLabel: "Recently opened" };
  }
  return { progress: 0, chapterLabel: "In progress" };
}

function sortStories(
  stories: CardDTO[],
  sort: SortId,
  progressOf: (story: CardDTO) => LibraryProgressMeta,
): CardDTO[] {
  if (sort === "default") return stories;
  const copy = [...stories];
  if (sort === "title_asc") {
    copy.sort((a, b) => a.title.localeCompare(b.title));
  } else if (sort === "title_desc") {
    copy.sort((a, b) => b.title.localeCompare(a.title));
  } else if (sort === "progress") {
    copy.sort((a, b) => progressOf(b).progress - progressOf(a).progress);
  }
  return copy;
}

function isMarkId(id: LibraryTabId): id is LibraryMarkId {
  return (
    id === "currently_reading" ||
    id === "want_to_read" ||
    id === "completed" ||
    id === "dropped" ||
    id === "history"
  );
}

const TAB_IDS = new Set(TAB_META.map((t) => t.id));

/** Deep link from Collections View all: `?shelf=want_to_read`. */
function tabFromQuery(phone: boolean): LibraryTabId {
  if (typeof window === "undefined") return phone ? "currently_reading" : "all";
  try {
    const shelf = new URLSearchParams(window.location.search).get("shelf");
    if (shelf && TAB_IDS.has(shelf as LibraryTabId)) {
      return shelf as LibraryTabId;
    }
  } catch {
    /* ignore */
  }
  return phone ? "currently_reading" : "all";
}

export function LibraryApp({ payload, boot = null, forcePhone = false }: LibraryAppProps) {
  const phoneHook = usePhone();
  const phone = forcePhone || phoneHook;
  const [tab, setTab] = useState<LibraryTabId>(() => tabFromQuery(phone));
  const [panelPhase, setPanelPhase] = useState<"in" | "out">("in");
  const panelTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const [lists, setLists] = useState<LibraryListDTO[]>(() => payload.lists ?? []);
  const [menuStoryId, setMenuStoryId] = useState<number | null>(null);
  const [sortOpen, setSortOpen] = useState(false);
  const [sort, setSort] = useState<SortId>("default");
  const [toast, setToast] = useState<{ message: string; tone: "ok" | "err" } | null>(null);
  const toastTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const continueItems = payload.continue_items ?? [];
  const exploreUrl = payload.explore_url || "/explore/";
  const continueById = useMemo(() => continueProgressMap(continueItems), [continueItems]);
  const stories = useMemo(() => storiesForTab(payload, tab), [payload, tab]);
  const continuePerRow = useShelfCapacity("default");
  const shelfPerRow = useShelfCapacity("default");
  const continueRows = useMemo(
    () => chunkShelfItems(continueItems, continuePerRow),
    [continueItems, continuePerRow],
  );
  const storyRows = useMemo(() => chunkShelfItems(stories, shelfPerRow), [stories, shelfPerRow]);
  const grainStyle = {
    "--hw-hero-grain-url": `url("${heroGrain}")`,
    "--hw-paper-grain-url": `url("${paperGrain}")`,
  } as CSSProperties;
  const activeMeta = TAB_META.find((row) => row.id === tab) ?? TAB_META[0];
  const phoneTabs = TAB_META.filter((def) => PHONE_TAB_IDS.includes(def.id));

  const phoneStories = useMemo(() => {
    const real = stories.filter((s) => s.id > 0 && !s.is_dummy);
    return sortStories(real, sort, (story) => progressForStory(story, tab, continueById));
  }, [stories, sort, tab, continueById]);

  useEffect(() => {
    setLists(payload.lists ?? []);
  }, [payload.lists]);

  useEffect(() => {
    return () => {
      if (panelTimer.current) clearTimeout(panelTimer.current);
      if (toastTimer.current) clearTimeout(toastTimer.current);
    };
  }, []);

  const showToast = (message: string, tone: "ok" | "err" = "ok") => {
    setToast({ message, tone });
    if (toastTimer.current) clearTimeout(toastTimer.current);
    toastTimer.current = setTimeout(() => {
      setToast(null);
      toastTimer.current = null;
    }, 2600);
  };

  const selectTab = (next: LibraryTabId) => {
    if (next === tab) return;
    setMenuStoryId(null);
    setSort("default");
    const reduceMotion =
      typeof window !== "undefined" &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reduceMotion) {
      setTab(next);
      setPanelPhase("in");
      return;
    }
    if (panelTimer.current) clearTimeout(panelTimer.current);
    setPanelPhase("out");
    panelTimer.current = setTimeout(() => {
      setTab(next);
      setPanelPhase("in");
      panelTimer.current = null;
    }, 160);
  };

  const phoneSectionTitle = PHONE_LABELS[tab] || tabLabel(payload, activeMeta);
  const phoneCount = phoneStories.length;
  const phoneBlurb = PHONE_BLURBS[tab] || "";

  return (
    <div
      className={`hw-library-app hw-atmosphere-canvas hw-stage--ad-aware${phone ? " hw-library-app--phone" : ""}`}
      data-hw-library="react"
      style={grainStyle}
    >
      <Stage density="wide" adAware pad={false} className="hw-library-app__stage">
        <header className="hw-library-app__hero">
          <Text variant="hero" as="h1">
            {phone ? "Library" : "Your library"}
          </Text>
          {!phone ? (
            <Text variant="body" as="p" className="hw-library-app__lede">
              Stories are places we carry with us.
            </Text>
          ) : null}
        </header>

        <section
          className="hw-library-app__continue hw-library-app__desktop-only"
          data-hw-section="library.continue"
        >
          <Text variant="title" as="h2">
            Recent reading history
          </Text>
          {continueItems.length ? (
            <div className="hw-library-app__shelf-stack">
              {continueRows.map((row, rowIndex) => (
                <BookshelfRow
                  key={`continue-shelf-${rowIndex}`}
                  aria-label={`Recent reading history shelf ${rowIndex + 1}`}
                >
                  {row.map((item, index) => (
                    <BookshelfBook key={item.id ?? `${item.url}-${index}`}>
                      <StoryBookFromContinue
                        item={item}
                        lastReadLabel={formatContinueLastRead(item.last_hours)}
                      />
                    </BookshelfBook>
                  ))}
                </BookshelfRow>
              ))}
            </div>
          ) : (
            <div className="hw-library-app__empty">
              <Text variant="meta" as="p">
                Nothing in progress yet — open a chapter to light this shelf.
              </Text>
              <Button href={exploreUrl} variant="primary">
                Browse stories
              </Button>
            </div>
          )}
        </section>

        <section
          className="hw-library-app__gallery hw-library-app__desktop-only"
          data-hw-section="library.shelves"
        >
          <div className="hw-library-app__tabs" role="tablist" aria-label="Shelves">
            {TAB_META.map((def) => {
              const selected = tab === def.id;
              return (
                <button
                  key={def.id}
                  type="button"
                  role="tab"
                  id={`hw-lib-tab-${def.id}`}
                  aria-selected={selected}
                  aria-controls={`hw-lib-panel-${def.id}`}
                  className={`hw-library-app__tab${selected ? " is-active" : ""}`}
                  onClick={() => selectTab(def.id)}
                >
                  <span>{tabLabel(payload, def)}</span>
                  <em>{tabCount(payload, def)}</em>
                </button>
              );
            })}
          </div>

          <div
            key={`desk-${tab}`}
            className={`hw-library-app__panel hw-library-app__panel--${panelPhase}`}
            role="tabpanel"
            id={`hw-lib-panel-${tab}`}
            aria-labelledby={`hw-lib-tab-${tab}`}
            data-hw-section={
              tab === "lists" ? "library.lists" : tab === "history" ? "library.history" : "library.shelves"
            }
          >
            <div className="hw-library-app__panel-head">
              <Text variant="title" as="h2">
                {tabLabel(payload, activeMeta)}
              </Text>
            </div>

            {tab === "lists" ? (
              lists.length ? (
                <div className="hw-library-app__lists">
                  {lists.map((list) => {
                    const listStories = list.stories ?? [];
                    const listRows = chunkShelfItems(listStories, shelfPerRow);
                    return (
                      <div key={list.id} className="hw-library-app__list-block">
                        <Text variant="label" as="h3" className="hw-library-app__list-title">
                          {list.title || "Untitled list"}
                        </Text>
                        {listStories.length ? (
                          <div className="hw-library-app__shelf-stack">
                            {listRows.map((row, rowIndex) => (
                              <BookshelfRow
                                key={`${list.id}-shelf-${rowIndex}`}
                                aria-label={`${list.title || "List"} shelf ${rowIndex + 1}`}
                              >
                                {row.map((story) => (
                                  <BookshelfBook key={`${list.id}-${story.id}`}>
                                    <StoryBookFromCard story={story} ctaLabel="Open" />
                                  </BookshelfBook>
                                ))}
                              </BookshelfRow>
                            ))}
                          </div>
                        ) : (
                          <Text variant="meta" as="p">
                            This list is empty.
                          </Text>
                        )}
                      </div>
                    );
                  })}
                </div>
              ) : (
                <div className="hw-library-app__empty">
                  <Text variant="meta" as="p">
                    {payload.flags?.logged_in
                      ? activeMeta.empty
                      : "Custom lists stay with your account — sign in to see them here."}
                  </Text>
                  <Button href={exploreUrl} variant="ghost">
                    Find stories
                  </Button>
                </div>
              )
            ) : stories.length ? (
              <div className="hw-library-app__shelf-stack" aria-label={tabLabel(payload, activeMeta)}>
                {storyRows.map((row, rowIndex) => (
                  <BookshelfRow
                    key={`${tab}-shelf-${rowIndex}`}
                    aria-label={`${tabLabel(payload, activeMeta)} shelf ${rowIndex + 1}`}
                  >
                    {row.map((story) => (
                      <BookshelfBook key={story.id}>
                        <StoryBookFromCard story={story} ctaLabel="Open" />
                      </BookshelfBook>
                    ))}
                  </BookshelfRow>
                ))}
              </div>
            ) : (
              <div className="hw-library-app__empty">
                <Text variant="meta" as="p">
                  {activeMeta.empty}
                </Text>
                <Button href={exploreUrl} variant="ghost">
                  Browse stories
                </Button>
              </div>
            )}
          </div>
        </section>

        <section
          className="hw-library-app__gallery hw-library-app__phone-only"
          data-hw-section="library.shelves"
        >
          <div className="hw-library-app__phone-tabs" role="tablist" aria-label="Library lists">
            {phoneTabs.map((def) => {
              const selected = tab === def.id;
              const label = PHONE_LABELS[def.id] || tabLabel(payload, def);
              return (
                <button
                  key={def.id}
                  type="button"
                  role="tab"
                  id={`hw-lib-phone-tab-${def.id}`}
                  aria-selected={selected}
                  aria-controls={`hw-lib-phone-panel-${def.id}`}
                  className={`hw-library-app__phone-tab${selected ? " is-active" : ""}`}
                  onClick={() => selectTab(def.id)}
                >
                  {label}
                </button>
              );
            })}
          </div>

          <div
            key={`phone-${tab}`}
            className={`hw-library-app__panel hw-library-app__panel--${panelPhase}`}
            role="tabpanel"
            id={`hw-lib-phone-panel-${tab}`}
            aria-labelledby={`hw-lib-phone-tab-${tab}`}
            data-hw-section={tab === "history" ? "library.history" : "library.shelves"}
          >
            <header className="hw-library-app__section-head">
              <div className="hw-library-app__section-head-row">
                {isMarkId(tab) ? <LibraryShelfMark id={tab} title={phoneSectionTitle} /> : null}
                <div className="hw-library-app__section-copy">
                  <h2 className="hw-library-app__section-title">{phoneSectionTitle}</h2>
                  <p className="hw-library-app__section-count">
                    {phoneCount} {phoneCount === 1 ? "story" : "stories"}
                  </p>
                </div>
                <button
                  type="button"
                  className="hw-library-app__section-filter"
                  aria-label="Sort this list"
                  onClick={() => setSortOpen(true)}
                >
                  <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true">
                    <path
                      d="M4 7h10M4 12h16M4 17h7"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="1.6"
                      strokeLinecap="round"
                    />
                    <circle cx="17.5" cy="7" r="1.5" fill="currentColor" />
                    <circle cx="10.5" cy="17" r="1.5" fill="currentColor" />
                  </svg>
                </button>
              </div>
              {phoneBlurb ? <p className="hw-library-app__section-blurb">{phoneBlurb}</p> : null}
            </header>

            {phoneStories.length ? (
              <ul className="hw-library-progress-list">
                {phoneStories.map((story) => (
                  <li key={story.id}>
                    <LibraryProgressCard
                      story={story}
                      progress={progressForStory(story, tab, continueById)}
                      menuOpen={menuStoryId === story.id}
                      onOpenMenu={() => setMenuStoryId(story.id)}
                      onCloseMenu={() => setMenuStoryId(null)}
                    />
                  </li>
                ))}
              </ul>
            ) : (
              <div className="hw-library-app__empty">
                <Text variant="meta" as="p">
                  {activeMeta.empty}
                </Text>
                <Button href={exploreUrl} variant="ghost">
                  Browse stories
                </Button>
              </div>
            )}
          </div>

          <LibraryListCta
            boot={boot}
            loggedIn={Boolean(payload.flags?.logged_in)}
            onCreated={(list) => setLists((prev) => [list, ...prev])}
            onToast={showToast}
          />

          {lists.length ? (
            <div className="hw-library-app__custom-lists" aria-label="Your custom lists">
              {lists.map((list) => (
                <div key={list.id} className="hw-library-app__custom-list-row">
                  <strong>{list.title || "Untitled list"}</strong>
                  <span>
                    {(list.stories ?? []).length}{" "}
                    {(list.stories ?? []).length === 1 ? "story" : "stories"}
                  </span>
                </div>
              ))}
            </div>
          ) : null}
        </section>
      </Stage>
      <EmberField density="sparse" className="hw-library-app__embers" />

      <PhoneSheet open={sortOpen} title="Sort" onClose={() => setSortOpen(false)}>
        <div className="hw-library-app__sort-options" role="listbox" aria-label="Sort stories">
          {SORT_OPTIONS.map((opt) => (
            <button
              key={opt.id}
              type="button"
              role="option"
              aria-selected={sort === opt.id}
              className={`hw-library-app__sort-option${sort === opt.id ? " is-active" : ""}`}
              onClick={() => {
                setSort(opt.id);
                setSortOpen(false);
              }}
            >
              {opt.label}
            </button>
          ))}
        </div>
      </PhoneSheet>

      {toast ? (
        <div
          className={`hw-library-app__toast${toast.tone === "err" ? " is-err" : ""}`}
          role="status"
        >
          {toast.message}
        </div>
      ) : null}
    </div>
  );
}