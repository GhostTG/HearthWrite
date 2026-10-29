export function formatCompact(n: number): string {
  if (!Number.isFinite(n) || n <= 0) return "0";
  if (n >= 1000) {
    const digits = n >= 10000 ? 0 : 1;
    return `${(n / 1000).toFixed(digits).replace(/\.0$/, "")}k`;
  }
  return String(Math.round(n));
}

/** "1 read", "12 reads", "1.2k reads". Singular only when the shown number is exactly 1. */
export function countLabel(n: number, one: string, many = `${one}s`): string {
  const shown = formatCompact(n);
  return `${shown} ${shown === "1" ? one : many}`;
}

/** Group a homepage updated_label into the Room latest day bands. */

/** True when the URL looks like a real uploaded cover (not stock red-book / placeholder). */
export function isRealCover(url: string | null | undefined): boolean {
  const u = (url || "").trim().toLowerCase();
  if (!u) return false;
  const needles = [
    "generic-book-placeholder",
    "generic-book",
    "book-placeholder",
    "via.placeholder.com",
    "placehold.co",
    "placekitten.com",
    "picsum.photos",
  ];
  return !needles.some((n) => u.includes(n));
}

export function updateDayBucket(label: string | undefined): "Today" | "Yesterday" | "Earlier" {
  const text = (label || "").trim().toLowerCase();
  if (!text) return "Earlier";
  if (text.includes("yesterday") || text === "1 day ago" || text.startsWith("1 day")) return "Yesterday";
  if (
    text.includes("just now") ||
    text.includes("second") ||
    text.includes("min") ||
    text.includes("hour")
  ) {
    return "Today";
  }
  return "Earlier";
}

/** Titles arrive with WordPress HTML entities (curly-quote entities and &amp;). Decode for plain-text spots. */
export function decodeTitle(title: string): string {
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

  let name = decoded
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

/** Drop a leading lone Roman-numeral / number line from chapter prose. */
export function stripLeadingNumeralLine(text: string): string {
  if (!text) return text;
  return text.replace(/^(?:[ivxlcdm]+|[0-9]+)\s*(?:\r?\n)+/i, "").trimStart();
}
