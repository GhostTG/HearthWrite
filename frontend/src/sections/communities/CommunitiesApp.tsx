import { useCallback, useEffect, useMemo, useState } from "react";
import { createPortal } from "react-dom";
import { useToast } from "../../components/Toast";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { parseCommunityTime } from "../../lib/formatCommunityActivity";
import { postAjax } from "../../lib/socialAjax";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { CommunityImageField } from "./community-image-field";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type {
  CommunitiesDiscoveryPayload,
  CommunityDTO,
  CommunityPromptDTO,
  CommunityRoomPayload,
  PostCommentDTO,
  PostDTO,
} from "../../types/social";
import { CommunityManagePanel } from "./CommunityManagePanel";
import { CommunityRoomView } from "./CommunityRoomView";
import { DiscoveryView } from "./DiscoveryView";
import { PostFocusView } from "../social/PostFocusView";
import "./communities-app.css";

type CommunitiesAppProps = {
  boot: WpCommunitiesBootstrap;
};

type HubTab = "discover" | "mine";
type RoomTab = "discussion" | "prompts" | "events";

type VotePatch = { mine: -1 | 0 | 1; score: number; up_count: number; down_count: number };

function applyVote<T extends { id: number }>(row: T, id: number, data: VotePatch): T {
  return row.id === id
    ? { ...row, my_vote: data.mine, score: data.score, up_count: data.up_count, down_count: data.down_count }
    : row;
}

