import { useEffect, useMemo, useRef, useState } from "react";
import type { WpLibraryBootstrap } from "../../islands/library/bootstrap";
import { PhoneSheet } from "../../phone";
import { useMediaMax } from "../../lib/useSwipeNav";
import { useCinematicViewport } from "../../shared/h3/cinematicViewport";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO, LibraryPayload, LibraryTabId } from "../../types/library";
import { LibraryListCta } from "./LibraryListCta";
import { ArrowRightIcon } from "./libraryIcons";
import { LibraryListsSlab } from "./LibraryListsSlab";
import { LibraryProgressCard } from "./LibraryProgressCard";
import { LibraryReadingSlab } from "./LibraryReadingSlab";
import { LibraryShelfMark } from "./LibraryShelfMark";
import { LibraryShelfSlab } from "./LibraryShelfSlab";
import {
  removeStoryFromShelf,
  updateLibraryList,
  type UpdateLibraryListPatch,
} from "./libraryActions";
import {
  PHONE_BLURBS,
  PHONE_LABELS,
  PHONE_TAB_IDS,
  SORT_OPTIONS,
  TAB_META,
  buildReadingEntries,
  continueProgressMap,
  isMarkId,
  isRemovableTab,
  progressForStory,
  shelvedStoryCount,
  sortStories,
  storiesForTab,
  tabFromQuery,
  type SortId,
} from "./libraryShelfData";
import "./library-app.css";
import "./library-phone.css";

type LibraryAppProps = {
  payload: LibraryPayload;
  /** Optional WP boot for create-list AJAX (Storybook may omit). */
  boot?: WpLibraryBootstrap | null;
  /** Force phone composition in Storybook frames. */
  forcePhone?: boolean;
};

