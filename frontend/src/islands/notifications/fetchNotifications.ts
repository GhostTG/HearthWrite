import type { NotificationsPayload } from "../../types/social";

export type StoryAlertCadence = "instant" | "digest" | "mute";
export type DigestCadence = "daily" | "weekly" | "off";

export type FollowedStoryAlertPref = {
  id: number;
  title: string;
  url: string;
  author: string;
  cover_url: string;
  mode: StoryAlertCadence;
};

export type StoryNotifyPrefsPayload = {
  digest_cadence: DigestCadence;
  allow_author_email_export: boolean;
  stories: FollowedStoryAlertPref[];
};

export async function fetchNotifications(
  endpoint: string,
  restNonce?: string,
  signal?: AbortSignal,
): Promise<NotificationsPayload> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  const res = await fetch(endpoint, { credentials: "include", headers, signal });
  if (!res.ok) throw Object.assign(new Error(`Notifications failed: ${res.status}`), { status: res.status });
  return (await res.json()) as NotificationsPayload;
}

export async function fetchStoryNotifyPrefs(
  restUrl: string,
  restNonce?: string,
  nonce?: string,
  signal?: AbortSignal,
): Promise<StoryNotifyPrefsPayload> {
  const base = restUrl.replace(/\/?$/, "/");
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  if (nonce) headers["X-HW-Nonce"] = nonce;
  const res = await fetch(`${base}hearthwrite/v1/story-notify-prefs`, {
    credentials: "include",
    headers,
    signal,
  });
  if (!res.ok) throw Object.assign(new Error(`Story notification settings failed: ${res.status}`), { status: res.status });
  return (await res.json()) as StoryNotifyPrefsPayload;
}

export async function saveStoryNotifyPref(
  restUrl: string,
  storyId: number,
  mode: StoryAlertCadence,
  restNonce?: string,
  nonce?: string,
): Promise<{ story_id: number; mode: StoryAlertCadence; label: string }> {
  const base = restUrl.replace(/\/?$/, "/");
  const headers: Record<string, string> = {
    Accept: "application/json",
    "Content-Type": "application/json",
  };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  if (nonce) headers["X-HW-Nonce"] = nonce;
  const res = await fetch(`${base}hearthwrite/v1/story-notify-pref`, {
    method: "POST",
    credentials: "include",
    headers,
    body: JSON.stringify({ story_id: storyId, mode }),
  });
  if (!res.ok) throw Object.assign(new Error(`Could not save story alert preference (${res.status})`), { status: res.status });
  return (await res.json()) as { story_id: number; mode: StoryAlertCadence; label: string };
}
