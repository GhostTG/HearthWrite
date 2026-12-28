import { useEffect, useMemo, useRef, useState } from "react";
import type { FormEvent, MouseEvent as ReactMouseEvent, TouchEvent as ReactTouchEvent } from "react";
import { createPortal } from "react-dom";
import { EmberField } from "../../components/EmberField";
import { SocialSideNav } from "../../components/SocialSideNav";
import { useToast } from "../../components/useToast";
import type { WpMessagesBootstrap } from "../../islands/messages/bootstrap";
import { deleteMessage, editMessage, sendMessage } from "../../islands/messages/fetchMessages";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { IconButton } from "../../primitives/IconButton";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CommunityDTO,  MessagesPayload } from "../../types/social";
import "./messages-app.css";

type MessagesAppProps = {
  boot: WpMessagesBootstrap;
};

import { autoSizeTextarea, buildRows, CTX_MENU_H, CTX_MENU_PAD, CTX_MENU_W, formatTime, fullTimestamp, LONG_PRESS_MOVE_PX, LONG_PRESS_MS, syncConversationToUrl, type ContextMenuState, type UiMessage } from "./messagesHelpers";

const msgCache = new Map<string, { d: MessagesPayload; t: number }>();
const msgKey = (ep: string, c: number, u: number) => `${ep}|${c}|${u}`;
const getWarmMsg = (ep: string, c: number, u: number) => {
  const hit = msgCache.get(msgKey(ep, c, u));
  return hit && Date.now() - hit.t < 45_000 ? hit.d : undefined;
};
const makePendingMsg = (body: string): UiMessage => {
  const now = Date.now();
  return { id: -now, sender_id: 0, body, mine: true, pending: true, tempId: `tmp-${now}`, created_at_iso: new Date(now).toISOString() };
};
const putMsgCache = (ep: string, c: number, u: number, d: MessagesPayload) => {
  if (msgCache.size >= 24) msgCache.delete(msgCache.keys().next().value!);
  const e = { d, t: Date.now() };
  msgCache.set(msgKey(ep, c, u), e);
  if (d.conversation_id > 0) msgCache.set(msgKey(ep, d.conversation_id, 0), e);
};

const fetchJson = <T,>(url: string, nonce: string | undefined, signal: AbortSignal): Promise<T> =>
  fetch(url, {
    credentials: "include",
    headers: { Accept: "application/json", ...(nonce && { "X-WP-Nonce": nonce }) },
    signal,
  }).then((r) => {
    if (!r.ok) throw new Error(`Messages failed: ${r.status}`);
    return r.json() as Promise<T>;
  });

const getMsgs = (ep: string, c: number, nonce: string | undefined, u: number, signal: AbortSignal) => {
  const qs = c > 0 ? `c=${c}` : u > 0 ? `u=${u}` : "";
  return fetchJson<MessagesPayload>(qs ? `${ep}?${qs}` : ep, nonce, signal);
};

const clampMenu = (v: number, size: number, limit: number) =>
  Math.max(CTX_MENU_PAD, Math.min(v, limit - size - CTX_MENU_PAD));

