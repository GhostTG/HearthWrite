import { useCallback, useRef } from "react";
import type { CardDTO } from "../../../types/card";
import { Book, Cap, Lnk, Sh, SHELF_VARS, ShelfRail } from "../../../shared/h3/shelf";
import { Plank } from "../../../shared/h3/icons";
import { decode } from "../../home/h3/h3data";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { useWantToReadShelfState } from "./wantToReadShelfContext";

/** Same face-out size as Collections rails / Home (brief D2). */
const COVER_W = 156;
const CIN_SHELF_VARS = {
  ...SHELF_VARS,
  ["--cw" as string]: `${COVER_W}px`,
  ["--sg" as string]: "24px",
} as typeof SHELF_VARS;

type WtrItem = CardDTO & { cloth?: [string, string] };

/**
 * Cover cell with 26px × remove (top-left, visible at rest). No second Want to Read
 * pin/toggle on this shelf (Batch 2: × is the sole remove control).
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
      <Book card={{ ...card, cloth: undefined }} w={COVER_W} wtrPin={false} />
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
        <Plank l={1} lx="40%" className="cplank" />
      </div>
    </section>
  );
}

export function WantToReadShelf() {
  const shelf = useWantToReadShelfState();
  const sectionRef = useRef<HTMLElement>(null);
  const cellRefs = useRef<Map<number, HTMLElement>>(new Map());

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

  if (!shelf) return null;

  if (!shelf.loggedIn) {
    return <LoggedOutPrompt />;
  }

  const items = shelf.items as WtrItem[];
  // D5: logged-in empty list → hide the whole section.
  if (!items.length) {
    return null;
  }

  const onRemove = (card: WtrItem) => {
    const removedIndex = items.findIndex((s) => s.id === card.id);
    const remaining = items.filter((s) => s.id !== card.id);
    shelf.remove(card);
    focusAfterRemove(removedIndex, remaining);
  };

  return (
    <section className="block rail-sec wtr-sec" aria-label="Want to Read" ref={sectionRef}>
      <Sh title="Want to Read">
        <span className="wtr-head">
          <span className="wct" aria-label={`${shelf.count} stories in Want to Read`}>
            {shelf.count}
          </span>
          <Lnk href={shelf.viewAllUrl} label="View all" />
        </span>
      </Sh>
      <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
        <ShelfRail label="Want to Read">
          <div className="rail-track">
            <div className="books books--cin">
              {items.map((s) => (
                <div className="bk-col" key={s.id}>
                  <WantToReadCover
                    card={s}
                    onRemove={onRemove}
                    coverRef={(el) => {
                      if (el) cellRefs.current.set(s.id, el);
                      else cellRefs.current.delete(s.id);
                    }}
                  />
                  <Cap card={s} stats />
                </div>
              ))}
            </div>
            <Plank l={1} lx="30%" className="cplank" />
          </div>
        </ShelfRail>
      </div>
      <div className="hw-h3-sr" aria-live="polite">
        {shelf.liveMsg}
      </div>
    </section>
  );
}
