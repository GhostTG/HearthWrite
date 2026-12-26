import { useEffect, useState } from "react";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import type { HomePayload, RisingWriterDTO } from "../../types/home";
import type { CommunitiesDiscoveryPayload, CommunityDTO, CommunityPromptDTO, CommunityRoomPayload } from "../../types/social";

export const getJson = <T,>(url: string, nonce?: string): Promise<T> => fetch(url, { credentials: "include", headers: nonce ? { Accept: "application/json", "X-WP-Nonce": nonce } : { Accept: "application/json" } }).then((r) => { if (!r.ok) throw new Error(String(r.status)); return r.json() as Promise<T>; });

export function useFeedSidebar(boot: WpFeedBootstrap) {
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [weeklyPrompt, setWeeklyPrompt] = useState<HomePayload["prompt"] | null>(null);
  const [risingWriters, setRisingWriters] = useState<RisingWriterDTO[]>([]);
  const [communityPrompts, setCommunityPrompts] = useState<Array<{ prompt: CommunityPromptDTO; community: CommunityDTO }>>([]);

  useEffect(() => {
    if (!boot.loggedIn || !boot.restCommunities) return;
    let cancelled = false;
    const base = boot.restCommunities.replace(/\/?$/, "/");
    void getJson<CommunitiesDiscoveryPayload>(boot.restCommunities, boot.restNonce)
      .then(async (data) => {
        const list = data.my_communities || [];
        if (cancelled) return;
        setMyCommunities(list);
        const rooms = await Promise.all(
          list.slice(0, 3).map((c) =>
            getJson<CommunityRoomPayload>(base + String(c.id), boot.restNonce)
              .then((room) => ({ room, community: c }))
              .catch(() => null),
          ),
        );
        if (!cancelled) {
          setCommunityPrompts(
            rooms
              .flatMap((e) =>
                (e?.room.prompts || [])
                  .filter((p) => p.status === "open")
                  .map((prompt) => ({ prompt, community: e!.community })),
              )
              .slice(0, 3),
          );
        }
      })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [boot.loggedIn, boot.restCommunities, boot.restNonce]);

  useEffect(() => {
    let cancelled = false;
    const endpoint = (boot.restUrl || "/wp-json/").replace(/\/?$/, "/") + "hw/v1/home";
    void getJson<HomePayload>(endpoint)
      .then((data) => {
        if (!cancelled) {
          setWeeklyPrompt(data.prompt || null);
          setRisingWriters((data.rising_writers || []).filter((w) => w.id > 0 && w.name));
        }
      })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [boot.restUrl]);

  return { myCommunities, weeklyPrompt, risingWriters, communityPrompts };
}
