import type { Node as ProseMirrorNode } from "@tiptap/pm/model";
import type { Editor } from "@tiptap/react";

export type MatchRange = { from: number; to: number };
export type FindOptions = { caseSensitive?: boolean; wholeWord?: boolean };

function escapeRegExp(value: string) {
  return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

export function buildFindRegex(query: string, options: FindOptions = {}): RegExp | null {
  if (!query) return null;
  const escaped = escapeRegExp(query);
  const pattern = options.wholeWord ? `\\b${escaped}\\b` : escaped;
  return new RegExp(pattern, options.caseSensitive ? "g" : "gi");
}

/**
 * Collect ProseMirror character ranges for all matches inside text nodes only,
 * leaving atom nodes (such as @-mentions) untouched.
 */
export function findTextMatches(
  segments: { text: string; pos: number }[],
  query: string,
  options: FindOptions = {},
): MatchRange[] {
  const regex = buildFindRegex(query, options);
  if (!regex) return [];
  const matches: MatchRange[] = [];
  for (const seg of segments) {
    regex.lastIndex = 0;
    let m: RegExpExecArray | null;
    while ((m = regex.exec(seg.text)) !== null) {
      if (m[0].length === 0) {
        regex.lastIndex += 1;
        continue;
      }
      matches.push({ from: seg.pos + m.index, to: seg.pos + m.index + m[0].length });
    }
  }
  return matches;
}

export function findDocMatches(doc: ProseMirrorNode, query: string, options: FindOptions = {}): MatchRange[] {
  const segments: { text: string; pos: number }[] = [];
  doc.descendants((node, pos) => {
    if (node.isText && node.text) {
      segments.push({ text: node.text, pos });
    }
  });
  return findTextMatches(segments, query, options);
}

export function selectMatch(editor: Editor, match: MatchRange) {
  editor.chain().focus().setTextSelection({ from: match.from, to: match.to }).scrollIntoView().run();
}

export function replaceSingleMatch(editor: Editor, match: MatchRange, replacement: string) {
  editor.chain().focus().insertContentAt({ from: match.from, to: match.to }, replacement).run();
}

export function replaceAllDocMatches(editor: Editor, query: string, replacement: string, options: FindOptions = {}): number {
  const matches = findDocMatches(editor.state.doc, query, options);
  if (!matches.length) return 0;
  const tr = editor.state.tr;
  for (let i = matches.length - 1; i >= 0; i -= 1) {
    const { from, to } = matches[i];
    tr.insertText(replacement, from, to);
  }
  editor.view.dispatch(tr);
  return matches.length;
}
