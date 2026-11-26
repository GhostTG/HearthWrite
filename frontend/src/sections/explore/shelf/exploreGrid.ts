/** Explore cover wall grid: 144px faces + shared shelf gap (matches explore-shelf.css). */
export const EXPLORE_GRID_COV = 144;
export const EXPLORE_GRID_GAP = 26;

/** Horizontal padding on .hw-e7-books (left+right). */
export function exploreBooksPadX(viewportW: number): number {
  if (viewportW <= 720) return 8;
  if (viewportW <= 1100) return 24;
  return 48;
}

/** Max covers per row that fit in `railInnerWidth` (client width of shelf rail). */
export function exploreMaxCols(railInnerWidth: number): number {
  if (railInnerWidth < 1) return 1;
  return Math.max(1, Math.floor((railInnerWidth + EXPLORE_GRID_GAP) / (EXPLORE_GRID_COV + EXPLORE_GRID_GAP)));
}

export function exploreRailWidth(cols: number): number {
  if (cols < 1) return EXPLORE_GRID_COV;
  return cols * EXPLORE_GRID_COV + (cols - 1) * EXPLORE_GRID_GAP;
}