import type {
  CommunitiesDiscoveryPayload,
  CommunityRoomPayload,
} from "../../types/social";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchCommunitiesDiscovery(
  endpoint: string,
  restNonce?: string,
): Promise<CommunitiesDiscoveryPayload> {
  const res = await fetch(endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Communities discovery failed: ${res.status}`);
  return (await res.json()) as CommunitiesDiscoveryPayload;
}

export async function fetchCommunityRoom(
  endpoint: string,
  idOrSlug: string,
  restNonce?: string,
): Promise<CommunityRoomPayload> {
  const url = `${endpoint.replace(/\/?$/, "/")}${encodeURIComponent(idOrSlug)}`;
  const res = await fetch(url, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Community room failed: ${res.status}`);
  return (await res.json()) as CommunityRoomPayload;
}
