import type { CSSProperties } from "react";
import { GenreIcon } from "../components/GenreIcon";
import { genreColorToken } from "../components/genreColors";
import type { GenreBucket } from "../types/genre";
import "./tokens/object.css";
import "./lighting.css";
import "./genre-seal.css";

export type GenreSealProps = {
  bucket: GenreBucket;
  className?: string;
  style?: CSSProperties;
};

/**
 * Physical genre token for the active explorer stage. Rail chrome stays geometric.
 */
export function GenreSeal({ bucket, className = "", style }: GenreSealProps) {
  const rootClass = ["hw-genre-seal", className.trim()].filter(Boolean).join(" ");
  const merged = {
    "--hw-seal-dye": genreColorToken(bucket),
    ...style,
  } as CSSProperties;

  return (
    <span className={rootClass} style={merged} aria-hidden="true">
      <span className="hw-genre-seal__shadow hw-object-contact-shadow" />
      <span className="hw-genre-seal__disc">
        <span className="hw-genre-seal__ring" />
        <GenreIcon bucket={bucket} size="lg" className="hw-genre-seal__icon" />
        <span className="hw-genre-seal__highlight hw-object-highlight" />
      </span>
    </span>
  );
}
