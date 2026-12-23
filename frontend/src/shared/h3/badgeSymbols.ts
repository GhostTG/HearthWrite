export type BadgeShape = "wax" | "shield" | "hex" | "lozenge" | "oct" | "circle";
export type BadgeTier = 0 | 1 | 2 | 3 | 4;
export type BadgeLine = "hearthside" | "hearthwright" | "lds" | "laurel" | "community";
export type BadgeFxMode = "none" | "sheen" | "molten" | "foil" | "aura";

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

export type BadgeEmblemId =
  | "open_tome"
  | "clasp_volume"
  | "hearth_arch"
  | "compass_rose"
  | "wax_seal"
  | "hearth_lantern"
  | "nib_inkwell"
  | "ballot_scales"
  | "hourglass"
  | "manuscript_stack"
  | "reading_lamp"
  | "heraldic_pennant"
  | "metronome"
  | "optical_loupe"
  | "clockwork_gears"
  | "drafting_dividers"
  | "resonant_chimes"
  | "armillary_sphere"
  | "padlock";

export interface BadgeFamilyMeta {
  emblem: BadgeEmblemId;
  line: BadgeLine;
  defaultShape: BadgeShape;
}

export const METAL_NAMES: Record<1 | 2 | 3 | 4, string> = {
  1: "Bronze",
  2: "Silver",
  3: "Gold",
  4: "Ember",
};

/**
 * Maps every Gamification v5 badge family key to its 3D sculptural SVG centerpiece,
 * per-line center-well engraving pattern, and default track silhouette.
 * Mirrors wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteProgressionIcons.php.
 */
export const BADGE_FAMILY_META: Record<BadgeSymbolKey, BadgeFamilyMeta> = {
  // Hearthside (Reader Milestones — Scalloped Wax Seal)
  reader_chapters: { emblem: "open_tome", line: "hearthside", defaultShape: "wax" },
  reader_completions: { emblem: "clasp_volume", line: "hearthside", defaultShape: "wax" },
  reader_streak: { emblem: "hearth_arch", line: "hearthside", defaultShape: "wax" },
  reader_explorer: { emblem: "compass_rose", line: "hearthside", defaultShape: "wax" },
  reader_reviewer: { emblem: "wax_seal", line: "hearthside", defaultShape: "wax" },

  // Community & Prompts (Chamfered Lozenge)
  reader_community: { emblem: "hearth_lantern", line: "community", defaultShape: "lozenge" },
  reader_prompts: { emblem: "nib_inkwell", line: "community", defaultShape: "lozenge" },
  reader_prompt_votes: { emblem: "ballot_scales", line: "community", defaultShape: "lozenge" },
  reader_prompt_streak: { emblem: "hourglass", line: "community", defaultShape: "lozenge" },
  reader_prompt_place: { emblem: "nib_inkwell", line: "laurel", defaultShape: "oct" },

  // Hearthwright (Author Milestones — Heraldic Shield)
  author_chapters: { emblem: "manuscript_stack", line: "hearthwright", defaultShape: "shield" },
  author_readers: { emblem: "reading_lamp", line: "hearthwright", defaultShape: "shield" },
  author_followers: { emblem: "heraldic_pennant", line: "hearthwright", defaultShape: "shield" },
  author_writing_streak: { emblem: "hearth_arch", line: "hearthwright", defaultShape: "shield" },
  author_cadence: { emblem: "metronome", line: "hearthwright", defaultShape: "shield" },
  author_stories: { emblem: "open_tome", line: "hearthwright", defaultShape: "shield" },
  author_prompts: { emblem: "nib_inkwell", line: "community", defaultShape: "lozenge" },
  author_prompt_votes: { emblem: "ballot_scales", line: "community", defaultShape: "lozenge" },
  author_prompt_streak: { emblem: "hourglass", line: "community", defaultShape: "lozenge" },
  author_community: { emblem: "hearth_lantern", line: "community", defaultShape: "lozenge" },
  author_studio_play: { emblem: "wax_seal", line: "hearthwright", defaultShape: "shield" },

  // LDS Craft Proofs (Faceted Hexagon)
  lds_pov: { emblem: "optical_loupe", line: "lds", defaultShape: "hex" },
  lds_continuity: { emblem: "clockwork_gears", line: "lds", defaultShape: "hex" },
  lds_revision: { emblem: "drafting_dividers", line: "lds", defaultShape: "hex" },
  lds_dialogue: { emblem: "resonant_chimes", line: "lds", defaultShape: "hex" },
  lds_form: { emblem: "armillary_sphere", line: "lds", defaultShape: "hex" },
  lds_mechanics: { emblem: "drafting_dividers", line: "lds", defaultShape: "hex" },
  lds_structure: { emblem: "armillary_sphere", line: "lds", defaultShape: "hex" },
  lds_editorial: { emblem: "optical_loupe", line: "lds", defaultShape: "hex" },

  // Rare Laurels (Sovereign Octagon)
  laurel_finished_work: { emblem: "open_tome", line: "laurel", defaultShape: "oct" },
  laurel_prompt: { emblem: "nib_inkwell", line: "laurel", defaultShape: "oct" },
  laurel_readers: { emblem: "reading_lamp", line: "laurel", defaultShape: "oct" },
  laurel_followers: { emblem: "heraldic_pennant", line: "laurel", defaultShape: "oct" },

  lock: { emblem: "padlock", line: "hearthside", defaultShape: "wax" },
};

export function resolveBadgeMeta(symbol: string): BadgeFamilyMeta {
  const key = symbol as BadgeSymbolKey;
  return BADGE_FAMILY_META[key] ?? BADGE_FAMILY_META.reader_chapters;
}
