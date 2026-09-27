import type { LibraryTabId } from "../../types/library";

/** Major phone shelves that get a distinct geometric mark. */
export type LibraryMarkId =
  | "currently_reading"
  | "want_to_read"
  | "completed"
  | "dropped"
  | "history";

type LibraryShelfMarkProps = {
  id: LibraryMarkId | LibraryTabId | string;
  className?: string;
  title?: string;
};

const MARK_IDS = new Set<string>([
  "currently_reading",
  "want_to_read",
  "completed",
  "dropped",
  "history",
]);

function markId(id: string): LibraryMarkId {
  return MARK_IDS.has(id) ? (id as LibraryMarkId) : "currently_reading";
}

/** Inner white line-art — same family, clearly distinct per shelf. */
function MarkGlyph({ id }: { id: LibraryMarkId }) {
  switch (id) {
    case "currently_reading":
      /* Open book — pages mid-turn */
      return (
        <g fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
          <path d="M18 38c8-6 14-6 22 0" />
          <path d="M18 38v16c8-5 14-5 22 0V38" />
          <path d="M29 36.5v18.5" />
          <path d="M22 42.5h5M31 42.5h5M22 47h5M31 47h5" opacity="0.85" />
        </g>
      );
    case "want_to_read":
      /* Bookmark ribbon over a waiting page */
      return (
        <g fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
          <rect x="20" y="22" width="20" height="28" rx="2.5" />
          <path d="M26 22v14l4-3 4 3V22" />
          <path d="M24 44h12" opacity="0.75" />
          <path d="M24 48h8" opacity="0.55" />
        </g>
      );
    case "completed":
      /* Closed book with check */
      return (
        <g fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
          <rect x="19" y="22" width="22" height="28" rx="2.5" />
          <path d="M19 28h22" />
          <path d="M26 38l4 4 8-9" />
        </g>
      );
    case "dropped":
      /* Descending arc / set-aside path */
      return (
        <g fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
          <path d="M18 28c6 0 10 4 14 10s8 10 14 10" />
          <path d="M40 42v6h-6" />
          <circle cx="22" cy="26" r="2.2" fill="currentColor" stroke="none" />
          <path d="M20 44h8M20 48h5" opacity="0.65" />
        </g>
      );
    case "history":
      /* Concentric arcs + tick — recent opens */
      return (
        <g fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">
          <circle cx="30" cy="36" r="14" />
          <circle cx="30" cy="36" r="8" opacity="0.7" />
          <path d="M30 28v8l5 3" />
          <path d="M38 24l3-3M42 28h4" opacity="0.75" />
        </g>
      );
    default:
      return null;
  }
}

/**
 * Large circular geometric mark for phone Library section headers.
 * Terracotta disc + cream/white line glyph — not icon-font.
 */
export function LibraryShelfMark({ id, className = "", title }: LibraryShelfMarkProps) {
  const resolved = markId(String(id));
  return (
    <svg
      className={`hw-library-mark ${className}`.trim()}
      viewBox="0 0 60 60"
      width="60"
      height="60"
      role={title ? "img" : "presentation"}
      aria-hidden={title ? undefined : true}
    >
      {title ? <title>{title}</title> : null}
      <circle cx="30" cy="30" r="29" className="hw-library-mark__disc" />
      <g className="hw-library-mark__glyph">
        <MarkGlyph id={resolved} />
      </g>
    </svg>
  );
}
