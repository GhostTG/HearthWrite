export const THEME_PACKS = ["ember", "cinder", "midnight", "parchment"] as const;

export type ThemePack = (typeof THEME_PACKS)[number];
export type ThemeScheme = "light" | "dark";

/**
 * Storybook (and only Storybook) writes the pack onto <html>.
 * With the Room off, cinder still folds to ember dark (D1). With the Room on,
 * cinder is stored and read as its own pack.
 */
export function applyThemePack(pack: ThemePack, scheme?: ThemeScheme, room = false) {
  const root = document.documentElement;
  const folded = pack === "cinder" && !room;
  root.setAttribute("data-hw-theme", folded ? "ember" : pack);
  if (folded) {
    root.setAttribute("data-hw-scheme", "dark");
  } else if (scheme) {
    root.setAttribute("data-hw-scheme", scheme);
  }
}
