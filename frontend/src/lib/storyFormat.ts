/** Story text helpers shared by Collections H3 and the story cards. */

/** Titles arrive with WordPress HTML entities (curly-quote entities and &amp;). Decode for plain-text spots. */
function decodeTitle(title: string): string {
  if (!title || !title.includes("&")) return title;
  if (typeof document === "undefined") return title;
  const el = document.createElement("textarea");
  el.innerHTML = title;
  return el.value;
}

/** Decode; strip trailing ellipses/punct at END only so CSS clamp does not read "Buchanan.…". */
export function overlayBlurb(raw: string | null | undefined): string {
  let text = decodeTitle((raw || "").trim());
  if (!text) return "";
  text = text.replace(/\s+/g, " ").trim();
  // Trailing only (incl. single period / !?): never touch mid-text.
  text = text.replace(/(?:[,;:!\s]*\u2026|[,;:!\s]*\.{2,}|[,;:!?.\s]+)$/u, "").trim();
  return text;
}

/** Parse a Roman numeral string to an integer, or null if not Roman. */
function romanToInt(raw: string): number | null {
  const s = raw.trim().toLowerCase();
  if (!s || !/^[ivxlcdm]+$/.test(s)) return null;
  const map: Record<string, number> = { i: 1, v: 5, x: 10, l: 50, c: 100, d: 500, m: 1000 };
  let total = 0;
  let prev = 0;
  for (let i = s.length - 1; i >= 0; i -= 1) {
    const v = map[s[i]] || 0;
    total += v < prev ? -v : v;
    prev = v;
  }
  return total > 0 ? total : null;
}

function toArabicChapterNumber(raw: string | number | null | undefined): string {
  if (raw == null || raw === "") return "";
  const s = String(raw).trim();
  if (!s) return "";
  if (/^[0-9]+$/.test(s)) return s;
  const roman = romanToInt(s);
  if (roman != null) return String(roman);
  const m = s.match(/([0-9]+|[ivxlcdm]+)/i);
  if (!m) return "";
  if (/^[0-9]+$/.test(m[1])) return m[1];
  const r = romanToInt(m[1]);
  return r != null ? String(r) : "";
}

export type ChapterDisplayOptions = {
  /** When the title is only a numeral / "Chapter N", either hide or show "Chapter {arabic}". Default arabic. */
  ifNumericOnly?: "hide" | "arabic";
};

/** Strip official chapter numbering; keep the chapter name only. */
export function chapterDisplayName(
  raw: string | undefined | null,
  fallbackNumber?: number | string | null,
  opts?: ChapterDisplayOptions,
): string {
  const mode = opts?.ifNumericOnly ?? "arabic";
  const decoded = (raw || "").replace(/\u00a0/g, " ").trim();
  if (!decoded) {
    if (mode === "hide") return "";
    const n = toArabicChapterNumber(fallbackNumber);
    return n ? `Chapter ${n}` : "";
  }

  const inferredMatch = decoded.match(/^(?:(?:chapter|ch\.?)\s*)?([0-9]+|[ivxlcdm]+)\b/i);
  const inferredRaw =
    fallbackNumber != null && fallbackNumber !== ""
      ? String(fallbackNumber).trim()
      : inferredMatch
        ? inferredMatch[1]
        : "";

  const name = decoded
    .replace(/^(?:chapter|ch\.?)\s*(?:[0-9]+|[ivxlcdm]+)\s*(?:[:.\-–—]\s*)?/i, "")
    .replace(/^(?:[ivxlcdm]+|[0-9]+)\s*(?:[:.\-–—]\s*)+/i, "")
    .replace(/^(?:[ivxlcdm]+|[0-9]+)$/i, "")
    .replace(/^[\s:.\-–—]+/, "")
    .trim();

  if (!name) {
    if (mode === "hide") return "";
    const n = toArabicChapterNumber(inferredRaw) || toArabicChapterNumber(fallbackNumber);
    return n ? `Chapter ${n}` : "";
  }
  return name;
}
