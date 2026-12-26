import type { BadgeSymbolKey, BadgeTier } from "../../shared/h3/badgeSymbols";
import type { StudioInstrumentSlug } from "./StudioInstruments";

export type ActivitySlug = StudioInstrumentSlug;
export interface ToolTileDef { slug: ActivitySlug; name: string; ctaLabel: string; sealSymbol: BadgeSymbolKey; goalCount: number; }

const TIER_LABELS = ["Unranked", "Bronze", "Silver", "Gold", "Ember"] as const;

export function resolveProgressTier(count: number, goal: number): { tier: BadgeTier; tierName: string; locked: boolean; pct: number } {
  if (count <= 0) return { tier: 1, tierName: TIER_LABELS[0], locked: true, pct: 0 };
  const pct = Math.min(100, Math.round((count / Math.max(1, goal)) * 100));
  const tier: BadgeTier = pct >= 100 ? 4 : pct >= 65 ? 3 : pct >= 35 ? 2 : 1;
  return { tier, tierName: TIER_LABELS[tier], locked: false, pct };
}

export const randomItem = <T,>(arr: T[], exclude?: T): T => {
  const pool = exclude && arr.length > 1 ? arr.filter((x) => x !== exclude) : arr;
  return pool[Math.floor(Math.random() * pool.length)];
};

export const countWords = (text: string) => { const t = text.trim(); return t ? t.split(/\s+/).length : 0; };
export const splitSentences = (text: string) => text.split(/(?<=[.!?])\s+/).map((s) => s.trim()).filter(Boolean);

const norm = (w: string) => w.toLowerCase().replace(/[^a-z0-9]/g, "");
export function computeSimpleDiff(original: string, edited: string): Array<{ text: string; removed: boolean }> {
  const m = new Map<string, number>();
  for (const w of edited.trim().split(/\s+/).filter(Boolean)) { const k = norm(w); m.set(k, (m.get(k) ?? 0) + 1); }
  return original.trim().split(/\s+/).filter(Boolean).map((w) => {
    const k = norm(w), rem = m.get(k) ?? 0;
    if (rem > 0) { m.set(k, rem - 1); return { text: w, removed: false }; }
    return { text: w, removed: true };
  });
}

