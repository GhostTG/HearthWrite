import type { GenreBucket } from "../types/genre";

/** Sitewide genre → CSS color token (spines, chips, filters). */
export const GENRE_COLOR_TOKEN: Record<GenreBucket, string> = {
  fantasy: "var(--hw-genre-fantasy)",
  sci_fi: "var(--hw-genre-scifi)",
  romance: "var(--hw-genre-romance)",
  mystery: "var(--hw-genre-mystery)",
  thriller: "var(--hw-genre-thriller)",
  horror: "var(--hw-genre-horror)",
  adventure: "var(--hw-genre-adventure)",
  action: "var(--hw-genre-action)",
  drama: "var(--hw-genre-drama)",
  comedy: "var(--hw-genre-comedy)",
};

export function genreColorToken(bucket: GenreBucket): string {
  return GENRE_COLOR_TOKEN[bucket] ?? "var(--hw-genre-default)";
}
