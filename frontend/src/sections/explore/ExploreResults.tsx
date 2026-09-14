import { useMemo } from "react";
import { DiscoveryGrid } from "../../primitives/DiscoveryGrid";
import { Text } from "../../primitives/Text";
import { Button } from "../../primitives/Button";
import { StoryCard } from "../../components/StoryCard";
import { PromoCard, type PromoCardDTO } from "../../components/PromoCard";
import { insertPromoSlots } from "../../lib/insertPromoSlots";
import type { ExploreItem, ExploreStoriesPayload } from "../../types/explore";
import "./explore-results.css";

type ExploreResultsProps = {
  payload: ExploreStoriesPayload | null;
  loading: boolean;
  onPageChange: (page: number) => void;
  onReset: () => void;
  onToggleWantToRead?: (item: ExploreItem) => void;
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

export function ExploreResults({
  payload,
  loading,
  onPageChange,
  onReset,
  onToggleWantToRead,
}: ExploreResultsProps) {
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

  return (
    <section className="hw-explore-results" data-hw-section="explore.results">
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

      {!loading && mixed.length > 0 ? (
        <DiscoveryGrid aria-label="Explore story results" className="hw-explore-results__grid">
          {mixed.map((entry) => {
            if (entry.kind === "promo") {
              return (
                <PromoCard
                  key={`promo-${entry.item.id}-${entry.slotIndex}`}
                  promo={entry.item}
                />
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
    </section>
  );
}
