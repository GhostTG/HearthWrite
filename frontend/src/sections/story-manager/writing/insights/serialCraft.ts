import type { TokenizedDocument } from "./tokenize";
import type {
  DialogueTagsMetric,
  EditPassDelta,
  FilterWordsMetric,
  InsightsBaseline,
  TextSpan,
  WallsOfTextMetric,
  WatchWordItem,
  WatchWordsMetric,
} from "./types";

export const WATCH_LIST_STORAGE_KEY = "hw-sm-insights-watchlist";

export const WALL_OF_TEXT_WORD_THRESHOLD = 110;

export const FILTER_WORDS = new Set([
  "saw",
  "felt",
  "heard",
  "noticed",
  "realized",
  "realised",
  "wondered",
  "seemed",
  "appeared",
  "knew",
  "thought",
  "decided",
  "watched",
  "looked",
  "smelled",
  "smelt",
  "tasted",
]);

const NEUTRAL_DIALOGUE_TAGS = new Set([
  "said",
  "asked",
  "replied",
  "answered",
  "told",
]);

const SAID_BOOKISMS = new Set([
  "admitted",
  "announced",
  "barked",
  "begged",
  "bellowed",
  "blurted",
  "boasted",
  "boomed",
  "bragged",
  "breathed",
  "cackled",
  "chanted",
  "cheered",
  "chimed",
  "chortled",
  "chuckled",
  "commented",
  "confessed",
  "cooed",
  "countered",
  "cried",
  "croaked",
  "declared",
  "demanded",
  "drawled",
  "droned",
  "echoed",
  "exclaimed",
  "fumed",
  "gasped",
  "giggled",
  "groaned",
  "growled",
  "grumbled",
  "hissed",
  "hollered",
  "implored",
  "insisted",
  "interjected",
  "interrupted",
  "intoned",
  "jeered",
  "laughed",
  "marveled",
  "marvelled",
  "moaned",
  "mocked",
  "mumbled",
  "murmured",
  "mused",
  "muttered",
  "noted",
  "objected",
  "observed",
  "panted",
  "pleaded",
  "pondered",
  "proclaimed",
  "protested",
  "purred",
  "quipped",
  "raged",
  "rasped",
  "remarked",
  "retorted",
  "roared",
  "scoffed",
  "screamed",
  "shouted",
  "shrieked",
  "sighed",
  "snapped",
  "snarled",
  "sneered",
  "sobbed",
  "spat",
  "squeaked",
  "squealed",
  "stammered",
  "stuttered",
  "taunted",
  "threatened",
  "thundered",
  "urged",
  "wailed",
  "warned",
  "wheezed",
  "whimpered",
  "whined",
  "whispered",
  "whooped",
  "yelled",
  "yelped",
]);

function normalizeWatchWords(words: string[]): string[] {
  const seen = new Set<string>();
  const cleaned: string[] = [];
  for (const raw of words) {
    const trimmed = raw.trim().replace(/\s+/g, " ");
    if (!trimmed) continue;
    const key = trimmed.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    cleaned.push(trimmed);
  }
  return cleaned;
}

export function loadWatchWords(): string[] {
  try {
    if (typeof window === "undefined" || !window.localStorage) return [];
    const raw = window.localStorage.getItem(WATCH_LIST_STORAGE_KEY);
    if (!raw) return [];
    const parsed: unknown = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return normalizeWatchWords(parsed.filter((item): item is string => typeof item === "string"));
  } catch {
    return [];
  }
}

export function saveWatchWords(words: string[]): string[] {
  const normalized = normalizeWatchWords(words);
  try {
    if (typeof window !== "undefined" && window.localStorage) {
      window.localStorage.setItem(WATCH_LIST_STORAGE_KEY, JSON.stringify(normalized));
    }
  } catch {
    // Ignore storage quota / privacy mode errors
  }
  return normalized;
}

export function computeFilterWords(doc: TokenizedDocument): FilterWordsMetric {
  const spans: TextSpan[] = [];
  const counts = new Map<string, number>();

  for (const w of doc.words) {
    if (FILTER_WORDS.has(w.lower)) {
      spans.push(doc.makeSpan(w.from, w.to, { label: `Filter: ${w.text}`, tone: "amber" }));
      counts.set(w.lower, (counts.get(w.lower) ?? 0) + 1);
    }
  }

  const byWord = Array.from(counts.entries())
    .map(([word, count]) => ({ word, count }))
    .sort((a, b) => b.count - a.count || a.word.localeCompare(b.word));

  return {
    count: spans.length,
    byWord,
    spans,
  };
}

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

