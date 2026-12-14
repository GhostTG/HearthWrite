export type BadgeShape = "circle" | "hex" | "oct";
export type BadgeTier = 0 | 1 | 2 | 3 | 4;

export type BadgeSymbolKey =
  | "reader_chapters"
  | "reader_completions"
  | "reader_streak"
  | "reader_explorer"
  | "reader_reviewer"
  | "reader_community"
  | "author_chapters"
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

export type FacetedGlyph = {
  /** Sunlit top-left faceted vector paths (fill = var(--seal-hi)) */
  hi: string[];
  /** Shaded bottom-right faceted vector paths (fill = var(--seal-lo)) */
  lo: string[];
  /** Glowing faceted ember diamond/accent core (fill = var(--seal-core)) */
  core?: string[];
};

/**
 * 27 bespoke A1 Faceted Relief literary symbols + lock glyph.
 * Pure two-tone beveled geometric vector planes (sunlit top-left / shaded bottom-right)
 * with a glowing faceted ember diamond core. ViewBox: 0 0 64 64.
 */
export const BADGE_SYMBOLS: Record<BadgeSymbolKey, FacetedGlyph> = {
  // ── A. Hearthside (Reader) Milestones — Circle Seals ───────────────────────
  reader_chapters: {
    hi: [
      "M16 24 L29 27 V43 L16 40 Z",
      "M19 21 L29 24 V26 L19 23 Z",
    ],
    lo: [
      "M48 24 L35 27 V43 L48 40 Z",
      "M45 21 L35 24 V26 L45 23 Z",
      "M30.5 28 H33.5 V43 H30.5 Z",
    ],
    core: ["M32 16 L35.5 20.5 L32 25 L28.5 20.5 Z"],
  },
  reader_completions: {
    hi: [
      "M21 17 H32 V47 H21 L19 45 V19 Z",
      "M24 22 H32 V26 H24 Z",
    ],
    lo: [
      "M32 17 H43 L45 19 V45 L43 47 H32 Z",
      "M32 22 H40 V26 H32 Z",
    ],
    core: ["M41 29 H47 V35 H41 Z", "M32 32 L35 35.5 L32 39 L29 35.5 Z"],
  },
  reader_streak: {
    hi: [
      "M32 15 L24 29 L27 38 L32 41 V15 Z",
      "M17 43 L32 46 V49 L17 46 Z",
    ],
    lo: [
      "M32 15 L40 29 L37 38 L32 41 V15 Z",
      "M47 43 L32 46 V49 L47 46 Z",
    ],
    core: ["M32 25 L35.5 31.5 L32 36.5 L28.5 31.5 Z"],
  },
  reader_explorer: {
    hi: [
      "M32 14 L35 29 L32 32 L29 29 Z",
      "M14 32 L29 29 L32 32 L29 35 Z",
      "M21 21 L29 27 L27 29 Z",
    ],
    lo: [
      "M32 50 L35 35 L32 32 L29 35 Z",
      "M50 32 L35 29 L32 32 L35 35 Z",
      "M43 43 L35 37 L37 35 Z",
    ],
    core: ["M32 28 L36 32 L32 36 L28 32 Z"],
  },
  reader_reviewer: {
    hi: [
      "M41 17 L45 21 L29 37 L25 33 Z",
      "M17 22 H31 V25 H17 Z",
      "M17 28 H26 V31 H17 Z",
    ],
    lo: [
      "M45 21 L47 23 L31 39 L29 37 Z",
      "M25 33 L31 39 L20 44 Z",
      "M17 44 H45 V47 H17 Z",
    ],
    core: ["M43 16 L47 20 L43 24 L39 20 Z"],
  },
  reader_community: {
    hi: [
      "M16 20 H36 V34 H24 L19 39 V34 H16 Z",
    ],
    lo: [
      "M28 29 H48 V43 H45 V48 L40 43 H28 Z",
    ],
    core: ["M32 27 L36 31 L32 35 L28 31 Z"],
  },

  // ── B. Hearthwright (Author) Milestones — Circle Seals ─────────────────────
  author_chapters: {
    hi: [
      "M18 19 H46 V25 H18 Z",
      "M21 27 H32 V45 H21 Z",
    ],
    lo: [
      "M32 27 H43 V45 H32 Z",
      "M16 45 H48 V48 H16 Z",
    ],
    core: ["M32 31 L36 35.5 L32 40 L28 35.5 Z"],
  },
  author_writing_streak: {
    hi: [
      "M20 45 V30 L26 20 H32 V24 H28 L24 31 V45 Z",
      "M32 25 L27 34 L32 41 V25 Z",
    ],
    lo: [
      "M44 45 V30 L38 20 H32 V24 H36 L40 31 V45 Z",
      "M32 25 L37 34 L32 41 V25 Z",
      "M17 45 H47 V48 H17 Z",
    ],
    core: ["M32 30 L35 34 L32 38 L29 34 Z"],
  },
  author_cadence: {
    hi: [
      "M29 17 H32 V45 H21 Z",
    ],
    lo: [
      "M32 17 H35 L43 45 H32 Z",
      "M18 45 H46 V48 H18 Z",
    ],
    core: ["M32 42 L43 22 L46 24 L35 44 Z", "M41 21 L45 24 L42 28 L38 25 Z"],
  },
  author_stories: {
    hi: [
      "M20 18 H32 V46 H20 Z",
      "M17 23 H23 V26 H17 Z",
      "M17 31 H23 V34 H17 Z",
      "M17 39 H23 V42 H17 Z",
    ],
    lo: [
      "M32 18 H40 V46 H32 Z",
    ],
    core: ["M37 26 L46 18 L48 21 L39 29 Z", "M45 16 L49 20 L45 24 L41 20 Z"],
  },
  author_prompts: {
    hi: [
      "M17 21 H47 L32 33 Z",
      "M17 24 L32 35 V44 H17 Z",
    ],
    lo: [
      "M47 24 L32 35 V44 H47 Z",
    ],
    core: ["M32 29 L37 34 L32 39 L27 34 Z"],
  },
  author_prompt_votes: {
    hi: [
      "M30 15 H34 V24 H30 Z",
      "M15 30 H24 V34 H15 Z",
      "M19 19 L26 24 L24 26 L19 19 Z",
      "M45 19 L40 26 L38 24 Z",
    ],
    lo: [
      "M30 40 H34 V49 H30 Z",
      "M40 30 H49 V34 H40 Z",
      "M45 45 L38 40 L40 38 Z",
      "M19 45 L24 38 L26 40 Z",
    ],
    core: ["M32 25 L39 32 L32 39 L25 32 Z"],
  },
  author_prompt_streak: {
    hi: [
      "M18 30 H24 V46 H18 Z",
      "M29 24 H32 V46 H29 Z",
      "M40 30 H43 V46 H40 Z",
    ],
    lo: [
      "M21 30 H24 V46 H21 Z",
      "M32 24 H35 V46 H32 Z",
      "M43 30 H46 V46 H43 Z",
    ],
    core: [
      "M21 21 L23.5 25 L21 28.5 L18.5 25 Z",
      "M32 15 L35 19.5 L32 23.5 L29 19.5 Z",
      "M43 21 L45.5 25 L43 28.5 L40.5 25 Z",
    ],
  },
  author_community: {
    hi: [
      "M19 46 V28 L27 19 H32 V24 H29 L24 29 V46 Z",
      "M26 46 V34 L29 31 H32 V46 Z",
    ],
    lo: [
      "M45 46 V28 L37 19 H32 V24 H35 L40 29 V46 Z",
      "M38 46 V34 L35 31 H32 V46 Z",
      "M16 46 H48 V49 H16 Z",
    ],
    core: ["M32 23 L35.5 26.5 L32 30 L28.5 26.5 Z"],
  },
  author_studio_play: {
    hi: [
      "M32 16 L20 46 H24 L32 25 Z",
    ],
    lo: [
      "M32 16 L44 46 H40 L32 25 Z",
      "M23 36 H41 V39 H23 Z",
    ],
    core: ["M32 15 L36 19.5 L32 24 L28 19.5 Z"],
  },

  // ── C. LDS Craft Proofs — Hexagon Medallions ───────────────────────────────
  lds_mechanics: {
    hi: [
      "M21 18 H43 V24 H32 V42 H29 V24 H21 Z",
      "M25 42 H32 V46 H25 Z",
    ],
    lo: [
      "M32 24 H35 V42 H32 Z",
      "M32 42 H39 V46 H32 Z",
    ],
    core: ["M32 14 L35 17.5 L32 21 L29 17.5 Z"],
  },
  lds_pov: {
    hi: [
      "M14 32 L24 22 H32 V26 H25 L19 32 L25 38 H32 V42 H24 Z",
    ],
    lo: [
      "M50 32 L40 22 H32 V26 H39 L45 32 L39 38 H32 V42 H40 Z",
    ],
    core: ["M32 26 L38 32 L32 38 L26 32 Z"],
  },
  lds_continuity: {
    hi: [
      "M26 22 L34 27 V37 L26 42 L18 37 V27 Z M26 26 L21.5 29 V35 L26 38 L30.5 35 V29 Z",
    ],
    lo: [
      "M38 22 L46 27 V37 L38 42 L30 37 V27 Z M38 26 L33.5 29 V35 L38 38 L42.5 35 V29 Z",
    ],
    core: ["M32 28 L35.5 32 L32 36 L28.5 32 Z"],
  },
  lds_revision: {
    hi: [
      "M28 18 H34 V46 H30 V33 H26 L21 28 V23 L26 18 Z",
    ],
    lo: [
      "M36 18 H40 V46 H36 Z",
    ],
    core: ["M20 42 L44 20 L47 23 L23 45 Z"],
  },
  lds_dialogue: {
    hi: [
      "M25 18 H29 V31 L32 34 V46 H29 V36 L25 32 Z",
      "M18 25 L22 29 L18 33 L15 29 Z",
    ],
    lo: [
      "M35 18 H39 V32 L35 36 V46 H32 V34 L35 31 Z",
      "M46 25 L49 29 L46 33 L42 29 Z",
    ],
    core: ["M32 22 L35.5 26 L32 30 L28.5 26 Z"],
  },
  lds_structure: {
    hi: [
      "M17 42 L29 26 L32 29 L21 44 Z",
      "M17 44 H32 V47 H17 Z",
    ],
    lo: [
      "M29 26 L39 33 L47 20 L49 23 L39 38 L32 29 Z",
      "M32 44 H47 V47 H32 Z",
    ],
    core: ["M30 22 L34 26 L30 30 L26 26 Z", "M46 18 L49.5 21.5 L46 25 L42.5 21.5 Z"],
  },
  lds_form: {
    hi: [
      "M18 19 H22 V45 H18 Z",
      "M25 20 H44 V24 H25 Z",
      "M25 32 H44 V36 H25 Z",
    ],
    lo: [
      "M25 26 H38 V30 H25 Z",
      "M25 38 H35 V42 H25 Z",
    ],
    core: ["M43 25 L47 28 L43 31 L39 28 Z"],
  },
  lds_editorial: {
    hi: [
      "M19 22 L22 19 L32 29 L29 32 Z",
      "M19 42 L29 32 L32 35 L22 45 Z",
    ],
    lo: [
      "M45 22 L35 32 L32 29 L42 19 Z",
      "M45 42 L42 45 L32 35 L35 32 Z",
    ],
    core: ["M32 25 L39 32 L32 39 L25 32 Z"],
  },

  // ── D. Rare Laurels — Octagon Laurel Crests ────────────────────────────────
  laurel_finished_work: {
    hi: [
      "M32 15 L25 29 L29 37 H32 V15 Z",
      "M16 25 L26 30 V43 L16 39 Z",
      "M14 29 L19 32 V36 L14 33 Z",
    ],
    lo: [
      "M32 15 L39 29 L35 37 H32 V15 Z",
      "M48 25 L38 30 V43 L48 39 Z",
      "M50 29 L45 32 V36 L50 33 Z",
      "M22 43 L32 47 L42 43 V46 L32 50 L22 46 Z",
    ],
    core: ["M32 24 L35.5 28.5 L32 33 L28.5 28.5 Z"],
  },
  laurel_prompt: {
    hi: [
      "M32 14 L24 30 L29 41 H32 V14 Z",
      "M17 24 L23 28 L20 33 L15 29 Z",
      "M18 35 L24 38 L22 42 L16 39 Z",
    ],
    lo: [
      "M32 14 L40 30 L35 41 H32 V14 Z",
      "M47 24 L41 28 L44 33 L49 29 Z",
      "M46 35 L40 38 L42 42 L48 39 Z",
      "M24 44 H40 V47 H24 Z",
    ],
    core: ["M32 25 L35.5 29.5 L32 34 L28.5 29.5 Z"],
  },
  laurel_readers: {
    hi: [
      "M32 16 L18 32 L32 48 V43 L22.5 32 L32 21 Z",
      "M32 23 L24.5 32 L32 41 V37 L28 32 L32 27 Z",
    ],
    lo: [
      "M32 16 L46 32 L32 48 V43 L41.5 32 L32 21 Z",
      "M32 23 L39.5 32 L32 41 V37 L36 32 L32 27 Z",
    ],
    core: ["M32 27 L37 32 L32 37 L27 32 Z"],
  },
  laurel_followers: {
    hi: [
      "M32 16 L16 32 L32 48 V42 L22 32 L32 22 Z",
    ],
    lo: [
      "M32 16 L48 32 L32 48 V42 L42 32 L32 22 Z",
    ],
    core: ["M32 24 L40 32 L32 40 L24 32 Z"],
  },

  // ── Locked state glyph ─────────────────────────────────────────────────────
  lock: {
    hi: [
      "M26 29 V24 C26 20.5 28.5 18 32 18 V21 C30.2 21 29 22.3 29 24 V29 Z",
      "M22 29 H32 V45 H22 Z",
    ],
    lo: [
      "M38 29 V24 C38 20.5 35.5 18 32 18 V21 C33.8 21 35 22.3 35 24 V29 Z",
      "M32 29 H42 V45 H32 Z",
    ],
  },
};

export const METAL_NAMES: Record<1 | 2 | 3 | 4, string> = {
  1: "Cast Iron",
  2: "Aged Brass",
  3: "Burnished Copper",
  4: "Gilded Ember",
};
