import type { GenreBucket } from "../types/genre";

export function resolveBucket(bucket: string): GenreBucket {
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
