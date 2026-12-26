import { countWords, splitSentences } from "./soloStudioHelpers";

export interface LexiconAxis { axis: string; terms: string[]; }
export interface CutRoomPassage { id: string; title: string; targetWords: number; text: string; }
export interface RemixValidation { ok: boolean; wordCount: number; minWords: number; violations: string[]; }
export interface RemixConstraint { id: string; title: string; minWords: number; validate: (text: string) => RemixValidation; }


export function dealFourTerms(axis: LexiconAxis, usedTerms: Set<string>): string[] {
  const fresh = axis.terms.filter((t) => !usedTerms.has(t));
  const pool = [...(fresh.length >= 4 ? fresh : axis.terms)];
  for (let i = pool.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [pool[i], pool[j]] = [pool[j], pool[i]];
  }
  return pool.slice(0, 4);
}

const ADVERB_SKIP = new Set("only early family reply supply apply rely fly july holy ugly belly jelly rally ally silly daily lonely lovely friendly elderly likely unlikely chilly ghastly deadly costly orderly kindly lively manly womanly worldly".split(" "));

const uniq = (m: RegExpMatchArray) => [...new Set(m.map((x) => x.toLowerCase()))].slice(0, 4).join(", ");

const mkRule = (id: string, title: string, minWords: number, check: (t: string) => [string[], boolean?]): RemixConstraint => ({
  id, title, minWords,
  validate(t: string) {
    const wordCount = countWords(t), [violations, extra = true] = check(t);
    return { ok: wordCount >= minWords && extra && !violations.length, wordCount, minWords, violations };
  },
});

export const REMIX_CONSTRAINTS: RemixConstraint[] = [
  mkRule("no_letter_e", 'Lipogram — Forbidden Letter "E"', 40, (t) => { const m = t.match(/e/gi); return [m?.length ? [`Found ${m.length} forbidden "e" character(s)`] : []]; }),
  mkRule("present_tense", "Present Tense Only — Zero Past-Tense Auxiliaries", 55, (t) => { const m = t.match(/\b(was|were|had|did|went|came|said|told|knew|thought|felt|saw|heard)\b/gi); return [m?.length ? [`Past-tense word(s): ${uniq(m)}`] : []]; }),
  mkRule("no_adverbs", "Zero -ly Adverbs — Show Action Through Verbs", 60, (t) => { const m = (t.match(/\b[a-z]{4,}ly\b/gi) || []).filter((w) => !ADVERB_SKIP.has(w.toLowerCase())); return [m.length ? [`Remove -ly adverb(s): ${m.slice(0, 3).join(", ")}`] : []]; }),
  mkRule("no_filter_verbs", 'Zero Filter Verbs ("saw / heard / felt / noticed / seemed")', 55, (t) => { const m = t.match(/\b(saw|heard|felt|noticed|seemed|realized|wondered)\b/gi); return [m?.length ? [`Cut filter verb(s): ${uniq(m)}`] : []]; }),
  mkRule("dialogue_only", "Dialogue Only — Every Line Inside Quotes", 45, (t) => { const ls = t.split(/\n+/).map((l) => l.trim()).filter(Boolean), b = ls.filter((l) => !/^["“].*["”]$/.test(l)); return [b.length ? [`${b.length} line(s) outside quotation marks`] : [], ls.length >= 2]; }),
  mkRule("short_punchy_10", "Short Breath — Max 10 Words per Sentence", 50, (t) => { const b = splitSentences(t).filter((s) => countWords(s) > 10); return [b.length ? [`${b.length} sentence(s) exceed 10 words`] : []]; }),
];

