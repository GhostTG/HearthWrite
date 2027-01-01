import type { LibraryPayload } from "../../types/library";

type PrefetchEntry<T> = {
  url: string;
  promise: Promise<{ ok: true; data: T } | { ok: false; err: unknown }>;
};

type LibraryPrefetchWindow = Window & {
  __hwLibraryPrefetch?: PrefetchEntry<LibraryPayload>;
};

function takeLibraryPrefetch(expectedUrl: string): PrefetchEntry<LibraryPayload>["promise"] | null {
  if (typeof window === "undefined") return null;
  const w = window as LibraryPrefetchWindow;
  const entry = w.__hwLibraryPrefetch;
  if (!entry) return null;
  const norm = (u: string) => u.replace(/\/$/, "");
  if (norm(entry.url) !== norm(expectedUrl)) return null;
  delete w.__hwLibraryPrefetch;
  return entry.promise;
}

export async function fetchLibraryPayload(
  url: string,
  restNonce?: string,
): Promise<LibraryPayload> {
  const pref = takeLibraryPrefetch(url);
  if (pref) {
    const settled = await pref;
    if (settled.ok && settled.data) {
      return settled.data;
    }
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
    throw new Error(`library payload ${res.status}`);
  }
  return (await res.json()) as LibraryPayload;
}
