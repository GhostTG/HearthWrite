import { Extension } from "@tiptap/core";
import type { Editor } from "@tiptap/react";
import type { Node as ProseMirrorNode } from "@tiptap/pm/model";
import { Plugin, PluginKey } from "@tiptap/pm/state";
import { Decoration, DecorationSet } from "@tiptap/pm/view";
import type { HighlightTone, TextSpan } from "./insights/types";

type ResolvedRange = {
  from: number;
  to: number;
  tone: HighlightTone;
  label?: string;
};

type InsightsHighlightPluginState = {
  spans: TextSpan[];
  activeIndex: number;
  ranges: ResolvedRange[];
  decorations: DecorationSet;
};

type InsightsHighlightMeta =
  | { type: "set"; spans: TextSpan[]; activeIndex?: number }
  | { type: "focus"; activeIndex: number }
  | { type: "clear" };

export const insightsHighlightKey = new PluginKey<InsightsHighlightPluginState>("hwInsightsHighlight");

type ParagraphEntry = {
  text: string;
  posMap: number[];
};

type DocIndex = {
  paragraphs: ParagraphEntry[];
  fullText: string;
  fullPosMap: number[];
};

function buildDocIndex(doc: ProseMirrorNode): DocIndex {
  const paragraphs: ParagraphEntry[] = [];

  doc.descendants((node, pos) => {
    if (!node.isTextblock) return true;
    let text = "";
    const posMap: number[] = [];

    node.descendants((child, relPos) => {
      const absPos = pos + 1 + relPos;
      if (child.isText && child.text) {
        for (let i = 0; i < child.text.length; i += 1) {
          text += child.text[i];
          posMap.push(absPos + i);
        }
        return false;
      }
      if (child.type.name === "hardBreak") {
        text += "\n";
        posMap.push(absPos);
        return false;
      }
      if (child.isInline && child.isAtom) {
        const raw = String(child.attrs?.label || child.attrs?.name || "").trim();
        if (raw) {
          for (let i = 0; i < raw.length; i += 1) {
            text += raw[i];
            posMap.push(-1);
          }
        }
        return false;
      }
      return true;
    });

    if (text.trim().length > 0) {
      paragraphs.push({ text, posMap });
    }
    return false;
  });

  let fullText = "";
  const fullPosMap: number[] = [];
  for (let i = 0; i < paragraphs.length; i += 1) {
    if (i > 0) {
      fullText += "\n";
      fullPosMap.push(-1);
    }
    fullText += paragraphs[i].text;
    for (const p of paragraphs[i].posMap) {
      fullPosMap.push(p);
    }
  }

  return { paragraphs, fullText, fullPosMap };
}

function findNearest(haystackLower: string, needleLower: string, hint: number): number {
  if (!needleLower) return -1;
  let best = -1;
  let bestDist = Infinity;
  let cursor = 0;
  while (cursor <= haystackLower.length - needleLower.length) {
    const found = haystackLower.indexOf(needleLower, cursor);
    if (found === -1) break;
    const dist = Math.abs(found - hint);
    if (dist < bestDist) {
      bestDist = dist;
      best = found;
    }
    if (dist === 0) break;
    cursor = found + 1;
  }
  return best;
}

function mapSlice(posMap: number[], start: number, end: number, maxPos: number): { from: number; to: number } | null {
  let from = -1;
  let to = -1;
  const clampedStart = Math.max(0, start);
  const clampedEnd = Math.min(posMap.length, end);
  for (let i = clampedStart; i < clampedEnd; i += 1) {
    const mapped = posMap[i];
    if (mapped !== undefined && mapped >= 0) {
      if (from === -1) from = mapped;
      to = mapped + 1;
    }
  }
  if (from >= 0 && to > from && to <= maxPos) {
    return { from, to };
  }
  return null;
}

function resolveRanges(doc: ProseMirrorNode, spans: TextSpan[]): ResolvedRange[] {
  if (!spans.length) return [];
  const { paragraphs, fullText, fullPosMap } = buildDocIndex(doc);
  if (!fullText) return [];

  const fullLower = fullText.toLowerCase();
  const paraLowers = paragraphs.map((p) => p.text.toLowerCase());
  const maxPos = doc.content.size;
  const resolved: ResolvedRange[] = [];

  for (const span of spans) {
    const needle = span.needle || "";
    const needleLower = needle.toLowerCase();
    const tone: HighlightTone = span.tone || "ember";
    let mapped: { from: number; to: number } | null = null;

    // 1. Exact or nearest match within the target paragraph
    const para = paragraphs[span.paragraphIndex];
    if (para && needleLower) {
      const pLower = paraLowers[span.paragraphIndex];
      const off = Math.max(0, span.paragraphOffset);
      if (pLower.slice(off, off + needleLower.length) === needleLower) {
        mapped = mapSlice(para.posMap, off, off + needleLower.length, maxPos);
      } else {
        const idx = findNearest(pLower, needleLower, off);
        if (idx !== -1) {
          mapped = mapSlice(para.posMap, idx, idx + needleLower.length, maxPos);
        }
      }
    } else if (para && !needleLower && span.to > span.from) {
      const len = span.to - span.from;
      const off = Math.max(0, span.paragraphOffset);
      mapped = mapSlice(para.posMap, off, off + len, maxPos);
    }

    // 2. Fallback to full plain-text offsets / nearest match
    if (!mapped) {
      const start = Math.max(0, Math.min(fullText.length, Math.floor(span.from)));
      const end = Math.max(start, Math.min(fullText.length, Math.floor(span.to)));
      if (needleLower) {
        if (fullLower.slice(start, end) === needleLower) {
          mapped = mapSlice(fullPosMap, start, end, maxPos);
        } else {
          const idx = findNearest(fullLower, needleLower, start);
          if (idx !== -1) {
            mapped = mapSlice(fullPosMap, idx, idx + needleLower.length, maxPos);
          }
        }
      } else if (end > start) {
        mapped = mapSlice(fullPosMap, start, end, maxPos);
      }
    }

    if (mapped) {
      resolved.push({
        from: mapped.from,
        to: mapped.to,
        tone,
        label: span.label,
      });
    }
  }

  return resolved;
}

