import { useEffect, useState } from "react";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import type { HomePayload, RisingWriterDTO } from "../../types/home";
import type { CommunityDTO, CommunityPromptDTO } from "../../types/social";

export const slash = (s?: string, d = "/wp-json/") => (s || d).replace(/\/?$/, "/");

export const getJson = <T,>(url: string, nonce?: string, signal?: AbortSignal): Promise<T> =>
  fetch(url, {
    credentials: "include",
    headers: { Accept: "application/json", ...(nonce && { "X-WP-Nonce": nonce }) },
    signal,
  }).then((r) => {
    if (!r.ok) throw r.status;
    return r.json() as Promise<T>;
  });

export const cache = new Map<string, { d: unknown; t: number }>();

export const cacheGet = <T,>(k: string) => {
  const e = cache.get(k);
  const age = e ? Date.now() - e.t : 60_000;
  return age < 60_000 ? { d: e!.d as T, age } : undefined;
};

export const cacheSet = <T,>(k: string, d: T) => {
  cache.set(k, { d, t: Date.now() });
  return d;
};

export const withAbort = (fn: (s: AbortSignal) => void) => {
  const ac = new AbortController();
  fn(ac.signal);
  return () => ac.abort();
};

export const loadSwr = <T,>(
  key: string,
  url: string,
  nonce: string | undefined,
  onData: (d: T) => void,
  onErr?: (err: unknown) => void,
) =>
  withAbort((s) => {
    const hit = cacheGet<T>(key);
    const done = (d: T) => { if (!s.aborted) onData(d); };
    if (hit) {
      void Promise.resolve(hit.d).then(done);
      if (hit.age < 30_000) return;
    }
    void getJson<T>(url, nonce, s)
      .then((d) => done(cacheSet(key, d)))
      .catch((err) => { if (!s.aborted && !hit) onErr?.(err); });
  });

type SidebarData = {
  my_communities?: CommunityDTO[];
  community_prompts?: Array<{ prompt: CommunityPromptDTO; community: CommunityDTO }>;
  weekly_prompt?: HomePayload["prompt"] | null;
  rising_writers?: RisingWriterDTO[];
};

export function useFeedSidebar(boot: WpFeedBootstrap) {
  const [data, setData] = useState<SidebarData>({});
  useEffect(() => {
    const base = slash(boot.restUrl);
    return loadSwr<SidebarData>(
      `${base}|${boot.loggedIn ? boot.userId || 1 : 0}`,
      `${base}hw/v1/social/feed-sidebar`,
      boot.loggedIn ? boot.restNonce : undefined,
      setData,
    );
  }, [boot]);
  return data;
}
