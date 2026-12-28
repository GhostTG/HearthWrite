/**
 * Pack SVG asset map — kept out of HwPackIcon.tsx for react-refresh / eslint.
 * Stat & genre marks render as inline <svg> so currentColor inherits Clay tokens;
 * achievement badges retain data-URI URLs.
 */

const modules = import.meta.glob(
  [
    "./svg/genre-*.svg",
    "./svg/status-*.svg",
    "./svg/score-*.svg",
    "./svg/stat-rating.svg",
    "./svg/stat-votes.svg",
    "./svg/stat-readers.svg",
    "./svg/stat-chapters.svg",
    "./svg/stat-follows.svg",
    "./svg/stat-comments.svg",
    "./svg/stat-updates.svg",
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
function resolveHwIconsBase(): string {
  if (typeof document !== "undefined") {
    const link = document.querySelector<HTMLLinkElement>('link[href*="/wp-content/themes/kadence-child/"]');
    if (link?.href) {
      const idx = link.href.indexOf("/wp-content/themes/kadence-child/");
      if (idx >= 0) return link.href.slice(0, idx) + "/wp-content/themes/kadence-child/assets/hw-icons/";
    }
  }
  return "/wp-content/themes/kadence-child/assets/hw-icons/";
}
export function hwPackIconUrl(name: string): string {
  if (name.startsWith("badge-")) return resolveHwIconsBase() + name + ".svg";
  const cached = urlCache.get(name);
  if (cached !== undefined) return cached;
  const raw = modules[`./svg/${name}.svg`];
  const url = raw ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(raw)}` : "";
  urlCache.set(name, url);
  return url;
}