export function MessagesApp({ boot }: MessagesAppProps) {
  const loggedIn = !!boot.loggedIn;
  const withUserId = boot.withUserId || 0;
  const homeUrl = boot.homeUrl || window.location.origin;
  const settingsUrl = `${homeUrl.replace(/\/?$/, "/")}settings/#privacy`;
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
  const longPressTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const longPressOriginRef = useRef<{ x: number; y: number } | null>(null);
  const loadControllerRef = useRef<AbortController | null>(null);
  const { showToast, ToastSlot } = useToast();

  const clearLongPress = () => {
    if (longPressTimerRef.current !== null) {
      clearTimeout(longPressTimerRef.current);
      longPressTimerRef.current = null;
    }
    longPressOriginRef.current = null;
  };

  const openContextMenu = (msg: UiMessage, clientX: number, clientY: number) => {
    setContextMenu({
      msg,
      x: clampMenu(clientX, CTX_MENU_W, innerWidth),
      y: clampMenu(clientY, CTX_MENU_H, innerHeight),
    });
  };

  const handleBubbleContextMenu = (msg: UiMessage, e: ReactMouseEvent<HTMLElement>) => {
    e.preventDefault();
    openContextMenu(msg, e.clientX, e.clientY);
  };

  const handleBubbleTouchStart = (msg: UiMessage, e: ReactTouchEvent<HTMLElement>) => {
    if (e.touches.length !== 1) return;
    const touch = e.touches[0];
    if (!touch) return;
    clearLongPress();
    longPressOriginRef.current = { x: touch.clientX, y: touch.clientY };
    const { clientX, clientY } = touch;
    longPressTimerRef.current = setTimeout(() => {
      longPressTimerRef.current = null;
      openContextMenu(msg, clientX, clientY);
    }, LONG_PRESS_MS);
  };

  const handleBubbleTouchMove = (e: ReactTouchEvent<HTMLElement>) => {
    const origin = longPressOriginRef.current;
    const touch = e.touches[0];
    if (!origin || !touch) return;
    if (Math.hypot(touch.clientX - origin.x, touch.clientY - origin.y) > LONG_PRESS_MOVE_PX) {
      clearLongPress();
    }
  };

  useEffect(() => {
    if (!contextMenu) return;
    const menuEl = contextMenuRef.current;
    if (menuEl) {
      const rect = menuEl.getBoundingClientRect();
      const clampedX = clampMenu(contextMenu.x, rect.width, innerWidth);
      const clampedY = clampMenu(contextMenu.y, rect.height, innerHeight);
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
    addEventListener("scroll", onScrollOrResize, true);
    addEventListener("resize", onScrollOrResize);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown, true);
      document.removeEventListener("keydown", onKeyDown);
      removeEventListener("scroll", onScrollOrResize, true);
      removeEventListener("resize", onScrollOrResize);
    };
  }, [contextMenu]);

  useEffect(() => () => {
    if (longPressTimerRef.current !== null) clearTimeout(longPressTimerRef.current);
    loadControllerRef.current?.abort();
  }, []);

  const applyThread = (d: MessagesPayload, cid: number) => {
    setPayload(d);
    setPending([]);
    const nid = d.conversation_id || cid;
    setConversationId(nid);
    if (nid > 0) syncConversationToUrl(nid);
  };

  async function fetchThread(cid: number, uid: number, ac: AbortController, warm: boolean) {
    if (ac.signal.aborted) return;
    try {
      const d = await getMsgs(boot.restMessages, cid, boot.restNonce, uid, ac.signal);
      if (ac.signal.aborted) return;
      putMsgCache(boot.restMessages, cid, uid, d);
      applyThread(d, cid);
    } catch (err) {
      if (ac.signal.aborted) return;
      console.error(err);
      if (!warm) showToast("Could not load messages.", "err");
    } finally {
      if (!ac.signal.aborted) setLoading(false);
    }
  }

  async function load(cid: number, uid = 0, force = false) {
    loadControllerRef.current?.abort();
    const ac = new AbortController();
    loadControllerRef.current = ac;
    const warmData = !force ? getWarmMsg(boot.restMessages, cid, uid) : undefined;
    if (warmData) {
      applyThread(warmData, cid);
      setLoading(false);
    } else {
      setLoading(true);
    }
    await fetchThread(cid, uid, ac, !!warmData);
  }

  useEffect(() => {
    if (!loggedIn) return;
    const ac = new AbortController();
    loadControllerRef.current = ac;
    void Promise.resolve().then(() => fetchThread(conversationId, conversationId > 0 ? 0 : withUserId, ac, false));
    return () => ac.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps -- mount once with boot deep-link
  }, [loggedIn]);

  const selectThread = (id: number) => {
    setContextMenu(null);
    setConversationId(id);
    setPending([]);
    syncConversationToUrl(id);
    void load(id);
  };

  const rows = useMemo(() => {
    const server = (payload?.messages || []) as UiMessage[];
    return buildRows(pending.length ? [...server, ...pending] : server);
  }, [payload?.messages, pending]);

  useEffect(() => {
    const el = scrollRef.current;
    if (!el) return;
    el.scrollTop = el.scrollHeight;
  }, [rows.length, conversationId]);

  async function onSend(e: FormEvent) {
    e.preventDefault();
    const body = draft.trim();
    if (!body || sending) return;
    const optimistic = makePendingMsg(body);
    const tempId = optimistic.tempId!;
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
        const updatedPayload: MessagesPayload = {
          threads: result.threads || payload?.threads || [],
          messages: result.messages || [],
          conversation_id: nextId,
          unread: payload?.unread || 0,
        };
        setPayload(updatedPayload);
        putMsgCache(boot.restMessages, nextId, 0, updatedPayload);
      } else {
        await load(nextId, 0, true);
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
  }

  useEffect(() => {
    if (!loggedIn) return;
    const ac = new AbortController();
    const base = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
    void fetchJson<{ my_communities?: CommunityDTO[] }>(`${base}hw/v1/social/communities`, boot.restNonce, ac.signal)
      .then((data) => {
        if (!ac.signal.aborted && Array.isArray(data?.my_communities)) setMyCommunities(data.my_communities);
      })
      .catch(() => {});
    return () => ac.abort();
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

  async function mutateMsg(
    msgId: number,
    run: () => Promise<{ messages?: MessagesPayload["messages"]; threads?: MessagesPayload["threads"] }>,
    okMsg: string,
    errMsg: string,
    clearEdit?: boolean,
  ) {
    if (mutatingId) return;
    setMutatingId(msgId);
    try {
      const res = await run();
      if (clearEdit) {
        setEditingId(0);
        setEditDraft("");
      }
      if (res.messages) {
        setPayload((prev) => {
          if (!prev) return prev;
          const updated: MessagesPayload = { ...prev, messages: res.messages!, threads: res.threads || prev.threads };
          putMsgCache(boot.restMessages, updated.conversation_id, 0, updated);
          return updated;
        });
      } else {
        await load(conversationId, withUserId, true);
      }
      showToast(okMsg, "ok");
    } catch (err) {
      showToast((err as Error)?.message || errMsg, "err");
    } finally {
      setMutatingId(0);
    }
  }

  const onSaveEdit = (msgId: number) => {
    const text = editDraft.trim();
    if (text) return mutateMsg(msgId, () => editMessage(boot.restMessages, msgId, text, boot.restNonce), "Message updated.", "Could not edit message.", true);
  };

  const onDeleteMsg = (msgId: number) =>
    mutateMsg(msgId, () => deleteMessage(boot.restMessages, msgId, boot.restNonce), "Message deleted.", "Could not delete message.", editingId === msgId);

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
                                    {...(row.msg.mine && !row.msg.deleted && !row.msg.pending && row.msg.id > 0
                                      ? {
                                          onContextMenu: (e) => handleBubbleContextMenu(row.msg, e),
                                          onTouchStart: (e) => handleBubbleTouchStart(row.msg, e),
                                          onTouchMove: handleBubbleTouchMove,
                                          onTouchEnd: clearLongPress,
                                          onTouchCancel: clearLongPress,
                                        }
                                      : {})}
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
