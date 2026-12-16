import { pageWindow } from "./exploreShelfHelpers";

type ExploreShelfPagerProps = {
  total: number;
  storyWord: string;
  page: number;
  totalPages: number;
  perPage: number;
  onPageChange: (page: number) => void;
};

export function ExploreShelfPager({
  total,
  storyWord,
  page,
  totalPages,
  perPage,
  onPageChange,
}: ExploreShelfPagerProps) {
  return (
    <div className="hw-e7-pager">
      <span className="meta">
        {total.toLocaleString()} {storyWord} · page {page} of {totalPages} · {perPage} per page
      </span>
      {totalPages > 1 ? (
        <div className="hw-e7-pp">
          <button
            type="button"
            className="hw-e7-hit"
            disabled={page <= 1}
            aria-label="Previous page"
            onClick={() => onPageChange(page - 1)}
          >
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true" style={{ transform: "rotate(180deg)" }}>
              <path d="M3 8h10M9 4l4 4-4 4" />
            </svg>
          </button>
          {pageWindow(page, totalPages).map((p, i) =>
            p === "gap" ? (
              <span key={`gap-${i}`} className="meta">
                …
              </span>
            ) : (
              <button
                key={p}
                type="button"
                className={`hw-e7-hit${p === page ? " is-on" : ""}`}
                aria-current={p === page ? "page" : undefined}
                onClick={() => onPageChange(p)}
              >
                {p}
              </button>
            ),
          )}
          <button type="button" className="hw-e7-hit" disabled={page >= totalPages} onClick={() => onPageChange(page + 1)}>
            Next page
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
              <path d="M3 8h10M9 4l4 4-4 4" />
            </svg>
          </button>
        </div>
      ) : null}
    </div>
  );
}
