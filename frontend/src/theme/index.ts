export const THEME_PACKS = ["ember", "cinder", "midnight", "parchment"] as const;

export type ThemePack = (typeof THEME_PACKS)[number];
export type ThemeScheme = "light" | "dark";

/**
 * Storybook (and only Storybook) writes the pack onto <html>.
 * Cinder folds to ember dark (D1).
 */
export function applyThemePack(pack: ThemePack, scheme?: ThemeScheme) {
  const root = document.documentElement;
  const folded = pack === "cinder";
  root.setAttribute("data-hw-theme", folded ? "ember" : pack);
  if (folded) {
    root.setAttribute("data-hw-scheme", "dark");
  } else if (scheme) {
    root.setAttribute("data-hw-scheme", scheme);
  }
}
