import type { NotificationsPayload } from "../../types/social";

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
