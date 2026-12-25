import type { TokenizedDocument, WordToken } from "./tokenize";
import type {
  AdverbMetric,
  ComplexityMetric,
  DialogueBalanceMetric,
  ParagraphDensityMetric,
  PassiveVoiceMetric,
  PointOfViewMetric,
  PunctuationHabitsMetric,
  RepeatedPhraseItem,
  SentenceLengthMetric,
  SentenceOpenerItem,
  SentenceRhythmMetric,
  TextSpan,
  VocabularyMetric,
  WordEchoItem,
  WordFrequencyItem,
} from "./types";

export const STOPWORDS = new Set([
  "a", "an", "the", "and", "or", "but", "nor", "so", "yet", "for",
  "in", "on", "at", "to", "from", "by", "of", "with", "about", "into",
  "through", "during", "before", "after", "above", "below", "between",
  "out", "off", "over", "under", "again", "further", "then", "once",
  "here", "there", "when", "where", "why", "how", "all", "any", "both",
  "each", "few", "more", "most", "other", "some", "such", "no", "not",
  "only", "own", "same", "than", "too", "very", "just", "now", "also",
  "i", "me", "my", "myself", "we", "our", "ours", "ourselves",
  "you", "your", "yours", "yourself", "yourselves",
  "he", "him", "his", "himself", "she", "her", "hers", "herself",
  "it", "its", "itself", "they", "them", "their", "theirs", "themselves",
  "what", "which", "who", "whom", "this", "that", "these", "those",
  "am", "is", "are", "was", "were", "be", "been", "being",
  "have", "has", "had", "having", "do", "does", "did", "doing",
  "would", "should", "could", "ought", "will", "shall", "can", "may", "might", "must",
  "as", "if", "while", "because", "until", "unless", "though", "although", "since",
  "up", "down", "back", "still", "even", "much", "many", "like", "well", "way",
  "don't", "didn't", "doesn't", "won't", "wouldn't", "couldn't", "shouldn't",
  "isn't", "aren't", "wasn't", "weren't", "haven't", "hasn't", "hadn't",
  "i'm", "i've", "i'll", "i'd", "you're", "you've", "you'll", "you'd",
  "he's", "he'll", "he'd", "she's", "she'll", "she'd", "it's", "we're",
  "we've", "we'll", "we'd", "they're", "they've", "they'll", "they'd",
  "that's", "there's", "here's", "what's", "who's", "can't", "cannot",
  "said", "one", "two",
]);

const BE_AUXILIARIES = new Set([
  "am", "is", "are", "was", "were", "be", "been", "being",
  "i'm", "you're", "he's", "she's", "it's", "we're", "they're",
  "isn't", "aren't", "wasn't", "weren't",
]);

const PASSIVE_BRIDGE_WORDS = new Set([
  "not", "never", "always", "often", "already", "still", "just", "also",
  "nearly", "almost", "barely", "hardly", "quickly", "slowly", "quietly",
  "suddenly", "easily", "completely", "totally", "entirely", "partly",
  "mostly", "widely", "commonly", "frequently", "rarely", "seldom",
  "immediately", "eventually", "finally", "recently", "formerly", "briefly",
  "carefully", "gently", "firmly", "tightly", "deeply", "heavily", "lightly",
  "being", "been",
]);

