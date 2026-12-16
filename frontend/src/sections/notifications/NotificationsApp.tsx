import { Fragment, useEffect, useMemo, useState } from "react";
import type { WpNotificationsBootstrap } from "../../islands/notifications/bootstrap";
import { fetchNotifications } from "../../islands/notifications/fetchNotifications";
import { postAjax } from "../../lib/socialAjax";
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

function payloadString(item: NotificationItem, keys: string[]): string {
  const payload = item.payload || {};
  for (const key of keys) {
    const value = payload[key];
    if (typeof value === "string" && value.trim()) return value.trim();
  }
  return "";
}

function itemTitle(item: NotificationItem): string {
  return payloadString(item, ["title"]) || notificationTitle(item);
}

function titleWithStory(title: string, story: string) {
  if (!story || !title.includes(story)) return title;
  const [before, after] = title.split(story);
  return (
    <>
      {before}
      <i>{story}</i>
      {after}
    </>
  );
}

function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "";
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0] || ""}${parts[1][0] || ""}`.toUpperCase();
}

const ALERT_PREFS: { key: string; label: string }[] = [
  { key: "chapters", label: "New chapters" },
  { key: "community", label: "Community replies" },
  { key: "arena", label: "Weekly Prompts" },
  { key: "badges", label: "Badges & progression" },
  { key: "jobs", label: "Job Board" },
  { key: "reports", label: "Community reports" },
  { key: "art", label: "Story art" },
  { key: "messages", label: "Direct messages" },
  { key: "social", label: "Friend requests" },
];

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
      <main className="lib md md-notes hw-notifications-app" data-hw-notifications="react">
        <div className="lib-top">
          <h1 className="lib-h1">Notifications</h1>
        </div>
        <section className="lib-slab nt-gate">
          <p>Log in to see activity, reading updates, and conversations.</p>
          <a className="cbtn pri" href={boot.loginUrl || "/wp-login.php"}>Log in</a>
        </section>
      </main>
    );
  }

  return (
    <main className="lib md md-notes hw-notifications-app" data-hw-notifications="react" id="notifications">
      <div className="lib-top">
        <h1 className="lib-h1">Notifications</h1>
        <div className="lib-top-r">
          <span className="clay-pill lib-total hw-notifications-app__unread"><b>{unreadCount}</b> unread</span>
          <a className="cbtn" href={settingsUrl}>
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="8" cy="8" r="2.2" /><path d="M8 1.5v2M8 12.5v2M1.5 8h2M12.5 8h2M3.4 3.4l1.4 1.4M11.2 11.2l1.4 1.4M3.4 12.6l1.4-1.4M11.2 4.8l1.4-1.4" /></svg>
            Settings
          </a>
          <button
            type="button"
            className="cbtn pri hw-notifications-app__mark-all"
            disabled={markingAll || unreadCount <= 0}
            onClick={() => void markAllRead()}
          >
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="m3.5 8.5 3 3 6-7" /></svg>
            {markingAll ? "Marking…" : "Mark all read"}
          </button>
        </div>
      </div>

      <div className="nt-cols">
        <section className="lib-slab nt-inbox" aria-label="Inbox" data-hw-section="notifications.hub">
          <div className="lib-tabhead">
            <div className="lib-tabs" role="tablist" aria-label="Notification types">
              {CATEGORIES.map((cat) => {
                const count = payload?.categories?.[cat.key]?.length ?? 0;
                const on = category === cat.key;
                return (
                  <button
                    key={cat.key}
                    type="button"
                    role="tab"
                    className={`lib-tab${on ? " on" : ""}`}
                    aria-selected={on}
                    onClick={() => setCategory(cat.key)}
                  >
                    <span className="lt">{cat.label}</span>
                    <b className="ln">{count}</b>
                  </button>
                );
              })}
            </div>
            <div className="lib-seg" role="group" aria-label="Show">
              <button type="button" className={unreadOnly ? "" : "on"} aria-pressed={!unreadOnly} onClick={() => setUnreadOnly(false)}>All</button>
              <button type="button" className={unreadOnly ? "on" : ""} aria-pressed={unreadOnly} onClick={() => setUnreadOnly(true)}>Unread</button>
            </div>
          </div>
          <div className="md-well nt-list">
            {error ? (
              <p className="nt-empty" role="alert">
                {error}{" "}
                <button
                  type="button"
                  className="cbtn sm"
                  disabled={loading}
                  onClick={() => {
                    setLoading(true);
                    setError("");
                    setReloadToken((n) => n + 1);
                  }}
                >
                  Retry
                </button>
              </p>
            ) : null}
            {loading ? <p className="nt-empty" role="status">Loading…</p> : null}
            {!loading && groups.length === 0 ? <p className="nt-empty">Nothing in {category} yet.</p> : null}
            {!loading && groups.map(([label, groupItems]) => {
              const fresh = groupItems.filter(isUnread).length;
              return (
                <Fragment key={label}>
                  <div className="nt-day">
                    <span>{label}</span>
                    {fresh > 0 ? <span>{fresh} new</span> : null}
                  </div>
                  {groupItems.map((item) => {
                    const unread = isUnread(item);
                    const title = itemTitle(item);
                    const story = payloadString(item, ["story_title"]);
                    const quote = payloadString(item, ["excerpt", "quote", "body", "message", "detail"]);
                    const actor = payloadString(item, ["actor_name", "author_name", "name", "from"]);
                    const cover = payloadString(item, ["cover", "cover_url", "thumb"]);
                    const href = payloadString(item, ["url"]);
                    const mark = initials(actor || title);
                    return (
                      <article
                        key={item.id}
                        className={`nt-row hw-notifications-app__item${unread ? " unread is-unread" : ""}`}
                      >
                        <span className="nt-dot" aria-label={unread ? "Unread" : "Read"} />
                        <span className="nt-av">
                          {cover ? (
                            <span className="ccv th"><img src={cover} alt="" /></span>
                          ) : (
                            <span className="md-ini" aria-hidden="true">{mark}</span>
                          )}
                        </span>
                        <div className="nt-body">
                          <h3>{titleWithStory(title, story)}</h3>
                          {quote && quote !== title ? <q>{quote}</q> : null}
                          <div className="md-meta">
                            {unread ? <span className="md-chip ember">New</span> : null}
                            <span>{formatWhen(item.created_at)}</span>
                          </div>
                        </div>
                        <div className="nt-acts">
                          {href ? <a className="cbtn sm" href={href}>View</a> : null}
                        </div>
                      </article>
                    );
                  })}
                </Fragment>
              );
            })}
          </div>
        </section>

        <aside className="nt-rail">
          <section className="lib-slab" aria-label="Friend requests">
            <header className="csh">
              <h2 className="cst">Requests</h2>
              <div className="cshr">
                <span className="clay-pill lib-count" aria-label={`${friendRequests.length} requests`}>{friendRequests.length}</span>
              </div>
            </header>
            <div className="md-well nt-reqs">
              {friendRequests.length === 0 ? <p className="nt-empty">No pending requests.</p> : null}
              {friendRequests.map((request) => (
                <div className="nt-req" key={request.id}>
                  {request.avatar ? (
                    <span className="md-ini" aria-hidden="true"><img src={request.avatar} alt="" /></span>
                  ) : (
                    <span className="md-ini" aria-hidden="true">{initials(request.name)}</span>
                  )}
                  <div>
                    <h3><a href={request.url}>{request.name}</a></h3>
                  </div>
                  <div className="nt-ra">
                    <button type="button" className="cbtn sm" disabled={respondingTo !== null} onClick={() => void respondToRequest(request.id, true)}>Accept</button>
                    <button type="button" className="cbtn sm" disabled={respondingTo !== null} onClick={() => void respondToRequest(request.id, false)}>Decline</button>
                  </div>
                </div>
              ))}
            </div>
          </section>

          <section className="lib-slab" aria-label="Delivery">
            <header className="csh">
              <h2 className="cst">In-app alerts</h2>
              <div className="cshr">
                <a className="clay-pill section-link" href={settingsUrl}>
                  Settings
                  <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" /></svg>
                </a>
              </div>
            </header>
            <div className="md-well nt-prefs">
              {ALERT_PREFS.map((pref) => (
                <div className="nt-pref" key={pref.key}>
                  <span>{pref.label}</span>
                  <div className="lib-seg" role="group" aria-label={pref.label}>
                    {([true, false] as const).map((enabled) => (
                      <button
                        key={String(enabled)}
                        type="button"
                        className={(preferences[pref.key] !== false) === enabled ? "on" : ""}
                        aria-pressed={(preferences[pref.key] !== false) === enabled}
                        disabled={savingPreferences}
                        onClick={() => void savePreference(pref.key, enabled)}
                      >
                        {enabled ? "On" : "Off"}
                      </button>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          </section>
        </aside>
      </div>
    </main>
  );
}
