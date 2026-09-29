import { useCallback, useEffect, useMemo, useState } from "react";
import { createPortal } from "react-dom";
import { EmberField } from "../../components/EmberField";
import { SocialPost } from "../../components/SocialPost";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { formatCommunityActivity } from "../../lib/formatCommunityActivity";
import { postAjax } from "../../lib/socialAjax";
import {
  communityColorTheme,
  communityCoverStyle,
} from "../../lib/communityColorTheme";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type {
  CommunitiesDiscoveryPayload,
  CommunityDTO,
  CommunityEventDTO,
  CommunityPromptDTO,
  CommunityRoomPayload,
  PostCommentDTO,
  PostDTO,
} from "../../types/social";
import {
  CommunityManagePanel,
  communityHasStaffAccess,
} from "./CommunityManagePanel";
import { DiscoveryView } from "./DiscoveryView";
import { SocialSideNav } from "../../components/SocialSideNav";
import { usePhone } from "../../phone";
import { PostFocusView } from "../social/PostFocusView";
import "./communities-app.css";

type CommunitiesAppProps = {
  boot: WpCommunitiesBootstrap;
};

type HubTab = "discover" | "mine";
type RoomTab = "discussion" | "prompts" | "events";

const ROOM_TAB_LABELS: Record<RoomTab, string> = {
  discussion: "Discussion",
  prompts: "Prompts",
  events: "Events",
};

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
  const [busyId, setBusyId] = useState<number | null>(null);
  const [composer, setComposer] = useState("");
  const [composerTags, setComposerTags] = useState<string[]>([]);
  const [tagDraft, setTagDraft] = useState("");
  const [leaveTarget, setLeaveTarget] = useState<CommunityDTO | null>(null);
  const [manageOpen, setManageOpen] = useState(false);
  const [promptRespondId, setPromptRespondId] = useState<number | null>(null);
  const [promptRespondBody, setPromptRespondBody] = useState("");
  const [search, setSearch] = useState("");
  const [sortBy, setSortBy] = useState<"active" | "members" | "name">("active");
  const [threadSort, setThreadSort] = useState<"hot" | "new">("new");
  const [toast, setToast] = useState<{ id: number; message: string; tone: "ok" | "err" } | null>(
    null,
  );

  const showToast = useCallback((message: string, tone: "ok" | "err" = "ok") => {
    const id = Date.now();
    setToast({ id, message, tone });
    window.setTimeout(() => {
      setToast((prev) => (prev?.id === id ? null : prev));
    }, 2600);
  }, []);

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
      if (hub === "mine" || hub === "invites") setHubTab("mine");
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
    const restPosts = boot.restPosts || `${String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/")}hw/v1/social/posts`;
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
  }, [boot.restNonce, boot.restPosts, boot.restUrl, postId]);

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

  const filteredCommunities = useMemo(() => {
    if (!discovery) return [];
    let list =
      hubTab === "mine"
        ? discovery.my_communities
        : discovery.communities;
    if (category !== "all" && hubTab === "discover") {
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
      const stamp = (c: CommunityDTO) => {
        const raw = c.last_active_at || "";
        const t = Date.parse(raw.includes("T") ? raw : raw.replace(" ", "T"));
        return Number.isNaN(t) ? 0 : t;
      };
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
      setBusyId(community.id);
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
      setBusyId(inviteId);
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
      setBusyId(post.id);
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
      setFocusPost((prev) =>
        prev && prev.id === post.id
          ? { ...prev, my_vote: data.mine, score: data.score, up_count: data.up_count, down_count: data.down_count }
          : prev,
      );
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.map((row) =>
            row.id === post.id
              ? {
                  ...row,
                  my_vote: data.mine,
                  score: data.score,
                  up_count: data.up_count,
                  down_count: data.down_count,
                }
              : row,
          ),
        };
      });
    },
    [boot, requireLogin, showToast],
  );

  const voteComment = useCallback(
    async (post: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => {
      if (requireLogin()) return;
      setBusyId(comment.id);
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
      const patchComment = (cm: PostCommentDTO) =>
        cm.id === comment.id
          ? {
              ...cm,
              my_vote: data.mine,
              score: data.score,
              up_count: data.up_count,
              down_count: data.down_count,
            }
          : cm;
      setFocusPost((prev) =>
        prev && prev.id === post.id
          ? { ...prev, comments: (prev.comments || []).map(patchComment) }
          : prev,
      );
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.map((row) =>
            row.id === post.id
              ? {
                  ...row,
                  comments: (row.comments || []).map((cm) =>
                    cm.id === comment.id
                      ? {
                          ...cm,
                          my_vote: data.mine,
                          score: data.score,
                          up_count: data.up_count,
                          down_count: data.down_count,
                        }
                      : cm,
                  ),
                }
              : row,
          ),
        };
      });
    },
    [boot, requireLogin, showToast],
  );

  const replyToPost = useCallback(
    async (post: PostDTO, body: string, parentId?: number) => {
      if (requireLogin()) return;
      setBusyId(post.id);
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
      setFocusPost((prev) =>
        prev && prev.id === post.id
          ? {
              ...prev,
              comments: [...(prev.comments || []), comment],
              comment_count: (prev.comment_count || 0) + 1,
            }
          : prev,
      );
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.map((row) =>
            row.id === post.id
              ? {
                  ...row,
                  comments: [...(row.comments || []), comment],
                  comment_count: (row.comment_count || 0) + 1,
                }
              : row,
          ),
        };
      });
    },
    [boot, requireLogin, showToast],
  );

  const deletePost = useCallback(
    async (post: PostDTO, mode: "delete" | "archive") => {
      if (requireLogin()) return;
      setBusyId(post.id);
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
      setBusyId(post.id);
      const result = await postAjax("hw_social_comment_delete", {
        comment_id: comment.id,
      }, boot);
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not delete comment.", "err");
        return;
      }
      showToast("Comment deleted.");
      setFocusPost((prev) =>
        prev && prev.id === post.id
          ? {
              ...prev,
              comments: (prev.comments || []).filter((c) => c.id !== comment.id),
              comment_count: Math.max(0, (prev.comment_count || 0) - 1),
            }
          : prev,
      );
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.map((row) =>
            row.id === post.id
              ? {
                  ...row,
                  comments: (row.comments || []).filter((c) => c.id !== comment.id),
                  comment_count: Math.max(0, (row.comment_count || 0) - 1),
                }
              : row,
          ),
        };
      });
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
    setBusyId(promptRespondId);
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

  return (
    <div
      className="hw-communities-app hw-atmosphere-canvas hw-stage--ad-aware"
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
            busyId={busyId}
            onVote={votePost}
            onVoteComment={voteComment}
            onReply={replyToPost}
            onDelete={deletePost}
            onDeleteComment={deleteComment}
          />
        ) : !loading && roomSlug && room ? (
          <div className="hw-communities-app__shell" data-hw-section="communities.room">
            <SocialSideNav
              boot={boot}
              active="communities"
              myCommunities={discovery?.my_communities || []}
              activeCommunitySlug={room.community.slug}
              onOpenCommunity={openCommunity}
            />
            <CommunityRoomView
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
              onManage={() => setManageOpen(true)}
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
              onBack={closeCommunity}
            />
          </div>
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
            onHubTab={setHubTab}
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
                    disabled={busyId === leaveTarget.id}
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
            />,
            document.body,
          )
        : null}

      <EmberField density="sparse" className="hw-communities-app__embers" />

      {toast ? (
        <div
          className={`hw-communities-app__toast hw-communities-app__toast--${toast.tone}`}
          role="status"
          aria-live="polite"
        >
          {toast.message}
        </div>
      ) : null}
    </div>
  );
}

