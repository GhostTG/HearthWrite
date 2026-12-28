import { fitShelfGap } from "../../shared/h3/shelfFit";

export const STUDIO_COVER_MAX = 156;
const MIN_GAP = 12;

/**
 * Proportional cover cap for laptop viewports (768–1559px) so Studio shelves
 * maintain the same visual perspective as 1920x1080 without overflowing fold.
 */
export function studioCoverMax(viewportWidth?: number): number {
  const vw = viewportWidth ?? (typeof window !== "undefined" ? window.innerWidth : 1920);
  if (vw >= 1560 || vw < 768) return STUDIO_COVER_MAX;
  if (vw >= 1367) return 124;
  if (vw >= 1120) return 108;
  return 96;
}

export function fitStudioRow(innerWidth: number, count: number, maxCover = studioCoverMax()): { cw: number; gap: number } {
  const n = Math.max(1, count);
  const width = Math.max(0, innerWidth);
  if (width <= 0) return { cw: maxCover, gap: MIN_GAP };
  const atMax = fitShelfGap({ trackWidth: width, coverW: maxCover, minGap: MIN_GAP });
  if (n === 1) return { cw: Math.min(maxCover, Math.max(1, atMax.inner)), gap: MIN_GAP };
  if (atMax.cols >= n) return { cw: maxCover, gap: (atMax.inner - n * maxCover) / (n - 1) };
  const cw = Math.max(1, (atMax.inner - (n - 1) * MIN_GAP) / n);
  const shrunk = fitShelfGap({ trackWidth: width, coverW: cw, minGap: MIN_GAP });
  const gap = shrunk.cols >= n ? shrunk.gap : MIN_GAP;
  const cwPx = Math.floor(cw * 100) / 100;
  return { cw: cwPx, gap: Math.max(gap, (width - n * cwPx) / (n - 1)) };
}
