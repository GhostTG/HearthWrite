export type BadgeShape = "circle" | "hex" | "oct";
export type BadgeTier = 0 | 1 | 2 | 3 | 4;

export type BadgeSymbolKey =
  | "reader_chapters"
  | "reader_completions"
  | "reader_streak"
  | "reader_explorer"
  | "reader_reviewer"
  | "reader_community"
  | "reader_prompts"
  | "reader_prompt_votes"
  | "reader_prompt_streak"
  | "reader_prompt_place"
  | "author_chapters"
  | "author_readers"
  | "author_followers"
  | "author_writing_streak"
  | "author_cadence"
  | "author_stories"
  | "author_prompts"
  | "author_prompt_votes"
  | "author_prompt_streak"
  | "author_community"
  | "author_studio_play"
  | "lds_mechanics"
  | "lds_pov"
  | "lds_continuity"
  | "lds_revision"
  | "lds_dialogue"
  | "lds_structure"
  | "lds_form"
  | "lds_editorial"
  | "laurel_finished_work"
  | "laurel_prompt"
  | "laurel_readers"
  | "laurel_followers"
  | "lock";

export type CeramicEmblemSlug =
  | "reader_chapters"
  | "reader_completions"
  | "reader_streak"
  | "reader_explorer"
  | "reader_reviewer"
  | "reader_community"
  | "reader_prompts"
  | "reader_prompt_votes"
  | "reader_prompt_streak"
  | "reader_prompt_place"
  | "author_chapters"
  | "author_readers"
  | "author_followers"
  | "author_cadence"
  | "author_community"
  | "author_stories"
  | "lds_pov"
  | "lds_continuity"
  | "lds_revision"
  | "lds_dialogue"
  | "lds_form"
  | "lock";

/**
 * Maps every Gamification v4 badge family key to its die-cut Satin Glazed Ceramic WebP emblem.
 * Mirrors wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteProgressionIcons.php.
 */
export const CERAMIC_EMBLEM_MAP: Record<BadgeSymbolKey, CeramicEmblemSlug> = {
  // Live Launch Set — Hearthside (Reader)
  reader_chapters: "reader_chapters",
  reader_completions: "reader_completions",
  reader_streak: "reader_streak",
  reader_explorer: "reader_explorer",
  reader_reviewer: "reader_reviewer",
  reader_community: "reader_community",
  reader_prompts: "reader_prompts",
  reader_prompt_votes: "reader_prompt_votes",
  reader_prompt_streak: "reader_prompt_streak",
  reader_prompt_place: "reader_prompt_place",
  // Live Launch Set — Hearthwright (Author)
  author_chapters: "author_chapters",
  author_readers: "author_readers",
  author_followers: "author_followers",
  author_cadence: "author_cadence",
  author_community: "author_community",
  author_stories: "author_stories",
  // Aliases for upcoming v4 LDS / Studio / Laurel families (Phases 3–4)
  author_writing_streak: "reader_streak",
  author_prompts: "reader_prompts",
  author_prompt_votes: "reader_prompt_votes",
  author_prompt_streak: "reader_prompt_streak",
  author_studio_play: "reader_reviewer",
  lds_mechanics: "lds_revision",
  lds_pov: "lds_pov",
  lds_continuity: "lds_continuity",
  lds_revision: "lds_revision",
  lds_dialogue: "lds_dialogue",
  lds_structure: "lds_form",
  lds_form: "lds_form",
  lds_editorial: "lds_pov",
  laurel_finished_work: "reader_prompt_place",
  laurel_prompt: "reader_prompt_place",
  laurel_readers: "author_readers",
  laurel_followers: "author_followers",
  lock: "lock",
};

export const METAL_NAMES: Record<1 | 2 | 3 | 4, string> = {
  1: "Bronze",
  2: "Silver",
  3: "Gold",
  4: "Ember",
};

const DEFAULT_CERAMIC_BASE = "/wp-content/themes/kadence-child/assets/progression/ceramic";

let cachedBaseUrl: string | null = null;

/**
 * Resolve the kadence-child ceramic progression asset directory in both
 * subdirectory installs (e.g. /WordPressWebsite/wp-content/...) and root deploys.
 */
export function resolveCeramicAssetBase(override?: string): string {
  if (override) {
    return override.replace(/\/+$/, "");
  }
  if (cachedBaseUrl) {
    return cachedBaseUrl;
  }
  if (typeof document !== "undefined") {
    const el = document.querySelector<HTMLLinkElement | HTMLScriptElement>(
      'link[href*="/themes/kadence-child/"], script[src*="/themes/kadence-child/"]'
    );
    const raw = el ? ("href" in el ? el.href : el.src) : "";
    const match = raw.match(/^(https?:\/\/[^/]+)?(.*\/themes\/kadence-child)\//i);
    if (match) {
      cachedBaseUrl = `${match[2]}/assets/progression/ceramic`;
      return cachedBaseUrl;
    }
  }
  return DEFAULT_CERAMIC_BASE;
}

export function getCeramicBadgeUrl(
  symbol: BadgeSymbolKey,
  tier: BadgeTier,
  assetBase?: string
): string {
  const safeTier = Math.max(1, Math.min(4, tier || 1));
  const slug: CeramicEmblemSlug = CERAMIC_EMBLEM_MAP[symbol] ?? "reader_chapters";
  const resolvedSlug = slug === "lock" ? "reader_chapters" : slug;
  return `${resolveCeramicAssetBase(assetBase)}/badges/${resolvedSlug}-t${safeTier}.webp`;
}

export function getCeramicFrameUrl(shape: BadgeShape, tier: BadgeTier, assetBase?: string): string {
  const safeTier = Math.max(1, Math.min(4, tier || 1));
  return `${resolveCeramicAssetBase(assetBase)}/frames/${shape}-t${safeTier}.webp`;
}

export function getCeramicEmblemUrl(
  symbol: BadgeSymbolKey,
  locked = false,
  assetBase?: string
): string {
  const slug: CeramicEmblemSlug = locked ? "lock" : (CERAMIC_EMBLEM_MAP[symbol] ?? "reader_chapters");
  return `${resolveCeramicAssetBase(assetBase)}/emblems/${slug}.webp`;
}
