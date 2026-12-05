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

export function Flame() {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true">
      <defs>
        <linearGradient id="hw-h3-lg" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="var(--hw-rp-flame-top)" />
          <stop offset="1" stopColor="var(--hw-rp-rib-2)" />
        </linearGradient>
      </defs>
      <path fill="url(#hw-h3-lg)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z" />
      <path fill="none" stroke="url(#hw-h3-lg)" strokeWidth="1.6" d="M4 21.5h16" />
    </svg>
  );
}

export function Plank({
  l = 1,
  lx = "50%",
  className = "",
}: {
  l?: number;
  lx?: string;
  className?: string;
}) {
  const cls = ["plank", className].filter(Boolean).join(" ");
  return (
    <div className={cls} aria-hidden="true" style={{ ["--l" as string]: l, ["--lx" as string]: lx }}>
      <div className="top" />
      <div className="lip" />
    </div>
  );
}
