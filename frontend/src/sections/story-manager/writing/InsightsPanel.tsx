import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";
import type { Editor } from "@tiptap/react";
import type { EntityRow, StoryLink } from "../types";
import {
  analyzeChapter,
  getHighlightRanges,
  loadWatchWords,
  makeBaseline,
  saveWatchWords,
} from "./insights/analyze";
import type {
  HighlightFilter,
  HighlightKind,
  InsightsBaseline,
  InsightsReport,
  PunctuationKind,
} from "./insights/types";
import {
  clearInsightHighlights,
  focusInsightHighlight,
  setInsightHighlights,
} from "./insightsHighlight";
import "./insights-panel.css";

type InsightsPanelProps = {
  chapterId: number;
  chapterHtml: string;
  initialHtml: string;
  editor: Editor | null;
  entities: EntityRow[];
  links: StoryLink[];
  onLinkEntity: (entityId: number) => void;
};

const EMPTY_ENTITY_IDS = new Set<number>();

const PUNCT_ITEMS: Array<{ key: PunctuationKind; symbol: string; label: string }> = [
  { key: "emDash", symbol: "—", label: "Em dash" },
  { key: "semicolon", symbol: ";", label: "Semicolon" },
  { key: "exclamation", symbol: "!", label: "Exclamation" },
  { key: "ellipsis", symbol: "…", label: "Ellipsis" },
  { key: "parentheses", symbol: "()", label: "Parentheses" },
];

const METRIC_TIPS = {
  grade:
    "Flesch–Kincaid reading grade level estimated from words per sentence and syllables per word. Web serials typically read smoothly around grades 6–9; 11+ feels denser and more literary.",
  vocab:
    "Unique words divided by total words (lexical diversity). Shorter chapters naturally score higher; watch for sharp drops when the same nouns or verbs repeat.",
  dialogue:
    "Share of chapter words inside quotation marks versus narration. Click to highlight every spoken passage in the editor.",
  avgPara:
    "Average words per paragraph. Screen readers scan most comfortably around 35–75 words per paragraph; anything above 110 words is flagged as a Wall of text.",
  craft:
    "Click any craft signal to highlight every match in your draft and step through them one by one.",
  passive:
    "Forms of 'be' paired with a past participle (e.g. 'was struck'). Useful for shifting focus, though trimming excess passive phrasing keeps action sharper.",
  adverb:
    "'-ly' modifiers (excluding common adjectives like 'early' or 'friendly'). Often a cue to replace a weak verb + adverb with one stronger verb.",
  filterWord:
    "Perception words ('saw', 'felt', 'heard', 'noticed', 'realized', 'seemed') that distance readers from the scene instead of placing them directly inside the moment.",
  wallOfText:
    "Paragraphs exceeding 110 words. Splitting dense blocks makes chapters easier to follow on phones and web browsers.",
  saidBookism:
    "Florid dialogue tags ('barked', 'proclaimed', 'retorted') instead of invisible tags ('said', 'asked') or physical action beats.",
  punctuation:
    "Counts expressive punctuation marks (em dashes, semicolons, exclamations, ellipses, parentheses) so stylistic tics don't creep in unnoticed.",
  rhythm:
    "Each slim bar represents one sentence in order (up to the latest 40). Taller bars are longer sentences—alternating short, medium, and long sentences creates engaging cadence.",
  pov:
    "Share of narration sentences led by 1st-person (I/we), 2nd-person (you), or 3rd-person (he/she/they) pronouns. Quoted dialogue is excluded so speech doesn't skew narration.",
  echoes:
    "Non-common words repeated within 25 words of each other—easy to overlook while drafting, noticeable when read aloud.",
  phrases:
    "Recurring 2–6 word phrases appearing twice or more within the same chapter.",
  topWords:
    "Most frequent meaningful words in the chapter (common filler words excluded).",
  openers:
    "Repeated words or word pairs opening multiple sentences—useful for spotting monotonous sentence starts.",
  unlinked:
    "Characters, places, or lore from your Index mentioned in prose without an @-link yet. Click Link to connect them.",
  nearMiss:
    "Words closely resembling an Index entry name that may be an accidental misspelling.",
  watchList:
    "Personal crutch words or phrases saved in this browser to track and highlight across drafts.",
} as const;

function getGuidebookInsightsUrl(): string {
  if (typeof window === "undefined") return "/guidebook/topic/writing-insights/";
  const path = window.location.pathname || "/";
  const base = path.replace(/\/studio\/.*$/, "").replace(/\/$/, "");
  return `${base}/guidebook/topic/writing-insights/`;
}

