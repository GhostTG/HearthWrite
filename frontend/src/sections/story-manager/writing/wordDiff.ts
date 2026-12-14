export type DiffChunk = {
  type: "same" | "add" | "del";
  text: string;
};

export function htmlToPlainText(html: string): string {
  return (html || "")
    .replace(/<\/(p|div|h[1-6]|li|blockquote)>/gi, "\n")
    .replace(/<br\s*\/?>/gi, "\n")
    .replace(/<[^>]+>/g, " ")
    .replace(/&nbsp;/gi, " ")
    .replace(/&amp;/gi, "&")
    .replace(/&lt;/gi, "<")
    .replace(/&gt;/gi, ">")
    .replace(/&quot;/gi, "\"")
    .replace(/&#39;/gi, "'")
    .replace(/[ \t]+/g, " ")
    .replace(/[ \t]*\n[ \t]*/g, "\n")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
}

function tokenize(text: string): string[] {
  return text.trim() ? text.trim().split(/\s+/) : [];
}

/**
 * Deterministic word-level LCS diff with bounded complexity for long chapters.
 */
export function diffWords(olderText: string, currentText: string): DiffChunk[] {
  const a = tokenize(olderText);
  const b = tokenize(currentText);
  if (!a.length && !b.length) return [];
  if (!a.length) return [{ type: "add", text: b.join(" ") }];
  if (!b.length) return [{ type: "del", text: a.join(" ") }];

  // Trim common prefix and suffix first for O(1) fast path on small edits
  let prefix = 0;
  while (prefix < a.length && prefix < b.length && a[prefix] === b[prefix]) prefix += 1;
  let suffix = 0;
  while (
    suffix < a.length - prefix &&
    suffix < b.length - prefix &&
    a[a.length - 1 - suffix] === b[b.length - 1 - suffix]
  ) {
    suffix += 1;
  }

  const chunks: DiffChunk[] = [];
  const push = (type: DiffChunk["type"], words: string[]) => {
    if (!words.length) return;
    const text = words.join(" ");
    const last = chunks[chunks.length - 1];
    if (last && last.type === type) last.text += ` ${text}`;
    else chunks.push({ type, text });
  };

  push("same", a.slice(0, prefix));
  const midA = a.slice(prefix, a.length - suffix);
  const midB = b.slice(prefix, b.length - suffix);

  if (midA.length * midB.length > 180000) {
    // Fallback for massive divergent chapters to keep UI instant
    push("del", midA);
    push("add", midB);
  } else if (midA.length || midB.length) {
    const m = midA.length;
    const n = midB.length;
    const dp = Array.from({ length: m + 1 }, () => new Uint16Array(n + 1));
    for (let i = m - 1; i >= 0; i -= 1) {
      for (let j = n - 1; j >= 0; j -= 1) {
        dp[i][j] = midA[i] === midB[j] ? dp[i + 1][j + 1] + 1 : Math.max(dp[i + 1][j], dp[i][j + 1]);
      }
    }
    let i = 0;
    let j = 0;
    while (i < m && j < n) {
      if (midA[i] === midB[j]) {
        push("same", [midA[i]]);
        i += 1;
        j += 1;
      } else if (dp[i + 1][j] >= dp[i][j + 1]) {
        push("del", [midA[i]]);
        i += 1;
      } else {
        push("add", [midB[j]]);
        j += 1;
      }
    }
    if (i < m) push("del", midA.slice(i));
    if (j < n) push("add", midB.slice(j));
  }

  push("same", a.slice(a.length - suffix));
  return chunks;
}