function CommunityRoomView({
  room,
  roomTab,
  onRoomTab,
  threadSort,
  onThreadSort,
  composer,
  onComposerChange,
  composerTags,
  tagDraft,
  onTagDraftChange,
  onAddTag,
  onRemoveTag,
  onSubmitPost,
  onJoin,
  onRequestLeave,
  onManage,
  onVote,
  onVoteComment,
  onReply,
  onDelete,
  onDeleteComment,
  currentUserId,
  onOpenPost,
  promptRespondId,
  promptRespondBody,
  onPromptRespondId,
  onPromptRespondBody,
  onSubmitPromptResponse,
  busyId,
  loggedIn,
  loginUrl,
  onBack,
}: {
  room: CommunityRoomPayload;
  roomTab: RoomTab;
  onRoomTab: (t: RoomTab) => void;
  threadSort: "hot" | "new";
  onThreadSort: (v: "hot" | "new") => void;
  composer: string;
  onComposerChange: (v: string) => void;
  composerTags: string[];
  tagDraft: string;
  onTagDraftChange: (v: string) => void;
  onAddTag: (tag: string) => void;
  onRemoveTag: (tag: string) => void;
  onSubmitPost: () => void;
  onJoin: (c: CommunityDTO) => void;
  onRequestLeave: (c: CommunityDTO) => void;
  onManage: () => void;
  onVote: (p: PostDTO, vote: 1 | -1) => void;
  onVoteComment: (p: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => void;
  onReply: (p: PostDTO, body: string, parentId?: number) => void;
  onDelete: (p: PostDTO, mode: "delete" | "archive") => void;
  onDeleteComment: (p: PostDTO, comment: PostCommentDTO) => void;
  currentUserId: number;
  onOpenPost: (p: PostDTO) => void;
  promptRespondId: number | null;
  promptRespondBody: string;
  onPromptRespondId: (id: number | null) => void;
  onPromptRespondBody: (v: string) => void;
  onSubmitPromptResponse: () => void;
  busyId: number | null;
  loggedIn: boolean;
  loginUrl?: string;
  onBack: () => void;
}) {
  const c = room.community;
  const tabs = (["discussion", "prompts", "events"] as RoomTab[]).filter((tab) =>
    (room.tabs || ["discussion", "prompts", "events"]).includes(tab),
  );
  const rules = room.rules || room.about?.rules || c.rules || [];
  const canManage = communityHasStaffAccess(room.permissions);
  const prompts = room.prompts || [];
  const events = room.events || [];
  const canRespond = loggedIn && c.joined;
  const isTimedOut = !!c.muted_until;
  const theme = communityColorTheme(c.id, c.slug);
  const activeLabel = formatCommunityActivity(c.last_active_at);
  const staffRole = c.role && c.role !== "member" ? c.role : "";
  const metaBits = [
    `${c.member_count.toLocaleString()} ${c.member_count === 1 ? "member" : "members"}`,
    staffRole,
    activeLabel,
  ].filter(Boolean);
  const discussion = [...room.discussion].sort((a, b) => {
    if (threadSort === "hot") return (b.score || 0) - (a.score || 0);
    return Date.parse(b.created_at || "") - Date.parse(a.created_at || "");
  });
  const [infoPanel, setInfoPanel] = useState<"about" | "members" | "rules" | null>(null);
  const isPhone = usePhone();
  const infoTitles = { about: "About", members: "Members", rules: "Rules" } as const;

  return (
    <div className="hw-communities-app__room">
      <button type="button" className="hw-communities-app__back" onClick={onBack}>
        All communities
      </button>

      <header className="hw-communities-app__dock">
        <div
          className={`hw-communities-app__dock-banner${c.cover ? "" : " hw-communities-app__dock-banner--swatch"}`}
          style={communityCoverStyle(theme, c.cover || undefined)}
          role="img"
          aria-label={`${c.name} banner`}
        />
        <div className="hw-communities-app__dock-row">
          {c.icon ? (
            <img className="hw-communities-app__dock-icon" src={c.icon} alt="" />
          ) : (
            <span
              className="hw-communities-app__dock-icon hw-communities-app__dock-icon--fallback"
              style={{ background: theme.base, color: theme.ink }}
              aria-hidden="true"
            >
              {c.name.slice(0, 1).toUpperCase()}
            </span>
          )}
          <div className="hw-communities-app__dock-copy">
            <Text variant="title" as="h1" className="hw-communities-app__dock-title">
              {c.name}
            </Text>
            <Text variant="meta" as="p" className="hw-communities-app__dock-meta">
              {metaBits.join(" · ")}
            </Text>
          </div>
          <div className="hw-communities-app__dock-actions">
            {c.joined ? null : (
              <Button variant="primary" disabled={busyId === c.id} onClick={() => onJoin(c)}>
                Join
              </Button>
            )}
            {canManage ? (
              <Button variant="ghost" onClick={onManage}>
                Manage
              </Button>
            ) : null}
            {c.joined ? (
              <details className="hw-communities-app__more">
                <summary>More</summary>
                <div className="hw-communities-app__more-menu">
                  <button type="button" onClick={() => onRequestLeave(c)}>
                    Leave
                  </button>
                </div>
              </details>
            ) : null}
          </div>
        </div>
      </header>

      <div
        className="hw-communities-app__room-info-controls"
        role="group"
        aria-label="Community info"
      >
        {(["about", "members", "rules"] as const).map((key) => (
          <button
            key={key}
            type="button"
            className={`hw-communities-app__pill${infoPanel === key ? " is-active" : ""}`}
            aria-pressed={infoPanel === key}
            onClick={() => setInfoPanel((prev) => (prev === key ? null : key))}
          >
            {infoTitles[key]}
          </button>
        ))}
      </div>

      <div className="hw-communities-app__room-tabs" role="tablist" aria-label="Room sections">
        {tabs.map((tab) => (
          <button
            key={tab}
            type="button"
            role="tab"
            aria-selected={roomTab === tab}
            className={`hw-communities-app__pill${roomTab === tab ? " is-active" : ""}`}
            onClick={() => onRoomTab(tab)}
          >
            {ROOM_TAB_LABELS[tab]}
          </button>
        ))}
      </div>

      <div className="hw-communities-app__room-shell">
        <div className="hw-communities-app__room-main">
          {roomTab === "discussion" ? (
            <Stack gap="md" className="hw-communities-app__discussion">
              {loggedIn && c.joined ? (
                isTimedOut ? (
                  <p className="hw-communities-app__empty">
                    You are timed out in this community until {c.muted_until}.
                  </p>
                ) : (
                <Surface tone="soft" className="hw-communities-app__composer">
                  <label className="hw-communities-app__sr-only" htmlFor="hw-community-composer">
                    Start a thread
                  </label>
                  <textarea
                    id="hw-community-composer"
                    value={composer}
                    onChange={(e) => onComposerChange(e.target.value)}
                    rows={3}
                    placeholder="Start a thread…"
                  />
                  <div className="hw-communities-app__tag-row">
                    {composerTags.map((tag) => (
                      <button
                        key={tag}
                        type="button"
                        className="hw-communities-app__tag-chip"
                        onClick={() => onRemoveTag(tag)}
                      >
                        {tag} ×
                      </button>
                    ))}
                    <input
                      className="hw-communities-app__composer-tags"
                      value={tagDraft}
                      onChange={(e) => onTagDraftChange(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === "Enter" || e.key === ",") {
                          e.preventDefault();
                          onAddTag(tagDraft);
                        }
                      }}
                      placeholder="Add a tag"
                    />
                  </div>
                  <Button
                    variant="primary"
                    size="small"
                    onClick={onSubmitPost}
                    disabled={!composer.trim()}
                  >
                    Post
                  </Button>
                </Surface>
                )
              ) : !loggedIn ? (
                <p className="hw-communities-app__empty">
                  <a href={loginUrl || "/wp-login.php"}>Log in</a> to join the discussion.
                </p>
              ) : (
                <p className="hw-communities-app__empty">Join this community to post.</p>
              )}

              <div className="hw-communities-app__thread-sort" role="group" aria-label="Sort threads">
                <button
                  type="button"
                  className={`hw-communities-app__pill${threadSort === "hot" ? " is-active" : ""}`}
                  onClick={() => onThreadSort("hot")}
                >
                  Hot
                </button>
                <button
                  type="button"
                  className={`hw-communities-app__pill${threadSort === "new" ? " is-active" : ""}`}
                  onClick={() => onThreadSort("new")}
                >
                  New
                </button>
              </div>

              {discussion.length === 0 ? (
                <p className="hw-communities-app__empty">
                  No posts yet. Start the conversation.
                </p>
              ) : (
                discussion.map((post) => (
                  <SocialPost
                    key={post.id}
                    post={post}
                    showReason={false}
                    className="hw-social-post--room"
                    onVote={loggedIn ? onVote : undefined}
                    onVoteComment={loggedIn ? onVoteComment : undefined}
                    onReply={loggedIn && !isTimedOut ? onReply : undefined}
                    onDelete={onDelete}
                    onDeleteComment={onDeleteComment}
                    currentUserId={currentUserId}
                    onOpenPost={onOpenPost}
                    voting={busyId === post.id}
                    commenting={busyId === post.id}
                  />
                ))
              )}
            </Stack>
          ) : roomTab === "prompts" ? (
            <Stack gap="md" className="hw-communities-app__prompts">
              {canManage && room.permissions?.manage_prompts ? (
                <Cluster gap="sm">
                  <Button variant="ghost" size="small" onClick={onManage}>
                    Create prompt
                  </Button>
                </Cluster>
              ) : null}
              {prompts.length === 0 ? (
                <p className="hw-communities-app__empty">No prompts yet.</p>
              ) : (
                prompts.map((prompt) => (
                  <Surface key={prompt.id} tone="soft" className="hw-communities-app__content-card hw-communities-app__content-card--prompt">
                    <Text variant="title" as="h3">
                      {prompt.title}
                    </Text>
                    <Text variant="meta" as="p">
                      {prompt.status}
                      {prompt.response_count > 0
                        ? ` · ${prompt.response_count} response${prompt.response_count === 1 ? "" : "s"}`
                        : ""}
                    </Text>
                    <Text variant="body" as="p">
                      {prompt.body}
                    </Text>
                    {prompt.status === "open" && canRespond ? (
                      promptRespondId === prompt.id ? (
                        <Stack gap="sm">
                          <textarea
                            value={promptRespondBody}
                            onChange={(e) => onPromptRespondBody(e.target.value)}
                            rows={3}
                            placeholder="Your response…"
                          />
                          <Cluster gap="sm">
                            <Button
                              variant="primary"
                              size="small"
                              disabled={!promptRespondBody.trim() || busyId === prompt.id}
                              onClick={onSubmitPromptResponse}
                            >
                              Submit response
                            </Button>
                            <Button
                              variant="ghost"
                              size="small"
                              onClick={() => {
                                onPromptRespondId(null);
                                onPromptRespondBody("");
                              }}
                            >
                              Cancel
                            </Button>
                          </Cluster>
                        </Stack>
                      ) : (
                        <Button
                          variant="ghost"
                          size="small"
                          onClick={() => onPromptRespondId(prompt.id)}
                        >
                          Respond
                        </Button>
                      )
                    ) : null}
                  </Surface>
                ))
              )}
            </Stack>
          ) : roomTab === "events" ? (
            <Stack gap="md" className="hw-communities-app__events">
              {canManage && room.permissions?.manage_events ? (
                <Cluster gap="sm">
                  <Button variant="ghost" size="small" onClick={onManage}>
                    Create event
                  </Button>
                </Cluster>
              ) : null}
              {events.length === 0 ? (
                <p className="hw-communities-app__empty">No events yet.</p>
              ) : (
                events.map((event: CommunityEventDTO) => (
                  <Surface key={event.id} tone="soft" className="hw-communities-app__content-card hw-communities-app__content-card--event">
                    <Text variant="title" as="h3">
                      {event.title}
                    </Text>
                    <Text variant="meta" as="p">
                      {event.status} · {event.starts_at}
                      {event.ends_at ? ` → ${event.ends_at}` : ""}
                    </Text>
                    {event.description ? (
                      <Text variant="body" as="p">
                        {event.description}
                      </Text>
                    ) : null}
                    {event.location_url ? (
                      <a href={event.location_url} target="_blank" rel="noreferrer">
                        Event link
                      </a>
                    ) : null}
                  </Surface>
                ))
              )}
            </Stack>
          ) : null}
        </div>

        <aside className={`hw-communities-app__room-aside${isPhone ? " hw-communities-app__room-aside--phone-hide" : ""}`}>
          <Surface tone="soft" className="hw-communities-app__aside-panel">
            <Text variant="title" as="h2" className="hw-communities-app__aside-title">
              About
            </Text>
            <Text variant="body" as="p">
              {room.about?.description || c.description || "No description yet."}
            </Text>
            {room.about?.created_at ? (
              <Text variant="meta" as="p">
                Founded {room.about.created_at}
              </Text>
            ) : null}
          </Surface>

          <Surface tone="soft" className="hw-communities-app__aside-panel">
            <Text variant="title" as="h2" className="hw-communities-app__aside-title">
              Rules
            </Text>
            {rules.length === 0 ? (
              <Text variant="meta" as="p">
                Be kind and stay on topic.
              </Text>
            ) : (
              <ol className="hw-communities-app__rules">
                {rules.map((rule, i) => (
                  <li key={i} className="hw-communities-app__rule">
                    {rule}
                  </li>
                ))}
              </ol>
            )}
          </Surface>

          <Surface tone="soft" className="hw-communities-app__aside-panel">
            <Text variant="title" as="h2" className="hw-communities-app__aside-title">
              Members
            </Text>
              {room.members.length === 0 ? (
              <Text variant="meta" as="p">
                No members yet.
              </Text>
            ) : (
              <div className="hw-communities-app__members">
                {room.members.slice(0, 12).map((m) => (
                  <a key={m.id} className="hw-communities-app__member" href={m.url || "#"}>
                    {m.avatar ? (
                      <img src={m.avatar} alt="" />
                    ) : (
                      <span>{m.name.slice(0, 1)}</span>
                    )}
                    <div>
                      <strong>{m.name}</strong>
                      {m.role ? <em>{m.role}</em> : null}
                    </div>
                  </a>
                ))}
              </div>
            )}
          </Surface>
        </aside>
      </div>

      {infoPanel
        ? createPortal(
            <div
              className="hw-communities-app__modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="hw-community-info-title"
              onClick={(e) => {
                if (e.target === e.currentTarget) setInfoPanel(null);
              }}
            >
              <Surface tone="solid" className="hw-communities-app__modal-panel hw-communities-app__info-panel">
                <div className="hw-communities-app__info-panel-head">
                  <Text variant="title" as="h2" id="hw-community-info-title">
                    {infoTitles[infoPanel]}
                  </Text>
                  <Button variant="ghost" size="small" onClick={() => setInfoPanel(null)}>
                    Close
                  </Button>
                </div>
                {infoPanel === "about" ? (
                  <div className="hw-communities-app__info-panel-body">
                    <Text variant="body" as="p">
                      {room.about?.description || c.description || "No description yet."}
                    </Text>
                    {room.about?.created_at ? (
                      <Text variant="meta" as="p">
                        Founded {room.about.created_at}
                      </Text>
                    ) : null}
                    <Text variant="meta" as="p">
                      {metaBits.join(" · ")}
                    </Text>
                  </div>
                ) : null}
                {infoPanel === "rules" ? (
                  <div className="hw-communities-app__info-panel-body">
                    {rules.length === 0 ? (
                      <Text variant="meta" as="p">
                        Be kind and stay on topic.
                      </Text>
                    ) : (
                      <ol className="hw-communities-app__rules">
                        {rules.map((rule, i) => (
                          <li key={i} className="hw-communities-app__rule">
                            {rule}
                          </li>
                        ))}
                      </ol>
                    )}
                  </div>
                ) : null}
                {infoPanel === "members" ? (
                  <div className="hw-communities-app__info-panel-body">
                    {room.members.length === 0 ? (
                      <Text variant="meta" as="p">
                        No members yet.
                      </Text>
                    ) : (
                      <div className="hw-communities-app__members hw-communities-app__members--modal">
                        {room.members.map((m) => (
                          <a key={m.id} className="hw-communities-app__member" href={m.url || "#"}>
                            {m.avatar ? (
                              <img src={m.avatar} alt="" />
                            ) : (
                              <span>{m.name.slice(0, 1)}</span>
                            )}
                            <div>
                              <strong>{m.name}</strong>
                              {m.role ? <em>{m.role}</em> : null}
                            </div>
                          </a>
                        ))}
                      </div>
                    )}
                  </div>
                ) : null}
              </Surface>
            </div>,
            document.body,
          )
        : null}
    </div>
  );
}

function CommunityImageField({
  label,
  hint,
  file,
  onFile,
  disabled,
  square = false,
  existingUrl = "",
}: {
  label: string;
  hint: string;
  file: File | null;
  onFile: (file: File | null) => void;
  disabled?: boolean;
  square?: boolean;
  existingUrl?: string;
}) {
  const preview = file ? URL.createObjectURL(file) : existingUrl;
  useEffect(() => {
    if (!file) return undefined;
    const url = preview;
    return () => {
      URL.revokeObjectURL(url);
    };
  }, [file, preview]);

  return (
    <label className="hw-communities-app__field">
      <span>{label}</span>
      {preview ? (
        <img
          src={preview}
          alt=""
          className={`hw-communities-app__media-preview${square ? " hw-communities-app__media-preview--icon" : ""}`}
        />
      ) : null}
      <input
        type="file"
        accept="image/jpeg,image/png,image/webp,image/gif"
        disabled={disabled}
        onChange={(e) => onFile(e.target.files?.[0] ?? null)}
      />
      <small className="hw-communities-app__field-hint">{hint}</small>
    </label>
  );
}
