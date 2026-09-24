export const THEME_PACKS = ["ember", "cinder", "midnight", "parchment"] as const;

export type ThemePack = (typeof THEME_PACKS)[number];

export function applyThemePack(pack: ThemePack) {
  const root = document.documentElement;
  if (pack === "ember") {
    root.removeAttribute("data-hw-theme");
    return;
  }
  root.setAttribute("data-hw-theme", pack);
}
