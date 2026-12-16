import type { GenreBucket } from "../types/genre";

/**
 * Compact genre marks — hand-drawn r15c pack (shared with CapStats / cover hover).
 * Showcase cutouts stay in assets/genres/showcase/.
 */
const modules = import.meta.glob("../shared/hw-icons/svg/genre-*.svg", {
  eager: true,
  query: "?url",
  import: "default",
}) as Record<string, string>;

function packUrl(file: string): string {
  return modules[`../shared/hw-icons/svg/${file}.svg`] || "";
}

/** Mono genre glyphs for drawers / spines / GenreIcon. */
export const GENRE_ICON_ART: Record<GenreBucket, string> = {
  fantasy: packUrl("genre-fantasy"),
  sci_fi: packUrl("genre-sci-fi"),
  romance: packUrl("genre-romance"),
  mystery: packUrl("genre-mystery"),
  thriller: packUrl("genre-thriller"),
  horror: packUrl("genre-horror"),
  adventure: packUrl("genre-adventure"),
  action: packUrl("genre-action"),
  drama: packUrl("genre-drama"),
  comedy: packUrl("genre-comedy"),
};
