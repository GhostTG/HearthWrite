/**
 * Pack SVG URL map — kept out of HwPackIcon.tsx for react-refresh / eslint.
 * Inlined as data URIs so marks never depend on a separate asset fetch.
 */

const modules = import.meta.glob(
  [
    "./svg/genre-*.svg",
    "./svg/badge-*.svg",
    "./svg/stat-rating.svg",
    "./svg/stat-votes.svg",
    "./svg/stat-readers.svg",
    "./svg/stat-chapters.svg",
    "./svg/stat-follows.svg",
  ],
  { eager: true, query: "?raw", import: "default" }
) as Record<string, string>;

const urlCache = new Map<string, string>();

function urlFor(name: string): string {
  const cached = urlCache.get(name);
  if (cached !== undefined) return cached;
  const key = `./svg/${name}.svg`;
  const raw = modules[key];
  const url = raw ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(raw)}` : "";
  urlCache.set(name, url);
  return url;
}

/** Pack SVG data-URI (empty when the key has no shipped SVG). */
export function hwPackIconUrl(name: string): string {
  return urlFor(name);
}
