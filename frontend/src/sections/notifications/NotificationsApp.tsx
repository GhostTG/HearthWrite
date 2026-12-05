import { useEffect, useMemo, useState } from "react";
import type { WpNotificationsBootstrap } from "../../islands/notifications/bootstrap";
import { fetchNotifications } from "../../islands/notifications/fetchNotifications";
import { postAjax } from "../../lib/socialAjax";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type {
  NotificationCategoryKey,
  NotificationItem,
  NotificationsPayload,
  SocialUserCard,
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

function dateGroup(iso: string): string {
  const date = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return "Earlier";
  const now = new Date();
  const startOfDay = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
  const itemDay = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
  const days = Math.floor((startOfDay - itemDay) / 86_400_000);
  if (days <= 0) return "Today";
  if (days === 1) return "Yesterday";
  if (days < 7) return "This week";
  return "Earlier";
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
  const [unreadOnly, setUnreadOnly] = useState(false);
  const [payload, setPayload] = useState<NotificationsPayload | null>(null);
  const [loading, setLoading] = useState(loggedIn);
  const [error, setError] = useState("");
  const [markingAll, setMarkingAll] = useState(false);
  const [friendRequests, setFriendRequests] = useState<SocialUserCard[]>([]);
  const [preferences, setPreferences] = useState<Record<string, boolean>>(boot.prefs || {});
  const [savingPreferences, setSavingPreferences] = useState(false);
  const [respondingTo, setRespondingTo] = useState<number | null>(null);
  const [unreadOverride, setUnreadOverride] = useState<number | null>(
    loggedIn ? Math.max(0, Number(boot.unreadCount || 0)) : 0,
  );

  const [reloadToken, setReloadToken] = useState(0);

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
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

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    void postAjax<{ incoming?: SocialUserCard[] }>("hw_friend_requests_list", {}, boot)
      .then((result) => {
        if (!cancelled && result.ok) setFriendRequests(result.data?.incoming || []);
      });
    return () => {
      cancelled = true;
    };
  }, [boot, loggedIn]);

  const items = useMemo(() => {
    if (!payload) return [];
    const categoryItems = payload.categories?.[category] || [];
    return unreadOnly ? categoryItems.filter(isUnread) : categoryItems;
  }, [category, payload, unreadOnly]);

  const unreadCount = useMemo(() => {
    if (unreadOverride !== null && !payload) return unreadOverride;
    if (!payload) return unreadOverride ?? 0;
    const pool = payload.items?.length
      ? payload.items
      : Object.values(payload.categories || {}).flat();
    return pool.filter(isUnread).length;
  }, [payload, unreadOverride]);

  const groups = useMemo(() => {
    const grouped = new Map<string, NotificationItem[]>();
    items.forEach((item) => {
      const label = dateGroup(item.created_at);
      grouped.set(label, [...(grouped.get(label) || []), item]);
    });
    return [...grouped.entries()];
  }, [items]);

  async function savePreference(key: string, enabled: boolean) {
    if (savingPreferences) return;
    if ((preferences[key] !== false) === enabled) return;
    const previous = preferences;
    const next = { ...preferences, [key]: enabled };
    setPreferences(next);
    setSavingPreferences(true);
    const result = await postAjax("hw_notifications_save_prefs", {
      prefs: JSON.stringify(next),
    }, boot);
    setSavingPreferences(false);
    if (!result.ok) {
      setPreferences(previous);
      setError(result.message || "Could not save notification settings.");
    }
  }

  async function respondToRequest(userId: number, accept: boolean) {
    if (respondingTo !== null) return;
    setRespondingTo(userId);
    const result = await postAjax("hw_friend_request_respond", { user_id: userId, accept }, boot);
    setRespondingTo(null);
    if (result.ok) {
      setFriendRequests((previous) => previous.filter((request) => request.id !== userId));
    } else {
      setError(result.message || "Could not update friend request.");
    }
  }

  const settingsUrl = boot.homeUrl
    ? new URL("settings/", boot.homeUrl).toString()
    : "/settings/";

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
      <div className="hw-notifications-app" data-hw-notifications="react">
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
      </div>
    );
  }

  return (
    <div className="hw-notifications-app" data-hw-notifications="react">
      <Stage density="wide" adAware pad={false} className="hw-notifications-app__stage">
        <header className="hw-notifications-app__hero">
          <Text variant="hero" as="h1">Notifications</Text>
          <div className="hw-notifications-app__actions">
            <span className="hw-notifications-app__unread">{unreadCount} unread</span>
            <a className="hw-notifications-app__action" href={settingsUrl}>Settings</a>
            <button
              type="button"
              className="hw-notifications-app__action hw-notifications-app__action--primary"
              disabled={markingAll || unreadCount <= 0}
              onClick={() => void markAllRead()}
            >
              {markingAll ? "Marking…" : "Mark all read"}
            </button>
          </div>
        </header>

        <div className="hw-notifications-app__layout">
          <section className="hw-notifications-app__inbox" data-hw-section="notifications.hub">
            <div className="hw-notifications-app__toolbar">
              <Cluster gap="sm" className="hw-notifications-app__tabs">
                {CATEGORIES.map((cat) => {
                  const count = payload?.categories?.[cat.key]?.length ?? 0;
                  return (
                    <button
                      key={cat.key}
                      type="button"
                      className={`hw-notifications-app__chip${category === cat.key ? " is-active" : ""}`}
                      aria-pressed={category === cat.key}
                      onClick={() => setCategory(cat.key)}
                    >
                      {cat.label}
                      <span>{count}</span>
                    </button>
                  );
                })}
              </Cluster>
              <div className="hw-notifications-app__read-filter" role="group" aria-label="Notification filter">
                {(["all", "unread"] as const).map((filter) => (
                  <button
                    key={filter}
                    type="button"
                    className={unreadOnly === (filter === "unread") ? "is-active" : ""}
                    aria-pressed={unreadOnly === (filter === "unread")}
                    onClick={() => setUnreadOnly(filter === "unread")}
                  >
                    {filter === "all" ? "All" : "Unread"}
                  </button>
                ))}
              </div>
            </div>
            {error ? (
              <div className="hw-notifications-app__status-row">
                <p className="hw-notifications-app__status" role="alert">{error}</p>
                <button
                  type="button"
                  className="hw-notifications-app__retry"
                  disabled={loading}
                  onClick={() => {
                    setLoading(true);
                    setError("");
                    setReloadToken((n) => n + 1);
                  }}
                >
                  Retry
                </button>
              </div>
            ) : null}
            {loading ? <p className="hw-notifications-app__status" role="status">Loading…</p> : null}
            {!loading && (
              <div className="hw-notifications-app__list">
                {groups.length === 0 ? (
                  <p className="hw-notifications-app__status">Nothing in {category} yet.</p>
                ) : (
                  groups.map(([label, groupItems]) => (
                    <section className="hw-notifications-app__day" key={label}>
                      <h2 className="hw-notifications-app__day-heading">{label}</h2>
                      {groupItems.map((item) => (
                        <article
                          key={item.id}
                          className={`hw-notifications-app__item${isUnread(item) ? " is-unread" : ""}`}
                        >
                          <span className="hw-notifications-app__item-dot" aria-hidden="true" />
                          <div className="hw-notifications-app__item-copy">
                            <h3>{notificationTitle(item)}</h3>
                            <p>{formatWhen(item.created_at)}{isUnread(item) ? " · New" : ""}</p>
                          </div>
                        </article>
                      ))}
                    </section>
                  ))
                )}
              </div>
            )}
          </section>

          <aside className="hw-notifications-app__rail">
            <section className="hw-notifications-app__rail-panel">
              <header className="hw-notifications-app__rail-heading">
                <h2>Requests</h2><span>{friendRequests.length}</span>
              </header>
              {friendRequests.map((request) => (
                <article className="hw-notifications-app__request" key={request.id}>
                  <a className="hw-notifications-app__request-person" href={request.url}>
                    {request.avatar ? <img src={request.avatar} alt="" /> : null}
                    <span>{request.name}</span>
                  </a>
                  <div className="hw-notifications-app__request-actions">
                    <button type="button" disabled={respondingTo !== null} onClick={() => void respondToRequest(request.id, true)}>Accept</button>
                    <button type="button" disabled={respondingTo !== null} onClick={() => void respondToRequest(request.id, false)}>Decline</button>
                  </div>
                </article>
              ))}
              {friendRequests.length === 0 ? <p className="hw-notifications-app__status">No pending requests.</p> : null}
            </section>

            <section className="hw-notifications-app__rail-panel">
              <header className="hw-notifications-app__rail-heading">
                <h2>In-app alerts</h2><a href={settingsUrl}>Settings →</a>
              </header>
              {[
                ["chapters", "New chapters"],
                ["community", "Community replies"],
                ["reports", "Community reports"],
                ["arena", "Weekly Prompts"],
                ["badges", "Badges & progression"],
                ["jobs", "Job Board"],
                ["art", "Story art"],
                ["messages", "Direct messages"],
                ["social", "Friend requests"],
              ].map(([key, label]) => (
                <label className="hw-notifications-app__preference" key={key}>
                  <span>{label}</span>
                  <span className="hw-notifications-app__preference-control">
                    {([true, false] as const).map((enabled) => (
                      <button
                        key={String(enabled)}
                        type="button"
                        aria-pressed={(preferences[key] !== false) === enabled}
                        disabled={savingPreferences}
                        onClick={() => void savePreference(key, enabled)}
                      >
                        {enabled ? "On" : "Off"}
                      </button>
                    ))}
                  </span>
                </label>
              ))}
            </section>
          </aside>
        </div>
      </Stage>
    </div>
  );
}
