import type { NotificationsPayload } from "../../types/social";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchNotifications(
  endpoint: string,
  restNonce?: string,
  signal?: AbortSignal,
): Promise<NotificationsPayload> {
  const res = await fetch(endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
    signal,
  });
  if (!res.ok) {
    const err = new Error(`Notifications failed: ${res.status}`) as Error & { status?: number };
    err.status = res.status;
    throw err;
  }
  return (await res.json()) as NotificationsPayload;
}
