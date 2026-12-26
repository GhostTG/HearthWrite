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
  | "status-updated-7d"
  | "status-ongoing"
  | "status-completed"
  | "status-hiatus"
  | "score-fandom"
  | "score-embers"
  | "score-binge"
  | "score-gem"
  | "score-consistency"
  | "score-momentum"
  | "score-shelved"
  | "stat-rating"
  | "stat-votes"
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

/** Hover mark height (px). Width comes from the cropped viewBox aspect via width:auto. */
export const HW_PACK_BADGE_NUM_H = 40;
export const HW_PACK_BADGE_OTHER_H = 32;

/**
 * Height for hover pack marks (not CapStats). Numbered ≈40px tall; others ≈32px.
 * Pair with width:auto + object-fit:contain so tall streak art stays one row.
 */
export function hwPackBadgeMinPx(name: HwPackIconName): number {
  if (name.startsWith("badge-streak-") || name.startsWith("badge-chapter-")) return HW_PACK_BADGE_NUM_H;
  return HW_PACK_BADGE_OTHER_H;
}

/** Content width/height from cropped SVG viewBoxes (r15c). Square fallback = 1. */
export function hwPackBadgeAspect(name: HwPackIconName): number {
  if (name.startsWith("badge-streak-")) return 30.5 / 54.5;
  if (name === "badge-chapter-100") return 58.5 / 54.5;
  if (name.startsWith("badge-chapter-")) return 48.5 / 54.5;
  return 1;
}

export function hwPackBadgeWidthForHeight(name: HwPackIconName, height: number): number {
  return Math.ceil(height * hwPackBadgeAspect(name));
}

/** Generic mark when a genre string has no dedicated genre-* asset. */
export const HW_PACK_GENRE_FALLBACK: HwPackIconName = "genre-adventure";

export function genrePackIcon(slugOrName?: string | null): HwPackIconName | null {
  if (!slugOrName) return null;
  const key = slugOrName.trim().toLowerCase().replace(/\s+/g, "-");
  return GENRE_MAP[key] || GENRE_MAP[key.replace(/_/g, "-")] || null;
}

/** Always returns a real genre-* pack mark (closest map hit or adventure fallback). */
export function genrePackIconOrFallback(slugOrName?: string | null): HwPackIconName {
  return genrePackIcon(slugOrName) || HW_PACK_GENRE_FALLBACK;
}

const STATUS_MAP: Record<string, { icon: HwPackIconName; label: string }> = {
  ongoing: { icon: "status-ongoing", label: "Ongoing" },
  active: { icon: "status-ongoing", label: "Ongoing" },
  completed: { icon: "status-completed", label: "Completed" },
  complete: { icon: "status-completed", label: "Completed" },
  finished: { icon: "status-completed", label: "Completed" },
  hiatus: { icon: "status-hiatus", label: "Hiatus" },
  "on-hiatus": { icon: "status-hiatus", label: "Hiatus" },
  on_hiatus: { icon: "status-hiatus", label: "Hiatus" },
  paused: { icon: "status-hiatus", label: "Hiatus" },
};

/** Resolve a story status string to its soft-gradient status-* pack icon + label. */
export function statusPackMeta(status?: string | null): { icon: HwPackIconName; label: string } | null {
  if (!status) return null;
  const key = status.trim().toLowerCase().replace(/\s+/g, "-");
  return STATUS_MAP[key] || STATUS_MAP[key.replace(/_/g, "-")] || null;
}

const SCORE_MAP: Record<string, { icon: HwPackIconName; label: string; kind: "int" | "compact" | "decimal" }> = {
  fandom_score: { icon: "score-fandom", label: "Fan score", kind: "int" },
  embers: { icon: "score-embers", label: "Boost Embers", kind: "compact" },
  boost: { icon: "score-embers", label: "Boost Embers", kind: "compact" },
  bingeability_score: { icon: "score-binge", label: "Binge score", kind: "int" },
  bingeable: { icon: "score-binge", label: "Binge score", kind: "int" },
  hidden_gem_score: { icon: "score-gem", label: "Hidden gem score", kind: "int" },
  hidden_gems: { icon: "score-gem", label: "Hidden gem score", kind: "int" },
  consistency_score: { icon: "score-consistency", label: "Consistency score", kind: "int" },
  consistency: { icon: "score-consistency", label: "Consistency score", kind: "int" },
  momentum_score: { icon: "score-momentum", label: "Breakout score", kind: "int" },
  breakout: { icon: "score-momentum", label: "Breakout score", kind: "int" },
  shelved_count: { icon: "score-shelved", label: "Shelved", kind: "compact" },
  follow_count: { icon: "score-shelved", label: "Followers", kind: "compact" },
};

/** Resolve a category stat_kind to its soft-gradient score-* pack icon + tooltip label. */
export function scorePackMeta(
  statKind?: string | null,
): { icon: HwPackIconName; label: string; kind: "int" | "compact" | "decimal" } | null {
  if (!statKind) return null;
  const key = statKind.trim().toLowerCase();
  return SCORE_MAP[key] || null;
}
