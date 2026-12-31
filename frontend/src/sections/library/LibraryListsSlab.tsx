import { useState } from "react";
import { CoverFace } from "../../shared/h3/shelf";
import { decode } from "../home/h3/h3data";
import type { WpLibraryBootstrap } from "../../islands/library/bootstrap";
import type { LibraryListDTO } from "../../types/library";
import { createLibraryList } from "./libraryActions";
import { ArrowRightIcon, PlusIcon } from "./libraryIcons";

type LibraryListsSlabProps = {
  lists: LibraryListDTO[];
  boot?: WpLibraryBootstrap | null;
  loggedIn: boolean;
  onCreated: (list: LibraryListDTO) => void;
  onOpenLists: (listId?: string) => void;
  onToast: (message: string, tone?: "ok" | "err") => void;
};

export function LibraryListsSlab({
  lists,
  boot,
  loggedIn,
  onCreated,
  onOpenLists,
  onToast,
}: LibraryListsSlabProps) {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [name, setName] = useState("");

  const submit = async () => {
    if (!name.trim() || busy) return;
    setBusy(true);
    const result = await createLibraryList(name, boot);
    setBusy(false);
    if (!result.ok) {
      onToast(result.message, "err");
      return;
    }
    onCreated(result.list);
    onToast(`Created "${result.list.title}"`, "ok");
    setName("");
    setOpen(false);
  };

  return (
    <section className="lib-slab lib-peek" data-hw-section="library.lists" aria-label="My lists">
      <header className="csh">
        <h2 className="cst">My lists</h2>
        <div className="cshr">
          <span className="clay-pill lib-count" aria-label={`${lists.length} lists`}>
            {lists.length}
          </span>
          <button type="button" className="cbtn pri" aria-expanded={open} onClick={() => setOpen((on) => !on)}>
            <PlusIcon />
            New list
          </button>
          {lists.length ? (
            <button type="button" className="clay-pill section-link" onClick={() => onOpenLists()}>
              View all
              <ArrowRightIcon />
            </button>
          ) : null}
        </div>
      </header>
      {open ? (
        <form
          className="hw-library-app__new-list"
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
        >
          <label className="hw-library-app__new-list-label" htmlFor="hw-library-new-list">
            List name
          </label>
          <input
            id="hw-library-new-list"
            className="hw-library-app__input"
            type="text"
            value={name}
            maxLength={80}
            autoComplete="off"
            placeholder="Rainy-day rereads"
            disabled={busy}
            onChange={(event) => setName(event.target.value)}
          />
          <button type="submit" className="cbtn pri" disabled={busy || !name.trim()}>
            {busy ? "Creating..." : "Create"}
          </button>
          <button
            type="button"
            className="cbtn"
            disabled={busy}
            onClick={() => {
              setOpen(false);
              setName("");
            }}
          >
            Cancel
          </button>
          {!loggedIn ? (
            <p className="hw-library-app__hint">Sign in to keep custom lists with your account.</p>
          ) : null}
        </form>
      ) : null}
      {lists.length ? (
        <div className="lchips">
          {lists.map((list) => {
            const items = (list.stories ?? []).filter((s) => s.id > 0 && !s.is_dummy);
            const total = (list.stories ?? []).length;
            return (
              <button key={list.id} type="button" className="lchip" onClick={() => onOpenLists(list.id)}>
                <span className="lstack" aria-hidden="true">
                  {items.slice(0, 4).map((story) => (
                    <span key={story.id} className="ccv th">
                      <CoverFace s={story} w={58} />
                    </span>
                  ))}
                </span>
                <span className="ltxt">
                  <b className="ln">{decode(list.title || "Untitled list")}</b>
                  <span className="lc">
                    {total} {total === 1 ? "story" : "stories"}
                    {list.is_public ? " · Public Rec List" : ""}
                  </span>
                </span>
                <span className="lgo" aria-hidden="true">
                  <ArrowRightIcon />
                </span>
              </button>
            );
          })}
        </div>
      ) : (
        <div className="hw-library-app__empty">
          <p>
            {loggedIn
              ? "No custom lists yet."
              : "Custom lists stay with your account. Sign in to see them here."}
          </p>
        </div>
      )}
    </section>
  );
}
