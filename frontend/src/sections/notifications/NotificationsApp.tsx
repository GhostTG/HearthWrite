import { Fragment, useEffect, useMemo, useState } from "react";
import type { WpNotificationsBootstrap } from "../../islands/notifications/bootstrap";
import {
  fetchNotifications,
  fetchStoryNotifyPrefs,
  saveStoryNotifyPref,
  type DigestCadence,
  type FollowedStoryAlertPref,
  type StoryAlertCadence,
} from "../../islands/notifications/fetchNotifications";
import { postAjax } from "../../lib/socialAjax";
import type {
  NotificationCategoryKey,
  NotificationItem,
  NotificationsPayload,
  SocialUserCard,
} from "../../types/social";
import "./notifications-app.css";

function clearNavUnreadBadge() {
  document
    .querySelectorAll(".hw-global-nav__notif .hw-global-nav__badge,[data-hw-nav-notif-unread]")
    .forEach((el) => el.remove());
  document.querySelectorAll("[data-hw-nav-notif-mark-all]").forEach((el) => {
    if (el instanceof HTMLButtonElement) {
      el.disabled = true;
      el.removeAttribute("aria-busy");
      if (/marking/i.test(el.textContent || "")) el.textContent = "Mark all read";
    }
  });
  document
    .querySelectorAll(".hw-global-nav__notif-item.is-unread")
    .forEach((el) => el.classList.remove("is-unread"));
}

function decrementNavUnreadBadge(nextCount?: number) {
  document
    .querySelectorAll(".hw-global-nav__notif .hw-global-nav__badge,[data-hw-nav-notif-unread]")
    .forEach((el) => {
      const current = typeof nextCount === "number"
        ? nextCount
        : Math.max(0, (parseInt(el.textContent || "0", 10) || 0) - 1);
      if (current <= 0) {
        el.remove();
      } else {
        el.textContent = String(current);
      }
    });
  if (typeof nextCount === "number" && nextCount <= 0) {
    clearNavUnreadBadge();
  }
}

function markSinglePayloadRead(
  data: NotificationsPayload,
  id: number,
  readAt: string,
): NotificationsPayload {
  const m = (i: NotificationItem): NotificationItem =>
    i.id === id && isUnread(i) ? { ...i, read_at: readAt } : i;
  const categories = { ...(data.categories || {}) } as NotificationsPayload["categories"];
  (Object.keys(categories) as NotificationCategoryKey[]).forEach((k) => {
    categories[k] = (categories[k] || []).map(m);
  });
  return { categories, items: (data.items || []).map(m) };
}

const isUnread = (i: NotificationItem) => !i.read_at;

function markPayloadRead(data: NotificationsPayload, readAt: string): NotificationsPayload {
  const m = (i: NotificationItem): NotificationItem => (isUnread(i) ? { ...i, read_at: readAt } : i);
  const categories = { ...(data.categories || {}) } as NotificationsPayload["categories"];
  (Object.keys(categories) as NotificationCategoryKey[]).forEach((k) => {
    categories[k] = (categories[k] || []).map(m);
  });
  return { categories, items: (data.items || []).map(m) };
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

const CATEGORIES: { key: NotificationCategoryKey; label: string }[] = (["activity","reading","conversations","system"] as const).map((k) => ({ key: k, label: k[0].toUpperCase() + k.slice(1) }));
type HubTabKey = NotificationCategoryKey | "stories";

const DIGEST_OPTIONS: { value: DigestCadence; label: string }[] = [
  { value: "daily", label: "Daily" },
  { value: "weekly", label: "Weekly" },
  { value: "off", label: "Off" },
];

const STORY_CADENCE_OPTIONS: { value: StoryAlertCadence; label: string }[] = [
  { value: "instant", label: "Instant" },
  { value: "digest", label: "Digest" },
  { value: "mute", label: "Mute" },
];

const parseIso = (iso: string) => new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));

function formatWhen(iso: string): string {
  if (!iso) return "";
  const d = parseIso(iso);
  return Number.isNaN(d.getTime()) ? iso : d.toLocaleString(undefined, { month: "short", day: "numeric", hour: "numeric", minute: "2-digit" });
}

function dateGroup(iso: string): string {
  const d = parseIso(iso);
  if (Number.isNaN(d.getTime())) return "Earlier";
  const n = new Date();
  const days = Math.floor((new Date(n.getFullYear(), n.getMonth(), n.getDate()).getTime() - new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime()) / 86_400_000);
  return days <= 0 ? "Today" : days === 1 ? "Yesterday" : days < 7 ? "This week" : "Earlier";
}