export function computeWatchWords(
  doc: TokenizedDocument,
  watchWords: string[] = [],
): WatchWordsMetric {
  const normalized = normalizeWatchWords(watchWords);
  if (normalized.length === 0 || !doc.plainText) {
    return { count: 0, items: [], spans: [] };
  }

  const items: WatchWordItem[] = [];
  const allSpans: TextSpan[] = [];

  for (const entry of normalized) {
    const escaped = escapeRegExp(entry).replace(/\s+/g, "\\s+");
    const regex = new RegExp(`(?<![\\p{L}\\p{N}])${escaped}(?![\\p{L}\\p{N}])`, "giu");
    const spans: TextSpan[] = [];
    let match: RegExpExecArray | null;
    while ((match = regex.exec(doc.plainText)) !== null) {
      if (match[0].length === 0) {
        regex.lastIndex += 1;
        continue;
      }
      const span = doc.makeSpan(match.index, match.index + match[0].length, {
        label: `Watch: ${entry}`,
        tone: "ember",
      });
      spans.push(span);
      allSpans.push(span);
    }

    items.push({
      word: entry,
      count: spans.length,
      spans,
    });
  }

  items.sort((a, b) => b.count - a.count || a.word.localeCompare(b.word));
  allSpans.sort((a, b) => a.from - b.from);

  return {
    count: allSpans.length,
    items,
    spans: allSpans,
  };
}

export function computeWallsOfText(
  doc: TokenizedDocument,
  thresholdWords = WALL_OF_TEXT_WORD_THRESHOLD,
): WallsOfTextMetric {
  const spans: TextSpan[] = [];

  for (const para of doc.paragraphs) {
    if (para.words.length > thresholdWords) {
      spans.push(
        doc.makeSpan(para.from, para.to, {
          label: `Wall of text (${para.words.length}w)`,
          tone: "ember",
        }),
      );
    }
  }

  return {
    count: spans.length,
    thresholdWords,
    spans,
  };
}

export function computeDialogueTags(doc: TokenizedDocument): DialogueTagsMetric {
  let neutralCount = 0;
  let saidBookismCount = 0;
  let actionBeatCount = 0;
  const tagCounts = new Map<string, number>();
  const spans: TextSpan[] = [];
  const seenSpanKeys = new Set<string>();

  for (const seg of doc.dialogueSegments) {
    const para = doc.paragraphs[seg.paragraphIndex];
    if (!para) continue;

    // Inspect non-dialogue words immediately after (first 6 words) or immediately before (last 5 words) the quote in the same paragraph
    const afterWords = para.words
      .filter((w) => !w.inDialogue && w.from >= seg.to)
      .slice(0, 6);
    const beforeWords = para.words
      .filter((w) => !w.inDialogue && w.to <= seg.from)
      .slice(-5);

    const surrounding = [...afterWords, ...beforeWords];
    if (surrounding.length === 0) continue;

    let foundBookism = false;
    let foundNeutral = false;

    for (const w of surrounding) {
      if (SAID_BOOKISMS.has(w.lower)) {
        const key = `${w.from}:${w.to}`;
        if (!seenSpanKeys.has(key)) {
          seenSpanKeys.add(key);
          saidBookismCount += 1;
          tagCounts.set(w.lower, (tagCounts.get(w.lower) ?? 0) + 1);
          spans.push(
            doc.makeSpan(w.from, w.to, {
              label: `Said-bookism: ${w.text}`,
              tone: "ember",
            }),
          );
        }
        foundBookism = true;
        break;
      }
    }

    if (!foundBookism) {
      for (const w of surrounding) {
        if (NEUTRAL_DIALOGUE_TAGS.has(w.lower)) {
          const key = `${w.from}:${w.to}`;
          if (!seenSpanKeys.has(key)) {
            seenSpanKeys.add(key);
            neutralCount += 1;
          }
          foundNeutral = true;
          break;
        }
      }
    }

    if (!foundBookism && !foundNeutral && surrounding.length >= 2) {
      actionBeatCount += 1;
    }
  }

  const totalTags = neutralCount + saidBookismCount;
  const saidBookismRatio =
    totalTags > 0 ? Math.round((saidBookismCount / totalTags) * 1000) / 10 : 0;

  const byTag = Array.from(tagCounts.entries())
    .map(([tag, count]) => ({ tag, count }))
    .sort((a, b) => b.count - a.count || a.tag.localeCompare(b.tag));

  spans.sort((a, b) => a.from - b.from);

  return {
    neutralCount,
    saidBookismCount,
    actionBeatCount,
    saidBookismRatio,
    byTag,
    spans,
  };
}

export function computeEditPassDelta(
  current: InsightsBaseline,
  baseline: InsightsBaseline | null | undefined,
): EditPassDelta | null {
  if (!baseline) return null;
  return {
    words: current.words - baseline.words,
    passiveCount: current.passiveCount - baseline.passiveCount,
    adverbCount: current.adverbCount - baseline.adverbCount,
    echoCount: current.echoCount - baseline.echoCount,
    wallCount: current.wallCount - baseline.wallCount,
    filterCount: current.filterCount - baseline.filterCount,
  };
}
