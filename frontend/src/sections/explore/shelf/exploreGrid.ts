/**
 * Explore shelf-plus-bookplate grid (v3):
 * Each slot pairs a 2:3 book cover with its genre, title, author, and 2-line blurb
 * seated directly on a full-width physical Clay shelf plank.
 * ≥1181px: 4 columns (1440px sweet spot), 5 columns on ultrawide ≥1760px.
 * 721–1180px: 2 columns. ≤720px: 1 column.
 */
export const EXPLORE_GRID_GAP = 30;
export const EXPLORE_GRID_COV = 146;
export const EXPLORE_COVER_MIN = 120;
export const EXPLORE_COVER_MAX = 152;
export const EXPLORE_GRID_DESKTOP_MIN = 1181;
export const EXPLORE_GRID_MOCKUP_CONTENT = 1344;
export const EXPLORE_GRID_COLS_DESKTOP = 4;

export type ExploreGridFit = {
  cols: number;
  gap: number;
  coverW: number;
};

/** Cols + gap + cover width for the physical-shelf bookplate layout (locked 4-up on desktop). */
export function exploreFitRow(railInnerWidth: number): ExploreGridFit {
  const inner = Math.max(0, railInnerWidth);
  if (inner <= 680) {
    return { cols: 1, gap: 16, coverW: 112 };
  }
  if (inner < EXPLORE_GRID_DESKTOP_MIN) {
    return { cols: 2, gap: 24, coverW: 132 };
  }
  return { cols: EXPLORE_GRID_COLS_DESKTOP, gap: EXPLORE_GRID_GAP, coverW: EXPLORE_GRID_COV };
}

/** Whole-row page size base (24 = 6 rows at 4-up, 12 rows at 2-up). */
export const EXPLORE_PER_PAGE_BASE = 24;

export function explorePerPageForCols(cols: number, base = EXPLORE_PER_PAGE_BASE): number {
  const c = Math.max(1, Math.floor(cols) || 1);
  if (c <= EXPLORE_GRID_COLS_DESKTOP) return base;
  return Math.ceil(base / c) * c;
}

export function explorePerPageOptions(cols: number): number[] {
  const c = Math.max(1, Math.floor(cols) || 1);
  if (c <= EXPLORE_GRID_COLS_DESKTOP) return [16, 24, 32, 48];
  const fitted = explorePerPageForCols(c);
  const rows = Math.max(3, Math.round(fitted / c));
  const out = [rows, rows + 2, rows + 4, rows + 6].map((r) => r * c);
  return Array.from(new Set(out)).sort((a, b) => a - b);
}
