import {
  computeAdverbs,
  computeComplexity,
  computeDialogueBalance,
  computeParagraphDensity,
  computePassiveVoice,
  computePointOfView,
  computePunctuationHabits,
  computeRepeatedPhrases,
  computeSentenceLength,
  computeSentenceOpeners,
  computeSentenceRhythm,
  computeVocabulary,
  computeWordEchoes,
  computeWordFrequency,
} from "./coreMetrics";
import { computeIndexChecks } from "./indexChecks";
import {
  computeDialogueTags,
  computeEditPassDelta,
  computeFilterWords,
  computeWallsOfText,
  computeWatchWords,
  loadWatchWords,
  saveWatchWords,
  WATCH_LIST_STORAGE_KEY,
} from "./serialCraft";
import { tokenizeHtml } from "./tokenize";
import type {
  AnalyzeChapterInput,
  HighlightFilter,
  InsightsBaseline,
  InsightsReport,
  PunctuationKind,
  TextSpan,
} from "./types";

export { loadWatchWords, saveWatchWords, WATCH_LIST_STORAGE_KEY };

const WORDS_PER_MINUTE_READING_SPEED = 230;

export function makeBaseline(report: InsightsReport): InsightsBaseline {
  return {
    words: report.wordCount,
    passiveCount: report.passiveVoice.count,
    adverbCount: report.adverbs.count,
    echoCount: report.wordEchoes.reduce((sum, item) => sum + item.count, 0),
    wallCount: report.serialCraft.wallsOfText.count,
    filterCount: report.serialCraft.filterWords.count,
  };
}

export function analyzeChapter(input: AnalyzeChapterInput): InsightsReport {
  const doc = tokenizeHtml(input.html ?? "");
  const wordCount = doc.words.length;
  const characterCount = doc.plainText.length;
  const sentenceCount = doc.sentences.length;
  const paragraphCount = doc.paragraphs.length;
  const readingTimeMinutes =
    wordCount > 0 ? Math.max(1, Math.round((wordCount / WORDS_PER_MINUTE_READING_SPEED) * 10) / 10) : 0;

  const complexity = computeComplexity(doc);
  const vocabulary = computeVocabulary(doc);
  const sentenceLength = computeSentenceLength(doc);
  const sentenceRhythm = computeSentenceRhythm(doc);
  const paragraphDensity = computeParagraphDensity(doc);
  const sentenceOpeners = computeSentenceOpeners(doc);
  const passiveVoice = computePassiveVoice(doc);
  const adverbs = computeAdverbs(doc);
  const wordFrequency = computeWordFrequency(doc);
  const wordEchoes = computeWordEchoes(doc);
  const repeatedPhrases = computeRepeatedPhrases(doc);
  const dialogueBalance = computeDialogueBalance(doc);
  const pointOfView = computePointOfView(doc);
  const punctuationHabits = computePunctuationHabits(doc);

  const filterWords = computeFilterWords(doc);
  const watchWords = computeWatchWords(doc, input.watchWords ?? []);
  const wallsOfText = computeWallsOfText(doc);
  const dialogueTags = computeDialogueTags(doc);

  const currentSnapshot: InsightsBaseline = {
    words: wordCount,
    passiveCount: passiveVoice.count,
    adverbCount: adverbs.count,
    echoCount: wordEchoes.reduce((sum, item) => sum + item.count, 0),
    wallCount: wallsOfText.count,
    filterCount: filterWords.count,
  };

  const delta = computeEditPassDelta(currentSnapshot, input.baseline);
  const indexChecks = computeIndexChecks(doc, input.entities ?? [], input.linkedEntityIds ?? new Set<number>());

  return {
    wordCount,
    characterCount,
    sentenceCount,
    paragraphCount,
    readingTimeMinutes,
    plainText: doc.plainText,
    complexity,
    vocabulary,
    sentenceLength,
    sentenceRhythm,
    paragraphDensity,
    sentenceOpeners,
    passiveVoice,
    adverbs,
    wordFrequency,
    wordEchoes,
    repeatedPhrases,
    dialogueBalance,
    pointOfView,
    punctuationHabits,
    serialCraft: {
      filterWords,
      watchWords,
      wallsOfText,
      dialogueTags,
      delta,
    },
    indexChecks,
  };
}

