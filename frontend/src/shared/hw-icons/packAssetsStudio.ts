/**
 * Stat-only pack SVG URL map for studio-shelf production builds.
 * StudioShelf only renders stat-readers, stat-rating, stat-chapters, and stat-follows;
 * isolating this subset keeps the remaining 23 genre/badge/stat SVGs (~103 kB raw)
 * out of studio-shelf.js while preserving zero-waterfall inline data URIs.
 */

const modules = import.meta.glob(
  [
    "./svg/stat-readers.svg",
    "./svg/stat-rating.svg",
    "./svg/stat-chapters.svg",
    "./svg/stat-follows.svg",
  ],
  { eager: true, query: "?raw", import: "default" }
) as Record<string, string>;

const urlCache = new Map<string, string>();

/** Pack SVG data-URI (empty when the key has no shipped SVG). */
export function hwPackIconUrl(name: string): string {
  const cached = urlCache.get(name);
  if (cached !== undefined) return cached;
  const raw = modules[`./svg/${name}.svg`];
  const url = raw ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(raw)}` : "";
  urlCache.set(name, url);
  return url;
}