function patchDiscussion(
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

function readPostIdFromUrl(): number {
  try {
    const n = Number(new URLSearchParams(window.location.search).get("hw_post") || 0);
    return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0;
  } catch {
    return 0;
  }
}

function syncCommunityUrl(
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

export function CommunitiesApp({ boot }: CommunitiesAppProps) {
  const [roomSlug, setRoomSlug] = useState(() => boot.communitySlug || "");
  const [postId, setPostId] = useState(() => Number(boot.postId || 0) || readPostIdFromUrl());
  const [focusPost, setFocusPost] = useState<PostDTO | null>(null);
  const [focusLoading, setFocusLoading] = useState(false);
  const [focusError, setFocusError] = useState("");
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
  const [createOpen, setCreateOpen] = useState(false);
  const [createName, setCreateName] = useState("");
  const [createDesc, setCreateDesc] = useState("");
  const [createCategory, setCreateCategory] = useState("writing");
  const [createRules, setCreateRules] = useState("");
  const [createCover, setCreateCover] = useState<File | null>(null);
  const [createIcon, setCreateIcon] = useState<File | null>(null);
  const [creating, setCreating] = useState(false);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [composer, setComposer] = useState("");
  const [composerTags, setComposerTags] = useState<string[]>([]);
  const [tagDraft, setTagDraft] = useState("");
  const [leaveTarget, setLeaveTarget] = useState<CommunityDTO | null>(null);
  const [manageOpen, setManageOpen] = useState(false);
  const [manageStart, setManageStart] = useState<"settings" | "members" | "prompts" | "events" | undefined>(
    undefined,
  );
  const [promptRespondId, setPromptRespondId] = useState<number | null>(null);
  const [promptRespondBody, setPromptRespondBody] = useState("");
  const [search, setSearch] = useState("");
  const [sortBy, setSortBy] = useState<"active" | "members" | "name">("active");
  const [threadSort, setThreadSort] = useState<"hot" | "new">("new");
  const { showToast, ToastSlot } = useToast();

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

  useEffect(() => {
    let cancelled = false;
    void reloadDiscovery()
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
  }, [reloadDiscovery]);

  useEffect(() => {
    let cancelled = false;
    if (!roomSlug) {
      setRoom(null);
      setLoading(false);
      return;
    }
    setLoading(true);
    setError("");
    void reloadRoom(roomSlug)
      .then(() => {
        if (!cancelled) setLoading(false);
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
  }, [reloadRoom, roomSlug]);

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
      if (hub === "mine" || hub === "invites" || window.location.hash.replace(/^#/, "").toLowerCase() === "joined") setHubTab("mine");
      else setHubTab("discover");
    };
    window.addEventListener("popstate", onPop);
    return () => window.removeEventListener("popstate", onPop);
  }, []);

  useEffect(() => {
    if (postId <= 0) {
      setFocusPost(null);
      setFocusError("");
      setFocusLoading(false);
      return;
    }
    let cancelled = false;
    setFocusLoading(true);
    setFocusError("");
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

  const closeCommunity = useCallback(() => {
    setRoomSlug("");
    setRoom(null);
    setPostId(0);
    setFocusPost(null);
    setComposer("");
    setComposerTags([]);
    setTagDraft("");
    syncCommunityUrl("", undefined, "push", 0);
  }, []);

  const selectHubTab = useCallback((tab: HubTab) => {
    setHubTab(tab);
    const url = new URL(window.location.href);
    if (tab === "mine") url.searchParams.set("tab", "mine");
    else url.searchParams.delete("tab");
    const hash = tab === "mine" || url.hash.replace(/^#/, "").toLowerCase() !== "joined" ? url.hash : "";
    window.history.replaceState({}, "", `${url.pathname}${url.search}${hash}`);
  }, []);

  const filteredCommunities = useMemo(() => {
    if (!discovery) return [];
    let list =
      hubTab === "mine"
        ? discovery.my_communities
        : discovery.communities;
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

  const joinOrLeave = useCallback(
    async (community: CommunityDTO, leave = false) => {
      if (!boot.loggedIn) {
        if (boot.loginUrl) window.location.href = boot.loginUrl;
        return;
      }
      setBusyId(`community:${community.id}`);
      const result = await postAjax<{ joined?: boolean; community?: CommunityDTO }>(
        "hw_social_community_join",
        { community_id: community.id, leave: leave ? 1 : undefined },
        boot,
      );
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not update membership.", "err");
        return;
      }
      showToast(leave ? "Left community." : "Joined community.");
      if (roomSlug) await reloadRoom(roomSlug);
      else await reloadDiscovery();
    },
    [boot, reloadDiscovery, reloadRoom, roomSlug, showToast],
  );

  const respondInvite = useCallback(
    async (inviteId: number, accept: boolean) => {
      setBusyId(`invite:${inviteId}`);
      const result = await postAjax("hw_social_community_invite_respond", {
        invite_id: inviteId,
        accept: accept ? 1 : 0,
      }, boot);
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not respond to invite.", "err");
        return;
      }
      showToast(accept ? "Invite accepted." : "Invite declined.");
      await reloadDiscovery();
    },
    [boot, reloadDiscovery, showToast],
  );

  const createCommunity = useCallback(async () => {
    if (createName.trim().length < 3) {
      showToast("Name must be at least 3 characters.", "err");
      return;
    }
    setCreating(true);
    const rules = createRules
      .split("\n")
      .map((line) => line.trim())
      .filter(Boolean);
    const result = await postAjax<{ community?: CommunityDTO }>(
      "hw_social_community_create",
      {
        name: createName.trim(),
        description: createDesc.trim(),
        category_key: createCategory,
        rules: rules.length ? rules.join("\n") : undefined,
        cover: createCover || undefined,
        icon: createIcon || undefined,
      },
      boot,
    );
    setCreating(false);
    if (!result.ok) {
      showToast(result.message || "Could not create community.", "err");
      return;
    }
    setCreateOpen(false);
    setCreateName("");
    setCreateDesc("");
    setCreateRules("");
    setCreateCover(null);
    setCreateIcon(null);
    showToast("Community created.");
    const created = result.data?.community;
    if (created?.slug) {
      setRoomSlug(created.slug);
      syncCommunityUrl(created.slug, "discussion", "replace");
      await reloadDiscovery();
      await reloadRoom(created.slug);
      return;
    }
    await reloadDiscovery();
  }, [boot, createCategory, createCover, createDesc, createIcon, createName, createRules, reloadDiscovery, reloadRoom, showToast]);

  const requireLogin = useCallback(() => {
    if (boot.loggedIn) return false;
    if (boot.loginUrl) window.location.href = boot.loginUrl;
    return true;
  }, [boot.loggedIn, boot.loginUrl]);

  const votePost = useCallback(
    async (post: PostDTO, vote: 1 | -1) => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax<{
        mine: -1 | 0 | 1;
        score: number;
        up_count: number;
        down_count: number;
      }>("hw_social_vote", { target_type: "post", target_id: post.id, vote }, boot);
      setBusyId(null);
      if (!result.ok || !result.data) {
        showToast(result.message || "Could not vote.", "err");
        return;
      }
      const data = result.data;
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => applyVote(row, post.id, data));
    },
    [boot, requireLogin, showToast],
  );

  const voteComment = useCallback(
    async (post: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => {
      if (requireLogin()) return;
      setBusyId(`comment:${comment.id}`);
      const result = await postAjax<{
        mine: -1 | 0 | 1;
        score: number;
        up_count: number;
        down_count: number;
      }>("hw_social_vote", { target_type: "comment", target_id: comment.id, vote }, boot);
      setBusyId(null);
      if (!result.ok || !result.data) {
        showToast(result.message || "Could not vote.", "err");
        return;
      }
      const data = result.data;
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => ({
        ...row,
        comments: (row.comments || []).map((cm) => applyVote(cm, comment.id, data)),
      }));
    },
    [boot, requireLogin, showToast],
  );

  const replyToPost = useCallback(
    async (post: PostDTO, body: string, parentId?: number) => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax<{ comment_id: number; comment: PostCommentDTO }>(
        "hw_social_post_comment",
        { post_id: post.id, body, parent_id: parentId },
        boot,
      );
      setBusyId(null);
      if (!result.ok || !result.data?.comment) {
        showToast(result.message || "Could not reply.", "err");
        return;
      }
      const comment = result.data.comment;
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => ({
        ...row,
        comments: [...(row.comments || []), comment],
        comment_count: (row.comment_count || 0) + 1,
      }));
    },
    [boot, requireLogin, showToast],
  );

  const deletePost = useCallback(
    async (post: PostDTO, mode: "delete" | "archive") => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax<{ ok: boolean; status: string }>(
        "hw_social_post_delete",
        { post_id: post.id, mode },
        boot,
      );
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not update post.", "err");
        return;
      }
      showToast(mode === "archive" ? "Post archived." : "Post deleted.");
      if (postId === post.id) {
        setPostId(0);
        setFocusPost(null);
        if (roomSlug) syncCommunityUrl(roomSlug, "discussion", "replace", 0);
      }
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.filter((row) => row.id !== post.id),
        };
      });
    },
    [boot, postId, requireLogin, roomSlug, showToast],
  );

  const deleteComment = useCallback(
    async (post: PostDTO, comment: PostCommentDTO) => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax("hw_social_comment_delete", {
        comment_id: comment.id,
      }, boot);
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not delete comment.", "err");
        return;
      }
      showToast("Comment deleted.");
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => ({
        ...row,
        comments: (row.comments || []).filter((c) => c.id !== comment.id),
        comment_count: Math.max(0, (row.comment_count || 0) - 1),
      }));
    },
    [boot, requireLogin, showToast],
  );

  const submitPost = useCallback(async () => {
    if (!room || !composer.trim()) return;
    const tags = [...composerTags];
    const result = await postAjax<{ post?: PostDTO }>(
      "hw_social_post_create",
      {
        body: composer.trim(),
        community_id: room.community.id,
        audience: "community",
        post_type: "discussion",
        tags: tags.length ? tags.join(",") : undefined,
      },
      boot,
    );
    if (!result.ok) {
      showToast(result.message || "Could not post.", "err");
      return;
    }
    setComposer("");
    setComposerTags([]);
    setTagDraft("");
    showToast("Posted.");
    await reloadRoom(room.community.slug);
  }, [boot, composer, composerTags, reloadRoom, room, showToast]);

  const patchRoom = useCallback((patch: Partial<CommunityRoomPayload>) => {
    setRoom((prev) => (prev ? { ...prev, ...patch } : prev));
  }, []);

  const respondToPrompt = useCallback(async () => {
    if (!room || !promptRespondId || !promptRespondBody.trim()) return;
    setBusyId(`prompt:${promptRespondId}`);
    const result = await postAjax<{
      post?: PostDTO;
      prompts?: CommunityPromptDTO[];
    }>("hw_social_community_prompt_respond", {
      community_id: room.community.id,
      prompt_id: promptRespondId,
      body: promptRespondBody.trim(),
    }, boot);
    setBusyId(null);
    if (!result.ok) {
      showToast(result.message || "Could not submit response.", "err");
      return;
    }
    setPromptRespondBody("");
    setPromptRespondId(null);
    showToast("Response posted.");
    if (result.data?.prompts) patchRoom({ prompts: result.data.prompts });
    await reloadRoom(room.community.slug);
  }, [boot, patchRoom, promptRespondBody, promptRespondId, reloadRoom, room, showToast]);

  const browseHall = postId <= 0 && roomSlug === "";

  return (
    <div
      className={`hw-communities-app hw-stage--ad-aware${browseHall ? " hw-communities-app--browse" : roomSlug ? " hw-communities-app--room" : ""}`}
      data-hw-communities="react"
    >
      <Stage density="wide" adAware pad={false} className="hw-communities-app__stage">
        {error ? <p className="hw-communities-app__status">{error}</p> : null}
        {loading && !room && !discovery && postId <= 0 ? (
          <p className="hw-communities-app__status">Loading…</p>
        ) : null}
        {roomSlug && loading && !room && postId <= 0 ? (
          <p className="hw-communities-app__status">Loading…</p>
        ) : null}

        {postId > 0 ? (
          <PostFocusView
            boot={boot}
            post={focusPost}
            loading={focusLoading}
            error={focusError}
            navActive="communities"
            myCommunities={discovery?.my_communities || []}
            backLabel={room ? `Back to ${room.community.name}` : "All communities"}
            onBack={() => {
              setPostId(0);
              setFocusPost(null);
              if (roomSlug) syncCommunityUrl(roomSlug, "discussion", "push", 0);
              else closeCommunity();
            }}
            onOpenCommunity={openCommunity}
            currentUserId={Number(boot.userId || 0)}
            loggedIn={!!boot.loggedIn}
            busyId={busyId?.startsWith("post:") ? Number(busyId.slice(5)) : null}
            onVote={votePost}
            onVoteComment={voteComment}
            onReply={replyToPost}
            onDelete={deletePost}
            onDeleteComment={deleteComment}
          />
        ) : !loading && roomSlug && room ? (
          <CommunityRoomView
            boot={boot}
            room={room}
            roomTab={roomTab}
            onRoomTab={(t) => {
              setRoomTab(t);
              syncCommunityUrl(room.community.slug, t, "replace");
            }}
            threadSort={threadSort}
            onThreadSort={setThreadSort}
            composer={composer}
            onComposerChange={setComposer}
            composerTags={composerTags}
            tagDraft={tagDraft}
            onTagDraftChange={setTagDraft}
            onAddTag={(tag) => {
              const next = tag.trim().replace(/^#/, "");
              if (!next) return;
              setComposerTags((prev) => (prev.includes(next) ? prev : [...prev, next].slice(0, 8)));
              setTagDraft("");
            }}
            onRemoveTag={(tag) => setComposerTags((prev) => prev.filter((t) => t !== tag))}
            onSubmitPost={submitPost}
            onJoin={(c) => void joinOrLeave(c, false)}
            onRequestLeave={(c) => setLeaveTarget(c)}
            onManage={(section) => {
              setManageStart(section);
              setManageOpen(true);
            }}
            onVote={votePost}
            onVoteComment={voteComment}
            onReply={replyToPost}
            onDelete={deletePost}
            onDeleteComment={deleteComment}
            currentUserId={Number(boot.userId || 0)}
            onOpenPost={(p) => {
              setPostId(p.id);
              syncCommunityUrl(room.community.slug, "discussion", "push", p.id);
            }}
            promptRespondId={promptRespondId}
            promptRespondBody={promptRespondBody}
            onPromptRespondId={setPromptRespondId}
            onPromptRespondBody={setPromptRespondBody}
            onSubmitPromptResponse={() => void respondToPrompt()}
            busyId={busyId}
            loggedIn={!!boot.loggedIn}
            loginUrl={boot.loginUrl}
            categoryLabel={
              discovery?.categories.find((cat) => cat.key === room.community.category_key)?.label || ""
            }
            messagesUnread={discovery?.messages_unread ?? 0}
            showToast={showToast}
          />
        ) : null}

        {!postId && !roomSlug && discovery ? (
          <DiscoveryView
            boot={boot}
            discovery={discovery}
            hubTab={hubTab}
            category={category}
            communities={filteredCommunities}
            search={search}
            sortBy={sortBy}
            onHubTab={selectHubTab}
            onCategory={setCategory}
            onSearch={setSearch}
            onSortBy={setSortBy}
            onJoin={(c) => void joinOrLeave(c, false)}
            onOpen={openCommunity}
            onInviteRespond={respondInvite}
            onOpenCreate={() => setCreateOpen(true)}
            busyId={busyId}
            canCreate={!!discovery.flags?.can_create}
          />
        ) : null}
      </Stage>

      {createOpen
        ? createPortal(
            <div
              className="hw-communities-app__modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="hw-create-community-title"
              onClick={(e) => {
                if (e.target === e.currentTarget && !creating) setCreateOpen(false);
              }}
            >
              <Surface tone="solid" className="hw-communities-app__modal-panel">
                <Text variant="title" as="h2" id="hw-create-community-title">
                  Create Community
                </Text>
                <Stack gap="md">
                  <label className="hw-communities-app__field">
                    <span>Name</span>
                    <input
                      value={createName}
                      onChange={(e) => setCreateName(e.target.value)}
                      maxLength={80}
                      disabled={creating}
                    />
                    <small className="hw-communities-app__field-hint">
                      At least 3 characters.
                    </small>
                  </label>
                  <label className="hw-communities-app__field">
                    <span>Description</span>
                    <textarea
                      value={createDesc}
                      onChange={(e) => setCreateDesc(e.target.value)}
                      rows={4}
                      maxLength={500}
                      disabled={creating}
                    />
                  </label>
                  <label className="hw-communities-app__field">
                    <span>Category</span>
                    <select
                      value={createCategory}
                      onChange={(e) => setCreateCategory(e.target.value)}
                      disabled={creating}
                    >
                      {(discovery?.categories || [])
                        .filter((c) => c.key !== "all")
                        .map((c) => (
                          <option key={c.key} value={c.key}>
                            {c.label}
                          </option>
                        ))}
                    </select>
                  </label>
                  <label className="hw-communities-app__field">
                    <span>Rules</span>
                    <textarea
                      value={createRules}
                      onChange={(e) => setCreateRules(e.target.value)}
                      rows={4}
                      placeholder="One rule per line"
                      disabled={creating}
                    />
                    <small className="hw-communities-app__field-hint">
                      Enter one rule per line.
                    </small>
                  </label>
                  <div className="hw-communities-app__media-row">
                    <CommunityImageField
                      label="Banner"
                      hint="JPG, PNG, WebP, or GIF · 4MB max. Optional."
                      file={createCover}
                      onFile={setCreateCover}
                      disabled={creating}
                    />
                    <CommunityImageField
                      label="Icon"
                      hint="Square works best. Optional."
                      file={createIcon}
                      onFile={setCreateIcon}
                      disabled={creating}
                      square
                    />
                  </div>
                  <Cluster gap="sm">
                    <Button
                      variant="primary"
                      onClick={() => void createCommunity()}
                      disabled={creating || createName.trim().length < 3}
                    >
                      {creating ? "Creating…" : "Create"}
                    </Button>
                    <Button
                      variant="ghost"
                      onClick={() => setCreateOpen(false)}
                      disabled={creating}
                    >
                      Cancel
                    </Button>
                  </Cluster>
                </Stack>
              </Surface>
            </div>,
            document.body,
          )
        : null}

      {leaveTarget
        ? createPortal(
            <div
              className="hw-communities-app__modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="hw-leave-community-title"
              onClick={(e) => {
                if (e.target === e.currentTarget) setLeaveTarget(null);
              }}
            >
              <Surface tone="solid" className="hw-communities-app__modal-panel">
                <Text variant="title" as="h2" id="hw-leave-community-title">
                  Leave {leaveTarget.name}?
                </Text>
                <Text variant="body" as="p">
                  You will stop seeing this community&rsquo;s discussion in your feed. You can
                  rejoin anytime.
                </Text>
                <Cluster gap="sm">
                  <Button variant="ghost" onClick={() => setLeaveTarget(null)}>
                    Cancel
                  </Button>
                  <Button
                    variant="primary"
                    disabled={busyId === `community:${leaveTarget.id}`}
                    onClick={() => {
                      const target = leaveTarget;
                      setLeaveTarget(null);
                      void joinOrLeave(target, true);
                    }}
                  >
                    Leave community
                  </Button>
                </Cluster>
              </Surface>
            </div>,
            document.body,
          )
        : null}

      {manageOpen && room
        ? createPortal(
            <CommunityManagePanel
              room={room}
              boot={boot}
              onClose={() => setManageOpen(false)}
              onRoomPatch={patchRoom}
              onReload={async () => {
                await reloadRoom(room.community.slug);
              }}
              showToast={showToast}
              initialSection={manageStart}
            />,
            document.body,
          )
        : null}

      <ToastSlot />
    </div>
  );
}
