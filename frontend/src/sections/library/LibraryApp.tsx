import { useEffect, useMemo, useRef, useState } from "react";
import type { WpLibraryBootstrap } from "../../islands/library/bootstrap";
import { PhoneSheet, usePhone } from "../../phone";
import { useCinematicViewport } from "../../shared/h3/cinematicViewport";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO, LibraryPayload, LibraryShelfDTO } from "../../types/library";
import {
  LibraryActivityModal,
  LibraryFullStatsModal,
  LibraryReadingHistoryModal,
} from "./LibraryBoardsModal";
import { LibraryListCta } from "./LibraryListCta";
import { ArrowRightIcon } from "./libraryIcons";
import { LibraryListsSlab } from "./LibraryListsSlab";
import { LibraryPhoneListsPanel } from "./LibraryPhoneListsPanel";
import { LibraryProgressCard } from "./LibraryProgressCard";
import { LibraryReadingSlab } from "./LibraryReadingSlab";
import { LibraryShelfSlab } from "./LibraryShelfSlab";
import { LibraryWeeklyDash } from "./LibraryWeeklyDash";
import {
  deleteLibraryList,
  removeStoryFromCustomList,
  removeStoryFromShelf,
  reorderLibraryList,
  setStoryShelfStatus,
  toggleStoryInCustomList,
  updateLibraryList,
  type ShelfStatusId,
  type UpdateLibraryListPatch,
} from "./libraryActions";
import {
  PHONE_LABELS,
  PHONE_TAB_IDS,
  SORT_OPTIONS,
  TAB_META,
  buildReadingEntries,
  continueProgressMap,
  isRemovableTab,
  isStatusShelfTab,
  matchesLibraryQuery,
  progressForStory,
  shelvedStoryCount,
  sortStories,
  storiesForTab,
  tabFromQuery,
  type LibraryPayloadExt,
  type LibraryTabExtId,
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
  const extPayload = payload as LibraryPayloadExt;
  const phoneHook = usePhone();
  const phone = forcePhone || phoneHook;
  const hasUpdates = (extPayload.updates ?? []).length > 0;
  const [tab, setTab] = useState<LibraryTabExtId>(() => tabFromQuery(phone, hasUpdates));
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

  const [shelves, setShelves] = useState<LibraryShelfDTO[]>(() => payload.shelves ?? []);
  const [prevPayloadShelves, setPrevPayloadShelves] = useState(payload.shelves);
  if (payload.shelves !== prevPayloadShelves) {
    setPrevPayloadShelves(payload.shelves);
    setShelves(payload.shelves ?? []);
  }

  const [hidden, setHidden] = useState<ReadonlySet<number>>(() => new Set());
  const [menuStoryId, setMenuStoryId] = useState<number | null>(null);
  const [sortOpen, setSortOpen] = useState(false);
  const [sort, setSort] = useState<SortId>("default");
  const [searchQuery, setSearchQuery] = useState("");
  const [focusedListId, setFocusedListId] = useState<string | null>(null);
  const [statsModalOpen, setStatsModalOpen] = useState(false);
  const [activityModalOpen, setActivityModalOpen] = useState(false);
  const [readingHistoryOpen, setReadingHistoryOpen] = useState(false);
  const [toast, setToast] = useState<{ message: string; tone: "ok" | "err" } | null>(null);
  const toastTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const exploreUrl = payload.explore_url || "/explore/";
  const loggedIn = Boolean(payload.flags?.logged_in);
  const updates = useMemo(() => extPayload.updates ?? [], [extPayload.updates]);
  const bookmarks = useMemo(() => extPayload.bookmarks ?? {}, [extPayload.bookmarks]);
  const updatesByStoryId = useMemo(() => {
    const map = new Map<number, (typeof updates)[number]>();
    for (const u of updates) map.set(u.story.id, u);
    return map;
  }, [updates]);
  const continueById = useMemo(
    () => continueProgressMap(extPayload.continue_items ?? []),
    [extPayload.continue_items],
  );
  const readingEntries = useMemo(
    () => buildReadingEntries(extPayload, shelves, continueById),
    [extPayload, shelves, continueById],
  );
  const stories = useMemo(() => {
    const rows = storiesForTab(extPayload, shelves, tab);
    return isRemovableTab(tab) ? rows.filter((s) => !hidden.has(s.id)) : rows;
  }, [extPayload, shelves, tab, hidden]);
  const progressOf = (story: CardDTO) => progressForStory(story, tab, continueById);
  const sortedStories = useMemo(
    () => sortStories(stories, sort, (story) => progressForStory(story, tab, continueById)),
    [stories, sort, tab, continueById],
  );
  const shelvedCount = shelvedStoryCount(shelves, hidden);

  const desktopTabCounts = useMemo<Partial<Record<LibraryTabExtId, number>>>(() => {
    const unreadUpdates = updates.filter((u) => u.unread_chapters > 0).length;
    const byId = new Map(shelves.map((s) => [s.id, (s.stories ?? []).filter((st) => st.id > 0 && !st.is_dummy && !hidden.has(st.id)).length]));
    return {
      updates: unreadUpdates > 0 ? unreadUpdates : updates.length,
      want_to_read: byId.get("want_to_read") ?? 0,
      completed: byId.get("completed") ?? 0,
      on_hold: byId.get("on_hold") ?? 0,
      dropped: byId.get("dropped") ?? 0,
      history: (payload.history ?? []).filter((s) => s.id > 0 && !s.is_dummy).length,
      lists: lists.length,
    };
  }, [updates, shelves, hidden, payload.history, lists.length]);

  const activeMeta = TAB_META.find((row) => row.id === tab) ?? TAB_META[0];
  const phoneTabs = TAB_META.filter((def) => PHONE_TAB_IDS.includes(def.id));

  useEffect(() => {
    if (!phone) return;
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
  }, [phone]);

  const phoneStories = useMemo(
    () =>
      sortedStories.filter(
        (s) => s.id > 0 && !s.is_dummy && matchesLibraryQuery(s, searchQuery),
      ),
    [sortedStories, searchQuery],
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

  const selectTab = (next: LibraryTabExtId) => {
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

  const openLists = (listId?: string) => {
    setFocusedListId(listId ?? null);
    selectTab("lists");
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    window.setTimeout(() => {
      const target =
        (listId && document.getElementById(`hw-lib-list-${listId}`)) || shelfRef.current;
      target?.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
    }, 180);
  };

  const moveStoryStatus = async (story: CardDTO, nextStatus: Exclude<ShelfStatusId, "none">) => {
    const prevShelves = shelves;
    setShelves((cur) =>
      cur.map((sh) => {
        const without = (sh.stories ?? []).filter((s) => s.id !== story.id);
        if (sh.id === nextStatus) {
          return { ...sh, stories: [story, ...without] };
        }
        return { ...sh, stories: without };
      }),
    );
    const ok = await setStoryShelfStatus(story.id, nextStatus, boot);
    if (ok) {
      const label = TAB_META.find((t) => t.id === nextStatus)?.label || nextStatus;
      showToast(`Moved "${story.title}" to ${label}`);
      return;
    }
    setShelves(prevShelves);
    showToast("Could not update that shelf. Try again.", "err");
  };

  const removeStory = async (story: CardDTO) => {
    setHidden((prev) => new Set(prev).add(story.id));
    const ok = await removeStoryFromShelf(story.id, boot);
    if (ok) {
      setShelves((cur) =>
        cur.map((sh) => ({ ...sh, stories: (sh.stories ?? []).filter((s) => s.id !== story.id) })),
      );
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
    const prevLists = lists;
    setLists((cur) =>
      cur.map((l) => {
        if (l.id !== listId) return l;
        const nextNotes = { ...(l.notes ?? {}) };
        if (patch.story_id && patch.note !== undefined) {
          if (patch.note) nextNotes[String(patch.story_id)] = patch.note;
          else delete nextNotes[String(patch.story_id)];
        }
        return {
          ...l,
          is_public: patch.is_public !== undefined ? patch.is_public : l.is_public,
          description: patch.description !== undefined ? patch.description : l.description,
          title: patch.title !== undefined ? patch.title : l.title,
          notes: nextNotes,
        };
      }),
    );
    const res = await updateLibraryList(listId, patch, boot);
    if (!res.ok) {
      setLists(prevLists);
      showToast("Could not update that list. Try again.", "err");
      return;
    }
    if (res.share_url) {
      setLists((cur) =>
        cur.map((l) => (l.id === listId ? { ...l, share_url: res.share_url } : l)),
      );
    }
    if (patch.is_public !== undefined) {
      showToast(patch.is_public ? "Rec List is now public and shareable" : "List set to private");
    } else if (patch.description !== undefined) {
      showToast("Saved list blurb");
    } else if (patch.story_id !== undefined) {
      showToast("Saved recommendation note");
    }
  };

  const handleDeleteList = async (listId: string) => {
    const target = lists.find((l) => l.id === listId);
    const prevLists = lists;
    setLists((cur) => cur.filter((l) => l.id !== listId));
    const ok = await deleteLibraryList(listId, boot);
    if (ok) {
      showToast(`Deleted "${target?.title || "list"}"`);
      return;
    }
    setLists(prevLists);
    showToast("Could not delete that list. Try again.", "err");
  };

  const handleRemoveFromList = async (listId: string, story: CardDTO) => {
    const prevLists = lists;
    setLists((cur) =>
      cur.map((l) =>
        l.id === listId
          ? { ...l, stories: (l.stories ?? []).filter((s) => s.id !== story.id) }
          : l,
      ),
    );
    const ok = await removeStoryFromCustomList(listId, story.id, boot);
    if (ok) {
      showToast(`Removed "${story.title}" from list`);
      return;
    }
    setLists(prevLists);
    showToast("Could not remove story from list.", "err");
  };

  const handleToggleStoryInList = async (listId: string, story: CardDTO) => {
    const prevLists = lists;
    const list = lists.find((l) => l.id === listId);
    const exists = Boolean(list?.stories?.some((s) => s.id === story.id));
    setLists((cur) =>
      cur.map((l) => {
        if (l.id !== listId) return l;
        const nextStories = exists
          ? (l.stories ?? []).filter((s) => s.id !== story.id)
          : [...(l.stories ?? []), story];
        return { ...l, stories: nextStories };
      }),
    );
    const res = await toggleStoryInCustomList(listId, story.id, boot);
    if (res.ok) {
      showToast(
        exists
          ? `Removed "${story.title}" from ${list?.title || "list"}`
          : `Added "${story.title}" to ${list?.title || "list"}`,
      );
      return;
    }
    setLists(prevLists);
    showToast("Could not update that custom list.", "err");
  };

  const handleReorderList = async (listId: string, orderedStoryIds: number[]) => {
    const prevLists = lists;
    setLists((cur) =>
      cur.map((l) => {
        if (l.id !== listId) return l;
        const byId = new Map((l.stories ?? []).map((s) => [s.id, s]));
        const reordered = orderedStoryIds
          .map((id) => byId.get(id))
          .filter((s): s is CardDTO => Boolean(s));
        return { ...l, stories: reordered };
      }),
    );
    const ok = await reorderLibraryList(listId, orderedStoryIds, boot);
    if (!ok) {
      setLists(prevLists);
      showToast("Could not save list order.", "err");
    }
  };

  const handleCopyShareUrl = async (shareUrl: string) => {
    const full = shareUrl.startsWith("http")
      ? shareUrl
      : `${window.location.origin}${shareUrl.startsWith("/") ? "" : "/"}${shareUrl}`;
    try {
      await navigator.clipboard.writeText(full);
      showToast("Share link copied to clipboard");
    } catch {
      showToast(full);
    }
  };

  const phoneSectionTitle = PHONE_LABELS[tab] || activeMeta.label;
  const phoneCount = tab === "lists" ? lists.length : phoneStories.length;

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

        {phone ? (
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
                  setMorePhoneTabs(
                    scroller.scrollLeft < scroller.scrollWidth - scroller.clientWidth - 1,
                  );
                }}
              >
                {phoneTabs.map((def) => {
                  const selected = tab === def.id;
                  const label = PHONE_LABELS[def.id] || def.label;
                  const unreadPill =
                    def.id === "updates"
                      ? updates.filter((u) => u.unread_chapters > 0).length
                      : 0;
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
                      {unreadPill > 0 ? ` (${unreadPill})` : ""}
                    </button>
                  );
                })}
              </div>
              <button
                type="button"
                className="hw-library-app__phone-tabs-next"
                aria-label="Scroll to more library lists"
                disabled={!morePhoneTabs}
                onClick={() =>
                  phoneTabsRef.current?.scrollBy({
                    left: phoneTabsRef.current.clientWidth,
                    behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches
                      ? "auto"
                      : "smooth",
                  })
                }
              >
                <ArrowRightIcon />
              </button>
            </div>

            {tab !== "lists" ? (
              <div className="hw-lib-phone-search">
                <input
                  type="search"
                  className="hw-library-app__input"
                  value={searchQuery}
                  aria-label="Filter library stories"
                  placeholder="Filter by title, author, genre…"
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
              </div>
            ) : null}

            <div
              key={`phone-${tab}`}
              className={`hw-library-app__panel hw-library-app__panel--${panelPhase}`}
              role="tabpanel"
              id={`hw-lib-phone-panel-${tab}`}
              aria-labelledby={`hw-lib-phone-tab-${tab}`}
              data-hw-section={
                tab === "history"
                  ? "library.history"
                  : tab === "lists"
                    ? "library.lists"
                    : tab === "updates"
                      ? "library.updates"
                      : "library.shelves"
              }
            >
              <header className="hw-library-app__section-head">
                <div className="hw-library-app__section-head-row">
                  <div className="hw-library-app__section-copy">
                    <h2 className="hw-library-app__section-title">{phoneSectionTitle}</h2>
                    <p className="hw-library-app__section-count">
                      {phoneCount}{" "}
                      {tab === "lists"
                        ? phoneCount === 1
                          ? "list"
                          : "lists"
                        : phoneCount === 1
                          ? "story"
                          : "stories"}
                    </p>
                  </div>
                  {tab !== "lists" ? (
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
                  ) : null}
                </div>
              </header>

              {tab === "lists" ? (
                <LibraryPhoneListsPanel
                  lists={lists}
                  focusedListId={focusedListId}
                  loggedIn={loggedIn}
                  onUpdateList={(id, patch) => void handleUpdateList(id, patch)}
                  onDeleteList={(id) => void handleDeleteList(id)}
                  onRemoveFromList={(id, st) => void handleRemoveFromList(id, st)}
                  onReorderList={(id, order) => void handleReorderList(id, order)}
                  onCopyShareUrl={(url) => void handleCopyShareUrl(url)}
                />
              ) : phoneStories.length ? (
                <ul className="hw-library-progress-list">
                  {phoneStories.map((story) => {
                    const upd = updatesByStoryId.get(story.id);
                    const cont = continueById.get(story.id);
                    const unread = upd?.unread_chapters ?? cont?.unread_chapters ?? 0;
                    const nextUrl = upd?.read_url || cont?.next_unread_url;
                    const bm = upd?.bookmark ?? cont?.bookmark ?? bookmarks[String(story.id)] ?? null;
                    return (
                      <li key={story.id}>
                        <LibraryProgressCard
                          story={story}
                          progress={
                            tab === "updates" && upd
                              ? {
                                  progress: upd.progress,
                                  chapterLabel: upd.latest_chapter_title || "Latest chapter",
                                }
                              : progressOf(story)
                          }
                          menuOpen={menuStoryId === story.id}
                          onOpenMenu={() => setMenuStoryId(story.id)}
                          onCloseMenu={() => setMenuStoryId(null)}
                          currentShelf={isStatusShelfTab(tab) ? tab : null}
                          unreadChapters={unread}
                          nextUnreadUrl={nextUrl}
                          bookmark={bm}
                          lists={lists}
                          onMoveStatus={(st, next) => void moveStoryStatus(st, next)}
                          onRemove={isRemovableTab(tab) ? (st) => void removeStory(st) : undefined}
                          onToggleList={(lid, st) => void handleToggleStoryInList(lid, st)}
                        />
                      </li>
                    );
                  })}
                </ul>
              ) : (
                <div className="hw-library-app__empty">
                  <Text variant="meta" as="p">
                    {searchQuery.trim()
                      ? `No stories matching "${searchQuery.trim()}".`
                      : activeMeta.empty}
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

            {tab !== "lists" && lists.length ? (
              <div className="hw-library-app__custom-lists" aria-label="Your custom lists">
                {lists.map((list) => (
                  <button
                    key={list.id}
                    type="button"
                    className="hw-library-app__custom-list-row hw-lib-phone-list-btn"
                    onClick={() => openLists(list.id)}
                  >
                    <strong>{list.title || "Untitled list"}</strong>
                    <span>
                      {(list.stories ?? []).length}{" "}
                      {(list.stories ?? []).length === 1 ? "story" : "stories"}
                      {list.is_public ? " · Public" : ""}
                    </span>
                  </button>
                ))}
              </div>
            ) : null}
          </section>
        ) : (
          <div className="hw-library-app__desk hw-library-app__desktop-only">
            <LibraryWeeklyDash
              stats={payload.weekly_stats}
              onOpenStats={() => setStatsModalOpen(true)}
              onOpenActivity={() => setActivityModalOpen(true)}
              onOpenReadingHistory={() => setReadingHistoryOpen(true)}
            />
            <LibraryReadingSlab entries={readingEntries} exploreUrl={exploreUrl} />
            <LibraryShelfSlab
              slabRef={shelfRef}
              tab={tab === "currently_reading" || tab === "all" ? "want_to_read" : tab}
              onTab={selectTab}
              panelPhase={panelPhase}
              counts={desktopTabCounts}
              stories={sortedStories}
              updates={updates}
              lists={lists}
              bookmarks={bookmarks}
              sort={sort}
              onSort={setSort}
              searchQuery={searchQuery}
              onSearchQuery={setSearchQuery}
              focusedListId={focusedListId}
              onRemove={(story) => void removeStory(story)}
              onMoveStatus={(story, next) => void moveStoryStatus(story, next)}
              onUpdateList={(listId, patch) => void handleUpdateList(listId, patch)}
              onDeleteList={(listId) => void handleDeleteList(listId)}
              onRemoveFromList={(listId, story) => void handleRemoveFromList(listId, story)}
              onReorderList={(listId, orderedIds) => void handleReorderList(listId, orderedIds)}
              onCopyShareUrl={(url) => void handleCopyShareUrl(url)}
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
        )}
      </div>

      {phone ? (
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
      ) : null}

      {statsModalOpen ? (
        <LibraryFullStatsModal
          stats={payload.weekly_stats}
          onClose={() => setStatsModalOpen(false)}
        />
      ) : null}

      {readingHistoryOpen ? (
        <LibraryReadingHistoryModal
          stats={payload.weekly_stats}
          onClose={() => setReadingHistoryOpen(false)}
        />
      ) : null}

      {activityModalOpen ? (
        <LibraryActivityModal
          activity={payload.activity_history ?? []}
          readingHistory={payload.history ?? []}
          onClose={() => setActivityModalOpen(false)}
        />
      ) : null}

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