const IRREGULAR_PARTICIPLES = new Set([
  "awoken", "beaten", "begun", "bent", "bet", "bitten", "blown", "born", "borne",
  "bought", "bound", "bred", "broken", "brought", "built", "burnt", "burst",
  "cast", "caught", "chosen", "clung", "cost", "crept", "cut", "dealt", "done",
  "drawn", "dreamt", "driven", "drunk", "dug", "eaten", "fallen", "fed", "felt",
  "fled", "flung", "flown", "forbidden", "forgiven", "forgotten", "forsaken",
  "fought", "found", "frozen", "given", "gone", "gotten", "ground", "grown",
  "heard", "held", "hidden", "hit", "hung", "hurt", "kept", "knelt", "known",
  "laid", "lain", "led", "left", "lent", "let", "lit", "lost", "made", "meant",
  "met", "mown", "overcome", "overtaken", "paid", "proven", "put", "read",
  "ridden", "risen", "run", "rung", "said", "sang", "sank", "sat", "sawn",
  "seen", "sent", "set", "sewn", "shaken", "shaven", "shed", "shone", "shook",
  "shot", "shown", "shrunk", "shut", "slain", "slept", "slid", "slung", "slit",
  "smelt", "sold", "sought", "sown", "spent", "spilt", "spun", "spit", "split",
  "spoilt", "spoken", "spread", "sprung", "stolen", "stood", "stung", "stunk",
  "stridden", "stricken", "struck", "strung", "striven", "sung", "sunk",
  "sworn", "swept", "swollen", "swum", "swung", "taken", "taught", "thrown",
  "thrust", "told", "torn", "trodden", "understood", "undone", "upheld",
  "upset", "woken", "won", "worn", "woven", "wept", "withdrawn", "withheld",
  "withstood", "wound", "wrung", "written",
]);

const PREDICATE_ADJECTIVE_EXCLUSIONS = new Set([
  "afraid", "alive", "alone", "amazed", "amused", "annoyed", "ashamed",
  "astonished", "awake", "bored", "closed", "concerned", "confused",
  "convinced", "crowded", "delighted", "depressed", "determined",
  "disappointed", "disgusted", "drunk", "embarrassed", "engaged", "excited",
  "exhausted", "fascinated", "frightened", "frustrated", "glad", "impressed",
  "interested", "intrigued", "irritated", "married", "naked", "nervous",
  "offended", "open", "overwhelmed", "pleased", "prepared", "puzzled",
  "qualified", "ready", "related", "relaxed", "relieved", "satisfied",
  "scared", "shocked", "sick", "sorry", "stressed", "stunned", "supposed",
  "sure", "surprised", "terrified", "thrilled", "tired", "troubled",
  "upset", "used", "wicked", "worried", "wretched",
]);

const NON_ADVERB_LY_WORDS = new Set([
  "alley", "ally", "anomaly", "apply", "assembly", "barley", "beastly",
  "belly", "billy", "bodily", "brotherly", "bubbly", "bully", "burly",
  "butterfly", "chilly", "comely", "comply", "costly", "courtly", "cowardly",
  "crumbly", "curly", "daily", "dally", "deadly", "disorderly", "dolly",
  "dragonfly", "early", "earthly", "elderly", "emily", "family", "fatherly",
  "firefly", "fly", "folly", "fortnightly", "friendly", "galley", "ghastly",
  "ghostly", "girly", "gnarly", "godly", "goodly", "grisly", "grizzly",
  "gully", "heavenly", "hilly", "holly", "holy", "homely", "hourly", "imply",
  "italy", "jelly", "jolly", "july", "kelly", "kindly", "kingly", "knobbly",
  "leisurely", "likely", "lily", "lively", "lonely", "lovely", "lowly",
  "manly", "masterly", "measly", "medley", "melancholy", "miserly", "molly",
  "monopoly", "monthly", "motherly", "motley", "multiply", "neighborly",
  "neighbourly", "nightly", "oily", "only", "orderly", "otherworldly",
  "panoply", "parley", "parsley", "pearly", "pebbly", "polly", "prickly",
  "priestly", "princely", "pulley", "queenly", "rally", "rely", "reply",
  "saintly", "sally", "scholarly", "shapely", "sicily", "sickly", "sightly",
  "silly", "sisterly", "slovenly", "sly", "sparkly", "sprightly", "squiggly",
  "stately", "supply", "surly", "swirly", "tally", "tickly", "timely",
  "trolley", "twirly", "ugly", "unfriendly", "ungodly", "unlikely", "unruly",
  "unsightly", "untimely", "valley", "volley", "weekly", "whirly", "willy",
  "wobbly", "womanly", "woolly", "worldly", "wriggly", "wrinkly", "yearly",
]);

const FIRST_PERSON_PRONOUNS = new Set([
  "i", "me", "my", "mine", "myself", "we", "us", "our", "ours", "ourselves",
  "i'm", "i've", "i'll", "i'd", "we're", "we've", "we'll", "we'd",
]);

