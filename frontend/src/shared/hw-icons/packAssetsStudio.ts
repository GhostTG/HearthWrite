const modules = import.meta.glob(
  ["./svg/stat-readers.svg", "./svg/stat-rating.svg", "./svg/stat-chapters.svg", "./svg/stat-follows.svg"],
  { eager: true, query: "?raw", import: "default" }
) as Record<string, string>;

const cache = new Map<string, string>();

export function hwPackIconSvg(name: string): string {
  let svg = cache.get(name);
  if (svg === undefined) {
    const raw = modules[`./svg/${name}.svg`];
    svg = raw
      ? raw.replace(/\s(?:style|width|height)="[^"]*"/g, "").replace("<svg ", '<svg width="100%" height="100%" focusable="false" aria-hidden="true" style="display:block" ')
      : "";
    cache.set(name, svg);
  }
  return svg;
}

export function hwPackIconUrl(name: string): string {
  const raw = modules[`./svg/${name}.svg`];
  return raw ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(raw)}` : "";
}
