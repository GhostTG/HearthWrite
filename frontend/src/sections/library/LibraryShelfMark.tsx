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

/** Inner line-art — same family, optically centered in the 60×60 disc. */
function MarkGlyph({ id }: { id: LibraryMarkId }) {
  const stroke = {
    fill: "none" as const,
    stroke: "currentColor",
    strokeWidth: 2,
    strokeLinecap: "round" as const,
    strokeLinejoin: "round" as const,
    vectorEffect: "non-scaling-stroke" as const,
  };

  switch (id) {
    case "currently_reading":
      /* Open book — pages mid-turn; visual mass centered on (30,30) */
      return (
        <g {...stroke}>
          <path d="M18 23c8-6 14-6 22 0" />
          <path d="M18 23v16c8-5 14-5 22 0V23" />
          <path d="M29 21v18" />
          <path d="M22 28h5M31 28h5M22 32h5M31 32h5" opacity="0.85" />
        </g>
      );
    case "want_to_read":
      /* Bookmark ribbon over a waiting page; rect center (30,30) */
      return (
        <g {...stroke}>
          <rect x="20" y="16" width="20" height="28" rx="2" />
          <path d="M26 16v14l4-3 4 3V16" />
          <path d="M24 38h12" opacity="0.75" />
          <path d="M24 42h8" opacity="0.55" />
        </g>
      );
    case "completed":
      /* Closed book with check; rect center (30,30) */
      return (
        <g {...stroke}>
          <rect x="19" y="16" width="22" height="28" rx="2" />
          <path d="M19 22h22" />
          <path d="M26 32l4 4 8-9" />
        </g>
      );
    case "dropped":
      /* Descending arc / set-aside path; mass centered near (30,30) */
      return (
        <g {...stroke}>
          <path d="M16 22c6 0 10 4 14 10s8 10 14 10" />
          <path d="M38 36v6h-6" />
          <circle cx="20" cy="20" r="2" fill="currentColor" stroke="none" />
          <path d="M18 38h8M18 42h5" opacity="0.65" />
        </g>
      );
    case "history":
      /* Concentric arcs + tick — clock face on disc center */
      return (
        <g {...stroke}>
          <circle cx="30" cy="30" r="14" />
          <circle cx="30" cy="30" r="8" opacity="0.7" />
          <path d="M30 22v8l5 3" />
          <path d="M38 18l3-3M42 22h4" opacity="0.75" />
        </g>
      );
    default:
      return null;
  }
}

/**
 * Large circular geometric mark for phone Library section headers.
 * Accent disc + on-accent line glyph — not icon-font.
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
      shapeRendering="geometricPrecision"
    >
      {title ? <title>{title}</title> : null}
      <circle cx="30" cy="30" r="29" className="hw-library-mark__disc" />
      <g className="hw-library-mark__glyph">
        <MarkGlyph id={resolved} />
      </g>
    </svg>
  );
}