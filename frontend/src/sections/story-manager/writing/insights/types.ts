export type HighlightKind =
  | "passive"
  | "adverb"
  | "filter_word"
  | "wall_of_text"
  | "said_bookism"
  | "dialogue"
  | "echo"
  | "repeated_phrase"
  | "unlinked_entity"
  | "near_miss_entity"
  | "watch_word"
  | "opener"
  | "punctuation";

export type HighlightTone = "ember" | "amber" | "sage" | "slate";

export type HighlightFilter = {
  kind: HighlightKind;
  value?: string;
} | null;

export interface TextSpan {
  /** Character start offset in the extracted plain text (paragraphs joined by "\n") */
  from: number;
  /** Character end offset (exclusive) in the extracted plain text */
  to: number;
  /** Exact substring at [from, to) for resilient ProseMirror doc mapping */
  needle: string;
  /** 0-based paragraph index in the extracted plain text */
  paragraphIndex: number;
  /** Start offset relative to the start of its paragraph */
  paragraphOffset: number;
  label?: string;
  tone?: HighlightTone;
}

export interface InsightsBaseline {
  words: number;
  passiveCount: number;
  adverbCount: number;
  echoCount: number;
  wallCount: number;
  filterCount: number;
}

export interface EditPassDelta {
  words: number;
  passiveCount: number;
  adverbCount: number;
  echoCount: number;
  wallCount: number;
  filterCount: number;
}

export interface InsightsEntity {
  id: number;
  name: string;
  entity_type: string;
}

export interface AnalyzeChapterInput {
  html: string;
  entities: InsightsEntity[];
  linkedEntityIds: Set<number>;
  watchWords?: string[];
  baseline?: InsightsBaseline | null;
}

export interface PunctuationHabitEntry {
  count: number;
  spans: TextSpan[];
}

export type PunctuationKind =
  | "emDash"
  | "semicolon"
  | "exclamation"
  | "ellipsis"
  | "parentheses";

export interface ComplexityMetric {
  readingEase: number;
  gradeLevel: number;
  label: "Easy" | "Standard" | "Dense" | "Academic";
  avgSyllablesPerWord: number;
}

export interface VocabularyMetric {
  uniqueWords: number;
  totalWords: number;
  uniqueRatio: number;
  rootTtr: number;
}

export interface SentenceLengthMetric {
  avg: number;
  min: number;
  max: number;
  buckets: {
    short: number;
    medium: number;
    long: number;
    veryLong: number;
  };
}

export interface SentenceRhythmMetric {
  stdDev: number;
  varianceScore: number;
  lengths: number[];
  label: "Monotone" | "Steady" | "Varied" | "Dynamic";
}

export interface ParagraphDensityMetric {
  avgWordsPerParagraph: number;
  denseCount: number;
  denseThreshold: number;
}

export interface SentenceOpenerItem {
  opener: string;
  count: number;
  spans: TextSpan[];
}

export interface PassiveVoiceMetric {
  count: number;
  percentage: number;
  spans: TextSpan[];
}

export interface AdverbMetric {
  count: number;
  per100Words: number;
  spans: TextSpan[];
}

export interface WordFrequencyItem {
  word: string;
  count: number;
  spans: TextSpan[];
}

export interface WordEchoItem {
  word: string;
  count: number;
  spans: TextSpan[];
}

export interface RepeatedPhraseItem {
  phrase: string;
  count: number;
  spans: TextSpan[];
}

export interface DialogueBalanceMetric {
  dialogueWords: number;
  narrationWords: number;
  dialoguePercent: number;
  narrationPercent: number;
  spans: TextSpan[];
}

export interface PointOfViewMetric {
  firstPercent: number;
  secondPercent: number;
  thirdPercent: number;
  dominant: "1st" | "2nd" | "3rd" | "Mixed" | "None";
  counts: {
    first: number;
    second: number;
    third: number;
  };
}

export interface PunctuationHabitsMetric {
  emDash: PunctuationHabitEntry;
  semicolon: PunctuationHabitEntry;
  exclamation: PunctuationHabitEntry;
  ellipsis: PunctuationHabitEntry;
  parentheses: PunctuationHabitEntry;
  totalCount: number;
}

export interface FilterWordsMetric {
  count: number;
  byWord: Array<{ word: string; count: number }>;
  spans: TextSpan[];
}

export interface WatchWordItem {
  word: string;
  count: number;
  spans: TextSpan[];
}

export interface WatchWordsMetric {
  count: number;
  items: WatchWordItem[];
  spans: TextSpan[];
}

export interface WallsOfTextMetric {
  count: number;
  thresholdWords: number;
  spans: TextSpan[];
}

export interface DialogueTagsMetric {
  neutralCount: number;
  saidBookismCount: number;
  actionBeatCount: number;
  saidBookismRatio: number;
  byTag: Array<{ tag: string; count: number }>;
  spans: TextSpan[];
}

export interface SerialCraftMetrics {
  filterWords: FilterWordsMetric;
  watchWords: WatchWordsMetric;
  wallsOfText: WallsOfTextMetric;
  dialogueTags: DialogueTagsMetric;
  delta: EditPassDelta | null;
}

export interface UnlinkedMentionItem {
  entityId: number;
  name: string;
  entityType: string;
  count: number;
  spans: TextSpan[];
}

export interface NearMissEntityItem {
  found: string;
  suggestedEntityId: number;
  suggestedName: string;
  entityType: string;
  distance: number;
  spans: TextSpan[];
}

export interface EntityMentionCountItem {
  entityId: number;
  name: string;
  entityType: string;
  count: number;
  linked: boolean;
}

export interface IndexChecksResult {
  unlinkedMentions: UnlinkedMentionItem[];
  nearMisses: NearMissEntityItem[];
  mentionCounts: EntityMentionCountItem[];
}

export interface InsightsReport {
  wordCount: number;
  characterCount: number;
  sentenceCount: number;
  paragraphCount: number;
  readingTimeMinutes: number;
  plainText: string;
  complexity: ComplexityMetric;
  vocabulary: VocabularyMetric;
  sentenceLength: SentenceLengthMetric;
  sentenceRhythm: SentenceRhythmMetric;
  paragraphDensity: ParagraphDensityMetric;
  sentenceOpeners: SentenceOpenerItem[];
  passiveVoice: PassiveVoiceMetric;
  adverbs: AdverbMetric;
  wordFrequency: WordFrequencyItem[];
  wordEchoes: WordEchoItem[];
  repeatedPhrases: RepeatedPhraseItem[];
  dialogueBalance: DialogueBalanceMetric;
  pointOfView: PointOfViewMetric;
  punctuationHabits: PunctuationHabitsMetric;
  serialCraft: SerialCraftMetrics;
  indexChecks: IndexChecksResult;
}