const SECOND_PERSON_PRONOUNS = new Set([
  "you", "your", "yours", "yourself", "yourselves",
  "you're", "you've", "you'll", "you'd",
]);

const THIRD_PERSON_PRONOUNS = new Set([
  "he", "him", "his", "himself", "she", "her", "hers", "herself",
  "they", "them", "their", "theirs", "themselves",
  "he's", "he'll", "he'd", "she's", "she'll", "she'd",
  "they're", "they've", "they'll", "they'd",
]);

function round1(value: number): number {
  return Math.round(value * 10) / 10;
}

function round2(value: number): number {
  return Math.round(value * 100) / 100;
}

export function estimateSyllables(word: string): number {
  const cleaned = word.toLowerCase().replace(/[^a-z]/g, "");
  if (!cleaned) return 0;
  if (cleaned.length <= 3) return 1;

  let working = cleaned.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, "");
  working = working.replace(/^y/, "");
  const vowelGroups = working.match(/[aeiouy]{1,2}/g);
  const count = vowelGroups ? vowelGroups.length : 1;
  return Math.max(1, count);
}

export function computeComplexity(doc: TokenizedDocument): ComplexityMetric {
  const totalWords = doc.words.length;
  const totalSentences = Math.max(1, doc.sentences.length);

  if (totalWords === 0) {
    return {
      readingEase: 0,
      gradeLevel: 0,
      label: "Standard",
      avgSyllablesPerWord: 0,
    };
  }

  let totalSyllables = 0;
  for (const w of doc.words) {
    totalSyllables += estimateSyllables(w.text);
  }

  const avgWordsPerSentence = totalWords / totalSentences;
  const avgSyllablesPerWord = totalSyllables / totalWords;

  const rawEase = 206.835 - 1.015 * avgWordsPerSentence - 84.6 * avgSyllablesPerWord;
  const readingEase = round1(Math.max(0, Math.min(100, rawEase)));

  const rawGrade = 0.39 * avgWordsPerSentence + 11.8 * avgSyllablesPerWord - 15.59;
  const gradeLevel = round1(Math.max(0, Math.min(20, rawGrade)));

  let label: ComplexityMetric["label"];
  if (readingEase >= 75) label = "Easy";
  else if (readingEase >= 55) label = "Standard";
  else if (readingEase >= 35) label = "Dense";
  else label = "Academic";

  return {
    readingEase,
    gradeLevel,
    label,
    avgSyllablesPerWord: round2(avgSyllablesPerWord),
  };
}

export function computeVocabulary(doc: TokenizedDocument): VocabularyMetric {
  const totalWords = doc.words.length;
  if (totalWords === 0) {
    return { uniqueWords: 0, totalWords: 0, uniqueRatio: 0, rootTtr: 0 };
  }
  const unique = new Set<string>();
  for (const w of doc.words) {
    unique.add(w.lower);
  }
  const uniqueWords = unique.size;
  return {
    uniqueWords,
    totalWords,
    uniqueRatio: round1((uniqueWords / totalWords) * 100),
    rootTtr: round2(uniqueWords / Math.sqrt(totalWords)),
  };
}

export function computeSentenceLength(doc: TokenizedDocument): SentenceLengthMetric {
  const lengths = doc.sentences.map((s) => s.words.length).filter((n) => n > 0);
  if (lengths.length === 0) {
    return {
      avg: 0,
      min: 0,
      max: 0,
      buckets: { short: 0, medium: 0, long: 0, veryLong: 0 },
    };
  }

  let sum = 0;
  let min = lengths[0];
  let max = lengths[0];
  const buckets = { short: 0, medium: 0, long: 0, veryLong: 0 };

  for (const len of lengths) {
    sum += len;
    if (len < min) min = len;
    if (len > max) max = len;
    if (len <= 8) buckets.short += 1;
    else if (len <= 20) buckets.medium += 1;
    else if (len <= 34) buckets.long += 1;
    else buckets.veryLong += 1;
  }

  return {
    avg: round1(sum / lengths.length),
    min,
    max,
    buckets,
  };
}

