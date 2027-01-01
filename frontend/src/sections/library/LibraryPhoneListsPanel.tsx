import { useState } from "react";
import { decode } from "../home/h3/h3data";
import type { CardDTO } from "../../types/card";
import type { LibraryListDTO } from "../../types/library";
import type { UpdateLibraryListPatch } from "./libraryActions";

type LibraryPhoneListsPanelProps = {
  lists: LibraryListDTO[];
  focusedListId?: string | null;
  loggedIn: boolean;
  onUpdateList: (listId: string, patch: UpdateLibraryListPatch) => void;
  onDeleteList: (listId: string) => void;
  onRemoveFromList: (listId: string, story: CardDTO) => void;
  onReorderList: (listId: string, orderedStoryIds: number[]) => void;
  onCopyShareUrl: (shareUrl: string) => void;
};

/** Interactive Rec List manager for the phone "My lists" tab. */
export function LibraryPhoneListsPanel({
  lists,
  focusedListId = null,
  loggedIn,
  onUpdateList,
  onDeleteList,
  onRemoveFromList,
  onReorderList,
  onCopyShareUrl,
}: LibraryPhoneListsPanelProps) {
  const [expandedId, setExpandedId] = useState<string | null>(focusedListId || lists[0]?.id || null);
  const [editingBlurbId, setEditingBlurbId] = useState<string | null>(null);
  const [draftBlurb, setDraftBlurb] = useState("");
  const [editingNoteKey, setEditingNoteKey] = useState<string | null>(null);
  const [draftNote, setDraftNote] = useState("");
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);

  const activeExpanded =
    focusedListId && lists.some((l) => l.id === focusedListId)
      ? focusedListId
      : expandedId;

  if (!lists.length) {
    return (
      <div className="hw-library-app__empty">
        <p>
          {loggedIn
            ? "No custom lists yet. Create one below to curate and share Rec Lists."
            : "Sign in to save custom lists with your account."}
        </p>
      </div>
    );
  }

  return (
    <div className="hw-lib-phone-lists">
      {lists.map((list) => {
        const items = (list.stories ?? []).filter((s) => s.id > 0 && !s.is_dummy);
        const rawNum = list.raw_id || Number(String(list.id).replace(/^list_/, "")) || 0;
        const shareUrl = list.share_url || (rawNum > 0 ? `/collections/?rec_list=${rawNum}` : "");
        const open = activeExpanded === list.id;
        const isEditingBlurb = editingBlurbId === list.id;

        const moveItem = (idx: number, delta: -1 | 1) => {
          const to = idx + delta;
          if (to < 0 || to >= items.length) return;
          const ids = items.map((s) => s.id);
          const [moved] = ids.splice(idx, 1);
          ids.splice(to, 0, moved);
          onReorderList(list.id, ids);
        };

        return (
          <section key={list.id} className="hw-lib-phone-list-card">
            <button
              type="button"
              className="hw-lib-phone-list-card__toggle"
              aria-expanded={open}
              onClick={() => setExpandedId(open ? null : list.id)}
            >
              <span className="hw-lib-phone-list-card__head">
                <strong>{decode(list.title || "Untitled list")}</strong>
                <span className="hw-lib-phone-list-card__meta">
                  {items.length} {items.length === 1 ? "story" : "stories"}
                  {list.is_public ? " · Public Rec List" : " · Private"}
                </span>
              </span>
              <span aria-hidden="true">{open ? "▾" : "▸"}</span>
            </button>

            {open ? (
              <div className="hw-lib-phone-list-card__body">
                {list.description && !isEditingBlurb ? (
                  <p className="hw-lib-rec-desc">{list.description}</p>
                ) : null}

                <div className="hw-lib-phone-list-actions">
                  <button
                    type="button"
                    className={`cbtn hw-lib-btn-sm${list.is_public ? "" : " pri"}`}
                    onClick={() => onUpdateList(list.id, { is_public: !list.is_public })}
                  >
                    {list.is_public ? "Make private" : "Make Public"}
                  </button>
                  {list.is_public && shareUrl ? (
                    <button
                      type="button"
                      className="cbtn pri hw-lib-btn-sm"
                      onClick={() => onCopyShareUrl(shareUrl)}
                    >
                      Copy share link
                    </button>
                  ) : null}
                  <button
                    type="button"
                    className="cbtn hw-lib-btn-sm"
                    onClick={() => {
                      setDraftBlurb(list.description || "");
                      setEditingBlurbId(isEditingBlurb ? null : list.id);
                    }}
                  >
                    {list.description ? "Edit blurb" : "Add blurb"}
                  </button>
                  {confirmDeleteId === list.id ? (
                    <>
                      <button
                        type="button"
                        className="cbtn hw-lib-btn-sm hw-lib-btn-danger"
                        onClick={() => {
                          setConfirmDeleteId(null);
                          onDeleteList(list.id);
                        }}
                      >
                        Confirm delete
                      </button>
                      <button
                        type="button"
                        className="cbtn hw-lib-btn-sm"
                        onClick={() => setConfirmDeleteId(null)}
                      >
                        Cancel
                      </button>
                    </>
                  ) : (
                    <button
                      type="button"
                      className="cbtn hw-lib-btn-sm hw-lib-btn-danger-ghost"
                      onClick={() => setConfirmDeleteId(list.id)}
                    >
                      Delete
                    </button>
                  )}
                </div>

                {isEditingBlurb ? (
                  <form
                    className="hw-lib-phone-blurb-form"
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
                      placeholder="Short curator intro…"
                      onChange={(e) => setDraftBlurb(e.target.value)}
                    />
                    <div className="hw-lib-rec-note-btns">
                      <button type="submit" className="cbtn pri hw-lib-btn-sm">
                        Save
                      </button>
                      <button
                        type="button"
                        className="cbtn hw-lib-btn-sm"
                        onClick={() => setEditingBlurbId(null)}
                      >
                        Cancel
                      </button>
                    </div>
                  </form>
                ) : null}

                {items.length ? (
                  <ul className="hw-lib-phone-list-items">
                    {items.map((story, idx) => {
                      const noteKey = `${list.id}:${story.id}`;
                      const curNote = list.notes?.[String(story.id)] || "";
                      const isEditingNote = editingNoteKey === noteKey;
                      return (
                        <li key={story.id} className="hw-lib-phone-list-item">
                          <div className="hw-lib-phone-list-item__row">
                            <a href={story.url || "#"} className="hw-lib-phone-list-item__title">
                              {decode(story.title)}
                            </a>
                            <div className="hw-lib-phone-list-item__btns">
                              {items.length > 1 ? (
                                <>
                                  <button
                                    type="button"
                                    className="hw-lib-reorder-btn"
                                    disabled={idx === 0}
                                    aria-label={`Move ${story.title} up`}
                                    onClick={() => moveItem(idx, -1)}
                                  >
                                    ↑
                                  </button>
                                  <button
                                    type="button"
                                    className="hw-lib-reorder-btn"
                                    disabled={idx === items.length - 1}
                                    aria-label={`Move ${story.title} down`}
                                    onClick={() => moveItem(idx, 1)}
                                  >
                                    ↓
                                  </button>
                                </>
                              ) : null}
                              <button
                                type="button"
                                className="hw-lib-reorder-btn hw-lib-btn-danger-ghost"
                                aria-label={`Remove ${story.title} from ${list.title}`}
                                onClick={() => onRemoveFromList(list.id, story)}
                              >
                                ×
                              </button>
                            </div>
                          </div>
                          {curNote && !isEditingNote ? (
                            <p className="hw-lib-rec-note">“{curNote}”</p>
                          ) : null}
                          {isEditingNote ? (
                            <form
                              className="hw-lib-rec-note-form"
                              onSubmit={(e) => {
                                e.preventDefault();
                                onUpdateList(list.id, {
                                  story_id: story.id,
                                  note: draftNote.trim(),
                                });
                                setEditingNoteKey(null);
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
                                  onClick={() => setEditingNoteKey(null)}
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
                                setDraftNote(curNote);
                                setEditingNoteKey(noteKey);
                              }}
                            >
                              {curNote ? "Edit rec note" : "+ Add rec note"}
                            </button>
                          )}
                        </li>
                      );
                    })}
                  </ul>
                ) : (
                  <p className="hw-library-app__hint">No stories in this list yet.</p>
                )}
              </div>
            ) : null}
          </section>
        );
      })}
    </div>
  );
}
