const BLOCK_START = /^<(p|div|h[1-6]|ul|ol|blockquote|pre)(?:\s[^<>]*)?>/i;
const BLOCK_END = /(?:<\/(?:p|div|h[1-6]|ul|ol|blockquote|pre)>|<hr\s*\/?>)$/i;
const HR_START = /^<hr\s*\/?>/i;

function escapeHtml(text: string): string {
  return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}

/** True when a stored note body is structured block HTML (TipTap/rich text), not plain text. */
export function isNoteHtml(body: string): boolean {
  const trimmed = body.trim();
  if (!trimmed) return false;
  if (HR_START.test(trimmed)) return BLOCK_END.test(trimmed);
  const open = BLOCK_START.exec(trimmed);
  if (!open || !BLOCK_END.test(trimmed)) return false;
  return new RegExp(`</${open[1]}>`, "i").test(trimmed);
}

/** Converts a stored note body (plain text or TipTap HTML) into safe HTML for TipTap. */
export function noteHtml(body: string): string {
  if (isNoteHtml(body)) return body;
  return `<p>${body.split(/\r?\n/).map(escapeHtml).join("<br>")}</p>`;
}