export function computeSentenceRhythm(doc: TokenizedDocument): SentenceRhythmMetric {
  const allLengths = doc.sentences.map((s) => s.words.length).filter((n) => n > 0);
  if (allLengths.length === 0) {
    return {
      stdDev: 0,
      varianceScore: 0,
      lengths: [],
      label: "Steady",
    };
  }

  const mean = allLengths.reduce((acc, n) => acc + n, 0) / allLengths.length;
  const variance =
    allLengths.reduce((acc, n) => acc + (n - mean) * (n - mean), 0) / allLengths.length;
  const stdDev = round1(Math.sqrt(variance));

  // Normalize varianceScore into 0..100 (coefficient of variation scaled)
  const cv = mean > 0 ? Math.sqrt(variance) / mean : 0;
  const varianceScore = Math.round(Math.max(0, Math.min(100, cv * 100)));

  let label: SentenceRhythmMetric["label"];
  if (allLengths.length < 3 || stdDev < 3.5) label = "Monotone";
  else if (stdDev < 6.5) label = "Steady";
  else if (stdDev < 11) label = "Varied";
  else label = "Dynamic";

  // Keep up to 40 recent sentence lengths for compact sparkbar rendering
  const lengths = allLengths.length > 40 ? allLengths.slice(-40) : allLengths;

  return {
    stdDev,
    varianceScore,
    lengths,
    label,
  };
}

export function computeParagraphDensity(
  doc: TokenizedDocument,
  denseThreshold = 85,
): ParagraphDensityMetric {
  if (doc.paragraphs.length === 0) {
    return { avgWordsPerParagraph: 0, denseCount: 0, denseThreshold };
  }
  let totalWords = 0;
  let denseCount = 0;
  for (const p of doc.paragraphs) {
    totalWords += p.words.length;
    if (p.words.length > denseThreshold) {
      denseCount += 1;
    }
  }
  return {
    avgWordsPerParagraph: round1(totalWords / doc.paragraphs.length),
    denseCount,
    denseThreshold,
  };
}

export function computeSentenceOpeners(doc: TokenizedDocument): SentenceOpenerItem[] {
  const unigramMap = new Map<string, TextSpan[]>();
  const bigramMap = new Map<string, TextSpan[]>();

  for (const sent of doc.sentences) {
    if (sent.words.length === 0) continue;
    const w0 = sent.words[0];
    const uniKey = w0.lower;
    const uniList = unigramMap.get(uniKey) ?? [];
    uniList.push(doc.makeSpan(w0.from, w0.to, { label: `Opener: ${w0.text}`, tone: "slate" }));
    unigramMap.set(uniKey, uniList);

    if (sent.words.length >= 2) {
      const w1 = sent.words[1];
      const biKey = `${w0.lower} ${w1.lower}`;
      const biList = bigramMap.get(biKey) ?? [];
      biList.push(
        doc.makeSpan(w0.from, w1.to, { label: `Opener: ${w0.text} ${w1.text}`, tone: "slate" }),
      );
      bigramMap.set(biKey, biList);
    }
  }

  const items: SentenceOpenerItem[] = [];

  for (const [opener, spans] of bigramMap.entries()) {
    if (spans.length >= 2) {
      items.push({ opener, count: spans.length, spans });
    }
  }

  for (const [opener, spans] of unigramMap.entries()) {
    if (spans.length >= 2) {
      items.push({ opener, count: spans.length, spans });
    }
  }

  items.sort((a, b) => {
    if (b.count !== a.count) return b.count - a.count;
    // Prefer bigrams when tied
    const aWords = a.opener.includes(" ") ? 2 : 1;
    const bWords = b.opener.includes(" ") ? 2 : 1;
    if (bWords !== aWords) return bWords - aWords;
    return a.opener.localeCompare(b.opener);
  });

  return items.slice(0, 12);
}

