import { fitShelfGap } from "../../../shared/h3/shelfFit";

/**
 * Explore cover wall.
 * ≥1181 and content ≤1344 (viewport ≤1440): lock 8 columns — unchanged mockup.
 * Wider content: covers stay in the 147–160px band; gap stretches so the row
 * fills the content edge (never crop covers; last column flush right).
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
  const gapMin = EXPLORE_GRID_GAP;

  if (inner < EXPLORE_GRID_DESKTOP_MIN) {
    const { cols, gap: fitGap } = fitShelfGap({
      trackWidth: inner,
      coverW: EXPLORE_GRID_COV,
      padL: 0,
      padR: 0,
      minGap: gapMin,
    });
    return { cols, gap: fitGap, coverW: EXPLORE_GRID_COV };
  }

  // ≤1440 mockup band: keep the locked 8-col fill (pixel-identical at 1344).
  if (inner <= EXPLORE_GRID_MOCKUP_CONTENT) {
    const cols = EXPLORE_GRID_COLS_DESKTOP;
    return { cols, gap: gapMin, coverW: (inner - gapMin * (cols - 1)) / cols };
  }

  // Fluid: as many cols as fit at cover MIN + gap MIN, then put leftover into
  // cover (up to MAX) and stretch gap so the row fills `inner` exactly.
  let cols = Math.max(
    EXPLORE_GRID_COLS_DESKTOP,
    Math.floor((inner + gapMin) / (EXPLORE_COVER_MIN + gapMin)),
  );
  cols = Math.min(24, cols);

  // Try one more col if cover at gapMin would exceed MAX and the next col still ≥ MIN.
  let coverAtMinGap = (inner - gapMin * (cols - 1)) / cols;
  while (coverAtMinGap > EXPLORE_COVER_MAX && cols < 24) {
    const next = cols + 1;
    const nextCover = (inner - gapMin * (next - 1)) / next;
    if (nextCover < EXPLORE_COVER_MIN) break;
    cols = next;
    coverAtMinGap = nextCover;
  }
  if (coverAtMinGap < EXPLORE_COVER_MIN && cols > EXPLORE_GRID_COLS_DESKTOP) {
    cols -= 1;
    coverAtMinGap = (inner - gapMin * (cols - 1)) / cols;
  }

  // Cap cover in band; leftover width stretches the gap (fills content edge).
  const coverW = Math.min(EXPLORE_COVER_MAX, Math.max(EXPLORE_COVER_MIN, coverAtMinGap));
  const gap = cols > 1 ? (inner - cols * coverW) / (cols - 1) : gapMin;
  return { cols, gap: Math.max(gapMin, gap), coverW };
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
