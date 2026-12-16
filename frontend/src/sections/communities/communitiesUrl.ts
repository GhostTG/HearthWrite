import type { CommunityRoomPayload, PostDTO } from "../../types/social";

export type HubTab = "discover" | "mine";
export type RoomTab = "discussion" | "prompts" | "events";

export type VotePatch = { mine: -1 | 0 | 1; score: number; up_count: number; down_count: number };

export function applyVote<T extends { id: number }>(row: T, id: number, data: VotePatch): T {
  return row.id === id
    ? { ...row, my_vote: data.mine, score: data.score, up_count: data.up_count, down_count: data.down_count }
    : row;
}

export function patchDiscussion(
  setFocus: (fn: (prev: PostDTO | null) => PostDTO | null) => void,
  setRoomState: (fn: (prev: CommunityRoomPayload | null) => CommunityRoomPayload | null) => void,
  id: number,
  mapPost: (post: PostDTO) => PostDTO,
) {
  setFocus((prev) => (prev && prev.id === id ? mapPost(prev) : prev));
  setRoomState((prev) =>
    prev ? { ...prev, discussion: prev.discussion.map((row) => (row.id === id ? mapPost(row) : row)) } : prev,
  );
}

export function readPostIdFromUrl(): number {
  try {
    const n = Number(new URLSearchParams(window.location.search).get("hw_post") || 0);
    return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0;
  } catch {
    return 0;
  }
}

export function syncCommunityUrl(
  slug: string,
  roomTab?: RoomTab,
  mode: "push" | "replace" = "replace",
  postId = 0,
) {
  const url = new URL(window.location.href);
  if (slug) url.searchParams.set("hw_community", slug);
  else url.searchParams.delete("hw_community");
  if (slug && roomTab && roomTab !== "discussion" && postId <= 0) {
    url.searchParams.set("room_tab", roomTab);
  } else {
    url.searchParams.delete("room_tab");
  }
  if (postId > 0) url.searchParams.set("hw_post", String(postId));
  else url.searchParams.delete("hw_post");
  const qs = url.searchParams.toString();
  const next = `${url.pathname}${qs ? `?${qs}` : ""}${url.hash}`;
  if (mode === "push") window.history.pushState({}, "", next);
  else window.history.replaceState({}, "", next);
}
