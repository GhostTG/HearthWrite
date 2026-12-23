import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { FormEvent, MouseEvent as ReactMouseEvent, TouchEvent as ReactTouchEvent } from "react";
import { createPortal } from "react-dom";
import { EmberField } from "../../components/EmberField";
import { SocialSideNav } from "../../components/SocialSideNav";
import { useToast } from "../../components/useToast";
import { fetchCommunitiesDiscovery } from "../../islands/communities/fetchCommunities";
import type { WpMessagesBootstrap } from "../../islands/messages/bootstrap";
import { deleteMessage, editMessage, fetchMessages, sendMessage } from "../../islands/messages/fetchMessages";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { IconButton } from "../../primitives/IconButton";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CommunityDTO, DirectMessage, MessagesPayload } from "../../types/social";
import "./messages-app.css";

type MessagesAppProps = {
  boot: WpMessagesBootstrap;
};

type UiMessage = DirectMessage & {
  pending?: boolean;
  failed?: boolean;
  tempId?: string;
};

const GROUP_MS = 5 * 60 * 1000;
const CTX_MENU_W = 148;
const CTX_MENU_H = 88;
const CTX_MENU_PAD = 8;
const LONG_PRESS_MS = 500;
const LONG_PRESS_MOVE_PX = 10;

type ContextMenuState = {
  msg: UiMessage;
  x: number;
  y: number;
};

function autoSizeTextarea(el: HTMLTextAreaElement, maxPx: number) {
  if (typeof CSS !== "undefined" && typeof CSS.supports === "function" && CSS.supports("field-sizing", "content")) {
    return;
  }
  el.style.height = "auto";
  el.style.height = `${Math.min(el.scrollHeight, maxPx)}px`;
}

function syncConversationToUrl(id: number, withUserId = 0) {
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

function formatTime(m: UiMessage): string {
  if (m.created_at_relative) return m.created_at_relative;
  const ts = parseTs(m);
  if (!ts) return m.created_at || "";
  try {
    return new Date(ts).toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });
  } catch {
    return m.created_at || "";
  }
}

