import { useEffect, useMemo, useRef, useState } from "react";
import { PhoneRail } from "../../phone";
import { PromoCard, type PromoCardDTO } from "../../components/PromoCard";
import { StoryCard } from "../../components/StoryCard";
import { insertPromoSlots, type PromoInsertRules } from "../../lib/insertPromoSlots";
import { useMediaMax, useSwipeNav } from "../../lib/useSwipeNav";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { CardDTO } from "../../types/card";
import type { CollectionsShelfDTO } from "../../types/collections";
import "./collections-shelves.css";

type CollectionsShelvesProps = {
  shelves: CollectionsShelfDTO[];
  promos?: PromoCardDTO[];
  promoRules?: PromoInsertRules;
  isWantToRead?: (id: number) => boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  isBookmarkBusy?: (id: number) => boolean;
};

const DESKTOP_VISIBLE = 8;
const TABLET_VISIBLE = 5;
const MOBILE_VISIBLE = 3;
const GAP_PX = 10;

/** Advance nearly a full viewport so arrows feel like paging, not inching. */
function pageStep(visibleCount: number): number {
  return Math.max(2, visibleCount - 1);
}

function useVisibleCount(): number {
  const [count, setCount] = useState(DESKTOP_VISIBLE);

  useEffect(() => {
    const update = () => {
      const w = window.innerWidth;
      if (w <= 640) setCount(MOBILE_VISIBLE);
      else if (w <= 980) setCount(TABLET_VISIBLE);
      else setCount(DESKTOP_VISIBLE);
    };
    update();
    window.addEventListener("resize", update);
    return () => window.removeEventListener("resize", update);
  }, []);

  return count;
}

