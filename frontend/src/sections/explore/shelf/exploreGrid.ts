import { fitShelfGap } from "../../../shared/h3/shelfFit";

/**
 * Explore cover wall: at ≥1181px content width, lock 8 columns with a 24px gap
 * (≈147px covers across the 1344px Home content column). Narrower widths keep
 * fitShelfGap so covers never crop.
 */
export const EXPLORE_GRID_GAP = 24;
/** Preferred cover width used when fitting below the desktop 8-col lock. */
export const EXPLORE_GRID_COV = 147;
/** Content-column width at which the grid locks to 8 columns (Home tablet band). */
export const EXPLORE_GRID_DESKTOP_MIN = 1181;
export const EXPLORE_GRID_COLS_DESKTOP = 8;

export type ExploreGridFit = {
  cols: number;
  gap: number;
  coverW: number;
};

/** Cols + gap + cover width so a full row spans edge-to-edge (covers not cropped). */
export function exploreFitRow(railInnerWidth: number): ExploreGridFit {
  const inner = Math.max(0, railInnerWidth);
  if (inner >= EXPLORE_GRID_DESKTOP_MIN) {
    const cols = EXPLORE_GRID_COLS_DESKTOP;
    const gap = EXPLORE_GRID_GAP;
    const coverW = (inner - gap * (cols - 1)) / cols;
    return { cols, gap, coverW };
  }
  const { cols, gap } = fitShelfGap({
    trackWidth: inner,
    coverW: EXPLORE_GRID_COV,
    padL: 0,
    padR: 0,
    minGap: EXPLORE_GRID_GAP,
  });
  return { cols, gap, coverW: EXPLORE_GRID_COV };
}