function isLikelyPastParticiple(lower: string): boolean {
  if (PREDICATE_ADJECTIVE_EXCLUSIONS.has(lower)) return false;
  if (IRREGULAR_PARTICIPLES.has(lower)) return true;
  if (lower.length >= 5 && lower.endsWith("ed") && !lower.endsWith("eed")) {
    return true;
  }
  return false;
}

export function computePassiveVoice(doc: TokenizedDocument): PassiveVoiceMetric {
  const spans: TextSpan[] = [];
  let passiveSentenceCount = 0;

  for (const sent of doc.sentences) {
    const words = sent.words;
    let foundInSentence = false;
    for (let i = 0; i < words.length - 1; i += 1) {
      const aux = words[i];
      if (!BE_AUXILIARIES.has(aux.lower)) continue;

      // Allow up to 2 optional bridge words (negation/adverbs/been/being) between aux and participle
      let matchIdx = -1;
      for (let lookahead = 1; lookahead <= 3 && i + lookahead < words.length; lookahead += 1) {
        const candidate = words[i + lookahead];
        if (isLikelyPastParticiple(candidate.lower)) {
          matchIdx = i + lookahead;
          break;
        }
        if (PASSIVE_BRIDGE_WORDS.has(candidate.lower) || candidate.lower.endsWith("ly")) {
          continue;
        }
        break;
      }

      if (matchIdx !== -1) {
        const endToken = words[matchIdx];
        spans.push(
          doc.makeSpan(aux.from, endToken.to, {
            label: "Passive voice",
            tone: "amber",
          }),
        );
        foundInSentence = true;
        i = matchIdx; // avoid overlapping matches
      }
    }
    if (foundInSentence) {
      passiveSentenceCount += 1;
    }
  }

  const totalSentences = doc.sentences.length;
  const percentage =
    totalSentences > 0 ? round1((passiveSentenceCount / totalSentences) * 100) : 0;

  return {
    count: spans.length,
    percentage,
    spans,
  };
}

export function isLyAdverb(word: WordToken): boolean {
  const lower = word.lower;
  if (lower.length < 5) return false;
  if (!lower.endsWith("ly")) return false;
  if (!/^[a-z]+$/.test(lower)) return false;
  if (NON_ADVERB_LY_WORDS.has(lower)) return false;
  return true;
}

export function computeAdverbs(doc: TokenizedDocument): AdverbMetric {
  const spans: TextSpan[] = [];
  for (const w of doc.words) {
    if (isLyAdverb(w)) {
      spans.push(doc.makeSpan(w.from, w.to, { label: `Adverb: ${w.text}`, tone: "amber" }));
    }
  }
  const per100Words =
    doc.words.length > 0 ? round1((spans.length / doc.words.length) * 100) : 0;

  return {
    count: spans.length,
    per100Words,
    spans,
  };
}

export function computeWordFrequency(doc: TokenizedDocument): WordFrequencyItem[] {
  const map = new Map<string, TextSpan[]>();
  for (const w of doc.words) {
    if (w.lower.length < 3 || STOPWORDS.has(w.lower) || /^\d+$/.test(w.lower)) {
      continue;
    }
    const list = map.get(w.lower) ?? [];
    list.push(doc.makeSpan(w.from, w.to, { label: w.text, tone: "slate" }));
    map.set(w.lower, list);
  }

  const items: WordFrequencyItem[] = [];
  for (const [word, spans] of map.entries()) {
    items.push({ word, count: spans.length, spans });
  }

  items.sort((a, b) => b.count - a.count || a.word.localeCompare(b.word));
  return items.slice(0, 20);
}

