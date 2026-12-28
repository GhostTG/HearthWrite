import { fitShelfGap } from "../../../shared/h3/shelfFit";

/**
 * Explore high-density cover wall:
 * ≥1181px: lock 9 cards per row across the full content width (--h3-plank-w)
 * so wider screens scale each individual book card up instead of shrinking the page.
 * Below 1181px: fit responsive columns cleanly with fitShelfGap.
 */
export const EXPLORE_GRID_GAP = 18;
export const EXPLORE_GRID_COV = 160;
export const EXPLORE_GRID_LAPTOP_COV = 126;
export const EXPLORE_COVER_MIN = 112;
export const EXPLORE_COVER_MAX = 280;
export const EXPLORE_GRID_DESKTOP_MIN = 1120;
export const EXPLORE_GRID_MOCKUP_CONTENT = 1344;
export const EXPLORE_GRID_COLS_DESKTOP = 9;

export type ExploreGridFit = {
  cols: number;
  gap: number;
  coverW: number;
};

/** Cols + gap + cover width: locked 9-up on desktop so each card scales smoothly with shelf width. */
export function exploreFitRow(railInnerWidth: number): ExploreGridFit {
  const inner = Math.max(0, railInnerWidth);

  if (inner < EXPLORE_GRID_DESKTOP_MIN) {
    const coverW = inner >= 700 ? EXPLORE_GRID_LAPTOP_COV : EXPLORE_GRID_COV;
    const minGap = inner >= 700 ? 14 : EXPLORE_GRID_GAP;
    const { cols, gap: fitGap } = fitShelfGap({
      trackWidth: inner,
      coverW,
      padL: 0,
      padR: 0,
      minGap,
    });
    return { cols, gap: fitGap, coverW };
  }

  const cols = EXPLORE_GRID_COLS_DESKTOP;
  // Scale gap gently with shelf width (14px on 1280p laptops → 24px at ultrawide).
  const gap = Math.round(Math.min(26, Math.max(14, inner * 0.013)));
  const coverW = Math.max(EXPLORE_COVER_MIN, (inner - gap * (cols - 1)) / cols);
  return { cols, gap, coverW };
}

/** High-density page size at 9 cols (3 rows = 27). */
export const EXPLORE_PER_PAGE_BASE = 27;

export function explorePerPageForCols(cols: number, base = EXPLORE_PER_PAGE_BASE): number {
  const c = Math.max(1, Math.floor(cols) || 1);
  if (c <= EXPLORE_GRID_COLS_DESKTOP) return base;
  return Math.ceil(base / c) * c;
}

export function explorePerPageOptions(cols: number): number[] {
  const c = Math.max(1, Math.floor(cols) || 1);
  if (c <= EXPLORE_GRID_COLS_DESKTOP) return [27, 54, 81, 90];
  const fitted = explorePerPageForCols(c);
  const rows = fitted / c;
  const out = [rows, rows + 1, rows + 2, rows + 3].map((r) => r * c);
  return Array.from(new Set(out)).sort((a, b) => a - b);
}
