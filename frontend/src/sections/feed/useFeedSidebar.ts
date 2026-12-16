import { useEffect, useState } from "react";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
import type { HomePayload, RisingWriterDTO } from "../../types/home";
import type { CommunityDTO, CommunityPromptDTO } from "../../types/social";

export function useFeedSidebar(boot: WpFeedBootstrap) {
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [weeklyPrompt, setWeeklyPrompt] = useState<HomePayload["prompt"] | null>(null);
  const [risingWriters, setRisingWriters] = useState<RisingWriterDTO[]>([]);
  const [communityPrompts, setCommunityPrompts] = useState<
    Array<{ prompt: CommunityPromptDTO; community: CommunityDTO }>
  >([]);

  useEffect(() => {
    if (!boot.loggedIn || !boot.restCommunities) return;
    let cancelled = false;
    void fetchCommunitiesDiscovery(boot.restCommunities, boot.restNonce)
      .then(async (data) => {
        const communities = data.my_communities || [];
        if (cancelled) return;
        setMyCommunities(communities);
        const rooms = await Promise.all(
          communities.slice(0, 3).map((community) =>
            fetchCommunityRoom(boot.restCommunities!, String(community.id), boot.restNonce)
              .then((room) => ({ room, community }))
              .catch(() => null),
          ),
        );
        if (!cancelled) {
          setCommunityPrompts(
            rooms
              .flatMap((entry) =>
                (entry?.room.prompts || [])
                  .filter((prompt) => prompt.status === "open")
                  .map((prompt) => ({ prompt, community: entry!.community })),
              )
              .slice(0, 3),
          );
        }
      })
      .catch(() => {
        /* sidebar list is optional */
      });
    return () => {
      cancelled = true;
    };
  }, [boot.loggedIn, boot.restCommunities, boot.restNonce]);

  useEffect(() => {
    let cancelled = false;
    const endpoint = `${String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/")}hw/v1/home`;
    void fetch(endpoint, { credentials: "include", headers: { Accept: "application/json" } })
      .then((response) => {
        if (!response.ok) throw new Error(`Home payload failed: ${response.status}`);
        return response.json() as Promise<HomePayload>;
      })
      .then((data) => {
        if (!cancelled) {
          setWeeklyPrompt(data.prompt || null);
          setRisingWriters((data.rising_writers || []).filter((writer) => writer.id > 0 && writer.name));
        }
      })
      .catch(() => {
        if (!cancelled) {
          setWeeklyPrompt(null);
          setRisingWriters([]);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restUrl]);

  return { myCommunities, weeklyPrompt, risingWriters, communityPrompts };
}
