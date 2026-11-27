import { fitShelfGap } from "../../../shared/h3/shelfFit";

/** Explore cover wall grid: 144px faces + shared shelf gap (matches explore-shelf.css). */
export const EXPLORE_GRID_COV = 144;
export const EXPLORE_GRID_GAP = 26;

/** Cols + distributed gap so a full row spans edge-to-edge (covers not shrunk). */
export function exploreFitRow(railInnerWidth: number): { cols: number; gap: number } {
  const { cols, gap } = fitShelfGap({
    trackWidth: railInnerWidth,
    coverW: EXPLORE_GRID_COV,
    padL: 0,
    padR: 0,
    minGap: EXPLORE_GRID_GAP,
  });
  return { cols, gap };
}
