import { fitShelfGap } from "../../../shared/h3/shelfFit";

/**
 * Explore cover wall.
 * ≥1181 and content ≤1344 (viewport ≤1440): lock 8 columns — unchanged mockup.
 * Wider content: grow columns so covers stay ~147–160px (never cropped).
 */
export const EXPLORE_GRID_GAP = 24;
/** Preferred cover width used when fitting below the desktop 8-col lock. */
export const EXPLORE_GRID_COV = 147;
export const EXPLORE_COVER_MIN = 147;
export const EXPLORE_COVER_MAX = 160;
/** Content-column width at which the grid locks to 8 columns (Home tablet band). */
export const EXPLORE_GRID_DESKTOP_MIN = 1181;
/** Content width at the 1440 mockup (8×147 + 7×24). */
export const EXPLORE_GRID_MOCKUP_CONTENT = 1344;
export const EXPLORE_GRID_COLS_DESKTOP = 8;

export type ExploreGridFit = {
  cols: number;
  gap: number;
  coverW: number;
};

/** Cols + gap + cover width so a full row spans edge-to-edge (covers not cropped). */
export function exploreFitRow(railInnerWidth: number): ExploreGridFit {
  const inner = Math.max(0, railInnerWidth);
  const gap = EXPLORE_GRID_GAP;

  if (inner < EXPLORE_GRID_DESKTOP_MIN) {
    const { cols, gap: fitGap } = fitShelfGap({
      trackWidth: inner,
      coverW: EXPLORE_GRID_COV,
      padL: 0,
      padR: 0,
      minGap: gap,
    });
    return { cols, gap: fitGap, coverW: EXPLORE_GRID_COV };
  }

  // ≤1440 mockup band: keep the locked 8-col fill (pixel-identical at 1344).
  if (inner <= EXPLORE_GRID_MOCKUP_CONTENT) {
    const cols = EXPLORE_GRID_COLS_DESKTOP;
    return { cols, gap, coverW: (inner - gap * (cols - 1)) / cols };
  }

  // Fluid: max cols with cover ≥ MIN, then add cols while cover > MAX.
  let cols = Math.max(
    EXPLORE_GRID_COLS_DESKTOP,
    Math.floor((inner + gap) / (EXPLORE_COVER_MIN + gap)),
  );
  let coverW = (inner - gap * (cols - 1)) / cols;
  while (coverW > EXPLORE_COVER_MAX && cols < 24) {
    cols += 1;
    coverW = (inner - gap * (cols - 1)) / cols;
  }
  if (coverW < EXPLORE_COVER_MIN && cols > EXPLORE_GRID_COLS_DESKTOP) {
    cols -= 1;
    coverW = (inner - gap * (cols - 1)) / cols;
  }
  return { cols, gap, coverW };
}

/** Mockup page size at 8 cols (3 rows). Wider grids round up to whole rows. */
export const EXPLORE_PER_PAGE_BASE = 24;

/** Per-page that fills whole rows at `cols` (24@8 → 24; 28@14; 30@10). */
export function explorePerPageForCols(cols: number, base = EXPLORE_PER_PAGE_BASE): number {
  const c = Math.max(1, Math.floor(cols) || 1);
  if (c <= EXPLORE_GRID_COLS_DESKTOP) return base;
  return Math.ceil(base / c) * c;
}

/** Dropdown choices: whole-row multiples of `cols` around the fitted default. */
export function explorePerPageOptions(cols: number): number[] {
  const c = Math.max(1, Math.floor(cols) || 1);
  if (c <= EXPLORE_GRID_COLS_DESKTOP) return [24, 48, 72, 96];
  const fitted = explorePerPageForCols(c);
  const rows = fitted / c;
  const out = [rows, rows + 1, rows + 2, rows + 3].map((r) => r * c);
  return Array.from(new Set(out)).sort((a, b) => a - b);
}
