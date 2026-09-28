import { useCallback, useEffect, useState } from "react";
import type { FormEvent } from "react";
import { EmberField } from "../../components/EmberField";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { WpMessagesBootstrap } from "../../islands/messages/bootstrap";
import { fetchMessages, sendMessage } from "../../islands/messages/fetchMessages";
import { Button } from "../../primitives/Button";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { MessagesPayload } from "../../types/social";
import "./messages-app.css";

type MessagesAppProps = {
  boot: WpMessagesBootstrap;
};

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

export function MessagesApp({ boot }: MessagesAppProps) {
  const loggedIn = !!boot.loggedIn;
  const withUserId = boot.withUserId || 0;
  const [conversationId, setConversationId] = useState(boot.conversationId || 0);
  const [payload, setPayload] = useState<MessagesPayload | null>(null);
  const [loading, setLoading] = useState(loggedIn);
  const [error, setError] = useState("");
  const [draft, setDraft] = useState("");
  const [sending, setSending] = useState(false);

  const load = useCallback(
    async (cid: number, uid = 0) => {
      setLoading(true);
      setError("");
      try {
        const data = await fetchMessages(boot.restMessages, cid, boot.restNonce, uid);
        setPayload(data);
        const nextId = data.conversation_id || cid;
        setConversationId(nextId);
        if (nextId > 0) syncConversationToUrl(nextId);
      } catch (err) {
        console.error(err);
        setError("Could not load messages.");
      } finally {
        setLoading(false);
      }
    },
    [boot.restMessages, boot.restNonce],
  );

  useEffect(() => {
    if (!loggedIn) return;
    void load(conversationId, conversationId > 0 ? 0 : withUserId);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- mount once with boot deep-link
  }, [loggedIn]);

  const selectThread = useCallback(
    (id: number) => {
      setConversationId(id);
      syncConversationToUrl(id);
      void load(id);
    },
    [load],
  );

  const onSend = useCallback(
    async (e: FormEvent) => {
      e.preventDefault();
      const body = draft.trim();
      if (!body || sending) return;
      setSending(true);
      setError("");
      try {
        const result = await sendMessage(
          boot.restMessages,
          body,
          conversationId,
          conversationId > 0 ? 0 : withUserId,
          boot.restNonce,
        );
        const nextId = result.conversation_id || conversationId;
        setDraft("");
        setConversationId(nextId);
        syncConversationToUrl(nextId);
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
        setError(err instanceof Error ? err.message : "Could not send.");
      } finally {
        setSending(false);
      }
    },
    [boot.restMessages, boot.restNonce, conversationId, draft, load, payload, sending, withUserId],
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
    <div className="hw-messages-app hw-atmosphere-canvas hw-stage--ad-aware" data-hw-messages="react">
      <Stage density="wide" adAware pad={false} className="hw-messages-app__stage">
        <div className="hw-messages-app__shell">
          <SocialSideNav boot={boot} active="messages" />
          <div className="hw-messages-app__main">
            <header className="hw-messages-app__hero">
              <Text variant="hero" as="h1">
                Messages
              </Text>
              {payload && payload.unread > 0 ? (
                <Text variant="meta" as="p">
                  {payload.unread} unread
                </Text>
              ) : null}
            </header>

            {error ? <p className="hw-messages-app__status">{error}</p> : null}
            {loading && !payload ? <p className="hw-messages-app__status">Loading…</p> : null}

            <div
              className="hw-messages-app__layout"
              data-hw-section="messages.hub"
              data-hw-phone-pane={paneOpen ? "thread" : "list"}
            >
              <aside className="hw-messages-app__threads">
                {(payload?.threads || []).length === 0 && !loading ? (
                  <p className="hw-messages-app__status">No conversations yet.</p>
                ) : (
                  (payload?.threads || []).map((thread) => (
                    <button
                      key={thread.id}
                      type="button"
                      className={`hw-messages-app__thread${thread.id === conversationId ? " is-active" : ""}`}
                      onClick={() => selectThread(thread.id)}
                    >
                      {thread.other?.avatar ? (
                        <img src={thread.other.avatar} alt="" />
                      ) : (
                        <span className="hw-messages-app__avatar-fallback">
                          {(thread.other?.name || "?").slice(0, 1)}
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
              </aside>

              <section className="hw-messages-app__pane">
                {!paneOpen ? (
                  <p className="hw-messages-app__status">Select a conversation.</p>
                ) : (
                  <>
                    <div className="hw-messages-app__pane-head">
                      <button
                        type="button"
                        className="hw-messages-app__back"
                        onClick={() => selectThread(0)}
                      >
                        Back
                      </button>
                      <Text variant="title" as="h2">
                        {activeThread?.other?.name || "Conversation"}
                      </Text>
                    </div>
                    <Stack gap="sm" className="hw-messages-app__bubbles">
                      {(payload?.messages || []).map((msg) => (
                        <div
                          key={msg.id}
                          className={`hw-messages-app__bubble${msg.mine ? " is-mine" : ""}`}
                        >
                          {msg.deleted ? <em>Message deleted</em> : msg.body}
                        </div>
                      ))}
                      {(payload?.messages || []).length === 0 ? (
                        <p className="hw-messages-app__status">
                          Say hello — your first message starts the conversation.
                        </p>
                      ) : null}
                    </Stack>
                    <form className="hw-messages-app__composer" onSubmit={onSend}>
                      <label className="screen-reader-text" htmlFor="hw-messages-app-body">
                        Message
                      </label>
                      <textarea
                        id="hw-messages-app-body"
                        rows={1}
                        maxLength={2000}
                        value={draft}
                        placeholder="Write a message…"
                        onChange={(ev) => setDraft(ev.target.value)}
                        disabled={sending}
                      />
                      <Button type="submit" variant="primary" disabled={sending || !draft.trim()}>
                        {sending ? "Sending…" : "Send"}
                      </Button>
                    </form>
                  </>
                )}
              </section>
            </div>
          </div>
        </div>
      </Stage>
      <EmberField density="sparse" className="hw-messages-app__embers" />
    </div>
  );
}