const TITLES: Record<string, string> = {
  community_reply: "New community reply",
  friend_request: "Friend request",
  friend_accepted: "Friend request accepted",
  community_invite: "Community invite",
  chapter_publish: "New chapter",
  author_announcement: "Author announcement",
  dm_message: "New message",
  arena_prompt_live: "Weekly Prompt is live",
  arena_placement: "Weekly Prompt placement",
  arena_badge: "Weekly Prompt badge",
  arena_streak: "Weekly Prompt streak",
  arena_vote_received: "Weekly Prompt vote",
  arena_draft_deadline: "Weekly Prompt draft reminder",
  progression_badge: "New badge",
  calling_complete: "Calling complete",
  calling_payout: "Calling payout",
  community_report: "Community report update",
};
const notificationTitle = (i: NotificationItem) => TITLES[i.type || "notice"] || (i.type || "notice").replace(/_/g, " ");

function payloadString(item: NotificationItem, keys: string[]): string {
  const p = item.payload || {};
  for (const k of keys) {
    const v = p[k];
    if (typeof v === "string" && v.trim()) return v.trim();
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

const EMAIL_PREFS: { key: string; label: string }[] = [
  { key: "email_chapters", label: "Email new chapters" },
  { key: "email_digest", label: "Community digest" },
];

export function NotificationsApp({ boot }: NotificationsAppProps) {
  const loggedIn = !!boot.loggedIn;
  const [category, setCategory] = useState<HubTabKey>("activity");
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
  const [digestCadence, setDigestCadence] = useState<DigestCadence>("off");
  const [allowEmailExport, setAllowEmailExport] = useState(false);
  const [followedStories, setFollowedStories] = useState<FollowedStoryAlertPref[]>([]);
  const [storiesLoading, setStoriesLoading] = useState(loggedIn);
  const [savingDigest, setSavingDigest] = useState(false);
  const [savingStoryId, setSavingStoryId] = useState<number | null>(null);
  const [storyError, setStoryError] = useState("");

  const [reloadToken, setReloadToken] = useState(0);

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    const controller = new AbortController();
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
        const st = Number((err as { status?: number })?.status || 0);
        setError(st === 429 ? "Too many requests. Wait a moment, then retry." : "Could not load notifications");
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

  useEffect(() => {
    if (!loggedIn) return;
    let cancelled = false;
    const controller = new AbortController();
    void fetchStoryNotifyPrefs(boot.restUrl, boot.restNonce, boot.nonce, controller.signal)
      .then((data) => {
        if (cancelled) return;
        setDigestCadence(data.digest_cadence || "off");
        setAllowEmailExport(Boolean(data.allow_author_email_export));
        setFollowedStories(Array.isArray(data.stories) ? data.stories : []);
        setStoryError("");
      })
      .catch((err) => {
        if (cancelled || (err && (err as { name?: string }).name === "AbortError")) return;
        setStoryError("Could not load story notification settings.");
      })
      .finally(() => {
        if (!cancelled) setStoriesLoading(false);
      });
    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [boot.restUrl, boot.restNonce, boot.nonce, loggedIn]);

  const items = useMemo(() => {
    if (!payload || category === "stories") return [];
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

  async function saveDigestSetting(patch: { cadence?: DigestCadence; allow_author_email_export?: boolean }) {
    if (savingDigest) return;
    const prevCadence = digestCadence;
    const prevExport = allowEmailExport;
    if (patch.cadence !== undefined) setDigestCadence(patch.cadence);
    if (patch.allow_author_email_export !== undefined) setAllowEmailExport(patch.allow_author_email_export);
    setSavingDigest(true);
    setStoryError("");
    const fields: Record<string, string> = {};
    if (patch.cadence !== undefined) fields.cadence = patch.cadence;
    if (patch.allow_author_email_export !== undefined) {
      fields.allow_author_email_export = patch.allow_author_email_export ? "1" : "0";
    }
    const result = await postAjax("hw_save_chapter_digest_pref", fields, boot);
    setSavingDigest(false);
    if (!result.ok) {
      setDigestCadence(prevCadence);
      setAllowEmailExport(prevExport);
      setStoryError(result.message || "Could not save Story Digest setting.");
    }
  }

  async function savePerStoryCadence(storyId: number, mode: StoryAlertCadence) {
    if (savingStoryId !== null) return;
    const prev = followedStories;
    setFollowedStories((list) => list.map((s) => (s.id === storyId ? { ...s, mode } : s)));
    setSavingStoryId(storyId);
    setStoryError("");
    try {
      await saveStoryNotifyPref(boot.restUrl, storyId, mode, boot.restNonce, boot.nonce);
    } catch (err) {
      setFollowedStories(prev);
      setStoryError(err instanceof Error ? err.message : "Could not save story alert setting.");
    } finally {
      setSavingStoryId(null);
    }
  }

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

  function markItemRead(item: NotificationItem) {
    if (!isUnread(item) || !item.id) return;
    const nonce = boot.nonce || window.HearthwriteCore?.nonce || "";
    const readAt = new Date().toISOString().slice(0, 19).replace("T", " ");
    const nextUnread = Math.max(0, unreadCount - 1);
    setPayload((prev) => (prev ? markSinglePayloadRead(prev, item.id, readAt) : prev));
    setUnreadOverride(nextUnread);
    decrementNavUnreadBadge(nextUnread);
    if (!nonce || !boot.ajaxUrl) return;
    const body = new URLSearchParams({
      action: "hw_notifications_mark_read",
      nonce,
      id: String(item.id),
    });
    void fetch(boot.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body,
    }).catch(() => {});
  }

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
              <button
                type="button"
                role="tab"
                className={`lib-tab${category === "stories" ? " on" : ""}`}
                aria-selected={category === "stories"}
                onClick={() => setCategory("stories")}
              >
                <span className="lt">Story notifications</span>
                <b className="ln">{followedStories.length}</b>
              </button>
            </div>
            {category !== "stories" ? (
              <div className="lib-seg" role="group" aria-label="Show">
                <button type="button" className={unreadOnly ? "" : "on"} aria-pressed={!unreadOnly} onClick={() => setUnreadOnly(false)}>All</button>
                <button type="button" className={unreadOnly ? "on" : ""} aria-pressed={unreadOnly} onClick={() => setUnreadOnly(true)}>Unread</button>
              </div>
            ) : null}
          </div>
          {category === "stories" ? (
            <div className="nt-story-prefs" data-hw-section="notifications.story-prefs">
              {storyError ? <p className="nt-empty" role="alert">{storyError}</p> : null}
              <div className="md-well nt-prefs nt-story-global">
                <div className="nt-pref">
                  <span>Story Digest</span>
                  <div className="lib-seg" role="group" aria-label="Story Digest">
                    {DIGEST_OPTIONS.map((opt) => (
                      <button
                        key={opt.value}
                        type="button"
                        className={digestCadence === opt.value ? "on" : ""}
                        aria-pressed={digestCadence === opt.value}
                        disabled={savingDigest}
                        onClick={() => void saveDigestSetting({ cadence: opt.value })}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </div>
                </div>
                <div className="nt-pref">
                  <span>Author email export</span>
                  <div className="lib-seg" role="group" aria-label="Author email export">
                    {([true, false] as const).map((enabled) => (
                      <button
                        key={String(enabled)}
                        type="button"
                        className={allowEmailExport === enabled ? "on" : ""}
                        aria-pressed={allowEmailExport === enabled}
                        disabled={savingDigest}
                        onClick={() => void saveDigestSetting({ allow_author_email_export: enabled })}
                      >
                        {enabled ? "On" : "Off"}
                      </button>
                    ))}
                  </div>
                </div>
              </div>

              <div className="md-well nt-story-list">
                <div className="nt-story-head">
                  <h3>Followed stories</h3>
                  <span className="clay-pill lib-count">{followedStories.length}</span>
                </div>
                {storiesLoading ? <p className="nt-empty" role="status">Loading…</p> : null}
                {!storiesLoading && followedStories.length === 0 ? (
                  <p className="nt-empty">Not following any stories yet.</p>
                ) : null}
                {!storiesLoading && followedStories.map((story) => (
                  <div className="nt-story-row" key={story.id}>
                    <a className="nt-story-cv" href={story.url}>
                      {story.cover_url ? (
                        <img src={story.cover_url} alt="" loading="lazy" />
                      ) : (
                        <span className="nt-story-cloth" aria-hidden="true">◆</span>
                      )}
                    </a>
                    <div className="nt-story-meta">
                      <a className="nt-story-title" href={story.url}>{story.title}</a>
                      {story.author ? <span className="nt-story-author">{story.author}</span> : null}
                    </div>
                    <div className="lib-seg" role="group" aria-label={`Alert cadence for ${story.title}`}>
                      {STORY_CADENCE_OPTIONS.map((opt) => (
                        <button
                          key={opt.value}
                          type="button"
                          className={story.mode === opt.value ? "on" : ""}
                          aria-pressed={story.mode === opt.value}
                          disabled={savingStoryId === story.id}
                          onClick={() => void savePerStoryCadence(story.id, opt.value)}
                        >
                          {opt.label}
                        </button>
                      ))}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          ) : (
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
                        onClick={() => {
                          if (unread) markItemRead(item);
                        }}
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
                          {href ? (
                            <a
                              className="cbtn sm"
                              href={href}
                              onClick={() => {
                                if (unread) markItemRead(item);
                              }}
                            >
                              View
                            </a>
                          ) : null}
                        </div>
                      </article>
                    );
                  })}
                </Fragment>
              );
            })}
          </div>
          )}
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
          <section className="lib-slab" aria-label="Email delivery">
            <header className="csh">
              <h2 className="cst">Email alerts</h2>
            </header>
            <div className="md-well nt-prefs">
              {EMAIL_PREFS.map((pref) => (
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
