/**
 * Stat-only pack SVG asset map for studio-shelf production builds.
 * StudioShelf only renders stat-readers, stat-rating, stat-chapters, and stat-follows;
 * isolating this subset keeps the remaining genre/badge SVGs out of studio-shelf.js.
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
const inlineCache = new Map<string, string>();

function normalizeInlineSvg(raw: string): string {
  return raw
    .replace(/\sstyle="[^"]*"/, "")
    .replace(/\swidth="[^"]*"/, "")
    .replace(/\sheight="[^"]*"/, "")
    .replace(
      "<svg ",
      '<svg width="100%" height="100%" focusable="false" aria-hidden="true" style="display:block" '
    );
}

/** Inline <svg> markup inheriting currentColor (empty when the key has no shipped SVG). */
export function hwPackIconSvg(name: string): string {
  const cached = inlineCache.get(name);
  if (cached !== undefined) return cached;
  const raw = modules[`./svg/${name}.svg`];
  const svg = raw ? normalizeInlineSvg(raw) : "";
  inlineCache.set(name, svg);
  return svg;
}

/** Pack SVG data-URI (empty when the key has no shipped SVG). */
export function hwPackIconUrl(name: string): string {
  const cached = urlCache.get(name);
  if (cached !== undefined) return cached;
  const raw = modules[`./svg/${name}.svg`];
  const url = raw ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(raw)}` : "";
  urlCache.set(name, url);
  return url;
}