function ShelfRow({
  shelf,
  visibleCount,
  promos,
  promoRules,
  insertPromos,
  isWantToRead,
  onToggleWantToRead,
  isBookmarkBusy,
}: {
  shelf: CollectionsShelfDTO;
  visibleCount: number;
  promos: PromoCardDTO[];
  promoRules: PromoInsertRules;
  insertPromos: boolean;
  isWantToRead?: (id: number) => boolean;
  onToggleWantToRead?: (story: CardDTO) => void;
  isBookmarkBusy?: (id: number) => boolean;
}) {
  const mixed = useMemo(() => {
    if (!insertPromos || promos.length === 0) {
      return shelf.stories.map((item) => ({ kind: "organic" as const, item }));
    }
    return insertPromoSlots(shelf.stories, promos, promoRules);
  }, [shelf.stories, promos, promoRules, insertPromos]);

  const nativeRail = useMediaMax(720);
  const maxIndex = Math.max(0, mixed.length - visibleCount);
  const [index, setIndex] = useState(0);
  const viewportRef = useRef<HTMLDivElement>(null);
  const [cardPx, setCardPx] = useState(0);

  useEffect(() => {
    setIndex((prev) => Math.min(prev, maxIndex));
  }, [maxIndex]);

  useEffect(() => {
    if (nativeRail) return;
    const el = viewportRef.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    const measure = () => {
      const width = el.clientWidth;
      const next = Math.max(0, (width - GAP_PX * (visibleCount - 1)) / visibleCount);
      setCardPx(next);
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, [visibleCount, nativeRail]);

  const canPrev = index > 0;
  const canNext = index < maxIndex;
  const showNav = !nativeRail && mixed.length > visibleCount;
  const step = cardPx + GAP_PX;
  const page = pageStep(visibleCount);

  useSwipeNav(viewportRef, {
    enabled: showNav,
    onPrev: () => setIndex((i) => Math.max(0, i - page)),
    onNext: () => setIndex((i) => Math.min(maxIndex, i + page)),
  });

  if (nativeRail) {
    const phoneStories = shelf.stories.filter((story) => story.id > 0 && !story.is_dummy).slice(0, 8);
    if (!phoneStories.length) return null;
    return (
      <PhoneRail label={shelf.title} seeAllHref={shelf.href}>
        {phoneStories.map((story) => (
          <StoryCard
            key={story.id}
            story={story}
            density="compact"
            layout="rail"
            wantToRead={isWantToRead?.(story.id) ?? false}
            onToggleWantToRead={onToggleWantToRead}
            bookmarkBusy={isBookmarkBusy?.(story.id) ?? false}
          />
        ))}
      </PhoneRail>
    );
  }

  return (
    <section
      className={`hw-collections-shelves__row${nativeRail ? " hw-collections-shelves__row--touch" : ""}`}
      data-hw-shelf={shelf.id}
      aria-labelledby={`hw-shelf-${shelf.id}`}
    >
      <div className="hw-collections-shelves__head">
        <div className="hw-collections-shelves__titles">
          {shelf.kicker ? (
            <Text variant="label" as="p">
              {shelf.kicker}
            </Text>
          ) : null}
          <Text variant="title" as="h2" id={`hw-shelf-${shelf.id}`}>
            {shelf.title}
          </Text>
        </div>
        <div className="hw-collections-shelves__actions">
          {shelf.href ? (
            <Button variant="link" href={shelf.href}>
              View all
            </Button>
          ) : null}
          {showNav ? (
            <div className="hw-collections-shelves__nav" role="group" aria-label={`${shelf.title} gallery`}>
              <button
                type="button"
                className="hw-collections-shelves__nav-btn hw-collections-shelves__nav-btn--prev"
                aria-label="Previous stories"
                disabled={!canPrev}
                onClick={() => setIndex((i) => Math.max(0, i - page))}
              >
                <Icon name="chevron" />
              </button>
              <button
                type="button"
                className="hw-collections-shelves__nav-btn"
                aria-label="Next stories"
                disabled={!canNext}
                onClick={() => setIndex((i) => Math.min(maxIndex, i + page))}
              >
                <Icon name="chevron" />
              </button>
            </div>
          ) : null}
        </div>
      </div>

      <div className="hw-collections-shelves__viewport" ref={viewportRef}>
        <div
          className="hw-collections-shelves__track"
          style={{
            gap: GAP_PX,
            transform: !nativeRail && cardPx ? `translate3d(${-index * step}px, 0, 0)` : undefined,
          }}
          role="list"
        >
          {mixed.map((entry, i) => (
            <div
              key={
                entry.kind === "promo"
                  ? `promo-${entry.item.id}-${entry.slotIndex}`
                  : `${shelf.id}-${entry.item.id}-${i}`
              }
              className="hw-collections-shelves__item"
              style={!nativeRail && cardPx ? { width: cardPx, flexBasis: cardPx } : undefined}
              role="listitem"
            >
              {entry.kind === "promo" ? (
                <PromoCard promo={entry.item} />
              ) : (
                <StoryCard
                  story={entry.item}
                  layout="rail"
                  wantToRead={isWantToRead?.(entry.item.id) ?? false}
                  onToggleWantToRead={onToggleWantToRead}
                  bookmarkBusy={isBookmarkBusy?.(entry.item.id) ?? false}
                />
              )}
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

export function CollectionsShelves({
  shelves,
  promos = [],
  promoRules = { every: 8, offset: 3, max: 2, section: "collections" },
  isWantToRead,
  onToggleWantToRead,
  isBookmarkBusy,
}: CollectionsShelvesProps) {
  const visible = shelves.filter((shelf) => (shelf.stories?.length ?? 0) > 0);
  const visibleCount = useVisibleCount();
  if (!visible.length) return null;

  return (
    <div className="hw-collections-shelves" data-hw-section="collections.shelves">
      {visible.map((shelf, shelfIndex) => (
        <ShelfRow
          key={shelf.id}
          shelf={shelf}
          visibleCount={visibleCount}
          promos={promos}
          promoRules={promoRules}
          insertPromos={shelfIndex === 0}
          isWantToRead={isWantToRead}
          onToggleWantToRead={onToggleWantToRead}
          isBookmarkBusy={isBookmarkBusy}
        />
      ))}
    </div>
  );
}
