const SPOILER_RE = /(\|\|[^|\r\n]{1,600}?\|\||>![^\r\n]{1,600}?!<)/g;

export type SpoilerSegment = { spoiler: boolean; text: string };

export function tokenizeSpoilers(text: string): SpoilerSegment[] {
  if (!text) return [];
  if (!text.includes("||") && !text.includes("!<")) {
    return [{ spoiler: false, text }];
  }
  const out: SpoilerSegment[] = [];
  for (const part of text.split(SPOILER_RE)) {
    if (!part) continue;
    if (part.startsWith("||") && part.endsWith("||") && part.length > 4) {
      out.push({ spoiler: true, text: part.slice(2, -2) });
    } else if (part.startsWith(">!") && part.endsWith("!<") && part.length > 4) {
      out.push({ spoiler: true, text: part.slice(2, -2) });
    } else {
      out.push({ spoiler: false, text: part });
    }
  }
  return out;
}
