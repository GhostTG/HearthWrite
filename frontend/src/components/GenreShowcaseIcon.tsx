import type { GenreBucket } from "../types/genre";
import { GENRE_SHOWCASE_ART } from "./genreShowcaseAssets";
import "./genre-showcase-icon.css";

type GenreShowcaseIconProps = {
  bucket: GenreBucket;
  className?: string;
  title?: string;
};

export function GenreShowcaseIcon({ bucket, className = "", title }: GenreShowcaseIconProps) {
  const art = GENRE_SHOWCASE_ART[bucket];

  return (
    <span
      className={`hw-genre-showcase-icon hw-genre-showcase-icon--${bucket} ${className}`.trim()}
      data-genre-bucket={bucket}
    >
      <img
        className="hw-genre-showcase-icon__art"
        src={art}
        alt=""
        decoding="async"
        loading="lazy"
        draggable={false}
      />
      {title ? <span className="hw-genre-showcase-icon__sr">{title}</span> : null}
    </span>
  );
}
