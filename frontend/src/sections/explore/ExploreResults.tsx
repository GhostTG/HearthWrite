import { useEffect, useId, useMemo, useState, type CSSProperties } from "react";
import { DiscoveryGrid } from "../../primitives/DiscoveryGrid";
import { Text } from "../../primitives/Text";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { StoryCard } from "../../components/StoryCard";
import { PromoCard, type PromoCardDTO } from "../../components/PromoCard";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import { insertPromoSlots } from "../../lib/insertPromoSlots";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";
import type { ExploreItem, ExploreStoriesPayload } from "../../types/explore";
import { ExplorePhoneCard, type ReaderListRow } from "./ExplorePhoneCard";
import "./explore-results.css";

type ExploreResultsProps = {
  payload: ExploreStoriesPayload | null;
  loading: boolean;
  onPageChange: (page: number) => void;
  onReset: () => void;
  onToggleWantToRead?: (item: ExploreItem) => void;
  boot: WpExploreBootstrap;
  /** Fixture lists for Storybook. Omit to load the reader's lists from the API. */
  seedLists?: ReaderListRow[];
  initialPreviewId?: number;
  initialMenuId?: number;
  onToast?: (message: string, tone?: "ok" | "err") => void;
  forcePhone?: boolean;
};

type OpenDetail = {
  item: ExploreItem;
  origin: DOMRect;
};

function pageWindow(current: number, total: number): number[] {
  if (total <= 1) return [];
  const pages: number[] = [];
  const start = Math.max(1, current - 2);
  const end = Math.min(total, current + 2);
  for (let p = start; p <= end; p += 1) pages.push(p);
  return pages;
}

function BookmarkIcon({ saved }: { saved: boolean }) {
  if (saved) {
    return (
      <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
        <path
          fill="currentColor"
          d="M9.2 16.6 4.8 12.2l1.4-1.4 3 3 8-8 1.4 1.4z"
        />
      </svg>
    );
  }
  return (
    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
      <path
        fill="currentColor"
        d="M6 3.75A1.75 1.75 0 0 1 7.75 2h8.5A1.75 1.75 0 0 1 18 3.75v17.1a.75.75 0 0 1-1.18.62L12 17.72l-4.82 3.75A.75.75 0 0 1 6 20.85V3.75Zm1.75-.25a.25.25 0 0 0-.25.25v15.3l4.07-3.17a.75.75 0 0 1 .92 0l4.07 3.17V3.75a.25.25 0 0 0-.25-.25h-8.56Z"
      />
    </svg>
  );
}

function previewChips(item: ExploreItem): { key: string; label: string; kind: "genre" | "tag" }[] {
  const genres = (item.card.genres?.length ? item.card.genres : item.card.genre ? [item.card.genre] : [])
    .map((label) => label.trim())
    .filter(Boolean);
  const tags = (item.card.tags ?? []).map((label) => label.trim()).filter(Boolean);
  const chips: { key: string; label: string; kind: "genre" | "tag" }[] = [];
  const seen = new Set<string>();
  for (const label of genres) {
    const key = `g-${label.toLowerCase()}`;
    if (seen.has(key)) continue;
    seen.add(key);
    chips.push({ key, label, kind: "genre" });
  }
  for (const label of tags) {
    const key = `t-${label.toLowerCase()}`;
    if (seen.has(key)) continue;
    seen.add(key);
    chips.push({ key, label, kind: "tag" });
  }
  return chips;
}

