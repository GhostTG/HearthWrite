import { useCallback, useEffect, useMemo, useState } from "react";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { parseCommunityTime } from "../../lib/formatCommunityActivity";
import type {
  CommunitiesDiscoveryPayload,
  CommunityDTO,
  CommunityRoomPayload,
  PostDTO,
} from "../../types/social";
import { readPostIdFromUrl, syncCommunityUrl, type HubTab, type RoomTab } from "./communitiesUrl";

export function useCommunityNavigation(boot: WpCommunitiesBootstrap) {
  const [roomSlug, setRoomSlug] = useState(() => boot.communitySlug || "");
  const [postId, setPostId] = useState(() => Number(boot.postId || 0) || readPostIdFromUrl());
  const [focusPost, setFocusPost] = useState<PostDTO | null>(null);
  const [focusLoading, setFocusLoading] = useState(
    () => (Number(boot.postId || 0) || readPostIdFromUrl()) > 0,
  );
  const [focusError, setFocusError] = useState("");
  const [prevRoomSlug, setPrevRoomSlug] = useState(roomSlug);
  const [prevPostId, setPrevPostId] = useState(postId);
  const [discovery, setDiscovery] = useState<CommunitiesDiscoveryPayload | null>(null);
  const [room, setRoom] = useState<CommunityRoomPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [hubTab, setHubTab] = useState<HubTab>(() => {
    try {
      const t = new URLSearchParams(window.location.search).get("tab");
      if (t === "mine" || t === "invites") return "mine";
      const hash = (window.location.hash || "").replace(/^#/, "").toLowerCase();
      if (hash === "joined") return "mine";
    } catch {
      /* ignore */
    }
    return "discover";
  });
  const [category, setCategory] = useState("all");
  const [roomTab, setRoomTab] = useState<RoomTab>(() => {
    try {
      const t = new URLSearchParams(window.location.search).get("room_tab");
      if (t === "prompts" || t === "events") return t;
    } catch {
      /* ignore */
    }
    return "discussion";
  });
  const [search, setSearch] = useState("");
  const [sortBy, setSortBy] = useState<"active" | "members" | "name">("active");
  const [threadSort, setThreadSort] = useState<"hot" | "new">("new");

  const reloadDiscovery = useCallback(async () => {
    const data = await fetchCommunitiesDiscovery(boot.restCommunities, boot.restNonce);
    setDiscovery(data);
    return data;
  }, [boot.restCommunities, boot.restNonce]);

  const reloadRoom = useCallback(
    async (slug: string) => {
      const data = await fetchCommunityRoom(boot.restCommunities, slug, boot.restNonce);
      setRoom(data);
      return data;
    },
    [boot.restCommunities, boot.restNonce],
  );

  if (roomSlug !== prevRoomSlug) {
    setPrevRoomSlug(roomSlug);
    if (!roomSlug) {
      setRoom(null);
      setLoading(false);
    } else {
      setLoading(true);
      setError("");
    }
  }

  if (postId !== prevPostId) {
    setPrevPostId(postId);
    if (postId <= 0) {
      setFocusPost(null);
      setFocusError("");
      setFocusLoading(false);
    } else {
      setFocusLoading(true);
      setFocusError("");
    }
  }

  useEffect(() => {
    let cancelled = false;
    void fetchCommunitiesDiscovery(boot.restCommunities, boot.restNonce)
      .then((data) => {
        if (!cancelled) setDiscovery(data);
      })
      .catch((err) => {
        console.error(err);
        if (!cancelled) setError("Could not load communities.");
      })
      .finally(() => {
        if (!cancelled && !roomSlug) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restCommunities, boot.restNonce]);

  useEffect(() => {
    if (!roomSlug) return;
    let cancelled = false;
    void fetchCommunityRoom(boot.restCommunities, roomSlug, boot.restNonce)
      .then((data) => {
        if (!cancelled) {
          setRoom(data);
          setLoading(false);
        }
      })
      .catch((err) => {
        console.error(err);
        if (!cancelled) {
          setError("Could not load this community.");
          setLoading(false);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restCommunities, boot.restNonce, roomSlug]);

  useEffect(() => {
    const onPop = () => {
      const params = new URLSearchParams(window.location.search);
      setRoomSlug(params.get("hw_community") || "");
      const pid = Number(params.get("hw_post") || 0);
      setPostId(Number.isFinite(pid) && pid > 0 ? Math.floor(pid) : 0);
      const tab = params.get("room_tab");
      if (tab === "prompts" || tab === "events") setRoomTab(tab);
      else setRoomTab("discussion");
      const hub = params.get("tab");
      if (hub === "mine" || hub === "invites" || window.location.hash.replace(/^#/, "").toLowerCase() === "joined") {
        setHubTab("mine");
      } else {
        setHubTab("discover");
      }
    };
    window.addEventListener("popstate", onPop);
    return () => window.removeEventListener("popstate", onPop);
  }, []);

  useEffect(() => {
    if (postId <= 0) return;
    let cancelled = false;
    const restPosts = boot.restPosts || "";
    void fetchSocialPost(restPosts, postId, boot.restNonce)
      .then((post) => {
        if (cancelled) return;
        setFocusPost(post);
        const slug = post.community?.slug || "";
        if (slug && slug !== roomSlug) {
          setRoomSlug(slug);
          syncCommunityUrl(slug, "discussion", "replace", post.id);
        }
      })
      .catch(() => {
        if (!cancelled) {
          setFocusPost(null);
          setFocusError("This post is unavailable.");
        }
      })
      .finally(() => {
        if (!cancelled) setFocusLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restNonce, boot.restPosts, postId]);

  const openCommunity = useCallback((community: CommunityDTO) => {
    setRoomSlug(community.slug);
    setRoomTab("discussion");
    setThreadSort("new");
    setPostId(0);
    setFocusPost(null);
    syncCommunityUrl(community.slug, "discussion", "push", 0);
  }, []);

  const selectHubTab = useCallback((tab: HubTab) => {
    setHubTab(tab);
    const url = new URL(window.location.href);
    if (tab === "mine") url.searchParams.set("tab", "mine");
    else url.searchParams.delete("tab");
    const hash = tab === "mine" || url.hash.replace(/^#/, "").toLowerCase() !== "joined" ? url.hash : "";
    window.history.replaceState({}, "", `${url.pathname}${url.search}${hash}`);
  }, []);

  const patchRoom = useCallback((patch: Partial<CommunityRoomPayload>) => {
    setRoom((prev) => (prev ? { ...prev, ...patch } : prev));
  }, []);

  const filteredCommunities = useMemo(() => {
    if (!discovery) return [];
    let list = hubTab === "mine" ? discovery.my_communities : discovery.communities;
    if (category !== "all") {
      list = list.filter((c) => c.category_key === category);
    }
    const q = search.trim().toLowerCase();
    if (q) {
      list = list.filter(
        (c) =>
          c.name.toLowerCase().includes(q) ||
          c.description.toLowerCase().includes(q) ||
          c.category_key.toLowerCase().includes(q),
      );
    }
    const sorted = [...list];
    if (sortBy === "members") {
      sorted.sort((a, b) => b.member_count - a.member_count);
    } else if (sortBy === "name") {
      sorted.sort((a, b) => a.name.localeCompare(b.name));
    } else {
      const stamp = (c: CommunityDTO) => parseCommunityTime(c.last_active_at)?.date.getTime() ?? 0;
      sorted.sort((a, b) => stamp(b) - stamp(a));
    }
    return sorted;
  }, [category, discovery, hubTab, search, sortBy]);

  return {
    roomSlug,
    setRoomSlug,
    postId,
    setPostId,
    focusPost,
    setFocusPost,
    focusLoading,
    focusError,
    discovery,
    room,
    setRoom,
    patchRoom,
    loading,
    error,
    hubTab,
    selectHubTab,
    category,
    setCategory,
    roomTab,
    setRoomTab,
    search,
    setSearch,
    sortBy,
    setSortBy,
    threadSort,
    setThreadSort,
    reloadDiscovery,
    reloadRoom,
    openCommunity,
    filteredCommunities,
  };
}
