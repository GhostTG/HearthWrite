/**
 * Pack SVG URL map — kept out of HwPackIcon.tsx for react-refresh / eslint.
 * Inlined as data URIs so marks never depend on a separate asset fetch.
 */

const modules = import.meta.glob("./svg/*.svg", { eager: true, query: "?raw", import: "default" }) as Record<
  string,
  string
>;

function urlFor(name: string): string {
  const key = `./svg/${name}.svg`;
  const raw = modules[key];
  if (!raw) return "";
  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(raw)}`;
}

/** Pack SVG data-URI (empty when the key has no shipped SVG). */
export function hwPackIconUrl(name: string): string {
  return urlFor(name);
}
