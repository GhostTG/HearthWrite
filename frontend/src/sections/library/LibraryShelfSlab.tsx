import { useMemo, useState, type Ref } from "react";
import { CapStats, CoverFace } from "../../shared/h3/shelf";
import { Plank } from "../../shared/h3/icons";
import { decode } from "../home/h3/h3data";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO, LibraryTabId } from "../../types/library";
import type { UpdateLibraryListPatch } from "./libraryActions";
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
  onUpdateList?: (listId: string, patch: UpdateLibraryListPatch) => void;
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
  notes?: Record<string, string>;
  onSaveStoryNote?: (storyId: number, note: string) => void;
};

/** Face-out shelf: shared plank across the track, title and stats under each cover. */
export function Ledge({ label, stories, removable, onRemove, notes, onSaveStoryNote }: LedgeProps) {
  const [editingNoteId, setEditingNoteId] = useState<number | null>(null);
  const [draftNote, setDraftNote] = useState("");
  return (
    <LibraryCarousel
      label={label}
      className="lib-face-rail"
      slots={8}
      ledge={<Plank l={1} lx="30%" className="cplank full" />}
    >
      {stories.map((story) => {
        const title = decode(story.title);
        const currentNote = notes ? (notes[String(story.id)] || "") : "";
        const isEditing = editingNoteId === story.id;
        return (
          <article key={story.id} className="rail-item lib-face">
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
              <a className="lib-play" href={story.chapter_url || story.url || "#"} aria-label={`Start reading ${title}`}>
                <BookOpenIcon size={18} />
              </a>
            </div>
            <div className="ccap">
              <h3 className="t">
                <a href={story.url || "#"}>{title}</a>
              </h3>
              <CapStats card={story} />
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
                      <button type="submit" className="cbtn pri">Save</button>
                      <button type="button" className="cbtn" onClick={() => setEditingNoteId(null)}>Cancel</button>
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
  lists,
  sort,
  onSort,
  onRemove,
  onUpdateList,
  onCopyShareUrl,
  loggedIn,
  exploreUrl,
  slabRef,
}: LibraryShelfSlabProps) {
  const active = TAB_META.find((row) => row.id === tab) ?? DESKTOP_TABS[0];
  const shelf = useMemo(() => realStories(stories), [stories]);
  const [editingBlurbId, setEditingBlurbId] = useState<string | null>(null);
  const [draftBlurb, setDraftBlurb] = useState("");

  let body;
  if (tab === "lists") {
    body = lists.length ? (
      <div className="hw-library-app__lists">
        {lists.map((list) => {
          const items = realStories(list.stories ?? []);
          const rawNum = list.raw_id || Number(String(list.id).replace(/^list_/, "")) || 0;
          const shareUrl = list.share_url || (rawNum > 0 ? `/collections/?rec_list=${rawNum}` : "");
          const isEditingBlurb = editingBlurbId === list.id;
          return (
            <div key={list.id} className="hw-library-app__list-block">
              <div className="hw-lib-rec-head">
                <div className="hw-lib-rec-title-wrap">
                  <h3 className="ln">{list.title || "Untitled list"}</h3>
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
                  <button type="submit" className="cbtn pri">Save blurb</button>
                  <button type="button" className="cbtn" onClick={() => setEditingBlurbId(null)}>Cancel</button>
                </form>
              ) : null}
              {items.length ? (
                <Ledge
                  label={list.title || "List"}
                  stories={items}
                  removable={false}
                  onRemove={onRemove}
                  notes={list.notes}
                  onSaveStoryNote={
                    onUpdateList
                      ? (storyId, note) => onUpdateList(list.id, { story_id: storyId, note })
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
          {loggedIn ? active.empty : "Custom lists stay with your account. Sign in to see them here."}
        </p>
      </div>
    );
  } else if (shelf.length) {
    body = (
      <Ledge label={active.label} stories={shelf} removable={isRemovableTab(tab)} onRemove={onRemove} />
    );
  } else {
    body = (
      <div className="hw-library-app__empty">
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
      className="lib-slab lib-shelf"
      data-hw-section={tab === "lists" ? "library.lists" : tab === "history" ? "library.history" : "library.shelves"}
      aria-label="Shelves"
    >
      <div className="lib-tabhead">
        <div className="lib-tabs" role="tablist" aria-label="Library shelves">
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
                className={`lib-tab${selected ? " on" : ""}`}
                onClick={() => onTab(def.id)}
              >
                <span className="lt">{def.label}</span>
                <b className="ln">{counts[def.id] ?? 0}</b>
              </button>
            );
          })}
        </div>
        <label className="lib-sort">
          <span>Sort</span>
          <select
            aria-label="Sort shelf"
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
        </label>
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
