import type { HomePayload } from "../../types/home";

declare global {
  interface Window {
    /** Started from wp_head so the REST payload overlaps HTML/CSS/JS download. */
    __hwHomePayloadPromise?: Promise<HomePayload>;
  }
}

export async function fetchHomePayload(url: string, restNonce?: string): Promise<HomePayload> {
  const early = window.__hwHomePayloadPromise;
  if (early) {
    window.__hwHomePayloadPromise = undefined;
    return early;
  }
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
