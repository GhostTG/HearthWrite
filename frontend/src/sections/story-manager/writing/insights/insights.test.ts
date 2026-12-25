import { describe, expect, it } from "vitest";
import {
  analyzeChapter,
  getHighlightRanges,
  makeBaseline,
} from "./analyze";
import { estimateSyllables } from "./coreMetrics";
import { levenshteinDistance } from "./indexChecks";
import { tokenizeHtml } from "./tokenize";
import type { InsightsEntity, TextSpan } from "./types";

function assertSpanInvariant(plainText: string, spans: TextSpan[]) {
  const paragraphs = plainText.split("\n");
  for (const span of spans) {
    expect(span.from).toBeGreaterThanOrEqual(0);
    expect(span.to).toBeGreaterThanOrEqual(span.from);
    expect(span.to).toBeLessThanOrEqual(plainText.length);
    expect(plainText.slice(span.from, span.to)).toBe(span.needle);
    const para = paragraphs[span.paragraphIndex];
    expect(para).toBeDefined();
    expect(para.slice(span.paragraphOffset, span.paragraphOffset + (span.to - span.from))).toBe(
      span.needle,
    );
  }
}

describe("Writing Insights prose analyzer", () => {
  it("handles empty and whitespace-only HTML gracefully", () => {
    const report = analyzeChapter({
      html: "<p></p><p>   </p>",
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.wordCount).toBe(0);
    expect(report.sentenceCount).toBe(0);
    expect(report.paragraphCount).toBe(0);
    expect(report.readingTimeMinutes).toBe(0);
    expect(report.complexity.readingEase).toBe(0);
    expect(report.complexity.gradeLevel).toBe(0);
    expect(report.vocabulary.uniqueRatio).toBe(0);
    expect(report.sentenceLength.avg).toBe(0);
    expect(report.dialogueBalance.dialoguePercent).toBe(0);
    expect(report.pointOfView.dominant).toBe("None");
    expect(report.serialCraft.delta).toBeNull();
    expect(getHighlightRanges(report, null)).toEqual([]);
  });

  it("handles a single short sentence without NaN", () => {
    const report = analyzeChapter({
      html: "<p>Rain fell.</p>",
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.wordCount).toBe(2);
    expect(report.sentenceCount).toBe(1);
    expect(report.paragraphCount).toBe(1);
    expect(Number.isNaN(report.complexity.gradeLevel)).toBe(false);
    expect(Number.isNaN(report.vocabulary.rootTtr)).toBe(false);
    expect(report.sentenceLength.buckets.short).toBe(1);
  });

  it("decodes HTML entities and preserves exact paragraph/plainText offsets", () => {
    const html = `<p>Mara&rsquo;s lantern flickered&mdash;then died.</p><p>&ldquo;Stay close,&rdquo; she whispered.</p>`;
    const doc = tokenizeHtml(html);

    expect(doc.paragraphs).toHaveLength(2);
    expect(doc.paragraphs[0].text).toBe("Mara\u2019s lantern flickered\u2014then died.");
    expect(doc.paragraphs[1].text).toBe("\u201CStay close,\u201D she whispered.");
    expect(doc.plainText).toBe(`${doc.paragraphs[0].text}\n${doc.paragraphs[1].text}`);

    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });
    assertSpanInvariant(report.plainText, report.punctuationHabits.emDash.spans);
    assertSpanInvariant(report.plainText, report.dialogueBalance.spans);
    assertSpanInvariant(report.plainText, report.serialCraft.dialogueTags.spans);
  });

  it("computes Flesch-Kincaid complexity, vocabulary diversity, sentence length buckets, and rhythm", () => {
    expect(estimateSyllables("cat")).toBe(1);
    expect(estimateSyllables("lantern")).toBe(2);

    const shortSentence = "She ran fast."; // 3 words (short <=8)
    const mediumSentence =
      "The iron gate groaned open as the cold winter wind swept across the courtyard."; // 14 words (medium 9-20)
    const longSentence =
      "Every guard along the eastern wall turned toward the flickering torchlight while the bell in the watchtower began to ring through the fog and darkness."; // 25 words (long 21-34)
    const veryLongSentence =
      "Although the council had warned the rangers not to cross the frozen river before daybreak when the ice tended to fracture beneath heavy boots, Mara led the patrol straight onto the pale expanse anyway because the smoke rising from the distant valley left them no other choice."; // 46 words (veryLong 35+)

    const html = `<p>${shortSentence} ${mediumSentence}</p><p>${longSentence} ${veryLongSentence}</p>`;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.sentenceCount).toBe(4);
    expect(report.paragraphCount).toBe(2);
    expect(report.sentenceLength.buckets).toEqual({
      short: 1,
      medium: 1,
      long: 1,
      veryLong: 1,
    });
    expect(report.sentenceLength.min).toBe(3);
    expect(report.sentenceLength.max).toBeGreaterThanOrEqual(45);
    expect(report.sentenceRhythm.lengths).toHaveLength(4);
    expect(report.sentenceRhythm.stdDev).toBeGreaterThan(10);
    expect(report.sentenceRhythm.label).toBe("Dynamic");
    expect(report.complexity.readingEase).toBeGreaterThan(0);
    expect(report.complexity.gradeLevel).toBeGreaterThan(0);
    expect(report.vocabulary.uniqueWords).toBeGreaterThan(50);
    expect(report.vocabulary.uniqueRatio).toBeGreaterThan(50);
    expect(report.vocabulary.rootTtr).toBeGreaterThan(5);
  });

  it("detects passive voice while excluding predicate adjectives", () => {
    const html = `<p>The gate was broken by the raiders. The letter had been carefully written in ink. Mara was tired and she was excited to rest.</p>`;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.passiveVoice.count).toBe(2);
    expect(report.passiveVoice.spans.map((s) => s.needle)).toEqual([
      "was broken",
      "been carefully written",
    ]);
    assertSpanInvariant(report.plainText, report.passiveVoice.spans);
  });

  it("detects -ly adverbs while excluding common non-adverbs", () => {
    const html = `<p>She quickly and silently crossed the friendly valley early in the morning. Only her family lived in that lovely, lonely house.</p>`;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.adverbs.spans.map((s) => s.needle)).toEqual(["quickly", "silently"]);
    expect(report.adverbs.count).toBe(2);
    assertSpanInvariant(report.plainText, report.adverbs.spans);
  });

  it("detects sentence openers, word frequency, word echoes, and repeated phrases", () => {
    const html = `
      <p>He stepped into the cold hall and held the silver lantern high. He stepped into the cold hall again when the silver lantern guttered.</p>
      <p>He waited beside the stone arch. Lantern light spilled across the floor.</p>
    `;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    // Openers: "he stepped" (2), "he" (3)
    const openerKeys = report.sentenceOpeners.map((o) => o.opener);
    expect(openerKeys).toContain("he stepped");
    expect(openerKeys).toContain("he");

    // Word frequency: "lantern" appears 3 times
    const lanternFreq = report.wordFrequency.find((w) => w.word === "lantern");
    expect(lanternFreq?.count).toBe(3);

    // Word echoes: "lantern" and "silver" and "hall" repeat within 25 words
    const echoWords = report.wordEchoes.map((e) => e.word);
    expect(echoWords).toContain("lantern");
    expect(echoWords).toContain("silver");

    // Repeated phrases: "he stepped into the cold hall" (6-gram) repeated twice
    const repeated = report.repeatedPhrases.find((p) => p.phrase === "he stepped into the cold hall");
    expect(repeated?.count).toBe(2);

    assertSpanInvariant(report.plainText, getHighlightRanges(report, { kind: "opener" }));
    assertSpanInvariant(report.plainText, getHighlightRanges(report, { kind: "echo", value: "lantern" }));
    assertSpanInvariant(
      report.plainText,
      getHighlightRanges(report, { kind: "repeated_phrase", value: "he stepped into the cold hall" }),
    );
  });

  it("handles both smart and straight quotes for dialogue balance and dialogue tags", () => {
    const html = `
      <p>\u201CDon\u2019t touch the relay,\u201D Mara snarled.</p>
      <p>"We have no choice," Kael said.</p>
      <p>\u201CThen run,\u201D she gasped. He grabbed the satchel and bolted.</p>
      <p>"Wait for me." She pulled her cloak tight against the wind.</p>
    `;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.dialogueBalance.spans).toHaveLength(4);
    expect(report.dialogueBalance.dialogueWords).toBeGreaterThan(10);
    expect(report.dialogueBalance.dialoguePercent).toBeGreaterThan(25);
    expect(report.dialogueBalance.narrationPercent).toBeCloseTo(
      100 - report.dialogueBalance.dialoguePercent,
      1,
    );

    expect(report.serialCraft.dialogueTags.neutralCount).toBe(1); // said
    expect(report.serialCraft.dialogueTags.saidBookismCount).toBe(2); // snarled, gasped
    expect(report.serialCraft.dialogueTags.actionBeatCount).toBe(1); // She pulled her cloak...
    expect(report.serialCraft.dialogueTags.spans.map((s) => s.needle)).toEqual([
      "snarled",
      "gasped",
    ]);
    assertSpanInvariant(report.plainText, report.dialogueBalance.spans);
    assertSpanInvariant(report.plainText, report.serialCraft.dialogueTags.spans);
  });

  it("detects point of view distribution from narrative prose without dialogue skew", () => {
    const html = `
      <p>She crossed the bridge alone. Her cloak trailed through the frost.</p>
      <p>"I am ready," she told him. He nodded once and lifted his blade.</p>
    `;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.pointOfView.dominant).toBe("3rd");
    expect(report.pointOfView.thirdPercent).toBe(100);
    expect(report.pointOfView.firstPercent).toBe(0);
  });

  it("detects punctuation habits accurately", () => {
    const html = `<p>Wait—listen; can you hear it! Far away... (or maybe closer)… he paused--listening.</p>`;
    const report = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
    });

    expect(report.punctuationHabits.emDash.count).toBe(2); // — and --
    expect(report.punctuationHabits.semicolon.count).toBe(1);
    expect(report.punctuationHabits.exclamation.count).toBe(1);
    expect(report.punctuationHabits.ellipsis.count).toBe(2); // ... and …
    expect(report.punctuationHabits.parentheses.count).toBe(1);
    expect(report.punctuationHabits.totalCount).toBe(7);

    assertSpanInvariant(report.plainText, getHighlightRanges(report, { kind: "punctuation" }));
    expect(getHighlightRanges(report, { kind: "punctuation", value: "semicolon" })).toHaveLength(1);
  });

  it("detects filter words, custom watch-list terms, mobile walls of text, and edit-pass deltas", () => {
    const longWallWords = Array.from({ length: 120 }, (_, i) => `stone${i}`).join(" ");
    const html = `
      <p>Mara saw the shadow move and felt a sudden chill. She wondered if he knew the truth, and she nodded slowly.</p>
      <p>${longWallWords}.</p>
    `;

    const baselineReport = analyzeChapter({
      html,
      entities: [],
      linkedEntityIds: new Set(),
      watchWords: ["sudden chill", "nodded"],
    });

    expect(baselineReport.serialCraft.filterWords.count).toBe(4); // saw, felt, wondered, knew
    expect(baselineReport.serialCraft.watchWords.count).toBe(2);
    expect(baselineReport.serialCraft.wallsOfText.count).toBe(1);
    expect(baselineReport.paragraphDensity.denseCount).toBe(1);
    assertSpanInvariant(baselineReport.plainText, baselineReport.serialCraft.filterWords.spans);
    assertSpanInvariant(baselineReport.plainText, baselineReport.serialCraft.watchWords.spans);
    assertSpanInvariant(baselineReport.plainText, baselineReport.serialCraft.wallsOfText.spans);

    const baseline = makeBaseline(baselineReport);
    const revisedHtml = `<p>The shadow moved. Cold bit her ribs. Mara gripped the hilt.</p>`;
    const revisedReport = analyzeChapter({
      html: revisedHtml,
      entities: [],
      linkedEntityIds: new Set(),
      watchWords: ["sudden chill", "nodded"],
      baseline,
    });

    expect(revisedReport.serialCraft.delta).not.toBeNull();
    expect(revisedReport.serialCraft.delta!.filterCount).toBe(-4);
    expect(revisedReport.serialCraft.delta!.wallCount).toBe(-1);
    expect(revisedReport.serialCraft.delta!.adverbCount).toBe(-1);
    expect(revisedReport.serialCraft.delta!.words).toBeLessThan(0);
  });

  it("detects unlinked Index entities, near-miss typos, and mention counts", () => {
    expect(levenshteinDistance("kaelen", "kaelan")).toBe(1);
    expect(levenshteinDistance("vanguard", "vangurd")).toBe(1);

    const entities: InsightsEntity[] = [
      { id: 10, name: "Kaelen", entity_type: "character" },
      { id: 20, name: "Iron Gate", entity_type: "location" },
      { id: 30, name: "Seraphina", entity_type: "character" },
    ];

    const html = `
      <p>Kaelen approached the Iron Gate at dusk. Inside the courtyard, Kaelan checked the lock while Serafina watched from the tower.</p>
      <p>Nothing stirred beyond the Iron Gate.</p>
    `;

    const report = analyzeChapter({
      html,
      entities,
      linkedEntityIds: new Set([10]), // Kaelen is linked; Iron Gate & Seraphina are not
    });

    // Iron Gate appears twice and is unlinked
    expect(report.indexChecks.unlinkedMentions).toHaveLength(1);
    expect(report.indexChecks.unlinkedMentions[0].entityId).toBe(20);
    expect(report.indexChecks.unlinkedMentions[0].count).toBe(2);

    // Kaelan -> Kaelen (dist 1), Serafina -> Seraphina (dist 2)
    const nearMissFound = report.indexChecks.nearMisses.map((n) => ({
      found: n.found,
      suggested: n.suggestedName,
      distance: n.distance,
    }));
    expect(nearMissFound).toEqual(
      expect.arrayContaining([
        { found: "Kaelan", suggested: "Kaelen", distance: 1 },
        { found: "Serafina", suggested: "Seraphina", distance: 2 },
      ]),
    );
    // Common capitalized word "Nothing" / "Inside" must not be flagged
    expect(report.indexChecks.nearMisses.some((n) => n.found === "Nothing")).toBe(false);

    // Mention counts include linked Kaelen (1) and unlinked Iron Gate (2)
    expect(report.indexChecks.mentionCounts).toEqual([
      { entityId: 20, name: "Iron Gate", entityType: "location", count: 2, linked: false },
      { entityId: 10, name: "Kaelen", entityType: "character", count: 1, linked: true },
    ]);

    assertSpanInvariant(report.plainText, getHighlightRanges(report, { kind: "unlinked_entity" }));
    assertSpanInvariant(report.plainText, getHighlightRanges(report, { kind: "near_miss_entity" }));
    expect(getHighlightRanges(report, { kind: "unlinked_entity", value: "20" })).toHaveLength(2);
    expect(getHighlightRanges(report, { kind: "near_miss_entity", value: "Kaelan" })).toHaveLength(1);
  });
});
