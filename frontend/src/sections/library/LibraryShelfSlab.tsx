import { useMemo, useState, type Ref } from "react";
import { CapStats, CoverFace } from "../../shared/h3/shelf";
import { Plank } from "../../shared/h3/icons";
import { decode } from "../home/h3/h3data";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO } from "../../types/library";
import type { ShelfStatusId, UpdateLibraryListPatch } from "./libraryActions";
import { LibraryCarousel } from "./LibraryCarousel";
import { BookOpenIcon, ChevronDownIcon, CloseIcon } from "./libraryIcons";
import {
  DESKTOP_TAB_IDS,
  SHELF_STATUS_OPTIONS,
  SORT_OPTIONS,
  TAB_META,
  formatRelativeDate,
  isRemovableTab,
  isStatusShelfTab,
  matchesLibraryQuery,
  type LibraryBookmarkDTO,
  type LibraryTabExtId,
  type LibraryUpdateItemDTO,
  type SortId,
} from "./libraryShelfData";

type LibraryShelfSlabProps = {
  tab: LibraryTabExtId;
  onTab: (tab: LibraryTabExtId) => void;
  panelPhase: "in" | "out";
  counts: Partial<Record<LibraryTabExtId, number>>;
  stories: CardDTO[];
  updates?: LibraryUpdateItemDTO[];
  lists: LibraryListDTO[];
  bookmarks?: Record<string, LibraryBookmarkDTO>;
  sort: SortId;
  onSort: (sort: SortId) => void;
  searchQuery?: string;
  onSearchQuery?: (q: string) => void;
  focusedListId?: string | null;
  onRemove: (story: CardDTO) => void;
  onMoveStatus?: (story: CardDTO, status: Exclude<ShelfStatusId, "none">) => void;
  onUpdateList?: (listId: string, patch: UpdateLibraryListPatch) => void;
  onDeleteList?: (listId: string) => void;
  onRemoveFromList?: (listId: string, story: CardDTO) => void;
  onReorderList?: (listId: string, orderedStoryIds: number[]) => void;
  onCopyShareUrl?: (shareUrl: string) => void;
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
  currentStatus?: Exclude<ShelfStatusId, "none"> | null;
  onMoveStatus?: (story: CardDTO, status: Exclude<ShelfStatusId, "none">) => void;
  bookmarks?: Record<string, LibraryBookmarkDTO>;
  notes?: Record<string, string>;
  onSaveStoryNote?: (storyId: number, note: string) => void;
  onReorder?: (orderedStoryIds: number[]) => void;
};

