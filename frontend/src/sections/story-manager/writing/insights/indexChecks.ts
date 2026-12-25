import { STOPWORDS } from "./coreMetrics";
import type { TokenizedDocument } from "./tokenize";
import type {
  EntityMentionCountItem,
  IndexChecksResult,
  InsightsEntity,
  NearMissEntityItem,
  TextSpan,
  UnlinkedMentionItem,
} from "./types";

const COMMON_CAPITALIZED_WORDS = new Set([
  "about", "above", "across", "after", "again", "against", "almost", "alone",
  "along", "already", "also", "although", "always", "among", "another", "anyone",
  "anything", "april", "around", "august", "back", "because", "been", "before",
  "behind", "below", "beneath", "beside", "between", "beyond", "both", "chapter",
  "come", "could", "dark", "december", "despite", "down", "during", "each",
  "early", "east", "either", "else", "enough", "even", "evening", "ever",
  "every", "everyone", "everything", "except", "february", "first", "five",
  "four", "friday", "from", "good", "great", "have", "here", "herself",
  "himself", "however", "inside", "instead", "into", "january", "july", "june",
  "just", "keep", "know", "last", "later", "least", "left", "less", "like",
  "little", "long", "look", "made", "make", "many", "march", "maybe", "meanwhile",
  "might", "monday", "more", "morning", "most", "much", "must", "myself", "near",
  "nearly", "neither", "never", "next", "night", "nine", "nobody", "none",
  "north", "nothing", "november", "october", "often", "once", "only", "onto",
  "other", "others", "ourselves", "outside", "over", "part", "perhaps", "place",
  "please", "quite", "rather", "really", "right", "said", "same", "saturday",
  "second", "seem", "september", "seven", "several", "shall", "should", "since",
  "slowly", "small", "some", "somebody", "someone", "something", "sometimes",
  "soon", "south", "still", "such", "suddenly", "sunday", "sure", "take",
  "than", "thank", "that", "their", "them", "themselves", "then", "there",
  "these", "they", "thing", "think", "third", "this", "those", "though",
  "three", "through", "thursday", "time", "today", "together", "tomorrow",
  "tonight", "toward", "towards", "true", "tuesday", "turn", "under", "until",
  "upon", "very", "wait", "want", "water", "wednesday", "well", "were", "west",
  "what", "whatever", "when", "whenever", "where", "wherever", "whether",
  "which", "while", "whose", "will", "with", "within", "without", "word",
  "work", "world", "would", "year", "yesterday", "your", "yourself",
]);

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

export function levenshteinDistance(a: string, b: string): number {
  if (a === b) return 0;
  const m = a.length;
  const n = b.length;
  if (m === 0) return n;
  if (n === 0) return m;

  // Quick lower bound on length difference
  if (Math.abs(m - n) > 2) return Math.abs(m - n);

  const prev = new Array<number>(n + 1);
  const curr = new Array<number>(n + 1);
  for (let j = 0; j <= n; j += 1) {
    prev[j] = j;
  }

  for (let i = 1; i <= m; i += 1) {
    curr[0] = i;
    const ca = a.charCodeAt(i - 1);
    for (let j = 1; j <= n; j += 1) {
      const cost = ca === b.charCodeAt(j - 1) ? 0 : 1;
      curr[j] = Math.min(
        prev[j] + 1,
        curr[j - 1] + 1,
        prev[j - 1] + cost,
      );
    }
    for (let j = 0; j <= n; j += 1) {
      prev[j] = curr[j];
    }
  }

  return prev[n];
}

function findEntitySpans(doc: TokenizedDocument, entityName: string, label: string): TextSpan[] {
  const trimmed = entityName.trim();
  if (trimmed.length < 2 || !doc.plainText) return [];

  const escaped = escapeRegExp(trimmed).replace(/\s+/g, "\\s+");
  // Match whole word/phrase, optionally allowing possessive "'s" / "’s" without failing boundary
  const regex = new RegExp(`(?<![\\p{L}\\p{N}])${escaped}(?=(?:['\\u2019]s)?(?![\\p{L}\\p{N}]))`, "giu");
  const spans: TextSpan[] = [];
  let match: RegExpExecArray | null;

  while ((match = regex.exec(doc.plainText)) !== null) {
    if (match[0].length === 0) {
      regex.lastIndex += 1;
      continue;
    }
    spans.push(
      doc.makeSpan(match.index, match.index + match[0].length, {
        label,
        tone: "sage",
      }),
    );
  }

  return spans;
}

