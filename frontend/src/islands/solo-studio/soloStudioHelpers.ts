import type { BadgeSymbolKey, BadgeTier } from "../../shared/h3/badgeSymbols";
import type { StudioInstrumentSlug } from "./StudioInstruments";

export type ActivitySlug = StudioInstrumentSlug;

interface ToolTileDef {
  slug: ActivitySlug;
  name: string;
  ctaLabel: string;
  sealSymbol: BadgeSymbolKey;
  goalCount: number;
}

export const TOOL_TILES: ToolTileDef[] = [
  { slug: "piece_distiller", name: "Word Match", ctaLabel: "Begin Word Match →", sealSymbol: "lds_continuity", goalCount: 6 },
  { slug: "remix_room", name: "Scene Remix", ctaLabel: "Begin Scene Remix →", sealSymbol: "lds_form", goalCount: 5 },
  { slug: "character_crucible", name: "Tough Spot", ctaLabel: "Begin Tough Spot →", sealSymbol: "lds_pov", goalCount: 8 },
  { slug: "cut_room", name: "Tighten Up", ctaLabel: "Begin Tighten Up →", sealSymbol: "lds_revision", goalCount: 3 },
  { slug: "epistolary_desk", name: "Back & Forth", ctaLabel: "Begin Back & Forth →", sealSymbol: "lds_dialogue", goalCount: 5 },
  { slug: "flow_sprint", name: "Writing Sprint", ctaLabel: "Begin Sprint →", sealSymbol: "author_writing_streak", goalCount: 10 },
];

const TIER_LABELS = ["Unranked", "Bronze", "Silver", "Gold", "Ember"] as const;

export function resolveProgressTier(count: number, goal: number): { tier: BadgeTier; tierName: string; locked: boolean; pct: number } {
  const pct = Math.min(100, Math.round((count / Math.max(1, goal)) * 100));
  if (count <= 0) return { tier: 1, tierName: TIER_LABELS[0], locked: true, pct: 0 };
  if (pct >= 100) return { tier: 4, tierName: TIER_LABELS[4], locked: false, pct: 100 };
  if (pct >= 65) return { tier: 3, tierName: TIER_LABELS[3], locked: false, pct };
  if (pct >= 35) return { tier: 2, tierName: TIER_LABELS[2], locked: false, pct };
  return { tier: 1, tierName: TIER_LABELS[1], locked: false, pct };
}

export function randomItem<T>(arr: T[], exclude?: T): T {
  const pool = exclude && arr.length > 1 ? arr.filter((x) => x !== exclude) : arr;
  return pool[Math.floor(Math.random() * pool.length)];
}

export function countWords(text: string): number {
  const t = text.trim();
  return t ? t.split(/\s+/).length : 0;
}

export function splitSentences(text: string): string[] {
  return text
    .split(/(?<=[.!?])\s+/)
    .map((s) => s.trim())
    .filter(Boolean);
}

export function computeSimpleDiff(original: string, edited: string): Array<{ text: string; removed: boolean }> {
  const origWords = original.trim().split(/\s+/).filter(Boolean);
  const editedSet = new Map<string, number>();
  for (const w of edited.trim().split(/\s+/).filter(Boolean)) {
    const key = w.toLowerCase().replace(/[^a-z0-9]/g, "");
    editedSet.set(key, (editedSet.get(key) ?? 0) + 1);
  }
  return origWords.map((w) => {
    const key = w.toLowerCase().replace(/[^a-z0-9]/g, "");
    const rem = editedSet.get(key) ?? 0;
    if (rem > 0) {
      editedSet.set(key, rem - 1);
      return { text: w, removed: false };
    }
    return { text: w, removed: true };
  });
}
