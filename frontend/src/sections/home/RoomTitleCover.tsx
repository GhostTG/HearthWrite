import type { CSSProperties } from "react";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import { decodeTitle } from "./roomFormat";

type RoomTitleCoverProps = {
  title: string;
  /** Genre label, slug, or bucket. Picks the cloth dye from the genre tokens. */
  genre?: string;
  className?: string;
};

/**
 * Typeset title cover for stories with no cover art (or while art is loading).
 * Same idea as the visual/StoryCover imprint: genre-dyed cloth, a rule, the title.
 * CSS only, colours from tokens.
 */
export function RoomTitleCover({ title, genre = "", className = "" }: RoomTitleCoverProps) {
  const key = genre.trim().toLowerCase().replace(/[^a-z0-9]+/g, "-");
  const dye = genreColorToken(genreBucketFromSlug(key, key || undefined));
  return (
    <span
      className={`hw-room-titlecover ${className}`.trim()}
      style={{ ["--hw-room-titlecover-dye" as string]: dye } as CSSProperties}
      aria-hidden="true"
    >
      <span className="hw-room-titlecover__rule" />
      <span className="hw-room-titlecover__title">{decodeTitle(title)}</span>
      <span className="hw-room-titlecover__rule" />
    </span>
  );
}