export function computeIndexChecks(
  doc: TokenizedDocument,
  entities: InsightsEntity[],
  linkedEntityIds: Set<number>,
): IndexChecksResult {
  if (!entities.length || !doc.plainText) {
    return {
      unlinkedMentions: [],
      nearMisses: [],
      mentionCounts: [],
    };
  }

  const unlinkedMentions: UnlinkedMentionItem[] = [];
  const mentionCounts: EntityMentionCountItem[] = [];

  // Build exact-match vocabulary of all entity names and their constituent words
  const exactEntityTokens = new Set<string>();
  const targetTokens: Array<{
    tokenLower: string;
    entity: InsightsEntity;
  }> = [];

  for (const entity of entities) {
    const trimmed = entity.name.trim();
    if (trimmed.length < 2) continue;

    const linked = linkedEntityIds.has(entity.id);
    const spans = findEntitySpans(doc, trimmed, `Unlinked: ${trimmed}`);

    if (spans.length > 0) {
      mentionCounts.push({
        entityId: entity.id,
        name: trimmed,
        entityType: entity.entity_type,
        count: spans.length,
        linked,
      });

      if (!linked) {
        unlinkedMentions.push({
          entityId: entity.id,
          name: trimmed,
          entityType: entity.entity_type,
          count: spans.length,
          spans,
        });
      }
    }

    exactEntityTokens.add(trimmed.toLowerCase());
    const parts = trimmed.split(/\s+/);
    for (const part of parts) {
      const cleanPart = part.replace(/^[^A-Za-z]+|[^A-Za-z]+$/g, "");
      if (cleanPart.length >= 2) {
        exactEntityTokens.add(cleanPart.toLowerCase());
      }
      if (cleanPart.length >= 4) {
        targetTokens.push({
          tokenLower: cleanPart.toLowerCase(),
          entity,
        });
      }
    }
  }

  // Near-miss spelling detection for capitalized words in prose (length >= 4)
  const nearMissMap = new Map<
    string,
    {
      found: string;
      suggestedEntityId: number;
      suggestedName: string;
      entityType: string;
      distance: number;
      spans: TextSpan[];
    }
  >();

  for (const w of doc.words) {
    // Strip possessive suffix if present for comparison
    const baseText = w.text.replace(/['\u2019]s$/i, "");
    if (baseText.length < 4) continue;
    // Must start with an uppercase letter and be alphabetic
    if (!/^[A-Z][a-z]+$/.test(baseText)) continue;

    const lower = baseText.toLowerCase();
    if (exactEntityTokens.has(lower)) continue;
    if (STOPWORDS.has(lower) || COMMON_CAPITALIZED_WORDS.has(lower)) continue;

    let bestDist = Infinity;
    let bestEntity: InsightsEntity | null = null;

    for (const target of targetTokens) {
      const maxAllowed = Math.min(lower.length, target.tokenLower.length) <= 4 ? 1 : 2;
      if (Math.abs(lower.length - target.tokenLower.length) > maxAllowed) continue;

      const dist = levenshteinDistance(lower, target.tokenLower);
      if (dist >= 1 && dist <= maxAllowed && dist < bestDist) {
        bestDist = dist;
        bestEntity = target.entity;
      }
    }

    if (bestEntity && bestDist <= 2) {
      const key = `${lower}:${bestEntity.id}`;
      const existing = nearMissMap.get(key);
      const span = doc.makeSpan(w.from, w.from + baseText.length, {
        label: `Near miss: ${bestEntity.name}`,
        tone: "ember",
      });
      if (existing) {
        existing.spans.push(span);
      } else {
        nearMissMap.set(key, {
          found: baseText,
          suggestedEntityId: bestEntity.id,
          suggestedName: bestEntity.name.trim(),
          entityType: bestEntity.entity_type,
          distance: bestDist,
          spans: [span],
        });
      }
    }
  }

  const nearMisses: NearMissEntityItem[] = Array.from(nearMissMap.values()).sort(
    (a, b) => a.distance - b.distance || b.spans.length - a.spans.length || a.found.localeCompare(b.found),
  );

  unlinkedMentions.sort((a, b) => b.count - a.count || a.name.localeCompare(b.name));
  mentionCounts.sort((a, b) => b.count - a.count || a.name.localeCompare(b.name));

  return {
    unlinkedMentions,
    nearMisses,
    mentionCounts,
  };
}
