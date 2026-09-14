import type { HomePayload } from "../../types/home";

export async function fetchHomePayload(url: string, restNonce?: string): Promise<HomePayload> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) {
    headers["X-WP-Nonce"] = restNonce;
  }
  const res = await fetch(url, {
    credentials: "include",
    headers,
  });
  if (!res.ok) {
    throw new Error(`home payload ${res.status}`);
  }
  return (await res.json()) as HomePayload;
}