export function computeWordEchoes(
  doc: TokenizedDocument,
  proximityWindow = 25,
): WordEchoItem[] {
  const byWord = new Map<string, WordToken[]>();
  for (const w of doc.words) {
    if (w.lower.length < 3 || STOPWORDS.has(w.lower) || /^\d+$/.test(w.lower)) {
      continue;
    }
    const list = byWord.get(w.lower) ?? [];
    list.push(w);
    byWord.set(w.lower, list);
  }

  const items: WordEchoItem[] = [];

  for (const [word, tokens] of byWord.entries()) {
    if (tokens.length < 2) continue;
    const echoedIndices = new Set<number>();
    let echoPairs = 0;

    for (let i = 1; i < tokens.length; i += 1) {
      const prev = tokens[i - 1];
      const curr = tokens[i];
      if (curr.wordIndex - prev.wordIndex <= proximityWindow) {
        echoedIndices.add(i - 1);
        echoedIndices.add(i);
        echoPairs += 1;
      }
    }

    if (echoPairs > 0) {
      const spans: TextSpan[] = [];
      for (const idx of Array.from(echoedIndices).sort((a, b) => a - b)) {
        const tok = tokens[idx];
        spans.push(doc.makeSpan(tok.from, tok.to, { label: `Echo: ${tok.text}`, tone: "ember" }));
      }
      items.push({
        word,
        count: spans.length,
        spans,
      });
    }
  }

  items.sort((a, b) => b.count - a.count || a.word.localeCompare(b.word));
  return items.slice(0, 20);
}

export function computeRepeatedPhrases(doc: TokenizedDocument): RepeatedPhraseItem[] {
  // Collect recurring 2-to-6 word n-grams within the same paragraph (so phrases don't bridge paragraph breaks)
  const candidates = new Map<
    string,
    { n: number; occurrences: Array<{ from: number; to: number; wordStart: number; wordEnd: number }> }
  >();

  for (const para of doc.paragraphs) {
    const pWords = para.words;
    const len = pWords.length;
    for (let n = 2; n <= 6; n += 1) {
      if (len < n) break;
      for (let i = 0; i <= len - n; i += 1) {
        const slice = pWords.slice(i, i + n);
        // Require at least one content (non-stopword) word of length >= 3
        const hasContent = slice.some((w) => w.lower.length >= 3 && !STOPWORDS.has(w.lower));
        if (!hasContent) continue;

        const key = slice.map((w) => w.lower).join(" ");
        const entry = candidates.get(key) ?? { n, occurrences: [] };
        const startIdx = slice[0].wordIndex;
        const endIdx = slice[slice.length - 1].wordIndex;

        // Enforce non-overlapping occurrences for the same phrase
        const prev = entry.occurrences[entry.occurrences.length - 1];
        if (!prev || startIdx > prev.wordEnd) {
          entry.occurrences.push({
            from: slice[0].from,
            to: slice[slice.length - 1].to,
            wordStart: startIdx,
            wordEnd: endIdx,
          });
        }
        candidates.set(key, entry);
      }
    }
  }

  // Filter to count >= 2
  const repeated = Array.from(candidates.entries())
    .filter(([, entry]) => entry.occurrences.length >= 2)
    .sort((a, b) => {
      if (b[1].n !== a[1].n) return b[1].n - a[1].n;
      return b[1].occurrences.length - a[1].occurrences.length;
    });

  // Drop shorter sub-phrases completely subsumed by a longer repeated phrase with >= count
  const kept: Array<{ phrase: string; n: number; occurrences: Array<{ from: number; to: number }> }> = [];
  for (const [phrase, entry] of repeated) {
    const subsumed = kept.some(
      (longer) =>
        longer.n > entry.n &&
        longer.phrase.includes(phrase) &&
        longer.occurrences.length >= entry.occurrences.length,
    );
    if (!subsumed) {
      kept.push({ phrase, n: entry.n, occurrences: entry.occurrences });
    }
  }

  const items: RepeatedPhraseItem[] = kept.map((entry) => ({
    phrase: entry.phrase,
    count: entry.occurrences.length,
    spans: entry.occurrences.map((occ) =>
      doc.makeSpan(occ.from, occ.to, { label: `Repeated: ${entry.phrase}`, tone: "amber" }),
    ),
  }));

  items.sort((a, b) => b.count - a.count || b.phrase.length - a.phrase.length || a.phrase.localeCompare(b.phrase));
  return items.slice(0, 20);
}

