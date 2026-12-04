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
  onOpenLists: () => void;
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
    <section
      className="hw-library-app__slab lib-slab"
      data-hw-section="library.lists"
      aria-labelledby="hw-lib-lists-title"
    >
      <header className="hw-library-app__slab-head">
        <h2 id="hw-lib-lists-title" className="hw-library-app__slab-title">
          My lists
        </h2>
        <div className="lib-top-r">
          <span className="hw-library-app__count" aria-label={`${lists.length} lists`}>
            {lists.length}
          </span>
          <button
            type="button"
            className="cbtn pri"
            aria-expanded={open}
            onClick={() => setOpen((on) => !on)}
          >
            <PlusIcon />
            New list
          </button>
          {lists.length ? (
            <button type="button" className="cbtn hw-library-app__view-all" onClick={onOpenLists}>
              View all
              <ArrowRightIcon />
            </button>
          ) : null}
        </div>
      </header>
      {open ? (
        <form
          className="hw-library-app__new-list md-well"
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
        <ul className="hw-library-app__list-grid">
          {lists.map((list) => {
            const items = (list.stories ?? []).filter((s) => s.id > 0 && !s.is_dummy);
            const total = (list.stories ?? []).length;
            return (
              <li key={list.id}>
                <button type="button" className="hw-library-app__list-card lib-slab" onClick={onOpenLists}>
                  <span className="hw-library-app__fan" aria-hidden="true">
                    {items.slice(0, 4).map((story) => (
                      <span key={story.id} className="hw-library-app__fan-cover">
                        <CoverFace s={story} w={48} />
                      </span>
                    ))}
                  </span>
                  <span className="hw-library-app__list-copy">
                    <span className="hw-library-app__kicker">List</span>
                    <span className="hw-library-app__list-name">{decode(list.title || "Untitled list")}</span>
                    <span className="hw-library-app__list-count">
                      {total} {total === 1 ? "story" : "stories"}
                    </span>
                  </span>
                  <ArrowRightIcon />
                </button>
              </li>
            );
          })}
        </ul>
      ) : (
        <div className="hw-library-app__empty md-well">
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
