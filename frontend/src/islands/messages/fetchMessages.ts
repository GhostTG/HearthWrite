import type { MessagesPayload } from "../../types/social";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchMessages(
  endpoint: string,
  conversationId = 0,
  restNonce?: string,
): Promise<MessagesPayload> {
  const params = new URLSearchParams();
  if (conversationId > 0) params.set("c", String(conversationId));
  const qs = params.toString();
  const res = await fetch(qs ? `${endpoint}?${qs}` : endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Messages failed: ${res.status}`);
  return (await res.json()) as MessagesPayload;
}
