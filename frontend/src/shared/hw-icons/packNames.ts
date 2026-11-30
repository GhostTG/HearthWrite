/** Hand-drawn r15c pack names + helpers (kept out of HwPackIcon.tsx for fast-refresh). */

export type HwPackIconName =
  | "genre-action"
  | "genre-adventure"
  | "genre-comedy"
  | "genre-drama"
  | "genre-fantasy"
  | "genre-horror"
  | "genre-mystery"
  | "genre-romance"
  | "genre-sci-fi"
  | "genre-thriller"
  | "stat-rating"
  | "stat-readers"
  | "stat-chapters"
  | "stat-comments"
  | "stat-follows"
  | "stat-updates"
  | "badge-streak-7"
  | "badge-streak-30"
  | "badge-chapter-10"
  | "badge-chapter-100"
  | "badge-first-follow"
  | "badge-night-owl"
  | "badge-early-ember"
  | "badge-genre-hopper"
  | "badge-wordsmith"
  | "badge-hearth-keeper";

const GENRE_MAP: Record<string, HwPackIconName> = {
  action: "genre-action",
  adventure: "genre-adventure",
  comedy: "genre-comedy",
  drama: "genre-drama",
  fantasy: "genre-fantasy",
  horror: "genre-horror",
  mystery: "genre-mystery",
  romance: "genre-romance",
  "sci-fi": "genre-sci-fi",
  sci_fi: "genre-sci-fi",
  scifi: "genre-sci-fi",
  sciencefiction: "genre-sci-fi",
  "science-fiction": "genre-sci-fi",
  thriller: "genre-thriller",
};

/**
 * Numbered badges: content-cropped viewBox + contain.
 * Streak art is tall (~30.5×54.5), so the box is 60px for flame width ≥32px
 * under object-fit:contain (56px only yields ~31px).
 * Other badges: ≥28px.
 */
export function hwPackBadgeMinPx(name: HwPackIconName): number {
  if (name.startsWith("badge-streak-") || name.startsWith("badge-chapter-")) return 60;
  return 36;
}

export function genrePackIcon(slugOrName?: string | null): HwPackIconName | null {
  if (!slugOrName) return null;
  const key = slugOrName.trim().toLowerCase().replace(/\s+/g, "-");
  return GENRE_MAP[key] || GENRE_MAP[key.replace(/_/g, "-")] || null;
}