export function computeDialogueBalance(doc: TokenizedDocument): DialogueBalanceMetric {
  const totalWords = doc.words.length;
  let dialogueWords = 0;
  for (const w of doc.words) {
    if (w.inDialogue) dialogueWords += 1;
  }
  const narrationWords = Math.max(0, totalWords - dialogueWords);
  const dialoguePercent = totalWords > 0 ? round1((dialogueWords / totalWords) * 100) : 0;
  const narrationPercent = totalWords > 0 ? round1(100 - dialoguePercent) : 0;

  const spans = doc.dialogueSegments.map((seg) =>
    doc.makeSpan(seg.from, seg.to, { label: "Dialogue", tone: "sage" }),
  );

  return {
    dialogueWords,
    narrationWords,
    dialoguePercent,
    narrationPercent,
    spans,
  };
}

export function computePointOfView(doc: TokenizedDocument): PointOfViewMetric {
  let first = 0;
  let second = 0;
  let third = 0;

  for (const sent of doc.sentences) {
    // Prefer narration words so quoted dialogue doesn't skew narrative POV
    const narrationWords = sent.words.filter((w) => !w.inDialogue);
    const pool = narrationWords.length > 0 ? narrationWords : sent.words;

    let s1 = 0;
    let s2 = 0;
    let s3 = 0;
    for (const w of pool) {
      if (FIRST_PERSON_PRONOUNS.has(w.lower)) s1 += 1;
      else if (SECOND_PERSON_PRONOUNS.has(w.lower)) s2 += 1;
      else if (THIRD_PERSON_PRONOUNS.has(w.lower)) s3 += 1;
    }

    if (s1 === 0 && s2 === 0 && s3 === 0) continue;
    if (s1 >= s2 && s1 >= s3) first += 1;
    else if (s2 >= s1 && s2 >= s3) second += 1;
    else third += 1;
  }

  const total = first + second + third;
  if (total === 0) {
    return {
      firstPercent: 0,
      secondPercent: 0,
      thirdPercent: 0,
      dominant: "None",
      counts: { first: 0, second: 0, third: 0 },
    };
  }

  const firstPercent = round1((first / total) * 100);
  const secondPercent = round1((second / total) * 100);
  const thirdPercent = round1(Math.max(0, 100 - firstPercent - secondPercent));

  let dominant: PointOfViewMetric["dominant"] = "Mixed";
  if (firstPercent >= 60) dominant = "1st";
  else if (secondPercent >= 60) dominant = "2nd";
  else if (thirdPercent >= 60) dominant = "3rd";

  return {
    firstPercent,
    secondPercent,
    thirdPercent,
    dominant,
    counts: { first, second, third },
  };
}

export function computePunctuationHabits(doc: TokenizedDocument): PunctuationHabitsMetric {
  const emDashSpans: TextSpan[] = [];
  const semicolonSpans: TextSpan[] = [];
  const exclamationSpans: TextSpan[] = [];
  const ellipsisSpans: TextSpan[] = [];
  const parenthesesSpans: TextSpan[] = [];

  const text = doc.plainText;

  const collect = (regex: RegExp, target: TextSpan[], label: string) => {
    regex.lastIndex = 0;
    let m: RegExpExecArray | null;
    while ((m = regex.exec(text)) !== null) {
      target.push(doc.makeSpan(m.index, m.index + m[0].length, { label, tone: "slate" }));
    }
  };

  collect(/\u2014|--/g, emDashSpans, "Em-dash");
  collect(/;/g, semicolonSpans, "Semicolon");
  collect(/!+/g, exclamationSpans, "Exclamation");
  collect(/\u2026|\.{3,}/g, ellipsisSpans, "Ellipsis");
  collect(/\([^)\n]+\)/g, parenthesesSpans, "Parenthetical");

  return {
    emDash: { count: emDashSpans.length, spans: emDashSpans },
    semicolon: { count: semicolonSpans.length, spans: semicolonSpans },
    exclamation: { count: exclamationSpans.length, spans: exclamationSpans },
    ellipsis: { count: ellipsisSpans.length, spans: ellipsisSpans },
    parentheses: { count: parenthesesSpans.length, spans: parenthesesSpans },
    totalCount:
      emDashSpans.length +
      semicolonSpans.length +
      exclamationSpans.length +
      ellipsisSpans.length +
      parenthesesSpans.length,
  };
}