function InsightTip({
  label,
  text,
}: {
  label: string;
  text: string;
}) {
  const [open, setOpen] = useState(false);
  const [portalTarget, setPortalTarget] = useState<Element | null>(null);
  const [pos, setPos] = useState<{ top: number; left: number; place: "above" | "below" }>({
    top: 0,
    left: 0,
    place: "above",
  });
  const btnRef = useRef<HTMLSpanElement | null>(null);

  const updatePos = useCallback(() => {
    const el = btnRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const tipWidth = 232;
    const margin = 12;
    const vw = window.innerWidth;
    const centeredLeft = rect.left + rect.width / 2 - tipWidth / 2;
    const left = Math.max(margin, Math.min(vw - tipWidth - margin, centeredLeft));
    const place: "above" | "below" = rect.top > 210 ? "above" : "below";
    const top = place === "above" ? rect.top - 8 : rect.bottom + 8;
    setPos({ top, left, place });
  }, []);

  const show = useCallback(() => {
    updatePos();
    setPortalTarget(btnRef.current?.closest(".hw-sm-desk") ?? null);
    setOpen(true);
  }, [updatePos]);

  const hide = useCallback(() => {
    setOpen(false);
  }, []);

  useEffect(() => {
    if (!open) return;
    const onScrollOrResize = () => updatePos();
    window.addEventListener("scroll", onScrollOrResize, true);
    window.addEventListener("resize", onScrollOrResize);
    return () => {
      window.removeEventListener("scroll", onScrollOrResize, true);
      window.removeEventListener("resize", onScrollOrResize);
    };
  }, [open, updatePos]);

  return (
    <span
      ref={btnRef}
      className="hw-sm-ins-tip"
      role="button"
      tabIndex={0}
      aria-label={`About ${label}`}
      onMouseEnter={show}
      onMouseLeave={hide}
      onFocus={show}
      onBlur={hide}
      onClick={(event) => {
        event.stopPropagation();
        if (open) hide();
        else show();
      }}
      onKeyDown={(event) => {
        if (event.key === "Escape") {
          hide();
        } else if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          event.stopPropagation();
          if (open) hide();
          else show();
        }
      }}
    >
      ?
      {open && typeof document !== "undefined"
        ? createPortal(
            <span
              className={`hw-sm-ins-tip-pop is-${pos.place}`}
              role="tooltip"
              style={{ top: `${pos.top}px`, left: `${pos.left}px` }}
            >
              <strong>{label}</strong>
              <span>{text}</span>
            </span>,
            portalTarget ?? document.body,
          )
        : null}
    </span>
  );
}

function isSameFilter(a: HighlightFilter, b: HighlightFilter): boolean {
  if (!a && !b) return true;
  if (!a || !b) return false;
  return a.kind === b.kind && (a.value || "") === (b.value || "");
}

function filterTitle(filter: HighlightFilter): string {
  if (!filter) return "";
  switch (filter.kind) {
    case "passive": return "Passive voice";
    case "adverb": return "Adverbs";
    case "filter_word": return "Filter words";
    case "wall_of_text": return "Walls of text";
    case "said_bookism": return "Said-bookisms";
    case "dialogue": return "Dialogue";
    case "echo": return filter.value ? `Echo: ${filter.value}` : "Word echoes";
    case "repeated_phrase": return filter.value ? `Phrase: ${filter.value}` : "Repeated phrases";
    case "opener": return filter.value ? `Opener: ${filter.value}` : "Sentence openers";
    case "unlinked_entity": return "Unlinked entry";
    case "near_miss_entity": return filter.value ? `Typo: ${filter.value}` : "Near-miss typos";
    case "watch_word": return filter.value ? `Watch: ${filter.value}` : "Watch list";
    case "punctuation": {
      const found = PUNCT_ITEMS.find((item) => item.key === filter.value);
      return found ? found.label : "Punctuation";
    }
    default: return "Highlights";
  }
}

function formatSigned(n: number, suffix: string): string {
  return `${n > 0 ? "+" : ""}${n}${suffix}`;
}

function formatPovDominant(dominant: InsightsReport["pointOfView"]["dominant"]): string {
  switch (dominant) {
    case "1st": return "1st person";
    case "2nd": return "2nd person";
    case "3rd": return "3rd person";
    case "Mixed": return "Mixed POV";
    default: return "No pronouns yet";
  }
}

