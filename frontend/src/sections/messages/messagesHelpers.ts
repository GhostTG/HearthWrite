import type { DirectMessage } from "../../types/social";

export type UiMessage = DirectMessage & {
  pending?: boolean;
  failed?: boolean;
  tempId?: string;
};

const GROUP_MS = 5 * 60 * 1000;
export const CTX_MENU_W = 148;
export const CTX_MENU_H = 88;
export const CTX_MENU_PAD = 8;
export const LONG_PRESS_MS = 500;
export const LONG_PRESS_MOVE_PX = 10;

export type ContextMenuState = {
  msg: UiMessage;
  x: number;
  y: number;
};

export function autoSizeTextarea(el: HTMLTextAreaElement, maxPx: number) {
  if (typeof CSS !== "undefined" && typeof CSS.supports === "function" && CSS.supports("field-sizing", "content")) {
    return;
  }
  el.style.height = "auto";
  el.style.height = `${Math.min(el.scrollHeight, maxPx)}px`;
}

export function syncConversationToUrl(id: number, withUserId = 0) {
  const url = new URL(window.location.href);
  if (id > 0) {
    url.searchParams.set("c", String(id));
    url.searchParams.delete("u");
  } else {
    url.searchParams.delete("c");
    if (withUserId > 0) url.searchParams.set("u", String(withUserId));
    else url.searchParams.delete("u");
  }
  const next = `${url.pathname}${url.searchParams.toString() ? `?${url.searchParams}` : ""}${url.hash}`;
  window.history.replaceState({}, "", next);
}

function parseTs(m: UiMessage): number {
  if (m.created_at_iso) {
    const iso = Date.parse(m.created_at_iso);
    if (!Number.isNaN(iso)) return iso;
  }
  if (m.created_at) {
    const t = Date.parse(String(m.created_at).replace(" ", "T"));
    if (!Number.isNaN(t)) return t;
  }
  return 0;
}

function dayKey(ts: number): string {
  if (!ts) return "";
  const d = new Date(ts);
  return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`;
}

function dayLabel(ts: number): string {
  if (!ts) return "";
  const d = new Date(ts);
  const now = new Date();
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
  const day = new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  const diff = today - day;
  if (diff === 0) return "Today";
  if (diff === 86400000) return "Yesterday";
  try {
    return d.toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" });
  } catch {
    return dayKey(ts);
  }
}

export function formatTime(m: UiMessage): string {
  if (m.created_at_relative) return m.created_at_relative;
  const ts = parseTs(m);
  if (!ts) return m.created_at || "";
  try {
    return new Date(ts).toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });
  } catch {
    return m.created_at || "";
  }
}

export function fullTimestamp(m: UiMessage): string {
  const ts = parseTs(m);
  if (!ts) return m.created_at || "";
  try {
    return new Date(ts).toLocaleString();
  } catch {
    return m.created_at || "";
  }
}

type BubbleRow =
  | { kind: "day"; key: string; label: string }
  | { kind: "msg"; key: string; msg: UiMessage; cont: boolean; showTime: boolean };

export function buildRows(messages: UiMessage[]): BubbleRow[] {
  const rows: BubbleRow[] = [];
  let prev: UiMessage | null = null;
  let prevDay = "";
  let lastMsgIndex = -1;
  for (const m of messages) {
    const ts = parseTs(m);
    const dk = dayKey(ts);
    if (dk && dk !== prevDay) {
      rows.push({ kind: "day", key: `day-${dk}`, label: dayLabel(ts) });
      prevDay = dk;
      prev = null;
      lastMsgIndex = -1;
    }
    const cont = !!(
      prev &&
      prev.sender_id === m.sender_id &&
      prev.mine === m.mine &&
      !prev.pending &&
      !m.pending &&
      ts &&
      parseTs(prev) &&
      ts - parseTs(prev) <= GROUP_MS
    );
    if (cont && lastMsgIndex >= 0) {
      const prior = rows[lastMsgIndex];
      if (prior && prior.kind === "msg" && !prior.msg.pending && !prior.msg.failed) {
        prior.showTime = false;
      }
    }
    rows.push({
      kind: "msg",
      key: m.tempId || String(m.id),
      msg: m,
      cont,
      showTime: true,
    });
    lastMsgIndex = rows.length - 1;
    prev = m;
  }
  return rows;
}