function buildDecorations(doc: ProseMirrorNode, ranges: ResolvedRange[], activeIndex: number): DecorationSet {
  if (!ranges.length) return DecorationSet.empty;
  const decos = ranges.map((range, idx) =>
    Decoration.inline(range.from, range.to, {
      class: `hw-sm-insight-hl is-${range.tone}${idx === activeIndex ? " is-current" : ""}`,
      ...(range.label ? { "data-insight-label": range.label } : {}),
    }),
  );
  return DecorationSet.create(doc, decos);
}

const EMPTY_STATE: InsightsHighlightPluginState = {
  spans: [],
  activeIndex: -1,
  ranges: [],
  decorations: DecorationSet.empty,
};

export const InsightsHighlight = Extension.create({
  name: "hwInsightsHighlight",

  addProseMirrorPlugins() {
    return [
      new Plugin<InsightsHighlightPluginState>({
        key: insightsHighlightKey,
        state: {
          init: () => EMPTY_STATE,
          apply(tr, prev, _oldState, newState) {
            const meta = tr.getMeta(insightsHighlightKey) as InsightsHighlightMeta | undefined;
            if (meta?.type === "clear") {
              return EMPTY_STATE;
            }
            if (meta?.type === "set") {
              const ranges = resolveRanges(newState.doc, meta.spans);
              const activeIndex =
                ranges.length > 0 && typeof meta.activeIndex === "number" && meta.activeIndex >= 0
                  ? meta.activeIndex % ranges.length
                  : -1;
              return {
                spans: meta.spans,
                activeIndex,
                ranges,
                decorations: buildDecorations(newState.doc, ranges, activeIndex),
              };
            }
            if (meta?.type === "focus") {
              if (!prev.ranges.length) return prev;
              const nextIndex = ((meta.activeIndex % prev.ranges.length) + prev.ranges.length) % prev.ranges.length;
              return {
                ...prev,
                activeIndex: nextIndex,
                decorations: buildDecorations(newState.doc, prev.ranges, nextIndex),
              };
            }
            if (tr.docChanged && prev.ranges.length > 0) {
              const mappedRanges: ResolvedRange[] = [];
              for (const range of prev.ranges) {
                const from = tr.mapping.map(range.from, 1);
                const to = tr.mapping.map(range.to, -1);
                if (from >= 0 && to > from && to <= newState.doc.content.size) {
                  mappedRanges.push({ ...range, from, to });
                }
              }
              const nextActive =
                prev.activeIndex >= 0 && mappedRanges.length > 0
                  ? Math.min(prev.activeIndex, mappedRanges.length - 1)
                  : -1;
              return {
                ...prev,
                activeIndex: nextActive,
                ranges: mappedRanges,
                decorations: prev.decorations.map(tr.mapping, tr.doc),
              };
            }
            return prev;
          },
        },
        props: {
          decorations(state) {
            return insightsHighlightKey.getState(state)?.decorations ?? DecorationSet.empty;
          },
        },
      }),
    ];
  },
});

function scrollRangeIntoView(editor: Editor, from: number) {
  try {
    const dom = editor.view.domAtPos(from);
    const node = dom.node instanceof HTMLElement ? dom.node : dom.node.parentElement;
    if (node) {
      node.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  } catch {
    /* position not yet rendered */
  }
}

export function setInsightHighlights(
  editor: Editor | null,
  spans: TextSpan[],
  activeIndex = -1,
): number {
  if (!editor || editor.isDestroyed) return 0;
  const tr = editor.state.tr.setMeta(insightsHighlightKey, {
    type: "set",
    spans,
    activeIndex,
  } satisfies InsightsHighlightMeta);
  editor.view.dispatch(tr);
  const next = insightsHighlightKey.getState(editor.state);
  if (next && next.activeIndex >= 0 && next.ranges[next.activeIndex]) {
    scrollRangeIntoView(editor, next.ranges[next.activeIndex].from);
  }
  return next?.ranges.length ?? 0;
}

export function clearInsightHighlights(editor: Editor | null): void {
  if (!editor || editor.isDestroyed) return;
  const current = insightsHighlightKey.getState(editor.state);
  if (!current || current.ranges.length === 0) return;
  const tr = editor.state.tr.setMeta(insightsHighlightKey, {
    type: "clear",
  } satisfies InsightsHighlightMeta);
  editor.view.dispatch(tr);
}

export function focusInsightHighlight(
  editor: Editor | null,
  index: number,
): { index: number; total: number } | null {
  if (!editor || editor.isDestroyed) return null;
  const current = insightsHighlightKey.getState(editor.state);
  if (!current || !current.ranges.length) return null;
  const total = current.ranges.length;
  const normalized = ((index % total) + total) % total;
  const tr = editor.state.tr.setMeta(insightsHighlightKey, {
    type: "focus",
    activeIndex: normalized,
  } satisfies InsightsHighlightMeta);
  editor.view.dispatch(tr);
  const next = insightsHighlightKey.getState(editor.state);
  const target = next?.ranges[normalized];
  if (target) scrollRangeIntoView(editor, target.from);
  return { index: normalized, total };
}