function sortSpans(spans: TextSpan[]): TextSpan[] {
  return [...spans].sort((a, b) => a.from - b.from || a.to - b.to);
}

const PUNCTUATION_KEYS = new Set<PunctuationKind>([
  "emDash",
  "semicolon",
  "exclamation",
  "ellipsis",
  "parentheses",
]);

export function getHighlightRanges(
  report: InsightsReport,
  filter: HighlightFilter,
): TextSpan[] {
  if (!filter) return [];
  const valLower = filter.value?.trim().toLowerCase();

  switch (filter.kind) {
    case "passive":
      return sortSpans(report.passiveVoice.spans);

    case "adverb":
      return sortSpans(report.adverbs.spans);

    case "filter_word":
      if (valLower) {
        return sortSpans(
          report.serialCraft.filterWords.spans.filter(
            (s) => s.needle.toLowerCase() === valLower,
          ),
        );
      }
      return sortSpans(report.serialCraft.filterWords.spans);

    case "wall_of_text":
      return sortSpans(report.serialCraft.wallsOfText.spans);

    case "said_bookism":
      if (valLower) {
        return sortSpans(
          report.serialCraft.dialogueTags.spans.filter(
            (s) => s.needle.toLowerCase() === valLower,
          ),
        );
      }
      return sortSpans(report.serialCraft.dialogueTags.spans);

    case "dialogue":
      return sortSpans(report.dialogueBalance.spans);

    case "echo":
      if (valLower) {
        const item = report.wordEchoes.find((e) => e.word.toLowerCase() === valLower);
        return item ? sortSpans(item.spans) : [];
      }
      return sortSpans(report.wordEchoes.flatMap((e) => e.spans));

    case "repeated_phrase":
      if (valLower) {
        const item = report.repeatedPhrases.find(
          (p) => p.phrase.toLowerCase() === valLower,
        );
        return item ? sortSpans(item.spans) : [];
      }
      return sortSpans(report.repeatedPhrases.flatMap((p) => p.spans));

    case "unlinked_entity":
      if (valLower) {
        const item = report.indexChecks.unlinkedMentions.find(
          (u) =>
            String(u.entityId) === valLower || u.name.toLowerCase() === valLower,
        );
        return item ? sortSpans(item.spans) : [];
      }
      return sortSpans(report.indexChecks.unlinkedMentions.flatMap((u) => u.spans));

    case "near_miss_entity":
      if (valLower) {
        const item = report.indexChecks.nearMisses.find(
          (n) =>
            n.found.toLowerCase() === valLower ||
            n.suggestedName.toLowerCase() === valLower,
        );
        return item ? sortSpans(item.spans) : [];
      }
      return sortSpans(report.indexChecks.nearMisses.flatMap((n) => n.spans));

    case "watch_word":
      if (valLower) {
        const item = report.serialCraft.watchWords.items.find(
          (w) => w.word.toLowerCase() === valLower,
        );
        return item ? sortSpans(item.spans) : [];
      }
      return sortSpans(report.serialCraft.watchWords.spans);

    case "opener":
      if (valLower) {
        const item = report.sentenceOpeners.find(
          (o) => o.opener.toLowerCase() === valLower,
        );
        return item ? sortSpans(item.spans) : [];
      }
      return sortSpans(report.sentenceOpeners.flatMap((o) => o.spans));

    case "punctuation":
      if (filter.value && PUNCTUATION_KEYS.has(filter.value as PunctuationKind)) {
        return sortSpans(
          report.punctuationHabits[filter.value as PunctuationKind].spans,
        );
      }
      return sortSpans([
        ...report.punctuationHabits.emDash.spans,
        ...report.punctuationHabits.semicolon.spans,
        ...report.punctuationHabits.exclamation.spans,
        ...report.punctuationHabits.ellipsis.spans,
        ...report.punctuationHabits.parentheses.spans,
      ]);

    default:
      return [];
  }
}
