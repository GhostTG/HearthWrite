import type { FeedPayload, FeedTab } from "../../types/social";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchFeed(
  endpoint: string,
  tab: FeedTab | string = "for_you",
  page = 1,
  restNonce?: string,
): Promise<FeedPayload> {
  const params = new URLSearchParams({
    tab: String(tab),
    page: String(page),
  });
  const res = await fetch(`${endpoint}?${params}`, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Feed failed: ${res.status}`);
  return (await res.json()) as FeedPayload;
}
