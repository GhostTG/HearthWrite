import { useCallback, useEffect, useState } from "react";
import { EmberField } from "../../components/EmberField";
import type { WpMessagesBootstrap } from "../../islands/messages/bootstrap";
import { fetchMessages } from "../../islands/messages/fetchMessages";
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

function syncConversationToUrl(id: number) {
  const url = new URL(window.location.href);
  if (id > 0) url.searchParams.set("c", String(id));
  else url.searchParams.delete("c");
  const next = `${url.pathname}${url.searchParams.toString() ? `?${url.searchParams}` : ""}${url.hash}`;
  window.history.replaceState({}, "", next);
}

export function MessagesApp({ boot }: MessagesAppProps) {
  const loggedIn = !!boot.loggedIn;
  const [conversationId, setConversationId] = useState(boot.conversationId || 0);
  const [payload, setPayload] = useState<MessagesPayload | null>(null);
  const [loading, setLoading] = useState(loggedIn);
  const [error, setError] = useState("");

  const load = useCallback(
    async (cid: number) => {
      setLoading(true);
      setError("");
      try {
        const data = await fetchMessages(boot.restMessages, cid, boot.restNonce);
        setPayload(data);
        setConversationId(data.conversation_id || cid);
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
    void load(conversationId);
    // Initial + when conversation changes via selection
    // eslint-disable-next-line react-hooks/exhaustive-deps -- load on mount / cid select handled below
  }, [loggedIn]);

  const selectThread = useCallback(
    (id: number) => {
      setConversationId(id);
      syncConversationToUrl(id);
      void load(id);
    },
    [load],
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
        <EmberField density="dense" motion="hearth" className="hw-messages-app__embers" />
      </div>
    );
  }

  const activeThread = payload?.threads.find((t) => t.id === conversationId);

  return (
    <div className="hw-messages-app hw-atmosphere-canvas hw-stage--ad-aware" data-hw-messages="react">
      <Stage density="wide" adAware pad={false} className="hw-messages-app__stage">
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
          data-hw-phone-pane={conversationId > 0 ? "thread" : "list"}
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
            {conversationId <= 0 ? (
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
                    <p className="hw-messages-app__status">No messages in this thread.</p>
                  ) : null}
                </Stack>
              </>
            )}
          </section>
        </div>
      </Stage>
      <EmberField density="dense" motion="hearth" className="hw-messages-app__embers" />
    </div>
  );
}
