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
