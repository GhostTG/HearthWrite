import type { DirectMessage } from "../../types/social";
export type UiMessage = DirectMessage & { pending?: boolean; failed?: boolean; tempId?: string };
const GROUP_MS = 300000;
export const CTX_MENU_W = 148, CTX_MENU_H = 88, CTX_MENU_PAD = 8, LONG_PRESS_MS = 500, LONG_PRESS_MOVE_PX = 10;
export type ContextMenuState = { msg: UiMessage; x: number; y: number };
export function autoSizeTextarea(el: HTMLTextAreaElement, maxPx: number) {
  if (typeof CSS !== "undefined" && CSS.supports?.("field-sizing", "content")) return;
  el.style.height = "auto";
  el.style.height = `${Math.min(el.scrollHeight, maxPx)}px`;
}
export function syncConversationToUrl(id: number, withUserId = 0) {
  const url = new URL(window.location.href), sp = url.searchParams;
  if (id > 0) { sp.set("c", String(id)); sp.delete("u"); }
  else { sp.delete("c"); if (withUserId > 0) sp.set("u", String(withUserId)); else sp.delete("u"); }
  window.history.replaceState({}, "", `${url.pathname}${sp.toString() ? `?${sp}` : ""}${url.hash}`);
}
function parseTs(m: UiMessage): number {
  const v = m.created_at_iso ? Date.parse(m.created_at_iso) : NaN;
  if (!Number.isNaN(v)) return v;
  const t = m.created_at ? Date.parse(String(m.created_at).replace(" ", "T")) : NaN;
  return Number.isNaN(t) ? 0 : t;
}
const dayKey = (ts: number) => { if (!ts) return ""; const d = new Date(ts); return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`; };
function dayLabel(ts: number): string {
  if (!ts) return "";
  const d = new Date(ts), n = new Date();
  const diff = new Date(n.getFullYear(), n.getMonth(), n.getDate()).getTime() - new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  if (diff === 0) return "Today";
  if (diff === 86400000) return "Yesterday";
  return d.toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" });
}
export function formatTime(m: UiMessage): string {
  if (m.created_at_relative) return m.created_at_relative;
  const ts = parseTs(m);
  return ts ? new Date(ts).toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" }) : (m.created_at || "");
}
export function fullTimestamp(m: UiMessage): string {
  const ts = parseTs(m);
  return ts ? new Date(ts).toLocaleString() : (m.created_at || "");
}
type BubbleRow = { kind: "day"; key: string; label: string } | { kind: "msg"; key: string; msg: UiMessage; cont: boolean; showTime: boolean };
export function buildRows(messages: UiMessage[]): BubbleRow[] {
  const rows: BubbleRow[] = [];
  let prev: UiMessage | null = null, prevDay = "", lastIdx = -1, prevTs = 0;
  for (const m of messages) {
    const ts = parseTs(m), dk = dayKey(ts);
    if (dk && dk !== prevDay) { rows.push({ kind: "day", key: `day-${dk}`, label: dayLabel(ts) }); prevDay = dk; prev = null; lastIdx = -1; }
    const cont = !!(prev && prev.sender_id === m.sender_id && prev.mine === m.mine && !prev.pending && !m.pending && ts && prevTs && ts - prevTs <= GROUP_MS);
    if (cont && lastIdx >= 0) { const p = rows[lastIdx]; if (p?.kind === "msg" && !p.msg.pending && !p.msg.failed) p.showTime = false; }
    rows.push({ kind: "msg", key: m.tempId || String(m.id), msg: m, cont, showTime: true });
    lastIdx = rows.length - 1; prev = m; prevTs = ts;
  }
  return rows;
}

