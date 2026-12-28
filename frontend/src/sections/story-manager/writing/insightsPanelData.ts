import type { HighlightFilter, InsightsReport, PunctuationKind } from "./insights/types";

export const EMPTY_ENTITY_IDS = new Set<number>();

export const PUNCT_ITEMS: Array<{ key: PunctuationKind; symbol: string; label: string }> = [
  { key: "emDash", symbol: "—", label: "Em dash" },
  { key: "semicolon", symbol: ";", label: "Semicolon" },
  { key: "exclamation", symbol: "!", label: "Exclamation" },
  { key: "ellipsis", symbol: "…", label: "Ellipsis" },
  { key: "parentheses", symbol: "()", label: "Parentheses" },
];

export const METRIC_TIPS = {
  grade:
    "Flesch–Kincaid reading grade level estimated from words per sentence and syllables per word. Web serials typically read smoothly around grades 6–9; 11+ feels denser and more literary.",
  vocab:
    "Unique words divided by total words (lexical diversity). Shorter chapters naturally score higher; watch for sharp drops when the same nouns or verbs repeat.",
  dialogue:
    "Share of chapter words inside quotation marks versus narration. Click to highlight every spoken passage in the editor.",
  avgPara:
    "Average words per paragraph. Screen readers scan most comfortably around 35–75 words per paragraph; anything above 110 words is flagged as a Wall of text.",
  craft:
    "Click any craft signal to highlight every match in your draft and step through them one by one.",
  passive:
    "Forms of 'be' paired with a past participle (e.g. 'was struck'). Useful for shifting focus, though trimming excess passive phrasing keeps action sharper.",
  adverb:
    "'-ly' modifiers (excluding common adjectives like 'early' or 'friendly'). Often a cue to replace a weak verb + adverb with one stronger verb.",
  filterWord:
    "Perception words ('saw', 'felt', 'heard', 'noticed', 'realized', 'seemed') that distance readers from the scene instead of placing them directly inside the moment.",
  wallOfText:
    "Paragraphs exceeding 110 words. Splitting dense blocks makes chapters easier to follow on phones and web browsers.",
  saidBookism:
    "Florid dialogue tags ('barked', 'proclaimed', 'retorted') instead of invisible tags ('said', 'asked') or physical action beats.",
  punctuation:
    "Counts expressive punctuation marks (em dashes, semicolons, exclamations, ellipses, parentheses) so stylistic tics don't creep in unnoticed.",
  rhythm:
    "Each slim bar represents one sentence in order (up to the latest 40). Taller bars are longer sentences—alternating short, medium, and long sentences creates engaging cadence.",
  pov:
    "Share of narration sentences led by 1st-person (I/we), 2nd-person (you), or 3rd-person (he/she/they) pronouns. Quoted dialogue is excluded so speech doesn't skew narration.",
  echoes:
    "Non-common words repeated within 25 words of each other—easy to overlook while drafting, noticeable when read aloud.",
  phrases:
    "Recurring 2–6 word phrases appearing twice or more within the same chapter.",
  topWords:
    "Most frequent meaningful words in the chapter (common filler words excluded).",
  openers:
    "Repeated words or word pairs opening multiple sentences—useful for spotting monotonous sentence starts.",
  unlinked:
    "Characters, places, or lore from your Index mentioned in prose without an @-link yet. Click Link to connect them.",
  nearMiss:
    "Words closely resembling an Index entry name that may be an accidental misspelling.",
  watchList:
    "Personal crutch words or phrases saved in this browser to track and highlight across drafts.",
} as const;

export function getGuidebookInsightsUrl(): string {
  if (typeof window === "undefined") return "/guidebook/topic/writing-insights/";
  const path = window.location.pathname || "/";
  const base = path.replace(/\/studio\/.*$/, "").replace(/\/$/, "");
  return `${base}/guidebook/topic/writing-insights/`;
}

export function isSameFilter(a: HighlightFilter, b: HighlightFilter): boolean {
  if (!a && !b) return true;
  if (!a || !b) return false;
  return a.kind === b.kind && (a.value || "") === (b.value || "");
}

export function filterTitle(filter: HighlightFilter): string {
  if (!filter) return "";
  switch (filter.kind) {
    case "passive": return "Passive voice";
    case "adverb": return "Adverbs";
    case "filter_word": return "Filter words";
    case "wall_of_text": return "Walls of text";
    case "said_bookism": return "Said-bookisms";
    case "dialogue": return "Dialogue";
    case "echo": return filter.value ? `Echo: ${filter.value}` : "Word echoes";
    case "repeated_phrase": return filter.value ? `Phrase: ${filter.value}` : "Repeated phrases";
    case "opener": return filter.value ? `Opener: ${filter.value}` : "Sentence openers";
    case "unlinked_entity": return "Unlinked entry";
    case "near_miss_entity": return filter.value ? `Typo: ${filter.value}` : "Near-miss typos";
    case "watch_word": return filter.value ? `Watch: ${filter.value}` : "Watch list";
    case "punctuation": {
      const found = PUNCT_ITEMS.find((item) => item.key === filter.value);
      return found ? found.label : "Punctuation";
    }
    default: return "Highlights";
  }
}

export function formatSigned(n: number, suffix: string): string {
  return `${n > 0 ? "+" : ""}${n}${suffix}`;
}

export function formatPovDominant(dominant: InsightsReport["pointOfView"]["dominant"]): string {
  switch (dominant) {
    case "1st": return "1st person";
    case "2nd": return "2nd person";
    case "3rd": return "3rd person";
    case "Mixed": return "Mixed POV";
    default: return "No pronouns yet";
  }
}


