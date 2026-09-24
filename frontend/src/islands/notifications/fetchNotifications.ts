import type { NotificationsPayload } from "../../types/social";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchNotifications(
  endpoint: string,
  restNonce?: string,
): Promise<NotificationsPayload> {
  const res = await fetch(endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Notifications failed: ${res.status}`);
  return (await res.json()) as NotificationsPayload;
}
