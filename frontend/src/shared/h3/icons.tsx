/** Inline SVG components from the approved mockup (lib.py IC) + the G3 plank. */
export function Arrow() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
      <path d="M3 8h10M9 4l4 4-4 4" />
    </svg>
  );
}

export function FollowGlyph() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true">
      <circle cx="10" cy="8" r="3.6" />
      <path d="M3.5 19.5c.8-3.4 3.4-5.2 6.5-5.2s5.7 1.8 6.5 5.2" />
      <path d="M19 8v6M16 11h6" />
    </svg>
  );
}

export function FollowingGlyph() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <circle cx="10" cy="8" r="3.6" />
      <path d="M3.5 19.5c.8-3.4 3.4-5.2 6.5-5.2s5.7 1.8 6.5 5.2" />
      <path d="M15.5 11.2l2 2 3.5-3.8" />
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

export function Plank({ l = 1, lx = "50%" }: { l?: number; lx?: string }) {
  return (
    <div className="plank" aria-hidden="true" style={{ ["--l" as string]: l, ["--lx" as string]: lx }}>
      <div className="top" />
      <div className="lip" />
    </div>
  );
}