export function ExploreResults({
  payload,
  loading,
  onPageChange,
  onReset,
  onToggleWantToRead,
  boot,
  seedLists,
  initialPreviewId,
  initialMenuId,
  onToast,
  forcePhone = false,
}: ExploreResultsProps) {
  const titleId = useId();
  const items = payload?.items ?? [];
  const promos = (payload?.promos ?? []) as PromoCardDTO[];
  const mixed = useMemo(
    () =>
      insertPromoSlots(
        items,
        promos,
        payload?.promo_rules ?? { every: 6, offset: 2, max: 2, section: "explore" },
      ),
    [items, promos, payload?.promo_rules],
  );
  const pagination = payload?.pagination;
  const pages = pagination ? pageWindow(pagination.page, pagination.total_pages) : [];
  /** Story detail modal is mobile-only; wider viewports keep link navigation + hover blurbs. */
  const [isMobile, setIsMobile] = useState(() =>
    typeof window !== "undefined"
      ? window.matchMedia("(max-width: 720px)").matches
      : false,
  );
  const [open, setOpen] = useState<OpenDetail | null>(() => {
    if (!initialPreviewId || !payload) return null;
    const item = payload.items.find((row) => row.id === initialPreviewId);
    return item ? { item, origin: new DOMRect(24, 180, 340, 96) } : null;
  });
  const [menuId, setMenuId] = useState<number | null>(initialMenuId ?? null);
  const [entered, setEntered] = useState(Boolean(initialPreviewId));
  const isPhoneLayout = isMobile || forcePhone;

  useEffect(() => {
    const mq = window.matchMedia("(max-width: 720px)");
    const sync = () => setIsMobile(mq.matches);
    sync();
    mq.addEventListener("change", sync);
    return () => mq.removeEventListener("change", sync);
  }, []);

  useEffect(() => {
    if (isPhoneLayout || !open) return;
    setEntered(false);
    setOpen(null);
  }, [isPhoneLayout, open]);

  useEffect(() => {
    if (!open) {
      setEntered(false);
      return;
    }
    const id = window.requestAnimationFrame(() => setEntered(true));
    return () => window.cancelAnimationFrame(id);
  }, [open]);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setEntered(false);
        window.setTimeout(() => setOpen(null), 220);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [open]);

  const close = () => {
    setEntered(false);
    window.setTimeout(() => setOpen(null), 220);
  };

  const openItem = open?.item ?? null;
  const openStory = openItem?.card ?? null;
  const bucket = openStory
    ? genreBucketFromSlug(openStory.genre || "", undefined)
    : "fantasy";
  const readUrl = openStory?.url || "#";
  const modalChips = openItem ? previewChips(openItem) : [];
  const modalRecommend = Math.round(openStory?.recommend_percent ?? 0);

  return (
    <section
      className={`hw-explore-results${isPhoneLayout ? " hw-explore-results--phone" : ""}`}
      data-hw-section="explore.results"
    >
      <div className="hw-explore-results__bar">
        <Text variant="meta" as="p" className="hw-explore-results__count">
          <strong>{pagination?.total ?? 0}</strong> results found
        </Text>
      </div>

      {loading ? (
        <Text variant="meta" as="p" className="hw-explore-results__loading">
          Loading stories…
        </Text>
      ) : null}

      {!loading && mixed.length === 0 ? (
        <div className="hw-explore-results__empty">
          <Text variant="title" as="h2">
            No stories match your filters
          </Text>
          <Text variant="body" as="p">
            {payload?.empty_message || "Try removing a filter or widening length."}
          </Text>
          <Button variant="ghost" onClick={onReset}>
            Reset filters
          </Button>
        </div>
      ) : null}

      {!loading && mixed.length > 0 && isPhoneLayout ? (
        <ul className="hw-explore-phone-list" aria-label="Explore story results">
          {mixed.map((entry) => {
            if (entry.kind === "promo") {
              return (
                <li key={`promo-${entry.item.id}-${entry.slotIndex}`} className="hw-explore-phone-promo">
                  <PromoCard promo={entry.item} />
                </li>
              );
            }
            const item = entry.item;
            return (
              <li key={item.id}>
                <ExplorePhoneCard
                  item={item}
                  menuOpen={menuId === item.id}
                  onOpenMenu={() => setMenuId(item.id)}
                  onCloseMenu={() => setMenuId((current) => (current === item.id ? null : current))}
                  onActivate={(row, origin) => {
                    setMenuId(null);
                    setOpen({ item: row, origin });
                  }}
                  boot={boot}
                  seedLists={seedLists}
                  wantToRead={item.is_want_to_read === 1}
                  onToggleWantToRead={onToggleWantToRead}
                  onToast={onToast}
                />
              </li>
            );
          })}
        </ul>
      ) : null}

      {!loading && mixed.length > 0 && !isPhoneLayout ? (
        <DiscoveryGrid aria-label="Explore story results" className="hw-explore-results__grid">
          {mixed.map((entry) => {
            if (entry.kind === "promo") {
              return (
                <div
                  key={`promo-${entry.item.id}-${entry.slotIndex}`}
                  className="hw-promo-card-slot"
                  role="listitem"
                >
                  <PromoCard promo={entry.item} />
                </div>
              );
            }
            const item = entry.item;
            const canBookmark =
              Boolean(onToggleWantToRead) && item.id > 0 && !item.card?.is_dummy;
            const saved = item.is_want_to_read === 1;
            return (
              <div key={item.id} className="hw-explore-results__cell">
                <StoryCard story={item.card} layout="grid" rank={item.rank} />
                {canBookmark ? (
                  <button
                    type="button"
                    className={`hw-explore-results__bookmark${saved ? " is-active" : ""}`}
                    aria-pressed={saved}
                    aria-label={
                      saved ? "Remove from Want to Read" : "Add to Want to Read"
                    }
                    onClick={(e) => {
                      e.preventDefault();
                      e.stopPropagation();
                      onToggleWantToRead?.(item);
                    }}
                  >
                    <BookmarkIcon saved={saved} />
                  </button>
                ) : null}
              </div>
            );
          })}
        </DiscoveryGrid>
      ) : null}

      {pagination && pagination.total_pages > 1 ? (
        <nav className="hw-explore-results__pages" aria-label="Results pages">
          <Button
            variant="ghost"
            size="small"
            disabled={pagination.page <= 1}
            onClick={() => onPageChange(pagination.page - 1)}
          >
            Prev
          </Button>
          {pages.map((p) => (
            <button
              key={p}
              type="button"
              className={`hw-explore-results__page${p === pagination.page ? " is-active" : ""}`}
              aria-current={p === pagination.page ? "page" : undefined}
              onClick={() => onPageChange(p)}
            >
              {p}
            </button>
          ))}
          <Button
            variant="ghost"
            size="small"
            disabled={pagination.page >= pagination.total_pages}
            onClick={() => onPageChange(pagination.page + 1)}
          >
            Next
          </Button>
        </nav>
      ) : null}

      {open && openStory && openItem ? (
        <div
          className={`hw-explore-story-modal${entered ? " hw-explore-story-modal--open" : ""}`}
          role="presentation"
          onClick={close}
        >
          <div
            className="hw-explore-story-modal__dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby={titleId}
            style={
              {
                "--hw-spine-origin-x": `${open.origin.left + open.origin.width / 2}px`,
                "--hw-spine-origin-y": `${open.origin.top + open.origin.height / 2}px`,
                "--hw-explore-modal-bg": genreColorToken(bucket),
              } as CSSProperties
            }
            onClick={(event) => event.stopPropagation()}
          >
            <button
              type="button"
              className="hw-explore-story-modal__close"
              onClick={close}
              aria-label="Close"
            >
              ×
            </button>
            <div className="hw-explore-story-modal__body">
              <div className="hw-explore-story-modal__cover-wrap" aria-hidden="true">
                {openStory.cover ? (
                  <img
                    className="hw-explore-story-modal__cover-img"
                    src={openStory.cover}
                    alt=""
                    loading="lazy"
                    decoding="async"
                  />
                ) : (
                  <div className="hw-explore-story-modal__cover-fallback" />
                )}
              </div>
              <div className="hw-explore-story-modal__copy">
                {openItem.rank > 0 ? (
                  <Text variant="label" as="p" className="hw-explore-story-modal__rank">
                    {openItem.rank}
                  </Text>
                ) : null}
                <Text variant="title" as="h3" id={titleId} className="hw-explore-story-modal__story-title">
                  {openStory.title}
                </Text>
                <Text variant="meta" as="p" className="hw-explore-story-modal__meta">
                  {[openStory.author, openStory.genre].filter(Boolean).join(" · ")}
                </Text>
                {modalChips.length ? (
                  <div className="hw-explore-story-modal__chips" aria-label="Genres and tags">
                    {modalChips.map((chip) => (
                      <span
                        key={chip.key}
                        className={`hw-explore-story-modal__chip hw-explore-story-modal__chip--${chip.kind}`}
                      >
                        {chip.label}
                      </span>
                    ))}
                  </div>
                ) : null}
                {openStory.rating > 0 || modalRecommend > 0 ? (
                  <Text variant="meta" as="p" className="hw-explore-story-modal__stats">
                    {openStory.rating > 0 ? `★ ${openStory.rating.toFixed(1)}` : ""}
                    {openStory.rating > 0 && modalRecommend > 0 ? " · " : ""}
                    {modalRecommend > 0 ? `${modalRecommend}% recommend` : ""}
                  </Text>
                ) : null}
                <Text variant="body" as="p" className="hw-explore-story-modal__excerpt">
                  {openStory.excerpt?.trim() || "No description yet."}
                </Text>
                <div className="hw-explore-story-modal__actions">
                  <Button href={readUrl} variant="primary" size="lg">
                    Open story
                    <Icon name="chevron" />
                  </Button>
                </div>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </section>
  );
}
