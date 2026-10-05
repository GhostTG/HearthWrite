import { useEffect, useMemo, useState } from "react";
import { EmberField } from "../../components/EmberField";
import type { WpNotificationsBootstrap } from "../../islands/notifications/bootstrap";
import { fetchNotifications } from "../../islands/notifications/fetchNotifications";
import { postAjax } from "../../lib/socialAjax";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type {
  NotificationCategoryKey,
  NotificationItem,
  NotificationsPayload,
} from "../../types/social";
import "./notifications-app.css";

function clearNavUnreadBadge() {
  document.querySelectorAll(".hw-global-nav__notif .hw-global-nav__badge").forEach((el) => {
    el.remove();
  });
  document.querySelectorAll("[data-hw-nav-notif-unread]").forEach((el) => {
    el.remove();
  });
  document.querySelectorAll("[data-hw-nav-notif-mark-all]").forEach((el) => {
    if (el instanceof HTMLButtonElement) {
      el.disabled = true;
      el.removeAttribute("aria-busy");
      if (el.textContent && /marking/i.test(el.textContent)) {
        el.textContent = "Mark all read";
      }
    }
  });
  document.querySelectorAll(".hw-global-nav__notif-item.is-unread").forEach((el) => {
    el.classList.remove("is-unread");
  });
}

function isUnread(item: NotificationItem): boolean {
  return item.read_at == null || item.read_at === "";
}

function markPayloadRead(data: NotificationsPayload, readAt: string): NotificationsPayload {
  const markItem = (item: NotificationItem): NotificationItem =>
    isUnread(item) ? { ...item, read_at: readAt } : item;
  const categories = { ...(data.categories || {}) } as NotificationsPayload["categories"];
  (Object.keys(categories) as NotificationCategoryKey[]).forEach((key) => {
    const rows = categories[key];
    categories[key] = Array.isArray(rows) ? rows.map(markItem) : [];
  });
  return {
    categories,
    items: Array.isArray(data.items) ? data.items.map(markItem) : [],
  };
}

function firstCategoryWithItems(
  payload: NotificationsPayload | null,
): NotificationCategoryKey {
  if (!payload?.categories) return "activity";
  for (const cat of CATEGORIES) {
    if ((payload.categories[cat.key] || []).length > 0) return cat.key;
  }
  return "activity";
}

type NotificationsAppProps = {
  boot: WpNotificationsBootstrap;
};

const CATEGORIES: { key: NotificationCategoryKey; label: string }[] = [
  { key: "activity", label: "Activity" },
  { key: "reading", label: "Reading" },
  { key: "conversations", label: "Conversations" },
  { key: "system", label: "System" },
];

function formatWhen(iso: string): string {
  if (!iso) return "";
  const d = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString(undefined, {
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });
}

function notificationTitle(item: NotificationItem): string {
  const type = item.type || "notice";
  const map: Record<string, string> = {
    community_reply: "New community reply",
    friend_request: "Friend request",
    friend_accepted: "Friend request accepted",
    community_invite: "Community invite",
    chapter_publish: "New chapter",
    dm_message: "New message",
    arena_prompt_live: "Weekly Prompt is live",
    arena_placement: "Weekly Prompt placement",
    arena_badge: "Weekly Prompt badge",
    progression_badge: "New badge",
    calling_complete: "Calling complete",
    calling_payout: "Calling payout",
    community_report: "Community report update",
  };
  return map[type] || type.replace(/_/g, " ");
}

