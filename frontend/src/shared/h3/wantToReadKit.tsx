/* eslint-disable react-refresh/only-export-components -- shared Want to Read kit for Collections covers */
import { createContext, useContext, type ReactNode } from "react";
import type { CardDTO } from "../../types/card";
import { decode } from "../../sections/home/h3/h3data";

export type WantToReadKitValue = {
  /** When true, Book `wtrPin` mounts the +/check control. */
  active: boolean;
  isSaved: (id: number) => boolean;
  isBusy: (id: number) => boolean;
  toggle: (card: CardDTO) => void;
};

const WantToReadKitCtx = createContext<WantToReadKitValue | null>(null);

export function WantToReadKitProvider({
  value,
  children,
}: {
  value: WantToReadKitValue;
  children: ReactNode;
}) {
  return <WantToReadKitCtx.Provider value={value}>{children}</WantToReadKitCtx.Provider>;
}

export function useWantToReadKit(): WantToReadKitValue | null {
  return useContext(WantToReadKitCtx);
}

function PlusGlyph() {
  return (
    <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false">
      <path
        fill="none"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        d="M8 3.2v9.6M3.2 8h9.6"
      />
    </svg>
  );
}

function CheckGlyph() {
  return (
    <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false">
      <path
        fill="none"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
        d="M3.4 8.2 6.6 11.4 12.6 4.6"
      />
    </svg>
  );
}

/**
 * Shared-kit Want to Read pin — + / check in the cover top-right.
 * Not a Follow bookmark; Follow stays the overlay `.fo` control.
 */
export function WantToReadPin({ card, className = "" }: { card: CardDTO; className?: string }) {
  const kit = useWantToReadKit();
  if (!kit?.active || card.id <= 0 || card.is_dummy) return null;
  const title = decode(card.title);
  const saved = kit.isSaved(card.id);
  const busy = kit.isBusy(card.id);
  return (
    <button
      type="button"
      className={`wtr-pin${saved ? " is-on" : ""}${className ? ` ${className}` : ""}`}
      aria-pressed={saved}
      aria-label={saved ? `Remove ${title} from Want to Read` : `Add ${title} to Want to Read`}
      title={saved ? "In Want to Read" : "Want to Read"}
      disabled={busy}
      onClick={(e) => {
        e.preventDefault();
        e.stopPropagation();
        kit.toggle(card);
      }}
    >
      {saved ? <CheckGlyph /> : <PlusGlyph />}
    </button>
  );
}
