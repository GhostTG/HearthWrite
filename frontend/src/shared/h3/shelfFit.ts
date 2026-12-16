/**
 * Fit a whole number of fixed-size covers into a track with side padding.
 * Leftover width goes into gaps so page 0 ends on a cover boundary
 * (no partial cover clipped by the viewport edge).
 */
export function fitShelfGap(opts: {
  trackWidth: number;
  coverW: number;
  padL?: number;
  padR?: number;
  /** @deprecated prefer padL/padR; applied to both sides when pads omitted */
  pin?: number;
  minGap?: number;
}): { cols: number; gap: number; inner: number } {
  const pin = Math.max(0, opts.pin ?? 0);
  const padL = Math.max(0, opts.padL ?? pin);
  const padR = Math.max(0, opts.padR ?? pin);
  const minGap = Math.max(0, opts.minGap ?? 0);
  const coverW = Math.max(1, opts.coverW);
  const inner = Math.max(0, opts.trackWidth - padL - padR);
  if (inner < coverW) {
    return { cols: 1, gap: minGap, inner };
  }
  const cols = Math.max(1, Math.floor((inner + minGap) / (coverW + minGap)));
  if (cols <= 1) {
    return { cols: 1, gap: minGap, inner };
  }
  const gap = (inner - cols * coverW) / (cols - 1);
  return { cols, gap, inner };
}
