import { fitShelfGap } from "../../shared/h3/shelfFit";

export const STUDIO_COVER_MAX = 156;
const MIN_GAP = 12;

export function fitStudioRow(innerWidth: number, count: number): { cw: number; gap: number } {
  const n = Math.max(1, count);
  const width = Math.max(0, innerWidth);
  if (width <= 0) return { cw: STUDIO_COVER_MAX, gap: MIN_GAP };
  const atMax = fitShelfGap({ trackWidth: width, coverW: STUDIO_COVER_MAX, minGap: MIN_GAP });
  if (n === 1) return { cw: Math.min(STUDIO_COVER_MAX, Math.max(1, atMax.inner)), gap: MIN_GAP };
  if (atMax.cols >= n) return { cw: STUDIO_COVER_MAX, gap: (atMax.inner - n * STUDIO_COVER_MAX) / (n - 1) };
  const cw = Math.max(1, (atMax.inner - (n - 1) * MIN_GAP) / n);
  const shrunk = fitShelfGap({ trackWidth: width, coverW: cw, minGap: MIN_GAP });
  const gap = shrunk.cols >= n ? shrunk.gap : MIN_GAP;
  const cwPx = Math.floor(cw * 100) / 100;
  return { cw: cwPx, gap: Math.max(gap, (width - n * cwPx) / (n - 1)) };
}
