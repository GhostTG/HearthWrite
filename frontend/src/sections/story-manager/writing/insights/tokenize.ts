import type { HighlightTone, TextSpan } from "./types";

export interface WordToken {
  text: string;
  lower: string;
  from: number;
  to: number;
  paragraphIndex: number;
  paragraphOffset: number;
  sentenceIndex: number;
  wordIndex: number;
  inDialogue: boolean;
}

export interface SentenceToken {
  text: string;
  from: number;
  to: number;
  paragraphIndex: number;
  paragraphOffset: number;
  sentenceIndex: number;
  words: WordToken[];
}

export interface ParagraphToken {
  index: number;
  text: string;
  from: number;
  to: number;
  words: WordToken[];
  sentences: SentenceToken[];
}

export interface DialogueSegment {
  text: string;
  innerText: string;
  from: number;
  to: number;
  paragraphIndex: number;
  paragraphOffset: number;
  wordCount: number;
  openQuote: string;
  closeQuote: string;
}

export interface TokenizedDocument {
  plainText: string;
  paragraphs: ParagraphToken[];
  sentences: SentenceToken[];
  words: WordToken[];
  dialogueSegments: DialogueSegment[];
  makeSpan: (
    from: number,
    to: number,
    options?: { label?: string; tone?: HighlightTone },
  ) => TextSpan;
}

const NAMED_ENTITIES: Record<string, string> = {
  nbsp: " ",
  amp: "&",
  lt: "<",
  gt: ">",
  quot: '"',
  apos: "'",
  mdash: "\u2014",
  ndash: "\u2013",
  hellip: "\u2026",
  ldquo: "\u201C",
  rdquo: "\u201D",
  lsquo: "\u2018",
  rsquo: "\u2019",
  copy: "\u00A9",
  reg: "\u00AE",
  trade: "\u2122",
};

const ABBREVIATIONS = new Set([
  "mr",
  "mrs",
  "ms",
  "dr",
  "prof",
  "sr",
  "jr",
  "st",
  "vs",
  "etc",
  "eg",
  "ie",
  "capt",
  "lt",
  "gen",
  "sgt",
  "col",
  "rev",
  "hon",
  "vol",
  "no",
  "fig",
  "mt",
]);

const WORD_REGEX = /[\p{L}\p{N}]+(?:['\u2019-][\p{L}\p{N}]+)*/gu;

export function decodeHtmlEntities(input: string): string {
  return input.replace(/&(#x[0-9a-fA-F]+|#\d+|[a-zA-Z]+);/g, (match, entity: string) => {
    if (entity.startsWith("#x") || entity.startsWith("#X")) {
      const code = Number.parseInt(entity.slice(2), 16);
      return Number.isFinite(code) ? String.fromCodePoint(code) : match;
    }
    if (entity.startsWith("#")) {
      const code = Number.parseInt(entity.slice(1), 10);
      return Number.isFinite(code) ? String.fromCodePoint(code) : match;
    }
    const lower = entity.toLowerCase();
    return Object.prototype.hasOwnProperty.call(NAMED_ENTITIES, lower)
      ? NAMED_ENTITIES[lower]
      : match;
  });
}

/**
 * Convert Tiptap / ProseMirror HTML into normalized paragraphs and plain text
 * where paragraphs are joined by "\n".
 */
export function extractParagraphsFromHtml(html: string): string[] {
  if (!html || !html.trim()) return [];

  // Strip script/style blocks completely
  let cleaned = html
    .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, "")
    .replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, "");

  // Normalize line endings
  cleaned = cleaned.replace(/\r\n?/g, "\n");

  // Turn block boundaries into paragraph markers
  cleaned = cleaned
    .replace(/<br\s*\/?>/gi, " ")
    .replace(/<\/(?:p|div|h[1-6]|li|blockquote|pre|section|article|header|footer|tr)>/gi, "\n")
    .replace(/<(?:p|div|h[1-6]|li|blockquote|pre|hr|section|article|header|footer|tr)\b[^>]*>/gi, "\n");

  // Strip all remaining inline tags without inserting artificial spaces
  cleaned = cleaned.replace(/<[^>]+>/g, "");

  // Decode entities
  cleaned = decodeHtmlEntities(cleaned);

  // Split by paragraph breaks or raw newlines (in case plain text was passed)
  const rawParts = cleaned.split(/\n+/);
  const paragraphs: string[] = [];

  for (const part of rawParts) {
    // Collapse internal runs of whitespace to single spaces and trim
    const normalized = part.replace(/[\t\f\v ]+/g, " ").trim();
    if (normalized.length > 0) {
      paragraphs.push(normalized);
    }
  }

  return paragraphs;
}

