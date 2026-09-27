import { useRef, type ReactNode } from "react";
import { Icon } from "../primitives/Icon";

type PhoneRailProps = {
  label: string;
  seeAllHref?: string;
  seeAllLabel?: string;
  /** In-page action. Used instead of `seeAllHref` when the shelf should open a list. */
  onSeeAll?: () => void;
  children: ReactNode;
};

/**
 * Horizontal snap rail: one full item plus a peek of the next.
 * Prev/Next buttons are the non-gesture control; arrow keys scroll the strip.
 */
export function PhoneRail({
  label,
  seeAllHref,
  seeAllLabel = "See all",
  onSeeAll,
  children,
}: PhoneRailProps) {
  const scroller = useRef<HTMLDivElement>(null);

  const scrollByCard = (dir: -1 | 1) => {
    const el = scroller.current;
    if (!el) return;
    const card = el.querySelector<HTMLElement>(":scope > *");
    const step = card ? card.getBoundingClientRect().width + 12 : el.clientWidth * 0.8;
    el.scrollBy({ left: dir * step, behavior: "smooth" });
  };

  return (
    <section className="hw-phone-rail" aria-label={label}>
      <div className="hw-phone-rail__head">
        <h2 className="hw-phone-rail__label">{label}</h2>
        <div className="hw-phone-rail__controls">
          <button type="button" className="hw-phone-rail__btn" aria-label={`Previous ${label}`} onClick={() => scrollByCard(-1)}>
            <Icon name="chevron" className="hw-phone-rail__chevron hw-phone-rail__chevron--prev" />
          </button>
          <button type="button" className="hw-phone-rail__btn" aria-label={`Next ${label}`} onClick={() => scrollByCard(1)}>
            <Icon name="chevron" />
          </button>
          {onSeeAll ? (
            <button
              type="button"
              className="hw-phone-rail__all"
              aria-label={`${seeAllLabel} ${label}`}
              onClick={onSeeAll}
            >
              {seeAllLabel}
            </button>
          ) : seeAllHref ? (
            <a className="hw-phone-rail__all" href={seeAllHref} aria-label={`${seeAllLabel} ${label}`}>
              {seeAllLabel}
            </a>
          ) : null}
        </div>
      </div>
      <div
        className="hw-phone-rail__scroller"
        ref={scroller}
        tabIndex={0}
        onKeyDown={(event) => {
          if (event.key === "ArrowRight") {
            event.preventDefault();
            scrollByCard(1);
          } else if (event.key === "ArrowLeft") {
            event.preventDefault();
            scrollByCard(-1);
          }
        }}
      >
        {children}
      </div>
    </section>
  );
}
