import type { ReactNode } from "react";

/** Inline SVG components from the approved mockup (lib.py IC) + the G3 plank. */
export function Arrow() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
      <path d="M3 8h10M9 4l4 4-4 4" />
    </svg>
  );
}

/** Follow = bookmark (never heart / Like). */
export function FollowGlyph() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M7 4.5h10v15l-5-3.2-5 3.2z" />
    </svg>
  );
}

export function FollowingGlyph() {
  return (
    <svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" strokeWidth="1.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M7 4.5h10v15l-5-3.2-5 3.2z" />
    </svg>
  );
}

export function Plank({
  l = 1,
  lx = "50%",
  className = "",
  children,
}: {
  l?: number;
  lx?: string;
  className?: string;
  children?: ReactNode;
}) {
  const cls = ["plank", className].filter(Boolean).join(" ");
  return (
    <div className={cls} aria-hidden="true" style={{ ["--l" as string]: l, ["--lx" as string]: lx }}>
      <div className="top" />
      <div className="lip" />
      {children}
    </div>
  );
}