function isAbbreviationBefore(text: string, dotIndex: number): boolean {
  let start = dotIndex - 1;
  while (start >= 0 && /[A-Za-z.]/.test(text[start])) {
    start -= 1;
  }
  const token = text.slice(start + 1, dotIndex).replace(/\./g, "").toLowerCase();
  if (!token) return false;
  if (token.length === 1 && /[a-z]/.test(token)) {
    // Single-letter initial like "J. K. Rowling"
    return true;
  }
  return ABBREVIATIONS.has(token);
}

function splitParagraphSentences(
  paragraphText: string,
  paragraphFrom: number,
  paragraphIndex: number,
  startSentenceIndex: number,
): Array<{
  text: string;
  from: number;
  to: number;
  paragraphIndex: number;
  paragraphOffset: number;
  sentenceIndex: number;
}> {
  const results: Array<{
    text: string;
    from: number;
    to: number;
    paragraphIndex: number;
    paragraphOffset: number;
    sentenceIndex: number;
  }> = [];

  const len = paragraphText.length;
  let segStart = 0;
  let i = 0;
  let nextIdx = startSentenceIndex;

  const pushSegment = (rawStart: number, rawEnd: number) => {
    let s = rawStart;
    let e = rawEnd;
    while (s < e && /\s/.test(paragraphText[s])) s += 1;
    while (e > s && /\s/.test(paragraphText[e - 1])) e -= 1;
    if (e > s) {
      results.push({
        text: paragraphText.slice(s, e),
        from: paragraphFrom + s,
        to: paragraphFrom + e,
        paragraphIndex,
        paragraphOffset: s,
        sentenceIndex: nextIdx,
      });
      nextIdx += 1;
    }
  };

  while (i < len) {
    const ch = paragraphText[i];
    if (ch === "." || ch === "!" || ch === "?") {
      // Skip ellipsis runs ("..." or "....") unless followed by space + uppercase
      if (ch === "." && (paragraphText[i + 1] === "." || paragraphText[i - 1] === ".")) {
        let endDots = i;
        while (endDots + 1 < len && paragraphText[endDots + 1] === ".") {
          endDots += 1;
        }
        // Advance past closing quotes/parens
        let after = endDots + 1;
        while (after < len && /["'\u201D\u2019)\]]/.test(paragraphText[after])) {
          after += 1;
        }
        // Only split after ellipsis if followed by whitespace + uppercase/quote
        const rest = paragraphText.slice(after);
        if (/^\s+["'\u201C\u2018(]?[A-Z]/.test(rest)) {
          pushSegment(segStart, after);
          segStart = after;
          i = after;
          continue;
        }
        i = endDots + 1;
        continue;
      }

      // Skip decimal numbers like 3.14
      if (ch === "." && i > 0 && /\d/.test(paragraphText[i - 1]) && i + 1 < len && /\d/.test(paragraphText[i + 1])) {
        i += 1;
        continue;
      }

      // Skip abbreviations like "Dr." or "Mr."
      if (ch === "." && isAbbreviationBefore(paragraphText, i)) {
        i += 1;
        continue;
      }

      // Consume consecutive terminal punctuation like "?!" or "!!"
      let endPunct = i;
      while (endPunct + 1 < len && (paragraphText[endPunct + 1] === "!" || paragraphText[endPunct + 1] === "?" || paragraphText[endPunct + 1] === ".")) {
        endPunct += 1;
      }

      // Consume trailing closing quotes/brackets
      let after = endPunct + 1;
      while (after < len && /["'\u201D\u2019)\]]/.test(paragraphText[after])) {
        after += 1;
      }

      // Split if at end of paragraph or followed by whitespace
      if (after >= len || /\s/.test(paragraphText[after])) {
        pushSegment(segStart, after);
        segStart = after;
        i = after;
        continue;
      }
    }
    i += 1;
  }

  if (segStart < len) {
    pushSegment(segStart, len);
  }

  return results;
}

function extractDialogueFromParagraph(
  paragraphText: string,
  paragraphFrom: number,
  paragraphIndex: number,
): DialogueSegment[] {
  const segments: DialogueSegment[] = [];
  // Matches smart double quotes “...” or straight double quotes "..."
  const quoteRegex = /(\u201C)([^\u201D]+)(\u201D)|(")([^"]+)(")/g;
  let match: RegExpExecArray | null;

  while ((match = quoteRegex.exec(paragraphText)) !== null) {
    const isSmart = match[1] !== undefined;
    const openQuote = isSmart ? match[1] : match[4];
    const innerText = isSmart ? match[2] : match[5];
    const closeQuote = isSmart ? match[3] : match[6];

    if (!innerText || !innerText.trim()) continue;

    const localFrom = match.index;
    const localTo = match.index + match[0].length;
    const innerWords = innerText.match(WORD_REGEX);
    const wordCount = innerWords ? innerWords.length : 0;

    segments.push({
      text: match[0],
      innerText,
      from: paragraphFrom + localFrom,
      to: paragraphFrom + localTo,
      paragraphIndex,
      paragraphOffset: localFrom,
      wordCount,
      openQuote,
      closeQuote,
    });
  }

  // Handle multi-paragraph dialogue continuation (paragraph starts with opening quote and has no closing quote)
  if (segments.length === 0) {
    const trimmedStart = paragraphText.search(/\S/);
    if (trimmedStart >= 0) {
      const firstChar = paragraphText[trimmedStart];
      if (firstChar === "\u201C" && !paragraphText.includes("\u201D")) {
        const innerText = paragraphText.slice(trimmedStart + 1);
        const innerWords = innerText.match(WORD_REGEX);
        if (innerWords && innerWords.length >= 2) {
          segments.push({
            text: paragraphText.slice(trimmedStart),
            innerText,
            from: paragraphFrom + trimmedStart,
            to: paragraphFrom + paragraphText.length,
            paragraphIndex,
            paragraphOffset: trimmedStart,
            wordCount: innerWords.length,
            openQuote: "\u201C",
            closeQuote: "",
          });
        }
      }
    }
  }

  return segments;
}

export function tokenizeHtml(html: string): TokenizedDocument {
  const rawParagraphs = extractParagraphsFromHtml(html);
  const plainText = rawParagraphs.join("\n");

  const paragraphs: ParagraphToken[] = [];
  const sentences: SentenceToken[] = [];
  const words: WordToken[] = [];
  const dialogueSegments: DialogueSegment[] = [];

  let cursor = 0;
  let globalWordIndex = 0;

  for (let pIdx = 0; pIdx < rawParagraphs.length; pIdx += 1) {
    const pText = rawParagraphs[pIdx];
    const pFrom = cursor;
    const pTo = pFrom + pText.length;

    const pDialogue = extractDialogueFromParagraph(pText, pFrom, pIdx);
    dialogueSegments.push(...pDialogue);

    const rawSentences = splitParagraphSentences(pText, pFrom, pIdx, sentences.length);
    const pSentences: SentenceToken[] = [];
    const pWords: WordToken[] = [];

    for (const rawSent of rawSentences) {
      const sWords: WordToken[] = [];
      WORD_REGEX.lastIndex = 0;
      let wm: RegExpExecArray | null;
      while ((wm = WORD_REGEX.exec(rawSent.text)) !== null) {
        const wFrom = rawSent.from + wm.index;
        const wTo = wFrom + wm[0].length;
        const inDialogue = pDialogue.some((seg) => wFrom >= seg.from && wTo <= seg.to);
        const token: WordToken = {
          text: wm[0],
          lower: wm[0].toLowerCase().replace(/\u2019/g, "'"),
          from: wFrom,
          to: wTo,
          paragraphIndex: pIdx,
          paragraphOffset: wFrom - pFrom,
          sentenceIndex: rawSent.sentenceIndex,
          wordIndex: globalWordIndex,
          inDialogue,
        };
        globalWordIndex += 1;
        sWords.push(token);
        pWords.push(token);
        words.push(token);
      }

      const sentToken: SentenceToken = {
        ...rawSent,
        words: sWords,
      };
      pSentences.push(sentToken);
      sentences.push(sentToken);
    }

    paragraphs.push({
      index: pIdx,
      text: pText,
      from: pFrom,
      to: pTo,
      words: pWords,
      sentences: pSentences,
    });

    cursor = pTo + 1; // +1 for "\n" separator
  }

  const makeSpan = (
    from: number,
    to: number,
    options?: { label?: string; tone?: HighlightTone },
  ): TextSpan => {
    const safeFrom = Math.max(0, Math.min(from, plainText.length));
    const safeTo = Math.max(safeFrom, Math.min(to, plainText.length));
    // Find paragraph containing safeFrom
    let paragraphIndex = 0;
    let paragraphOffset = safeFrom;
    for (let i = 0; i < paragraphs.length; i += 1) {
      const p = paragraphs[i];
      if (safeFrom >= p.from && safeFrom <= p.to) {
        paragraphIndex = p.index;
        paragraphOffset = safeFrom - p.from;
        break;
      }
    }
    return {
      from: safeFrom,
      to: safeTo,
      needle: plainText.slice(safeFrom, safeTo),
      paragraphIndex,
      paragraphOffset,
      ...(options?.label !== undefined ? { label: options.label } : {}),
      ...(options?.tone !== undefined ? { tone: options.tone } : {}),
    };
  };

  return {
    plainText,
    paragraphs,
    sentences,
    words,
    dialogueSegments,
    makeSpan,
  };
}
