import type { LibraryPayload } from "../../types/library";

export async function fetchLibraryPayload(
  url: string,
  restNonce?: string,
): Promise<LibraryPayload> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) {
    headers["X-WP-Nonce"] = restNonce;
  }
  const res = await fetch(url, {
    credentials: "include",
    headers,
  });
  if (!res.ok) {
    throw new Error(`library payload ${res.status}`);
  }
  return (await res.json()) as LibraryPayload;
}
