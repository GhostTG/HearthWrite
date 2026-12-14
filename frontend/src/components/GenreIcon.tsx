import type { GenreBucket } from "../types/genre";
import { HwPackIcon } from "../shared/hw-icons/HwPackIcon";
import { genrePackIcon } from "../shared/hw-icons/packNames";
import { resolveBucket } from "./genreBucket";
import "./genre-icon.css";

type GenreIconProps = {
  bucket: GenreBucket;
  className?: string;
  title?: string;
  size?: "sm" | "md" | "lg";
};

const SIZE_PX: Record<NonNullable<GenreIconProps["size"]>, number> = {
  sm: 16,
  md: 22,
  lg: 28,
};

/**
 * Compact genre mark — hand-drawn r15c pack (shared HwPackIcon).
 * For large atmospheric cutouts use GenreShowcaseIcon.
 */
export function GenreIcon({ bucket, className = "", title, size = "md" }: GenreIconProps) {
  const key = resolveBucket(bucket);
  const name = genrePackIcon(key === "sci_fi" ? "sci-fi" : key);
  if (!name) return null;

  return (
    <HwPackIcon
      name={name}
      size={SIZE_PX[size]}
      title={title}
      className={`hw-genre-icon hw-genre-icon--${key} hw-genre-icon--${size} ${className}`.trim()}
    />
  );
}
