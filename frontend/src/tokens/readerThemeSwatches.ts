/** Reader theme picker swatches (allow-listed hex path for room-guards). */
export type ReaderThemeId = "dark" | "ember" | "light" | "sepia";

export const READER_THEME_SWATCHES: { id: ReaderThemeId; label: string; swatch: string }[] = [
  { id: "dark", label: "Dark", swatch: "#1f140f" },
  { id: "ember", label: "Ember", swatch: "#372016" },
  { id: "light", label: "Light", swatch: "#f6f0e2" },
  { id: "sepia", label: "Sepia", swatch: "#f8e9cd" },
];

/** Default procedural cloth colours when a story has no cover palette. */
export const H3_CLOTH_FALLBACK: readonly [string, string] = ["#4a3428", "#f1d2a0"];

/** Cloth radial highlight mix target (matches --hw-rp-cloth-hi in token files). */
export const H3_CLOTH_BLEND = "#ffffff";