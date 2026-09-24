import type { GenreBucket } from "../types/genre";
import { GENRE_ICON_ART } from "./genreIconAssets";
import "./genre-icon.css";

type GenreIconProps = {
  bucket: GenreBucket;
  className?: string;
  title?: string;
  size?: "sm" | "md" | "lg";
};

function resolveBucket(bucket: string): GenreBucket {
  const normalized = bucket.replace(/-/g, "_").toLowerCase();
  if (
    normalized === "science_fiction" ||
    normalized === "scifi" ||
    normalized === "sci_fi" ||
    normalized === "sciencefiction"
  ) {
    return "sci_fi";
  }
  const allowed: GenreBucket[] = [
    "action",
    "adventure",
    "fantasy",
    "sci_fi",
    "romance",
    "mystery",
    "thriller",
    "horror",
    "drama",
    "comedy",
  ];
  return allowed.includes(normalized as GenreBucket) ? (normalized as GenreBucket) : "fantasy";
}

/** Map taxonomy slug or bucket key → GenreBucket (handles sci_fi / science-fiction). */
export function genreBucketFromSlug(slug: string, bucket?: string): GenreBucket {
  if (bucket) return resolveBucket(bucket);
  return resolveBucket(slug);
}

/**
 * Compact genre mark — v3 mono filled glyphs (`assets/genres/icons/*.webp`).
 * For large atmospheric cutouts use GenreShowcaseIcon.
 */
export function GenreIcon({ bucket, className = "", title, size = "md" }: GenreIconProps) {
  const key = resolveBucket(bucket);
  const src = GENRE_ICON_ART[key];

  return (
    <img
      className={`hw-genre-icon hw-genre-icon--${key} hw-genre-icon--${size} ${className}`.trim()}
      src={src}
      alt={title ?? ""}
      aria-hidden={title ? undefined : true}
      data-genre-bucket={key}
      draggable={false}
      decoding="async"
    />
  );
}