export function InsightsPanel({
  chapterId,
  chapterHtml,
  initialHtml,
  editor,
  entities,
  links,
  onLinkEntity,
}: InsightsPanelProps) {
  const [liveHtml, setLiveHtml] = useState<string>(() => (
    editor && !editor.isDestroyed ? editor.getHTML() : chapterHtml
  ));
  const [watchWords, setWatchWords] = useState<string[]>(() => loadWatchWords());
  const [watchDraft, setWatchDraft] = useState("");
  const [activeFilter, setActiveFilter] = useState<HighlightFilter>(null);
  const [matchCursor, setMatchCursor] = useState(0);
  const [linkedPending, setLinkedPending] = useState<Set<number>>(() => new Set());
  const debounceTimer = useRef<number | null>(null);

  const guidebookUrl = useMemo(() => getGuidebookInsightsUrl(), []);

  // Debounced live sync from Tiptap editor while Insights tab is mounted
  useEffect(() => {
    if (!editor || editor.isDestroyed) return;
    const handleUpdate = () => {
      if (debounceTimer.current) window.clearTimeout(debounceTimer.current);
      debounceTimer.current = window.setTimeout(() => {
        if (!editor.isDestroyed) {
          setLiveHtml(editor.getHTML());
        }
      }, 350);
    };
    editor.on("update", handleUpdate);
    return () => {
      editor.off("update", handleUpdate);
      if (debounceTimer.current) {
        window.clearTimeout(debounceTimer.current);
        debounceTimer.current = null;
      }
    };
  }, [editor]);

  // Always clear ProseMirror decorations on unmount
  useEffect(() => {
    return () => {
      clearInsightHighlights(editor);
    };
  }, [editor]);

  const linkedEntityIds = useMemo(() => {
    const ids = new Set<number>(linkedPending);
    for (const link of links) {
      if (link.from_kind === "chapter" && link.from_id === chapterId && link.to_kind === "entity") {
        ids.add(link.to_id);
      } else if (link.to_kind === "chapter" && link.to_id === chapterId && link.from_kind === "entity") {
        ids.add(link.from_id);
      }
    }
    return ids;
  }, [links, chapterId, linkedPending]);

  const insightEntities = useMemo(
    () => entities.map((row) => ({ id: row.id, name: row.name, entity_type: row.entity_type })),
    [entities],
  );

  const baseline = useMemo<InsightsBaseline>(() => {
    const initialReport = analyzeChapter({
      html: initialHtml,
      entities: [],
      linkedEntityIds: EMPTY_ENTITY_IDS,
      watchWords: [],
      baseline: null,
    });
    return makeBaseline(initialReport);
  }, [initialHtml]);

  const report = useMemo<InsightsReport>(() => (
    analyzeChapter({
      html: liveHtml,
      entities: insightEntities,
      linkedEntityIds,
      watchWords,
      baseline,
    })
  ), [liveHtml, insightEntities, linkedEntityIds, watchWords, baseline]);

  const activeSpans = useMemo(
    () => (activeFilter ? getHighlightRanges(report, activeFilter) : []),
    [report, activeFilter],
  );
  const matchTotal = activeSpans.length;
  const safeCursor = matchTotal > 0 ? Math.min(matchCursor, matchTotal - 1) : 0;

  // Sync non-destructive ProseMirror decorations whenever active spans change
  useEffect(() => {
    if (!editor || editor.isDestroyed) return;
    if (!activeFilter || activeSpans.length === 0) {
      clearInsightHighlights(editor);
      return;
    }
    setInsightHighlights(editor, activeSpans, safeCursor);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- safeCursor stepped via focusInsightHighlight
  }, [editor, activeFilter, activeSpans]);

  const toggleFilter = useCallback((kind: HighlightKind, value?: string) => {
    const candidate: HighlightFilter = value !== undefined ? { kind, value } : { kind };
    setMatchCursor(0);
    setActiveFilter((prev) => (isSameFilter(prev, candidate) ? null : candidate));
  }, []);

  const stepMatch = useCallback((dir: 1 | -1) => {
    if (!editor || matchTotal <= 0) return;
    const nextIndex = (safeCursor + dir + matchTotal) % matchTotal;
    const res = focusInsightHighlight(editor, nextIndex);
    if (res) {
      setMatchCursor(res.index);
    }
  }, [editor, safeCursor, matchTotal]);

  const clearHighlights = useCallback(() => {
    setActiveFilter(null);
    setMatchCursor(0);
    clearInsightHighlights(editor);
  }, [editor]);

  function addWatchWord() {
    const cleaned = watchDraft.trim().toLowerCase();
    if (!cleaned) return;
    const next = saveWatchWords([...watchWords, cleaned]);
    setWatchWords(next);
    setWatchDraft("");
  }

  function removeWatchWord(word: string) {
    const next = saveWatchWords(watchWords.filter((w) => w !== word));
    setWatchWords(next);
    if (activeFilter?.kind === "watch_word" && activeFilter.value === word) {
      setActiveFilter(null);
    }
  }

  function handleQuickLink(entityId: number) {
    setLinkedPending((prev) => {
      const next = new Set(prev);
      next.add(entityId);
      return next;
    });
    onLinkEntity(entityId);
  }

  const rhythmBars = useMemo(() => {
    const list = report.sentenceRhythm.lengths.slice(-40);
    const max = Math.max(12, ...list);
    return list.map((len, index) => ({
      index: index + 1,
      len,
      pct: Math.max(16, Math.round((len / max) * 100)),
      band: len <= 8 ? "short" : len <= 20 ? "med" : len <= 34 ? "long" : "vlong",
    }));
  }, [report.sentenceRhythm.lengths]);

  const delta = report.serialCraft.delta;
  const deltaChips = useMemo(() => {
    if (!delta) return [];
    const items: Array<{ label: string; good: boolean }> = [];
    if (delta.words !== 0) items.push({ label: formatSigned(delta.words, "w"), good: delta.words > 0 });
    if (delta.passiveCount !== 0) items.push({ label: formatSigned(delta.passiveCount, " passive"), good: delta.passiveCount < 0 });
    if (delta.adverbCount !== 0) items.push({ label: formatSigned(delta.adverbCount, " adv"), good: delta.adverbCount < 0 });
    if (delta.filterCount !== 0) items.push({ label: formatSigned(delta.filterCount, " filter"), good: delta.filterCount < 0 });
    if (delta.wallCount !== 0) items.push({ label: formatSigned(delta.wallCount, " walls"), good: delta.wallCount < 0 });
    if (delta.echoCount !== 0) items.push({ label: formatSigned(delta.echoCount, " echoes"), good: delta.echoCount < 0 });
    return items;
  }, [delta]);

  const vocabPct = Math.round(report.vocabulary.uniqueRatio);
  const craftItems: Array<{
    kind: HighlightKind;
    label: string;
    count: number;
    tone: "ember" | "amber" | "sage" | "slate";
    tip: string;
  }> = [
    { kind: "passive", label: "Passive voice", count: report.passiveVoice.count, tone: "ember", tip: METRIC_TIPS.passive },
    { kind: "adverb", label: "Adverbs", count: report.adverbs.count, tone: "amber", tip: METRIC_TIPS.adverb },
    { kind: "filter_word", label: "Filter words", count: report.serialCraft.filterWords.count, tone: "amber", tip: METRIC_TIPS.filterWord },
    { kind: "wall_of_text", label: "Walls of text", count: report.serialCraft.wallsOfText.count, tone: "ember", tip: METRIC_TIPS.wallOfText },
    { kind: "said_bookism", label: "Said-bookisms", count: report.serialCraft.dialogueTags.saidBookismCount, tone: "slate", tip: METRIC_TIPS.saidBookism },
  ];

  const isEmpty = report.wordCount === 0;
  const hasRepetition =
    report.wordEchoes.length > 0 ||
    report.repeatedPhrases.length > 0 ||
    report.wordFrequency.length > 0 ||
    report.sentenceOpeners.length > 0;
  const buckets = report.sentenceLength.buckets;

  return (
    <section className="hw-sm-ins-panel" aria-label="Writing Insights">
      {activeFilter ? (
        <div className="hw-sm-ins-activebar" role="status" aria-live="polite">
          <span className="hw-sm-ins-activebar__label">{filterTitle(activeFilter)}</span>
          <span className="hw-sm-ins-activebar__count">
            {matchTotal > 0 ? `${safeCursor + 1} / ${matchTotal}` : "0"}
          </span>
          <div className="hw-sm-ins-activebar__nav">
            <button
              type="button"
              className="hw-sm-ins-mini"
              aria-label="Previous match"
              disabled={matchTotal <= 1}
              onClick={() => stepMatch(-1)}
            >
              ‹
            </button>
            <button
              type="button"
              className="hw-sm-ins-mini"
              aria-label="Next match"
              disabled={matchTotal <= 1}
              onClick={() => stepMatch(1)}
            >
              ›
            </button>
            <button
              type="button"
              className="hw-sm-ins-mini"
              aria-label="Clear highlights"
              onClick={clearHighlights}
            >
              ×
            </button>
          </div>
        </div>
      ) : null}

      <div className="hw-sm-ins-scroll">
        {/* 1. Overview */}
        <div className="hw-sm-ins-group">
          <div className="hw-sm-ins-head">
            <h4>Overview</h4>
            <span className="hw-sm-ins-badge">{report.wordCount.toLocaleString()}w · {report.readingTimeMinutes}m</span>
          </div>
          <div className="hw-sm-ins-kpis">
            <div className="hw-sm-ins-kpi">
              <div className="hw-sm-ins-kpi__top">
                <span className="hw-sm-ins-kpi__k">Grade</span>
                <InsightTip label="Grade" text={METRIC_TIPS.grade} />
              </div>
              <strong className="hw-sm-ins-kpi__v">{isEmpty ? "—" : report.complexity.gradeLevel.toFixed(1)}</strong>
              <span className="hw-sm-ins-kpi__s">{isEmpty ? "No text" : report.complexity.label}</span>
            </div>
            <div className="hw-sm-ins-kpi">
              <div className="hw-sm-ins-kpi__top">
                <span className="hw-sm-ins-kpi__k">Vocab</span>
                <InsightTip label="Vocab" text={METRIC_TIPS.vocab} />
              </div>
              <strong className="hw-sm-ins-kpi__v">{isEmpty ? "—" : `${vocabPct}%`}</strong>
              <span className="hw-sm-ins-kpi__s">{report.vocabulary.uniqueWords} unique</span>
            </div>
            <button
              type="button"
              className={`hw-sm-ins-kpi is-btn${activeFilter?.kind === "dialogue" ? " is-on" : ""}`}
              aria-pressed={activeFilter?.kind === "dialogue"}
              disabled={report.dialogueBalance.dialogueWords === 0}
              onClick={() => toggleFilter("dialogue")}
            >
              <div className="hw-sm-ins-kpi__top">
                <span className="hw-sm-ins-kpi__k">Dialogue</span>
                <InsightTip label="Dialogue" text={METRIC_TIPS.dialogue} />
              </div>
              <strong className="hw-sm-ins-kpi__v">{isEmpty ? "—" : `${report.dialogueBalance.dialoguePercent}%`}</strong>
              <span className="hw-sm-ins-kpi__s">{report.dialogueBalance.narrationPercent}% narr.</span>
            </button>
            <div className="hw-sm-ins-kpi">
              <div className="hw-sm-ins-kpi__top">
                <span className="hw-sm-ins-kpi__k">Avg para</span>
                <InsightTip label="Avg para" text={METRIC_TIPS.avgPara} />
              </div>
              <strong className="hw-sm-ins-kpi__v">{isEmpty ? "—" : `${report.paragraphDensity.avgWordsPerParagraph}w`}</strong>
              <span className="hw-sm-ins-kpi__s">{report.paragraphCount} paras</span>
            </div>
          </div>
          {deltaChips.length > 0 ? (
            <div className="hw-sm-ins-deltas" aria-label="Edit delta">
              {deltaChips.map((item) => (
                <span key={item.label} className={`hw-sm-ins-delta${item.good ? " is-good" : ""}`}>
                  {item.label}
                </span>
              ))}
            </div>
          ) : null}
        </div>

        {/* 2. Craft Toggles */}
        <div className="hw-sm-ins-group">
          <div className="hw-sm-ins-head">
            <div className="hw-sm-ins-head__title">
              <h4>Craft</h4>
              <InsightTip label="Craft highlights" text={METRIC_TIPS.craft} />
            </div>
          </div>
          <div className="hw-sm-ins-toggles">
            {craftItems.map((item) => {
              const on = isSameFilter(activeFilter, { kind: item.kind });
              return (
                <button
                  key={item.kind}
                  type="button"
                  className={`hw-sm-ins-toggle is-${item.tone}${on ? " is-on" : ""}`}
                  aria-pressed={on}
                  disabled={item.count === 0}
                  title={item.tip}
                  onClick={() => toggleFilter(item.kind)}
                >
                  <span className="hw-sm-ins-dot" aria-hidden="true" />
                  <span className="hw-sm-ins-toggle__label">{item.label}</span>
                  <span className="hw-sm-ins-toggle__count">{item.count}</span>
                </button>
              );
            })}
            <button
              type="button"
              className={`hw-sm-ins-toggle is-slate${isSameFilter(activeFilter, { kind: "punctuation" }) ? " is-on" : ""}`}
              aria-pressed={isSameFilter(activeFilter, { kind: "punctuation" })}
              disabled={report.punctuationHabits.totalCount === 0}
              title={METRIC_TIPS.punctuation}
              onClick={() => toggleFilter("punctuation")}
            >
              <span className="hw-sm-ins-dot" aria-hidden="true" />
              <span className="hw-sm-ins-toggle__label">Punctuation</span>
              <span className="hw-sm-ins-toggle__count">{report.punctuationHabits.totalCount}</span>
            </button>
          </div>
          {report.punctuationHabits.totalCount > 0 ? (
            <div className="hw-sm-ins-chips">
              {PUNCT_ITEMS.map((item) => {
                const count = report.punctuationHabits[item.key].count;
                if (count === 0) return null;
                const on = isSameFilter(activeFilter, { kind: "punctuation", value: item.key });
                return (
                  <button
                    key={item.key}
                    type="button"
                    className={`hw-sm-ins-chip${on ? " is-on" : ""}`}
                    aria-pressed={on}
                    title={item.label}
                    onClick={() => toggleFilter("punctuation", item.key)}
                  >
                    <span>{item.symbol}</span>
                    <b>{count}</b>
                  </button>
                );
              })}
            </div>
          ) : null}
        </div>

        {/* 3. Sentence Rhythm (distinct card with slim pill bars + color-keyed length bands) */}
        <div className="hw-sm-ins-group">
          <div className="hw-sm-ins-head">
            <div className="hw-sm-ins-head__title">
              <h4>Sentence Rhythm</h4>
              <InsightTip label="Sentence Rhythm" text={METRIC_TIPS.rhythm} />
            </div>
            <span className="hw-sm-ins-badge">
              {isEmpty ? "No text" : `${report.sentenceRhythm.label} · ${report.sentenceLength.avg}w avg`}
            </span>
          </div>

          <div className="hw-sm-ins-rhythm-card" aria-label="Sentence length rhythm">
            {rhythmBars.length > 0 ? (
              <div className="hw-sm-ins-rhythm">
                {rhythmBars.map((bar) => (
                  <i
                    key={bar.index}
                    className={`hw-sm-ins-rbar is-${bar.band}`}
                    style={{ height: `${bar.pct}%` }}
                    title={`Sentence ${bar.index}: ${bar.len} words`}
                  />
                ))}
              </div>
            ) : (
              <div className="hw-sm-ins-empty-viz">Write a sentence to map cadence</div>
            )}
            <div className="hw-sm-ins-rhythm-legend">
              <span className="hw-sm-ins-leg is-short">
                <i aria-hidden="true" />
                <span>≤8w</span>
                <b>{buckets.short}</b>
              </span>
              <span className="hw-sm-ins-leg is-med">
                <i aria-hidden="true" />
                <span>9–20w</span>
                <b>{buckets.medium}</b>
              </span>
              <span className="hw-sm-ins-leg is-long">
                <i aria-hidden="true" />
                <span>21–34w</span>
                <b>{buckets.long}</b>
              </span>
              <span className="hw-sm-ins-leg is-vlong">
                <i aria-hidden="true" />
                <span>35w+</span>
                <b>{buckets.veryLong}</b>
              </span>
            </div>
          </div>
        </div>

        {/* 4. Point of View (distinct card with segmented pill track + color-matched legend) */}
        <div className="hw-sm-ins-group">
          <div className="hw-sm-ins-head">
            <div className="hw-sm-ins-head__title">
              <h4>Point of View</h4>
              <InsightTip label="Point of View" text={METRIC_TIPS.pov} />
            </div>
            <span className="hw-sm-ins-badge">{formatPovDominant(report.pointOfView.dominant)}</span>
          </div>

          <div className="hw-sm-ins-pov" aria-label="Point of view pronoun balance">
            <div className="hw-sm-ins-pov-track">
              {report.pointOfView.firstPercent > 0 ? (
                <i
                  className="is-p1"
                  style={{ width: `${report.pointOfView.firstPercent}%` }}
                  title={`1st person: ${report.pointOfView.firstPercent}%`}
                />
              ) : null}
              {report.pointOfView.secondPercent > 0 ? (
                <i
                  className="is-p2"
                  style={{ width: `${report.pointOfView.secondPercent}%` }}
                  title={`2nd person: ${report.pointOfView.secondPercent}%`}
                />
              ) : null}
              {report.pointOfView.thirdPercent > 0 ? (
                <i
                  className="is-p3"
                  style={{ width: `${report.pointOfView.thirdPercent}%` }}
                  title={`3rd person: ${report.pointOfView.thirdPercent}%`}
                />
              ) : null}
            </div>
            <div className="hw-sm-ins-pov-legend">
              <span className="hw-sm-ins-leg is-p1">
                <i aria-hidden="true" />
                <span>1st</span>
                <b>{report.pointOfView.firstPercent}%</b>
              </span>
              <span className="hw-sm-ins-leg is-p2">
                <i aria-hidden="true" />
                <span>2nd</span>
                <b>{report.pointOfView.secondPercent}%</b>
              </span>
              <span className="hw-sm-ins-leg is-p3">
                <i aria-hidden="true" />
                <span>3rd</span>
                <b>{report.pointOfView.thirdPercent}%</b>
              </span>
            </div>
          </div>
        </div>

        {/* 5. Repetition & Openers */}
        {hasRepetition ? (
          <div className="hw-sm-ins-group">
            <div className="hw-sm-ins-head">
              <h4>Repetition &amp; Openers</h4>
            </div>

            {report.wordEchoes.length > 0 ? (
              <div className="hw-sm-ins-sub">
                <div className="hw-sm-ins-sub__head">
                  <h5>Word echoes</h5>
                  <InsightTip label="Word echoes" text={METRIC_TIPS.echoes} />
                </div>
                <div className="hw-sm-ins-chips">
                  {report.wordEchoes.slice(0, 8).map((item) => {
                    const on = isSameFilter(activeFilter, { kind: "echo", value: item.word });
                    return (
                      <button
                        key={item.word}
                        type="button"
                        className={`hw-sm-ins-chip${on ? " is-on" : ""}`}
                        aria-pressed={on}
                        onClick={() => toggleFilter("echo", item.word)}
                      >
                        <span>{item.word}</span>
                        <b>{item.count}</b>
                      </button>
                    );
                  })}
                </div>
              </div>
            ) : null}

            {report.repeatedPhrases.length > 0 ? (
              <div className="hw-sm-ins-sub">
                <div className="hw-sm-ins-sub__head">
                  <h5>Repeated phrases</h5>
                  <InsightTip label="Repeated phrases" text={METRIC_TIPS.phrases} />
                </div>
                <div className="hw-sm-ins-chips">
                  {report.repeatedPhrases.slice(0, 6).map((item) => {
                    const on = isSameFilter(activeFilter, { kind: "repeated_phrase", value: item.phrase });
                    return (
                      <button
                        key={item.phrase}
                        type="button"
                        className={`hw-sm-ins-chip${on ? " is-on" : ""}`}
                        aria-pressed={on}
                        onClick={() => toggleFilter("repeated_phrase", item.phrase)}
                      >
                        <span>{item.phrase}</span>
                        <b>{item.count}</b>
                      </button>
                    );
                  })}
                </div>
              </div>
            ) : null}

            {report.wordFrequency.length > 0 ? (
              <div className="hw-sm-ins-sub">
                <div className="hw-sm-ins-sub__head">
                  <h5>Top words</h5>
                  <InsightTip label="Top words" text={METRIC_TIPS.topWords} />
                </div>
                <div className="hw-sm-ins-chips">
                  {report.wordFrequency.slice(0, 8).map((item) => (
                    <span key={item.word} className="hw-sm-ins-chip is-static">
                      <span>{item.word}</span>
                      <b>{item.count}</b>
                    </span>
                  ))}
                </div>
              </div>
            ) : null}

            {report.sentenceOpeners.length > 0 ? (
              <div className="hw-sm-ins-sub">
                <div className="hw-sm-ins-sub__head">
                  <h5>Openers</h5>
                  <InsightTip label="Openers" text={METRIC_TIPS.openers} />
                </div>
                <div className="hw-sm-ins-chips">
                  {report.sentenceOpeners.slice(0, 6).map((item) => {
                    const on = isSameFilter(activeFilter, { kind: "opener", value: item.opener });
                    return (
                      <button
                        key={item.opener}
                        type="button"
                        className={`hw-sm-ins-chip${on ? " is-on" : ""}`}
                        aria-pressed={on}
                        onClick={() => toggleFilter("opener", item.opener)}
                      >
                        <span>{item.opener}</span>
                        <b>{item.count}</b>
                      </button>
                    );
                  })}
                </div>
              </div>
            ) : null}
          </div>
        ) : null}

        {/* 6. Index & Watch List */}
        <div className="hw-sm-ins-group">
          <div className="hw-sm-ins-head">
            <h4>Index &amp; Watch List</h4>
          </div>

          {report.indexChecks.unlinkedMentions.length > 0 ? (
            <div className="hw-sm-ins-sub">
              <div className="hw-sm-ins-sub__head">
                <h5>Unlinked entries</h5>
                <InsightTip label="Unlinked entries" text={METRIC_TIPS.unlinked} />
              </div>
              <ul className="hw-sm-ins-list">
                {report.indexChecks.unlinkedMentions.map((item) => {
                  const on = isSameFilter(activeFilter, { kind: "unlinked_entity", value: String(item.entityId) });
                  return (
                    <li key={item.entityId} className="hw-sm-ins-row">
                      <button
                        type="button"
                        className={`hw-sm-ins-row__main${on ? " is-on" : ""}`}
                        aria-pressed={on}
                        onClick={() => toggleFilter("unlinked_entity", String(item.entityId))}
                      >
                        <span>{item.name}</span>
                        <b>{item.count}</b>
                      </button>
                      <button
                        type="button"
                        className="hw-sm-btn hw-sm-ins-linkbtn"
                        onClick={() => handleQuickLink(item.entityId)}
                      >
                        Link
                      </button>
                    </li>
                  );
                })}
              </ul>
            </div>
          ) : null}

          {report.indexChecks.nearMisses.length > 0 ? (
            <div className="hw-sm-ins-sub">
              <div className="hw-sm-ins-sub__head">
                <h5>Near-miss spellings</h5>
                <InsightTip label="Near-miss spellings" text={METRIC_TIPS.nearMiss} />
              </div>
              <ul className="hw-sm-ins-list">
                {report.indexChecks.nearMisses.map((item) => {
                  const on = isSameFilter(activeFilter, { kind: "near_miss_entity", value: item.found });
                  return (
                    <li key={`${item.found}-${item.suggestedEntityId}`} className="hw-sm-ins-row">
                      <button
                        type="button"
                        className={`hw-sm-ins-row__main${on ? " is-on" : ""}`}
                        aria-pressed={on}
                        onClick={() => toggleFilter("near_miss_entity", item.found)}
                      >
                        <span>{item.found} → {item.suggestedName}</span>
                      </button>
                    </li>
                  );
                })}
              </ul>
            </div>
          ) : null}

          <div className="hw-sm-ins-sub">
            <div className="hw-sm-ins-sub__head">
              <h5>Watch list</h5>
              <InsightTip label="Watch list" text={METRIC_TIPS.watchList} />
            </div>
            <form
              className="hw-sm-ins-watchform"
              onSubmit={(event) => {
                event.preventDefault();
                addWatchWord();
              }}
            >
              <input
                type="text"
                value={watchDraft}
                maxLength={40}
                placeholder="Word or phrase"
                aria-label="Add watch word"
                onChange={(event) => setWatchDraft(event.target.value)}
              />
              <button type="submit" className="hw-sm-btn">Add</button>
            </form>
            {watchWords.length > 0 ? (
              <div className="hw-sm-ins-chips">
                {watchWords.map((word) => {
                  const match = report.serialCraft.watchWords.items.find((item) => item.word === word);
                  const count = match?.count ?? 0;
                  const on = isSameFilter(activeFilter, { kind: "watch_word", value: word });
                  return (
                    <span key={word} className={`hw-sm-ins-watchchip${on ? " is-on" : ""}`}>
                      <button
                        type="button"
                        className="hw-sm-ins-watchchip__hit"
                        aria-pressed={on}
                        disabled={count === 0}
                        onClick={() => toggleFilter("watch_word", word)}
                      >
                        <span>{word}</span>
                        <b>{count}</b>
                      </button>
                      <button
                        type="button"
                        className="hw-sm-ins-watchchip__del"
                        aria-label={`Remove ${word}`}
                        onClick={() => removeWatchWord(word)}
                      >
                        ×
                      </button>
                    </span>
                  );
                })}
              </div>
            ) : null}
          </div>
        </div>

        {/* Guidebook reference link */}
        <div className="hw-sm-ins-footer">
          <a
            href={guidebookUrl}
            target="_blank"
            rel="noopener noreferrer"
            className="hw-sm-ins-guide-link"
          >
            Writing Insights Guidebook ↗
          </a>
        </div>
      </div>
    </section>
  );
}
