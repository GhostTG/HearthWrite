import type { CSSProperties } from "react";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { genreColorToken } from "../../components/genreColors";
import { decodeTitle } from "./roomFormat";

type RoomTitleCoverProps = {
  title: string;
  author?: string;
  /** Genre label, slug, or bucket. Picks the cloth dye from the genre tokens. */
  genre?: string;
  className?: string;
};

/**
 * Typeset title cover for stories with no cover art (or while art is loading).
 * Cloth/board dye, a rule, the title and author in the cover serif.
 * CSS only, colours from tokens.
 */
export function RoomTitleCover({ title, author = "", genre = "", className = "" }: RoomTitleCoverProps) {
  const key = genre.trim().toLowerCase().replace(/[^a-z0-9]+/g, "-");
  const dye = genreColorToken(genreBucketFromSlug(key, key || undefined));
  const who = decodeTitle(author).trim();
  return (
    <span
      className={`hw-room-titlecover ${className}`.trim()}
      style={{ ["--hw-room-titlecover-dye" as string]: dye } as CSSProperties}
      aria-hidden="true"
    >
      <span className="hw-room-titlecover__rule" />
      <span className="hw-room-titlecover__title">{decodeTitle(title)}</span>
      <span className="hw-room-titlecover__rule" />
      {who ? <span className="hw-room-titlecover__author">{who}</span> : null}
    </span>
  );
}