function fullTimestamp(m: UiMessage): string {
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

function buildRows(messages: UiMessage[]): BubbleRow[] {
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

export function MessagesApp({ boot }: MessagesAppProps) {
  const loggedIn = !!boot.loggedIn;
  const withUserId = boot.withUserId || 0;
  const homeUrl = boot.homeUrl || window.location.origin;
  const settingsUrl = new URL(
    "settings/#privacy",
    `${homeUrl.replace(/\/?$/, "/")}`,
  ).toString();
  const [conversationId, setConversationId] = useState(boot.conversationId || 0);
  const [payload, setPayload] = useState<MessagesPayload | null>(null);
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [threadSearch, setThreadSearch] = useState("");
  const [editingId, setEditingId] = useState<number>(0);
  const [editDraft, setEditDraft] = useState("");
  const [mutatingId, setMutatingId] = useState<number>(0);
  const [contextMenu, setContextMenu] = useState<ContextMenuState | null>(null);
  const [loading, setLoading] = useState(loggedIn);
  const [draft, setDraft] = useState("");
  const [sending, setSending] = useState(false);
  const [pending, setPending] = useState<UiMessage[]>([]);
  const scrollRef = useRef<HTMLDivElement>(null);
  const contextMenuRef = useRef<HTMLDivElement>(null);
  const longPressTimerRef = useRef<number | null>(null);
  const longPressOriginRef = useRef<{ x: number; y: number } | null>(null);
  const { showToast, ToastSlot } = useToast();

  const clearLongPress = useCallback(() => {
    if (longPressTimerRef.current !== null) {
      window.clearTimeout(longPressTimerRef.current);
      longPressTimerRef.current = null;
    }
    longPressOriginRef.current = null;
  }, []);

  const openContextMenu = useCallback((msg: UiMessage, clientX: number, clientY: number) => {
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const x = Math.max(CTX_MENU_PAD, Math.min(clientX, vw - CTX_MENU_W - CTX_MENU_PAD));
    const y = Math.max(CTX_MENU_PAD, Math.min(clientY, vh - CTX_MENU_H - CTX_MENU_PAD));
    setContextMenu({ msg, x, y });
  }, []);

  const handleBubbleContextMenu = useCallback(
    (msg: UiMessage, e: ReactMouseEvent<HTMLElement>) => {
      e.preventDefault();
      openContextMenu(msg, e.clientX, e.clientY);
    },
    [openContextMenu],
  );

  const handleBubbleTouchStart = useCallback(
    (msg: UiMessage, e: ReactTouchEvent<HTMLElement>) => {
      if (e.touches.length !== 1) return;
      const touch = e.touches[0];
      if (!touch) return;
      clearLongPress();
      longPressOriginRef.current = { x: touch.clientX, y: touch.clientY };
      const { clientX, clientY } = touch;
      longPressTimerRef.current = window.setTimeout(() => {
        longPressTimerRef.current = null;
        openContextMenu(msg, clientX, clientY);
      }, LONG_PRESS_MS);
    },
    [clearLongPress, openContextMenu],
  );

  const handleBubbleTouchMove = useCallback(
    (e: ReactTouchEvent<HTMLElement>) => {
      const origin = longPressOriginRef.current;
      const touch = e.touches[0];
      if (!origin || !touch) return;
      if (Math.hypot(touch.clientX - origin.x, touch.clientY - origin.y) > LONG_PRESS_MOVE_PX) {
        clearLongPress();
      }
    },
    [clearLongPress],
  );

  useEffect(() => {
    if (!contextMenu) return;
    const menuEl = contextMenuRef.current;
    if (menuEl) {
      const rect = menuEl.getBoundingClientRect();
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const clampedX = Math.max(CTX_MENU_PAD, Math.min(contextMenu.x, vw - rect.width - CTX_MENU_PAD));
      const clampedY = Math.max(CTX_MENU_PAD, Math.min(contextMenu.y, vh - rect.height - CTX_MENU_PAD));
      if (clampedX !== contextMenu.x || clampedY !== contextMenu.y) {
        setContextMenu((prev) => (prev ? { ...prev, x: clampedX, y: clampedY } : null));
      }
    }

    const onPointerDown = (ev: MouseEvent | PointerEvent) => {
      if (contextMenuRef.current && ev.target instanceof Node && contextMenuRef.current.contains(ev.target)) {
        return;
      }
      setContextMenu(null);
    };
    const onKeyDown = (ev: KeyboardEvent) => {
      if (ev.key === "Escape") setContextMenu(null);
    };
    const onScrollOrResize = () => setContextMenu(null);

    document.addEventListener("pointerdown", onPointerDown, true);
    document.addEventListener("keydown", onKeyDown);
    window.addEventListener("scroll", onScrollOrResize, true);
    window.addEventListener("resize", onScrollOrResize);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown, true);
      document.removeEventListener("keydown", onKeyDown);
      window.removeEventListener("scroll", onScrollOrResize, true);
      window.removeEventListener("resize", onScrollOrResize);
    };
  }, [contextMenu]);

  useEffect(() => () => clearLongPress(), [clearLongPress]);

  const load = useCallback(
    async (cid: number, uid = 0) => {
      setLoading(true);
      try {
        const data = await fetchMessages(boot.restMessages, cid, boot.restNonce, uid);
        setPayload(data);
        setPending([]);
        const nextId = data.conversation_id || cid;
        setConversationId(nextId);
        if (nextId > 0) syncConversationToUrl(nextId);
      } catch (err) {
        console.error(err);
        showToast("Could not load messages.", "err");
      } finally {
        setLoading(false);
      }
    },
    [boot.restMessages, boot.restNonce, showToast],
  );

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    const initialCid = conversationId;
    const initialUid = initialCid > 0 ? 0 : withUserId;
    void fetchMessages(boot.restMessages, initialCid, boot.restNonce, initialUid)
      .then((data) => {
        if (cancelled) return;
        setPayload(data);
        setPending([]);
        const nextId = data.conversation_id || initialCid;
        setConversationId(nextId);
        if (nextId > 0) syncConversationToUrl(nextId);
      })
      .catch((err) => {
        if (cancelled) return;
        console.error(err);
        showToast("Could not load messages.", "err");
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- mount once with boot deep-link
  }, [loggedIn]);

  const selectThread = useCallback(
    (id: number) => {
      setContextMenu(null);
      setConversationId(id);
      setPending([]);
      syncConversationToUrl(id);
      void load(id);
    },
    [load],
  );

  const messages = useMemo(() => {
    const server = (payload?.messages || []) as UiMessage[];
    return pending.length ? [...server, ...pending] : server;
  }, [payload?.messages, pending]);

  const rows = useMemo(() => buildRows(messages), [messages]);

  useEffect(() => {
    const el = scrollRef.current;
    if (!el) return;
    el.scrollTop = el.scrollHeight;
  }, [rows.length, conversationId]);

  const onSend = useCallback(
    async (e: FormEvent) => {
      e.preventDefault();
      const body = draft.trim();
      if (!body || sending) return;
      const tempId = `tmp-${Date.now()}`;
      const optimistic: UiMessage = {
        id: -Date.now(),
        sender_id: 0,
        body,
        mine: true,
        pending: true,
        tempId,
        created_at_iso: new Date().toISOString(),
      };
      setPending((prev) => [...prev, optimistic]);
      setDraft("");
      setSending(true);
      try {
        const result = await sendMessage(
          boot.restMessages,
          body,
          conversationId,
          conversationId > 0 ? 0 : withUserId,
          boot.restNonce,
        );
        const nextId = result.conversation_id || conversationId;
        setConversationId(nextId);
        syncConversationToUrl(nextId);
        setPending([]);
        if (result.threads || result.messages) {
          setPayload({
            threads: result.threads || payload?.threads || [],
            messages: result.messages || [],
            conversation_id: nextId,
            unread: payload?.unread || 0,
          });
        } else {
          await load(nextId);
        }
      } catch (err) {
        console.error(err);
        setPending((prev) =>
          prev.map((m) =>
            m.tempId === tempId ? { ...m, pending: false, failed: true } : m,
          ),
        );
        showToast(err instanceof Error ? err.message : "Could not send.", "err");
      } finally {
        setSending(false);
      }
    },
    [
      boot.restMessages,
      boot.restNonce,
      conversationId,
      draft,
      load,
      payload,
      sending,
      showToast,
      withUserId,
    ],
  );

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    const base = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
    void fetchCommunitiesDiscovery(`${base}hw/v1/social/communities`, boot.restNonce)
      .then((data) => {
        if (!cancelled && data && Array.isArray(data.my_communities)) {
          setMyCommunities(data.my_communities);
        }
      })
      .catch(() => {
        /* ignore sidebar fetch errors */
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restNonce, boot.restUrl, loggedIn]);

  const visibleThreads = useMemo(() => {
    const list = payload?.threads || [];
    const q = threadSearch.trim().toLowerCase();
    if (!q) return list;
    return list.filter(
      (t) =>
        (t.other?.name || "").toLowerCase().includes(q) ||
        (t.preview || "").toLowerCase().includes(q),
    );
  }, [payload?.threads, threadSearch]);

  const onSaveEdit = useCallback(
    async (msgId: number) => {
      const text = editDraft.trim();
      if (!text || mutatingId) return;
      setMutatingId(msgId);
      try {
        const res = await editMessage(boot.restMessages, msgId, text, boot.restNonce);
        setEditingId(0);
        setEditDraft("");
        if (res.messages) {
          setPayload((prev) =>
            prev
              ? { ...prev, messages: res.messages!, threads: res.threads || prev.threads }
              : prev,
          );
        } else {
          await load(conversationId, withUserId);
        }
        showToast("Message updated.", "ok");
      } catch (err) {
        showToast((err as Error)?.message || "Could not edit message.", "err");
      } finally {
        setMutatingId(0);
      }
    },
    [boot.restMessages, boot.restNonce, conversationId, editDraft, load, mutatingId, showToast, withUserId],
  );

  const onDeleteMsg = useCallback(
    async (msgId: number) => {
      if (mutatingId) return;
      setMutatingId(msgId);
      try {
        const res = await deleteMessage(boot.restMessages, msgId, boot.restNonce);
        if (editingId === msgId) {
          setEditingId(0);
          setEditDraft("");
        }
        if (res.messages) {
          setPayload((prev) =>
            prev
              ? { ...prev, messages: res.messages!, threads: res.threads || prev.threads }
              : prev,
          );
        } else {
          await load(conversationId, withUserId);
        }
        showToast("Message deleted.", "ok");
      } catch (err) {
        showToast((err as Error)?.message || "Could not delete message.", "err");
      } finally {
        setMutatingId(0);
      }
    },
    [boot.restMessages, boot.restNonce, conversationId, editingId, load, mutatingId, showToast, withUserId],
  );

  if (!loggedIn) {
    return (
      <div className="hw-messages-app hw-atmosphere-canvas" data-hw-messages="react">
        <Stage density="wide" adAware pad={false} className="hw-messages-app__stage">
          <Surface tone="soft" className="hw-messages-app__gate">
            <Text variant="hero" as="h1">
              Messages
            </Text>
            <Text variant="body" as="p">
              Log in to read and send direct messages.
            </Text>
            <Button variant="primary" href={boot.loginUrl || "/wp-login.php"}>
              Log in
            </Button>
          </Surface>
        </Stage>
        <EmberField density="sparse" className="hw-messages-app__embers" />
      </div>
    );
  }

  const activeThread = payload?.threads.find((t) => t.id === conversationId);
  const paneOpen = conversationId > 0 || withUserId > 0;

  return (
    <div className="hw-messages-app hw-messages-app--modern hw-atmosphere-canvas hw-stage--ad-aware" data-hw-messages="react">
      <ToastSlot />
      <Stage density="wide" adAware pad={false} className="hw-messages-app__stage">
        <div className="hw-messages-app__shell">
          <SocialSideNav
            boot={boot}
            active="messages"
            myCommunities={myCommunities}
            messagesUnread={payload?.unread ?? 0}
          />
          <div className="hw-messages-app__main">
            <div
              className="hw-messages-app__layout hw-messages-app__layout--unified"
              data-hw-section="messages.hub"
              data-hw-phone-pane={paneOpen ? "thread" : "list"}
            >
              <aside className="hw-messages-app__threads">
                <header className="hw-messages-app__inbox-head">
                  <div className="hw-messages-app__inbox-title">
                    <h1>Messages</h1>
                    {payload && payload.unread > 0 ? (
                      <span className="hw-messages-app__unread">{payload.unread}</span>
                    ) : null}
                  </div>
                  <div className="hw-messages-app__inbox-actions">
                    <a className="hw-messages-app__action" href={settingsUrl} title="DM privacy">
                      Privacy
                    </a>
                    <a
                      className="hw-messages-app__action hw-messages-app__action--primary"
                      href={boot.profileUrl || "/profile/"}
                    >
                      New
                    </a>
                  </div>
                </header>

                <div className="hw-messages-app__search">
                  <input
                    type="search"
                    placeholder="Search conversations…"
                    aria-label="Search conversations"
                    value={threadSearch}
                    onChange={(e) => setThreadSearch(e.target.value)}
                  />
                </div>

                <div className="hw-messages-app__thread-list">
                  {loading && !payload ? (
                    <p className="hw-messages-app__status">Loading…</p>
                  ) : visibleThreads.length === 0 ? (
                    <p className="hw-messages-app__status">
                      {threadSearch.trim() ? "No matching conversations." : "No conversations yet."}
                    </p>
                  ) : (
                    visibleThreads.map((thread) => (
                      <button
                        key={thread.id}
                        type="button"
                        className={`hw-messages-app__thread${thread.id === conversationId ? " is-active" : ""}`}
                        onClick={() => selectThread(thread.id)}
                      >
                        {thread.other?.avatar ? (
                          <img className="hw-messages-app__avatar" src={thread.other.avatar} alt="" />
                        ) : (
                          <span className="hw-messages-app__avatar-fallback">
                            {(thread.other?.name || "?").slice(0, 1).toUpperCase()}
                          </span>
                        )}
                        <span className="hw-messages-app__thread-body">
                          <strong>{thread.other?.name || "Member"}</strong>
                          <em>{thread.preview || "No messages yet"}</em>
                        </span>
                        {thread.unread > 0 ? (
                          <span className="hw-messages-app__badge">{thread.unread}</span>
                        ) : null}
                      </button>
                    ))
                  )}
                </div>
              </aside>

              <section className="hw-messages-app__pane">
                {!paneOpen ? (
                  <div className="hw-messages-app__empty-state">
                    <span className="hw-messages-app__empty-icon" aria-hidden="true">
                      <Icon name="envelope" size="md" />
                    </span>
                    <h2>Your messages</h2>
                    <a
                      className="hw-messages-app__action hw-messages-app__action--primary"
                      href={boot.profileUrl || "/profile/"}
                    >
                      New message
                    </a>
                  </div>
                ) : (
                  <>
                    <div className="hw-messages-app__pane-head">
                      <div className="hw-messages-app__pane-partner">
                        <IconButton
                          className="hw-messages-app__back"
                          label="Back to conversations"
                          size="small"
                          onClick={() => selectThread(0)}
                        >
                          <Icon name="arrow-left" size="sm" />
                        </IconButton>
                        {activeThread?.other?.avatar ? (
                          <img className="hw-messages-app__pane-av" src={activeThread.other.avatar} alt="" />
                        ) : (
                          <span className="hw-messages-app__avatar-fallback hw-messages-app__pane-av">
                            {(activeThread?.other?.name || "?").slice(0, 1).toUpperCase()}
                          </span>
                        )}
                        <Text variant="title" as="h2">
                          {activeThread?.other?.name || "Conversation"}
                        </Text>
                      </div>
                      {activeThread?.other?.url ? (
                        <a className="hw-messages-app__action" href={activeThread.other.url}>
                          View profile
                        </a>
                      ) : null}
                    </div>
                    <div className="hw-messages-app__bubbles" ref={scrollRef} role="log" aria-live="polite">
                      <Stack gap="xs">
                        {rows.map((row) =>
                          row.kind === "day" ? (
                            <div key={row.key} className="hw-messages-app__day">
                              {row.label}
                            </div>
                          ) : (
                            <div
                              key={row.key}
                              className={[
                                "hw-messages-app__msg",
                                row.msg.mine ? "is-mine" : "",
                                row.cont ? "is-cont" : "",
                                row.msg.pending ? "is-pending" : "",
                                row.msg.failed ? "is-failed" : "",
                                row.msg.deleted ? "is-deleted" : "",
                              ]
                                .filter(Boolean)
                                .join(" ")}
                            >
                              {editingId === row.msg.id ? (
                                <div className="hw-messages-app__edit-box">
                                  <textarea
                                    className="hw-messages-app__edit-input"
                                    rows={2}
                                    maxLength={2000}
                                    value={editDraft}
                                    onChange={(e) => setEditDraft(e.target.value)}
                                    onInput={(e) => autoSizeTextarea(e.currentTarget, 192)}
                                    disabled={mutatingId === row.msg.id}
                                  />
                                  <div className="hw-messages-app__edit-bar">
                                    <button
                                      type="button"
                                      className="hw-messages-app__action"
                                      onClick={() => {
                                        setEditingId(0);
                                        setEditDraft("");
                                      }}
                                    >
                                      Cancel
                                    </button>
                                    <button
                                      type="button"
                                      className="hw-messages-app__action hw-messages-app__action--primary"
                                      disabled={mutatingId === row.msg.id || !editDraft.trim()}
                                      onClick={() => void onSaveEdit(row.msg.id)}
                                    >
                                      Save
                                    </button>
                                  </div>
                                </div>
                              ) : (
                                <div className="hw-messages-app__msg-row">
                                  <article
                                    className={`hw-messages-app__bubble${row.msg.deleted ? " is-deleted" : ""}${contextMenu?.msg.id === row.msg.id ? " is-context-open" : ""}`}
                                    onContextMenu={
                                      row.msg.mine && !row.msg.deleted && !row.msg.pending && row.msg.id > 0
                                        ? (e) => handleBubbleContextMenu(row.msg, e)
                                        : undefined
                                    }
                                    onTouchStart={
                                      row.msg.mine && !row.msg.deleted && !row.msg.pending && row.msg.id > 0
                                        ? (e) => handleBubbleTouchStart(row.msg, e)
                                        : undefined
                                    }
                                    onTouchMove={
                                      row.msg.mine && !row.msg.deleted && !row.msg.pending && row.msg.id > 0
                                        ? handleBubbleTouchMove
                                        : undefined
                                    }
                                    onTouchEnd={
                                      row.msg.mine && !row.msg.deleted && !row.msg.pending && row.msg.id > 0
                                        ? clearLongPress
                                        : undefined
                                    }
                                    onTouchCancel={
                                      row.msg.mine && !row.msg.deleted && !row.msg.pending && row.msg.id > 0
                                        ? clearLongPress
                                        : undefined
                                    }
                                  >
                                    <p>
                                      {row.msg.deleted ? <em>Message deleted</em> : row.msg.body}
                                    </p>
                                  </article>
                                </div>
                              )}
                              {row.showTime || row.msg.edited || row.msg.status ? (
                                <div className="hw-messages-app__msg-meta">
                                  <time
                                    className="hw-messages-app__msg-time"
                                    title={fullTimestamp(row.msg)}
                                    dateTime={row.msg.created_at_iso || undefined}
                                  >
                                    {row.msg.pending
                                      ? "Sending…"
                                      : row.msg.failed
                                        ? "Could not send."
                                        : formatTime(row.msg)}
                                  </time>
                                  {row.msg.edited ? (
                                    <span className="hw-messages-app__msg-edited">· Edited</span>
                                  ) : null}
                                  {row.msg.mine && !row.msg.deleted && row.msg.status === "read" ? (
                                    <span className="hw-messages-app__msg-receipt is-read">✓✓ Read</span>
                                  ) : row.msg.mine && !row.msg.deleted && row.msg.status === "delivered" ? (
                                    <span className="hw-messages-app__msg-receipt">✓ Delivered</span>
                                  ) : null}
                                </div>
                              ) : null}
                            </div>
                          ),
                        )}
                        {rows.length === 0 ? (
                          <p className="hw-messages-app__status hw-messages-app__scroll-empty">
                            Say hello — your first message starts the conversation.
                          </p>
                        ) : null}
                      </Stack>
                    </div>
                    <form className="hw-messages-app__composer" onSubmit={onSend}>
                      <label className="screen-reader-text" htmlFor="hw-messages-app-body">
                        Message
                      </label>
                      <textarea
                        id="hw-messages-app-body"
                        className="hw-input"
                        rows={1}
                        maxLength={2000}
                        value={draft}
                        placeholder="Write a message…"
                        onChange={(ev) => setDraft(ev.target.value)}
                        onInput={(ev) => autoSizeTextarea(ev.currentTarget, 128)}
                        onKeyDown={(ev) => {
                          if (ev.key === "Enter" && !ev.shiftKey) {
                            ev.preventDefault();
                            ev.currentTarget.form?.requestSubmit();
                          }
                        }}
                        disabled={sending}
                      />
                      <IconButton
                        type="submit"
                        variant="primary"
                        label="Send message"
                        disabled={sending || !draft.trim()}
                        className="hw-messages-app__send"
                      >
                        <Icon name="send" size="sm" />
                      </IconButton>
                    </form>
                  </>
                )}
              </section>
            </div>
          </div>
        </div>
      </Stage>
      <EmberField density="sparse" className="hw-messages-app__embers" />
      {contextMenu
        ? createPortal(
            <div
              ref={contextMenuRef}
              className="hw-messages-app__context-menu"
              role="menu"
              aria-label="Message actions"
              style={{ left: `${contextMenu.x}px`, top: `${contextMenu.y}px` }}
            >
              <button
                type="button"
                role="menuitem"
                className="hw-messages-app__context-item"
                onClick={() => {
                  const target = contextMenu.msg;
                  setContextMenu(null);
                  setEditingId(target.id);
                  setEditDraft(target.body);
                }}
              >
                Edit
              </button>
              <button
                type="button"
                role="menuitem"
                className="hw-messages-app__context-item is-danger"
                disabled={mutatingId === contextMenu.msg.id}
                onClick={() => {
                  const targetId = contextMenu.msg.id;
                  setContextMenu(null);
                  void onDeleteMsg(targetId);
                }}
              >
                Delete
              </button>
            </div>,
            document.body,
          )
        : null}
    </div>
  );
}
