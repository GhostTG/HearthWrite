export const THEME_PACKS = ["ember", "midnight", "parchment"] as const;

export type ThemePack = (typeof THEME_PACKS)[number];
export type ThemeScheme = "light" | "dark";

export function applyThemePack(pack: ThemePack, scheme?: ThemeScheme) {
  const root = document.documentElement;
  const next = pack === ("cinder" as string) ? "ember" : pack;
  root.setAttribute("data-hw-theme", next);
  if (scheme) {
    root.setAttribute("data-hw-scheme", scheme);
  }
}