export function NotificationsApp({ boot }: NotificationsAppProps) {
  const loggedIn = !!boot.loggedIn;
  const [category, setCategory] = useState<NotificationCategoryKey>("activity");
  const [payload, setPayload] = useState<NotificationsPayload | null>(null);
  const [loading, setLoading] = useState(loggedIn);
  const [error, setError] = useState("");
  const [markingAll, setMarkingAll] = useState(false);
  const [unreadOverride, setUnreadOverride] = useState<number | null>(
    loggedIn ? Math.max(0, Number(boot.unreadCount || 0)) : 0,
  );

  const [reloadToken, setReloadToken] = useState(0);

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
    setLoading(true);
    setError("");
    void fetchNotifications(boot.restNotifications, boot.restNonce, controller?.signal)
      .then((data) => {
        if (cancelled) return;
        setPayload(data);
        setCategory(firstCategoryWithItems(data));
        setUnreadOverride(null);
        setError("");
      })
      .catch((err) => {
        if (cancelled || (err && (err as { name?: string }).name === "AbortError")) return;
        console.error(err);
        const status = typeof err === "object" && err && "status" in err ? Number((err as { status?: number }).status) : 0;
        setError(
          status === 429
            ? "Too many requests. Wait a moment, then retry."
            : "Could not load notifications.",
        );
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
      controller?.abort();
    };
  }, [boot.restNotifications, boot.restNonce, loggedIn, reloadToken]);

  const items = useMemo(() => {
    if (!payload) return [];
    return payload.categories?.[category] || [];
  }, [category, payload]);

  const unreadCount = useMemo(() => {
    if (unreadOverride !== null && !payload) return unreadOverride;
    if (!payload) return unreadOverride ?? 0;
    const pool = payload.items?.length
      ? payload.items
      : Object.values(payload.categories || {}).flat();
    return pool.filter(isUnread).length;
  }, [payload, unreadOverride]);

  async function markAllRead() {
    if (markingAll || unreadCount <= 0) return;
    const nonce = boot.nonce || window.HearthwriteCore?.nonce || "";
    if (!nonce) {
      setError("Could not mark notifications as read.");
      return;
    }
    setMarkingAll(true);
    setError("");
    try {
      const result = await postAjax<{ unread?: number }>("hw_notifications_mark_read", {}, {
        ajaxUrl: boot.ajaxUrl,
        nonce,
      });
      if (!result.ok) {
        setError(result.message || "Could not mark notifications as read.");
        return;
      }
      const readAt = new Date().toISOString().slice(0, 19).replace("T", " ");
      setPayload((prev) => (prev ? markPayloadRead(prev, readAt) : prev));
      setUnreadOverride(0);
      clearNavUnreadBadge();
    } finally {
      setMarkingAll(false);
    }
  }

  if (!loggedIn) {
    return (
      <div className="hw-notifications-app hw-atmosphere-canvas" data-hw-notifications="react">
        <Stage density="wide" adAware pad={false} className="hw-notifications-app__stage">
          <Surface tone="soft" className="hw-notifications-app__gate">
            <Text variant="hero" as="h1">
              Notifications
            </Text>
            <Text variant="body" as="p">
              Log in to see activity, reading updates, and conversations.
            </Text>
            <Button variant="primary" href={boot.loginUrl || "/wp-login.php"}>
              Log in
            </Button>
          </Surface>
        </Stage>
        <EmberField density="sparse" className="hw-notifications-app__embers" />
      </div>
    );
  }

  return (
    <div
      className="hw-notifications-app hw-atmosphere-canvas hw-stage--ad-aware"
      data-hw-notifications="react"
    >
      <Stage density="wide" adAware pad={false} className="hw-notifications-app__stage">
        <header className="hw-notifications-app__hero">
          <div className="hw-notifications-app__hero-copy">
            <Text variant="hero" as="h1">
              Notifications
            </Text>
            {unreadCount > 0 ? (
              <Text variant="meta" as="p" className="hw-notifications-app__unread">
                {unreadCount} unread
              </Text>
            ) : null}
          </div>
          {unreadCount > 0 ? (
            <button
              type="button"
              className="hw-notifications-app__mark-all"
              disabled={markingAll}
              onClick={() => {
                void markAllRead();
              }}
            >
              {markingAll ? "Marking…" : "Mark all read"}
            </button>
          ) : null}
        </header>

        <Cluster gap="sm" className="hw-notifications-app__tabs" data-hw-section="notifications.hub">
          {CATEGORIES.map((cat) => {
            const count = payload?.categories?.[cat.key]?.length ?? 0;
            return (
              <button
                key={cat.key}
                type="button"
                className={`hw-notifications-app__chip${category === cat.key ? " is-active" : ""}`}
                onClick={() => setCategory(cat.key)}
              >
                {cat.label}
                {count ? ` (${count})` : ""}
              </button>
            );
          })}
        </Cluster>

        {error ? (
          <div className="hw-notifications-app__status-row">
            <p className="hw-notifications-app__status">{error}</p>
            <button
              type="button"
              className="hw-notifications-app__retry"
              disabled={loading}
              onClick={() => setReloadToken((n) => n + 1)}
            >
              Retry
            </button>
          </div>
        ) : null}
        {loading ? <p className="hw-notifications-app__status">Loading…</p> : null}

        {!loading && (
          <Stack gap="sm" className="hw-notifications-app__list">
            {items.length === 0 ? (
              <p className="hw-notifications-app__status">Nothing in {category} yet.</p>
            ) : (
              items.map((item) => (
                <Surface
                  key={item.id}
                  tone="soft"
                  className={`hw-notifications-app__item${isUnread(item) ? " is-unread" : ""}`}
                >
                  <Text variant="title" as="h2">
                    {notificationTitle(item)}
                  </Text>
                  <Text variant="meta" as="p">
                    {formatWhen(item.created_at)}
                    {isUnread(item) ? " · New" : ""}
                  </Text>
                </Surface>
              ))
            )}
          </Stack>
        )}
      </Stage>
      <EmberField density="sparse" className="hw-notifications-app__embers" />
    </div>
  );
}