export function LibraryApp({ payload, boot = null, forcePhone = false }: LibraryAppProps) {
  const phoneHook = useMediaMax("(max-width: 720px), (max-height: 500px) and (max-width: 960px)");
  const phone = forcePhone || phoneHook;
  const [tab, setTab] = useState<LibraryTabId>(() => tabFromQuery(phone));
  const [panelPhase, setPanelPhase] = useState<"in" | "out">("in");
  const panelTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const shelfRef = useRef<HTMLElement>(null);
  const stageRef = useRef<HTMLDivElement>(null);
  const phoneTabsRef = useRef<HTMLDivElement>(null);
  const [morePhoneTabs, setMorePhoneTabs] = useState(false);
  useCinematicViewport(stageRef);
  const [lists, setLists] = useState<LibraryListDTO[]>(() => payload.lists ?? []);
  const [prevPayloadLists, setPrevPayloadLists] = useState(payload.lists);
  if (payload.lists !== prevPayloadLists) {
    setPrevPayloadLists(payload.lists);
    setLists(payload.lists ?? []);
  }
  const [hidden, setHidden] = useState<ReadonlySet<number>>(() => new Set());
  const [menuStoryId, setMenuStoryId] = useState<number | null>(null);
  const [sortOpen, setSortOpen] = useState(false);
  const [sort, setSort] = useState<SortId>("default");
  const [toast, setToast] = useState<{ message: string; tone: "ok" | "err" } | null>(null);
  const toastTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const exploreUrl = payload.explore_url || "/explore/";
  const loggedIn = Boolean(payload.flags?.logged_in);
  const continueById = useMemo(
    () => continueProgressMap(payload.continue_items ?? []),
    [payload.continue_items],
  );
  const readingEntries = useMemo(
    () => buildReadingEntries(payload, continueById),
    [payload, continueById],
  );
  const stories = useMemo(() => {
    const rows = storiesForTab(payload, tab);
    return isRemovableTab(tab) ? rows.filter((s) => !hidden.has(s.id)) : rows;
  }, [payload, tab, hidden]);
  const progressOf = (story: CardDTO) => progressForStory(story, tab, continueById);
  const sortedStories = useMemo(
    () => sortStories(stories, sort, (story) => progressForStory(story, tab, continueById)),
    [stories, sort, tab, continueById],
  );
  const counts = useMemo(() => {
    const out: Partial<Record<LibraryTabId, number>> = {};
    for (const def of TAB_META) {
      if (def.id === "lists") out.lists = lists.length;
      else {
        const rows = storiesForTab(payload, def.id);
        out[def.id] = (isRemovableTab(def.id) ? rows.filter((s) => !hidden.has(s.id)) : rows).length;
      }
    }
    return out;
  }, [payload, lists, hidden]);
  const shelvedCount = shelvedStoryCount(payload, hidden);
  const activeMeta = TAB_META.find((row) => row.id === tab) ?? TAB_META[0];
  const phoneTabs = TAB_META.filter((def) => PHONE_TAB_IDS.includes(def.id));

  useEffect(() => {
    const scroller = phoneTabsRef.current;
    if (!scroller) return;
    const sync = () => {
      setMorePhoneTabs(scroller.scrollLeft < scroller.scrollWidth - scroller.clientWidth - 1);
    };
    sync();
    const observer = typeof ResizeObserver === "undefined" ? null : new ResizeObserver(sync);
    observer?.observe(scroller);
    window.addEventListener("resize", sync);
    return () => {
      observer?.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, []);

  const phoneStories = useMemo(
    () => sortedStories.filter((s) => s.id > 0 && !s.is_dummy),
    [sortedStories],
  );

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

  const openLists = () => {
    selectTab("lists");
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    shelfRef.current?.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
  };

  const removeStory = async (story: CardDTO) => {
    setHidden((prev) => new Set(prev).add(story.id));
    const ok = await removeStoryFromShelf(story.id, boot);
    if (ok) {
      showToast(`Removed "${story.title}" from your shelf`);
      return;
    }
    setHidden((prev) => {
      const next = new Set(prev);
      next.delete(story.id);
      return next;
    });
    showToast("Could not update that shelf. Try again.", "err");
  };

  const handleUpdateList = async (listId: string, patch: UpdateLibraryListPatch) => {
    setLists((prev) =>
      prev.map((l) => {
        if (l.id !== listId) return l;
        const nextNotes = { ...(l.notes ?? {}) };
        if (typeof patch.story_id === "number" && typeof patch.note === "string") {
          if (patch.note) nextNotes[String(patch.story_id)] = patch.note;
          else delete nextNotes[String(patch.story_id)];
        }
        return {
          ...l,
          ...(patch.is_public !== undefined ? { is_public: patch.is_public } : {}),
          ...(patch.description !== undefined ? { description: patch.description } : {}),
          ...(patch.title !== undefined ? { title: patch.title } : {}),
          notes: nextNotes,
        };
      }),
    );
    const res = await updateLibraryList(listId, patch, boot);
    if (!res.ok) {
      showToast("Could not update list settings. Try again.", "err");
      return;
    }
    if (res.share_url) {
      setLists((prev) =>
        prev.map((l) => (l.id === listId ? { ...l, share_url: res.share_url } : l)),
      );
    }
    if (patch.is_public === true) {
      showToast("Rec List is now public and shareable");
    } else if (patch.is_public === false) {
      showToast("List set back to private");
    } else {
      showToast("Rec List saved");
    }
  };

  const copyListShareUrl = (shareUrl: string) => {
    const abs = shareUrl.startsWith("http")
      ? shareUrl
      : `${window.location.origin}${shareUrl.startsWith("/") ? "" : "/"}${shareUrl}`;
    if (navigator.clipboard?.writeText) {
      void navigator.clipboard.writeText(abs).then(() => {
        showToast("Rec List share link copied");
      });
    } else {
      showToast(abs);
    }
  };

  const phoneSectionTitle = PHONE_LABELS[tab] || activeMeta.label;
  const phoneCount = phoneStories.length;
  const phoneBlurb = PHONE_BLURBS[tab] || "";

  return (
    <div
      className={`hw-library-app lib${phone ? " hw-library-app--phone" : ""}`}
      data-opt="l1"
      data-hw-library="react"
    >
      <div className="hw-library-app__stage" ref={stageRef}>
        <header className="hw-library-app__hero lib-top">
          <h1 className="lib-h1">Library</h1>
          <span className="clay-pill lib-total">
            <b>{shelvedCount}</b> {shelvedCount === 1 ? "story" : "stories"} shelved
          </span>
        </header>

        <div className="hw-library-app__desk hw-library-app__desktop-only">
          <LibraryReadingSlab entries={readingEntries} exploreUrl={exploreUrl} />
          <LibraryShelfSlab
            slabRef={shelfRef}
            tab={tab}
            onTab={selectTab}
            panelPhase={panelPhase}
            counts={counts}
            stories={sortedStories}
            lists={lists}
            sort={sort}
            onSort={setSort}
            onRemove={(story) => void removeStory(story)}
            onUpdateList={(listId, patch) => void handleUpdateList(listId, patch)}
            onCopyShareUrl={copyListShareUrl}
            loggedIn={loggedIn}
            exploreUrl={exploreUrl}
          />
          <LibraryListsSlab
            lists={lists}
            boot={boot}
            loggedIn={loggedIn}
            onCreated={(list) => setLists((prev) => [list, ...prev])}
            onOpenLists={openLists}
            onToast={showToast}
          />
        </div>

        <section
          className="hw-library-app__gallery hw-library-app__phone-only"
          data-hw-section="library.shelves"
        >
          <div className="hw-library-app__phone-tabs-wrap">
            <div
              ref={phoneTabsRef}
              className="hw-library-app__phone-tabs"
              role="tablist"
              aria-label="Library lists"
              onScroll={(event) => {
                const scroller = event.currentTarget;
                setMorePhoneTabs(scroller.scrollLeft < scroller.scrollWidth - scroller.clientWidth - 1);
              }}
            >
              {phoneTabs.map((def) => {
                const selected = tab === def.id;
                const label = PHONE_LABELS[def.id] || def.label;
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
            <button
              type="button"
              className="hw-library-app__phone-tabs-next"
              aria-label="Scroll to more library lists"
              disabled={!morePhoneTabs}
              onClick={() => phoneTabsRef.current?.scrollBy({
                left: phoneTabsRef.current.clientWidth,
                behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth",
              })}
            >
              <ArrowRightIcon />
            </button>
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
                      progress={progressOf(story)}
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
            loggedIn={loggedIn}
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
      </div>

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