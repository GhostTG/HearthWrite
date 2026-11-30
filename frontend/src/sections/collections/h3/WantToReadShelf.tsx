import { useCallback, useRef, useState } from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { postRegistryAction } from "../../../lib/registryAjax";
import type { CardDTO } from "../../../types/card";
import type { CollectionsWantToRead } from "../../../types/collections";
import { Book, Caps, Lnk, Sh, SHELF_VARS, ShelfRail } from "../../../shared/h3/shelf";
import { Plank } from "../../../shared/h3/icons";
import { decode } from "../../home/h3/h3data";

/** Same face-out size as Collections rails / Home (brief D2). */
const COVER_W = 156;
const CIN_SHELF_VARS = {
  ...SHELF_VARS,
  ["--cw" as string]: `${COVER_W}px`,
  ["--sg" as string]: "24px",
} as typeof SHELF_VARS;

type Props = {
  data: CollectionsWantToRead | null | undefined;
};

type WtrItem = CardDTO & { cloth?: [string, string] };

/**
 * Cover cell with × remove. Layout leaves a top-right slot (`.wtr-save`) for a
 * future “Save to Want to Read” control (brief Q1 / D3) without rewriting the shelf.
 * Follow stays the shared Book overlay icon — never a second bookmark meaning.
 */
function WantToReadCover({
  card,
  onRemove,
  coverRef,
}: {
  card: WtrItem;
  onRemove: (card: WtrItem) => void;
  coverRef?: (el: HTMLElement | null) => void;
}) {
  const title = decode(card.title);
  return (
    <div
      className="wtr-cell"
      ref={(el) => {
        coverRef?.(el);
      }}
    >
      <button
        type="button"
        className="wtr-x"
        aria-label={`Remove ${title} from Want to Read`}
        onClick={() => onRemove(card)}
      >
        <span aria-hidden="true">×</span>
      </button>
      <span className="wtr-save" aria-hidden="true" />
      <Book card={{ ...card, cloth: undefined }} w={COVER_W} />
    </div>
  );
}

function LoggedOutPrompt() {
  const boot = getWpCollectionsBootstrap();
  const login = boot.loginUrl || "/wp-login.php";
  const register = boot.registerUrl || "/wp-login.php?action=register";
  return (
    <section className="block rail-sec wtr-sec wtr-sec--out" aria-label="Want to Read">
      <Sh title="Want to Read" />
      <div className="wtr-prompt">
        <div className="wtr-prompt__panel">
          <p>Log in to save stories to your Want to Read list.</p>
          <div className="wtr-prompt__acts">
            <a className="btn pri" href={login}>
              Log in
            </a>
            <a className="btn" href={register}>
              Create account
            </a>
          </div>
        </div>
        <Plank l={1} lx="40%" />
      </div>
    </section>
  );
}

export function WantToReadShelf({ data }: Props) {
  const boot = getWpCollectionsBootstrap();
  const loggedIn = Boolean(boot.loggedIn);
  const sectionRef = useRef<HTMLElement>(null);

  const [items, setItems] = useState<WtrItem[]>(() => (data?.items ?? []) as WtrItem[]);
  const [count, setCount] = useState(() => Math.max(0, data?.count ?? 0));
  const [liveMsg, setLiveMsg] = useState("");
  const cellRefs = useRef<Map<number, HTMLElement>>(new Map());

  const viewAll = data?.view_all_url || `${boot.libraryUrl || "/library/"}?shelf=want_to_read`;

  const focusAfterRemove = useCallback((removedIndex: number, remaining: WtrItem[]) => {
    requestAnimationFrame(() => {
      const next = remaining[removedIndex] || remaining[removedIndex - 1];
      if (next) {
        const cell = cellRefs.current.get(next.id);
        const link = cell?.querySelector<HTMLElement>("a.cvl");
        link?.focus();
        return;
      }
      sectionRef.current?.querySelector<HTMLAnchorElement>("a.lnk")?.focus();
    });
  }, []);

  const onRemove = useCallback(
    async (card: WtrItem) => {
      const prevItems = items;
      const prevCount = count;
      const removedIndex = items.findIndex((s) => s.id === card.id);
      const nextItems = items.filter((s) => s.id !== card.id);
      setItems(nextItems);
      setCount(Math.max(0, count - 1));
      setLiveMsg("");
      focusAfterRemove(removedIndex, nextItems);

      const { ok } = await postRegistryAction(
        "hw_set_reader_status",
        { story_id: card.id, status: "none" },
        { ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce },
      );
      if (!ok) {
        setItems(prevItems);
        setCount(prevCount);
        setLiveMsg("Couldn't remove");
      }
    },
    [items, count, boot, focusAfterRemove],
  );

  if (!loggedIn) {
    return <LoggedOutPrompt />;
  }

  // D5: logged-in empty list → hide the whole section.
  if (!items.length) {
    return null;
  }

  return (
    <section className="block rail-sec wtr-sec" aria-label="Want to Read" ref={sectionRef}>
      <Sh title="Want to Read">
        <span className="wtr-head">
          <span className="wct" aria-label={`${count} stories in Want to Read`}>
            {count}
          </span>
          <Lnk href={viewAll} label="View all" />
        </span>
      </Sh>
      <div className="shelf" style={CIN_SHELF_VARS}>
        <ShelfRail label="Want to Read">
          <div className="rail-track">
            <div className="books books--cin">
              {items.map((s) => (
                <WantToReadCover
                  key={s.id}
                  card={s}
                  onRemove={onRemove}
                  coverRef={(el) => {
                    if (el) cellRefs.current.set(s.id, el);
                    else cellRefs.current.delete(s.id);
                  }}
                />
              ))}
            </div>
            <Plank l={1} lx="30%" />
            <Caps items={items} cw={COVER_W} stats />
          </div>
        </ShelfRail>
      </div>
      <div className="hw-h3-sr" aria-live="polite">
        {liveMsg}
      </div>
    </section>
  );
}