/** Face-out shelf: shared plank across the track, title, stats, quick status switcher, and optional list reorder/notes. */
export function Ledge({
  label,
  stories,
  removable,
  onRemove,
  currentStatus = null,
  onMoveStatus,
  bookmarks,
  notes,
  onSaveStoryNote,
  onReorder,
}: LedgeProps) {
  const [editingNoteId, setEditingNoteId] = useState<number | null>(null);
  const [draftNote, setDraftNote] = useState("");
  const [dragId, setDragId] = useState<number | null>(null);

  const moveIndex = (fromIdx: number, delta: -1 | 1) => {
    if (!onReorder) return;
    const toIdx = fromIdx + delta;
    if (toIdx < 0 || toIdx >= stories.length) return;
    const ids = stories.map((s) => s.id);
    const [moved] = ids.splice(fromIdx, 1);
    ids.splice(toIdx, 0, moved);
    onReorder(ids);
  };

  const dropOnto = (targetId: number) => {
    if (!onReorder || dragId === null || dragId === targetId) return;
    const ids = stories.map((s) => s.id);
    const fromIdx = ids.indexOf(dragId);
    const toIdx = ids.indexOf(targetId);
    if (fromIdx < 0 || toIdx < 0) return;
    const [moved] = ids.splice(fromIdx, 1);
    ids.splice(toIdx, 0, moved);
    setDragId(null);
    onReorder(ids);
  };

  return (
    <LibraryCarousel
      label={label}
      className="lib-face-rail"
      slots={8}
      ledge={<Plank l={1} lx="30%" className="cplank full" />}
    >
      {stories.map((story, idx) => {
        const title = decode(story.title);
        const currentNote = notes ? notes[String(story.id)] || "" : "";
        const isEditing = editingNoteId === story.id;
        const bm = bookmarks ? bookmarks[String(story.id)] : undefined;
        return (
          <article
            key={story.id}
            className={`rail-item lib-face${dragId === story.id ? " is-dragging" : ""}`}
            draggable={Boolean(onReorder)}
            onDragStart={() => onReorder && setDragId(story.id)}
            onDragOver={(e) => {
              if (onReorder) e.preventDefault();
            }}
            onDrop={(e) => {
              if (!onReorder) return;
              e.preventDefault();
              dropOnto(story.id);
            }}
            onDragEnd={() => setDragId(null)}
          >
            <div className="ccv rail-cover">
              <a className="cvl" href={story.url || "#"} aria-label={title}>
                <CoverFace s={story} w={156} />
              </a>
              {removable ? (
                <button
                  type="button"
                  className="lib-x"
                  aria-label={`Remove ${title} from ${label}`}
                  onClick={() => onRemove(story)}
                >
                  <CloseIcon size={12} />
                </button>
              ) : null}
              <a
                className="lib-play"
                href={story.chapter_url || story.url || "#"}
                aria-label={`Start reading ${title}`}
              >
                <BookOpenIcon size={18} />
              </a>
            </div>
            <div className="ccap">
              <h3 className="t">
                <a href={story.url || "#"}>{title}</a>
              </h3>
              <CapStats card={story} />
              {bm?.chapter_url ? (
                <a
                  className="hw-lib-card-bm"
                  href={`${bm.chapter_url}#hw-resume-bookmark`}
                  title={`Jump to saved bookmark: ${bm.chapter_title}`}
                >
                  Bookmark: {decode(bm.chapter_title || "Resume")}
                </a>
              ) : null}
              {onMoveStatus && currentStatus ? (
                <label className="hw-lib-status-switch">
                  <span className="screen-reader-text">Move {title} to shelf</span>
                  <select
                    aria-label={`Shelf for ${title}`}
                    value={currentStatus}
                    onChange={(e) => {
                      const next = e.target.value as Exclude<ShelfStatusId, "none">;
                      if (next && next !== currentStatus) onMoveStatus(story, next);
                    }}
                  >
                    {SHELF_STATUS_OPTIONS.map((opt) => (
                      <option key={opt.id} value={opt.id}>
                        {opt.label}
                      </option>
                    ))}
                  </select>
                </label>
              ) : null}
              {onReorder && stories.length > 1 ? (
                <div className="hw-lib-reorder-row" aria-label={`Reorder ${title}`}>
                  <button
                    type="button"
                    className="hw-lib-reorder-btn"
                    disabled={idx === 0}
                    aria-label={`Move ${title} earlier`}
                    onClick={() => moveIndex(idx, -1)}
                  >
                    ←
                  </button>
                  <button
                    type="button"
                    className="hw-lib-reorder-btn"
                    disabled={idx === stories.length - 1}
                    aria-label={`Move ${title} later`}
                    onClick={() => moveIndex(idx, 1)}
                  >
                    →
                  </button>
                </div>
              ) : null}
              {currentNote && !isEditing ? (
                <p className="hw-lib-rec-note">“{currentNote}”</p>
              ) : null}
              {onSaveStoryNote ? (
                isEditing ? (
                  <form
                    className="hw-lib-rec-note-form"
                    onSubmit={(e) => {
                      e.preventDefault();
                      onSaveStoryNote(story.id, draftNote.trim());
                      setEditingNoteId(null);
                    }}
                  >
                    <input
                      type="text"
                      className="hw-library-app__input hw-lib-rec-note-input"
                      maxLength={280}
                      value={draftNote}
                      placeholder="Why you recommend it"
                      onChange={(e) => setDraftNote(e.target.value)}
                    />
                    <div className="hw-lib-rec-note-btns">
                      <button type="submit" className="cbtn pri">
                        Save
                      </button>
                      <button
                        type="button"
                        className="cbtn"
                        onClick={() => setEditingNoteId(null)}
                      >
                        Cancel
                      </button>
                    </div>
                  </form>
                ) : (
                  <button
                    type="button"
                    className="hw-lib-rec-note-btn"
                    onClick={() => {
                      setDraftNote(currentNote);
                      setEditingNoteId(story.id);
                    }}
                  >
                    {currentNote ? "Edit rec note" : "+ Add rec note"}
                  </button>
                )
              ) : null}
            </div>
          </article>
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
  updates = [],
  lists,
  bookmarks,
  sort,
  onSort,
  searchQuery = "",
  onSearchQuery,
  focusedListId = null,
  onRemove,
  onMoveStatus,
  onUpdateList,
  onDeleteList,
  onRemoveFromList,
  onReorderList,
  onCopyShareUrl,
  loggedIn,
  exploreUrl,
  slabRef,
}: LibraryShelfSlabProps) {
  const active = TAB_META.find((row) => row.id === tab) ?? DESKTOP_TABS[0];
  const shelf = useMemo(
    () => realStories(stories).filter((s) => matchesLibraryQuery(s, searchQuery)),
    [stories, searchQuery],
  );
  const filteredUpdates = useMemo(
    () =>
      updates.filter(
        (u) =>
          matchesLibraryQuery(u.story, searchQuery) ||
          u.latest_chapter_title.toLowerCase().includes(searchQuery.trim().toLowerCase()),
      ),
    [updates, searchQuery],
  );
  const [editingBlurbId, setEditingBlurbId] = useState<string | null>(null);
  const [draftBlurb, setDraftBlurb] = useState("");
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);

  let body;
  if (tab === "updates") {
    body = filteredUpdates.length ? (
      <LibraryCarousel
        label="Updates"
        className="lib-face-rail hw-lib-updates-rail"
        slots={8}
        ledge={<Plank l={1} lx="30%" className="cplank full" />}
      >
        {filteredUpdates.map((item) => {
          const title = decode(item.story.title);
          const chTitle = decode(item.latest_chapter_title);
          const when = formatRelativeDate(item.latest_chapter_at);
          return (
            <article key={item.story.id} className="rail-item lib-face hw-lib-update-face">
              <div className="ccv rail-cover">
                <a className="cvl" href={item.read_url || item.story.url || "#"} aria-label={title}>
                  <CoverFace s={item.story} w={156} />
                </a>
                {item.unread_chapters > 0 ? (
                  <span className="clay-pill hw-lib-unread-badge hw-lib-update-face__badge">
                    +{item.unread_chapters} new
                  </span>
                ) : (
                  <span className="clay-pill hw-lib-caught-pill hw-lib-update-face__badge">
                    Caught up
                  </span>
                )}
                <a
                  className="lib-play"
                  href={item.read_url}
                  aria-label={item.unread_chapters > 0 ? `Read next new chapter of ${title}` : `Open latest chapter of ${title}`}
                >
                  <BookOpenIcon size={18} />
                </a>
              </div>
              <div className="ccap hw-lib-update-face__cap">
                <h3 className="t">
                  <a href={item.story.url || item.read_url}>{title}</a>
                </h3>
                <p className="hw-lib-update-face__meta" title={chTitle || undefined}>
                  {chTitle || (when ? `Updated ${when}` : decode(item.story.author || ""))}
                </p>
                {when && chTitle ? (
                  <span className="hw-lib-update-face__when">{when}</span>
                ) : null}
                {item.bookmark?.chapter_url ? (
                  <a
                    className="hw-lib-card-bm"
                    href={`${item.bookmark.chapter_url}#hw-resume-bookmark`}
                    title={`Jump to saved bookmark: ${item.bookmark.chapter_title}`}
                  >
                    Bookmark: {decode(item.bookmark.chapter_title || "Resume")}
                  </a>
                ) : null}
              </div>
            </article>
          );
        })}
      </LibraryCarousel>
    ) : (
      <div className="hw-library-app__empty">
        <p>{searchQuery.trim() ? `No updates matching "${searchQuery.trim()}".` : active.empty}</p>
        <a className="cbtn" href={exploreUrl}>
          Browse stories
        </a>
      </div>
    );
  } else if (tab === "lists") {
    const q = searchQuery.trim().toLowerCase();
    const visibleLists = q
      ? lists.filter(
          (l) =>
            (l.title || "").toLowerCase().includes(q) ||
            (l.description || "").toLowerCase().includes(q) ||
            (l.stories ?? []).some((s) => matchesLibraryQuery(s, q)),
        )
      : lists;
    body = visibleLists.length ? (
      <div className="hw-library-app__lists">
        {visibleLists.map((list) => {
          const items = realStories(list.stories ?? []);
          const rawNum = list.raw_id || Number(String(list.id).replace(/^list_/, "")) || 0;
          const shareUrl = list.share_url || (rawNum > 0 ? `/collections/?rec_list=${rawNum}` : "");
          const isEditingBlurb = editingBlurbId === list.id;
          const isConfirmingDelete = confirmDeleteId === list.id;
          const isFocused = focusedListId === list.id;
          return (
            <div
              key={list.id}
              id={`hw-lib-list-${list.id}`}
              className={`hw-library-app__list-block${isFocused ? " is-focused" : ""}`}
            >
              <div className="hw-lib-rec-head">
                <div className="hw-lib-rec-title-wrap">
                  <h3 className="ln">{decode(list.title || "Untitled list")}</h3>
                  <span className={`clay-pill hw-lib-rec-vis${list.is_public ? " is-public" : ""}`}>
                    {list.is_public ? "Public Rec List" : "Private"}
                  </span>
                </div>
                {onUpdateList ? (
                  <div className="hw-lib-rec-actions">
                    <button
                      type="button"
                      className={`cbtn${list.is_public ? "" : " pri"}`}
                      aria-pressed={Boolean(list.is_public)}
                      onClick={() => onUpdateList(list.id, { is_public: !list.is_public })}
                    >
                      {list.is_public ? "Make private" : "Make shareable Rec List"}
                    </button>
                    {list.is_public && shareUrl ? (
                      <>
                        <button
                          type="button"
                          className="cbtn pri"
                          onClick={() => onCopyShareUrl?.(shareUrl)}
                        >
                          Copy share link
                        </button>
                        <a className="cbtn" href={shareUrl}>
                          View public page
                        </a>
                      </>
                    ) : null}
                    <button
                      type="button"
                      className="cbtn"
                      onClick={() => {
                        setDraftBlurb(list.description || "");
                        setEditingBlurbId(isEditingBlurb ? null : list.id);
                      }}
                    >
                      {list.description ? "Edit blurb" : "Add list blurb"}
                    </button>
                    {onDeleteList ? (
                      isConfirmingDelete ? (
                        <>
                          <button
                            type="button"
                            className="cbtn hw-lib-btn-danger"
                            onClick={() => {
                              setConfirmDeleteId(null);
                              onDeleteList(list.id);
                            }}
                          >
                            Confirm delete
                          </button>
                          <button
                            type="button"
                            className="cbtn"
                            onClick={() => setConfirmDeleteId(null)}
                          >
                            Cancel
                          </button>
                        </>
                      ) : (
                        <button
                          type="button"
                          className="cbtn hw-lib-btn-danger-ghost"
                          onClick={() => setConfirmDeleteId(list.id)}
                        >
                          Delete list
                        </button>
                      )
                    ) : null}
                  </div>
                ) : null}
              </div>
              {list.description && !isEditingBlurb ? (
                <p className="hw-lib-rec-desc">{list.description}</p>
              ) : null}
              {isEditingBlurb && onUpdateList ? (
                <form
                  className="hw-library-app__new-list hw-lib-rec-blurb-form"
                  onSubmit={(e) => {
                    e.preventDefault();
                    onUpdateList(list.id, { description: draftBlurb.trim() });
                    setEditingBlurbId(null);
                  }}
                >
                  <input
                    type="text"
                    className="hw-library-app__input"
                    maxLength={280}
                    value={draftBlurb}
                    placeholder="Short curator intro for readers opening your Rec List"
                    onChange={(e) => setDraftBlurb(e.target.value)}
                  />
                  <button type="submit" className="cbtn pri">
                    Save blurb
                  </button>
                  <button
                    type="button"
                    className="cbtn"
                    onClick={() => setEditingBlurbId(null)}
                  >
                    Cancel
                  </button>
                </form>
              ) : null}
              {items.length ? (
                <Ledge
                  label={list.title || "List"}
                  stories={items}
                  removable={Boolean(onRemoveFromList)}
                  onRemove={(story) => onRemoveFromList?.(list.id, story)}
                  bookmarks={bookmarks}
                  notes={list.notes}
                  onSaveStoryNote={
                    onUpdateList
                      ? (storyId, note) => onUpdateList(list.id, { story_id: storyId, note })
                      : undefined
                  }
                  onReorder={
                    onReorderList
                      ? (orderedIds) => onReorderList(list.id, orderedIds)
                      : undefined
                  }
                />
              ) : (
                <p className="hw-library-app__hint">This list is empty.</p>
              )}
            </div>
          );
        })}
      </div>
    ) : (
      <div className="hw-library-app__empty">
        <p>
          {q
            ? `No custom lists matching "${searchQuery.trim()}".`
            : loggedIn
              ? active.empty
              : "Custom lists stay with your account. Sign in to see them here."}
        </p>
      </div>
    );
  } else if (shelf.length) {
    const showStatusSwitch = isStatusShelfTab(tab) && tab !== "want_to_read";
    body = (
      <Ledge
        label={active.label}
        stories={shelf}
        removable={isRemovableTab(tab)}
        onRemove={onRemove}
        currentStatus={showStatusSwitch ? tab : null}
        onMoveStatus={showStatusSwitch ? onMoveStatus : undefined}
        bookmarks={bookmarks}
      />
    );
  } else {
    body = (
      <div className="hw-library-app__empty">
        <p>{searchQuery.trim() ? `No stories matching "${searchQuery.trim()}".` : active.empty}</p>
        <a className="cbtn" href={exploreUrl}>
          Browse stories
        </a>
      </div>
    );
  }

  return (
    <section
      ref={slabRef}
      className="lib-slab lib-shelf"
      data-hw-section={
        tab === "lists"
          ? "library.lists"
          : tab === "history"
            ? "library.history"
            : tab === "updates"
              ? "library.updates"
              : "library.shelves"
      }
      aria-label="Shelves"
    >
      <div className="lib-tabhead">
        <div className="lib-tabs" role="tablist" aria-label="Library shelves">
          {DESKTOP_TABS.map((def) => {
            const selected = tab === def.id;
            const countVal = counts[def.id] ?? 0;
            return (
              <button
                key={def.id}
                type="button"
                role="tab"
                id={`hw-lib-tab-${def.id}`}
                aria-selected={selected}
                aria-controls="hw-lib-panel"
                className={`lib-tab${selected ? " on" : ""}`}
                onClick={() => onTab(def.id)}
              >
                <span className="lt">{def.label}</span>
                <b className="ln">{countVal}</b>
              </button>
            );
          })}
        </div>
        <div className="hw-lib-toolbar-right">
          {onSearchQuery ? (
            <label className="hw-lib-search">
              <span className="screen-reader-text">Filter your library</span>
              <input
                type="search"
                className="hw-library-app__input hw-lib-search__input"
                value={searchQuery}
                placeholder="Filter title, author, genre…"
                onChange={(e) => onSearchQuery(e.target.value)}
              />
            </label>
          ) : null}
          <label className="lib-sort">
            <span>Sort</span>
            <select
              aria-label="Sort shelf"
              value={sort}
              disabled={tab === "lists" || tab === "updates"}
              onChange={(event) => onSort(event.target.value as SortId)}
            >
              {SORT_OPTIONS.map((opt) => (
                <option key={opt.id} value={opt.id}>
                  {opt.label}
                </option>
              ))}
            </select>
            <ChevronDownIcon size={14} />
          </label>
        </div>
      </div>
      <div
        key={tab}
        id="hw-lib-panel"
        role="tabpanel"
        aria-labelledby={`hw-lib-tab-${tab}`}
        className={`lib-panel hw-library-app__panel hw-library-app__panel--${panelPhase}`}
      >
        {body}
      </div>
    </section>
  );
}
