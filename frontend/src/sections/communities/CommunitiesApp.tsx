import { useCallback, useEffect, useMemo, useState } from "react";
import { createPortal } from "react-dom";
import { EmberField } from "../../components/EmberField";
import { SocialPost } from "../../components/SocialPost";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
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
import "./communities-app.css";

type CommunitiesAppProps = {
  boot: WpCommunitiesBootstrap;
};

type HubTab = "discover" | "mine" | "invites";
type RoomTab = "discussion" | "stories" | "prompts" | "events" | "about";

const ROOM_TAB_LABELS: Record<RoomTab, string> = {
  discussion: "Discussion",
  stories: "Stories",
  prompts: "Prompts",
  events: "Events",
  about: "About",
};

function syncCommunitySlugToUrl(slug: string) {
  const url = new URL(window.location.href);
  if (slug) url.searchParams.set("hw_community", slug);
  else url.searchParams.delete("hw_community");
  const next = `${url.pathname}${url.searchParams.toString() ? `?${url.searchParams}` : ""}${url.hash}`;
  window.history.replaceState({}, "", next);
}

export function CommunitiesApp({ boot }: CommunitiesAppProps) {
  const roomSlug = boot.communitySlug || "";
  const [discovery, setDiscovery] = useState<CommunitiesDiscoveryPayload | null>(null);
  const [room, setRoom] = useState<CommunityRoomPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [hubTab, setHubTab] = useState<HubTab>(() => {
    try {
      const t = new URLSearchParams(window.location.search).get("tab");
      if (t === "mine" || t === "invites" || t === "discover") return t;
    } catch {
      /* ignore */
    }
    return "discover";
  });
  const [category, setCategory] = useState("all");
  const [roomTab, setRoomTab] = useState<RoomTab>("discussion");
  const [createOpen, setCreateOpen] = useState(false);
  const [createName, setCreateName] = useState("");
  const [createDesc, setCreateDesc] = useState("");
  const [createCategory, setCreateCategory] = useState("writing");
  const [createRules, setCreateRules] = useState("");
  const [creating, setCreating] = useState(false);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [composer, setComposer] = useState("");
  const [composerTags, setComposerTags] = useState("");
  const [leaveTarget, setLeaveTarget] = useState<CommunityDTO | null>(null);
  const [manageOpen, setManageOpen] = useState(false);
  const [promptRespondId, setPromptRespondId] = useState<number | null>(null);
  const [promptRespondBody, setPromptRespondBody] = useState("");
  const [search, setSearch] = useState("");
  const [sortBy, setSortBy] = useState<"active" | "members" | "name">("active");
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
    setLoading(true);
    setError("");
    const load = roomSlug ? reloadRoom(roomSlug) : reloadDiscovery();
    void load
      .then(() => {
        if (!cancelled) setLoading(false);
      })
      .catch((err) => {
        console.error(err);
        if (!cancelled) {
          setError(roomSlug ? "Could not load this community." : "Could not load communities.");
          setLoading(false);
        }
      });
    return () => {
      cancelled = true;
    };
  }, [reloadDiscovery, reloadRoom, roomSlug]);

  const filteredCommunities = useMemo(() => {
    if (!discovery) return [];
    let list =
      hubTab === "mine"
        ? discovery.my_communities
        : hubTab === "invites"
          ? []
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
    showToast("Community created.");
    const created = result.data?.community;
    if (created?.slug) {
      syncCommunitySlugToUrl(created.slug);
      window.location.href = created.url || `?hw_community=${created.slug}`;
      return;
    }
    await reloadDiscovery();
  }, [boot, createCategory, createDesc, createName, createRules, reloadDiscovery, showToast]);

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
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.filter((row) => row.id !== post.id),
        };
      });
    },
    [boot, requireLogin, showToast],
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
    const tags = composerTags
      .split(",")
      .map((tag) => tag.trim())
      .filter(Boolean);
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
    setComposerTags("");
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
      data-hw-theme-hint="parchment"
    >
      <Stage density="wide" adAware pad={false} className="hw-communities-app__stage">
        {error ? <p className="hw-communities-app__status">{error}</p> : null}
        {loading ? <p className="hw-communities-app__status">Loading…</p> : null}

        {!loading && roomSlug && room ? (
          <CommunityRoomView
            room={room}
            roomTab={roomTab}
            onRoomTab={setRoomTab}
            composer={composer}
            onComposerChange={setComposer}
            composerTags={composerTags}
            onComposerTagsChange={setComposerTags}
            onSubmitPost={submitPost}
            onJoin={(c) => void joinOrLeave(c, false)}
            onRequestLeave={(c) => setLeaveTarget(c)}
            onManage={() => setManageOpen(true)}
            onVote={votePost}
            onVoteComment={voteComment}
            onReply={replyToPost}
            onDelete={deletePost}
            onDeleteComment={deleteComment}
            promptRespondId={promptRespondId}
            promptRespondBody={promptRespondBody}
            onPromptRespondId={setPromptRespondId}
            onPromptRespondBody={setPromptRespondBody}
            onSubmitPromptResponse={() => void respondToPrompt()}
            busyId={busyId}
            loggedIn={!!boot.loggedIn}
            loginUrl={boot.loginUrl}
            onBack={() => {
              syncCommunitySlugToUrl("");
              window.location.href = boot.communitiesUrl || "/communities/";
            }}
          />
        ) : null}

        {!loading && !roomSlug && discovery ? (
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

      <EmberField density="dense" className="hw-communities-app__embers" />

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
  composer,
  onComposerChange,
  composerTags,
  onComposerTagsChange,
  onSubmitPost,
  onJoin,
  onRequestLeave,
  onManage,
  onVote,
  onVoteComment,
  onReply,
  onDelete,
  onDeleteComment,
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
  composer: string;
  onComposerChange: (v: string) => void;
  composerTags: string;
  onComposerTagsChange: (v: string) => void;
  onSubmitPost: () => void;
  onJoin: (c: CommunityDTO) => void;
  onRequestLeave: (c: CommunityDTO) => void;
  onManage: () => void;
  onVote: (p: PostDTO, vote: 1 | -1) => void;
  onVoteComment: (p: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => void;
  onReply: (p: PostDTO, body: string, parentId?: number) => void;
  onDelete: (p: PostDTO, mode: "delete" | "archive") => void;
  onDeleteComment: (p: PostDTO, comment: PostCommentDTO) => void;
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
  const tabs = (room.tabs || Object.keys(ROOM_TAB_LABELS)) as RoomTab[];
  const rules = room.rules || room.about?.rules || c.rules || [];
  const canManage = communityHasStaffAccess(room.permissions);
  const prompts = room.prompts || [];
  const events = room.events || [];
  const canRespond = loggedIn && c.joined;
  const isTimedOut = !!c.muted_until;

  return (
    <div className="hw-communities-app__room" data-hw-section="communities.room">
      <button type="button" className="hw-communities-app__back" onClick={onBack}>
        ← All communities
      </button>

      <header className="hw-communities-app__room-hero">
        <div
          className={`hw-communities-app__room-cover${c.cover ? "" : " hw-communities-app__room-cover--swatch"}`}
          style={communityCoverStyle(
            communityColorTheme(c.id, c.slug),
            c.cover || undefined,
          )}
        />
        <div className="hw-communities-app__room-head">
          <Text variant="hero" as="h1">
            {c.name}
          </Text>
          <Text variant="body" as="p">
            {c.description}
          </Text>
          <Text variant="meta" as="p">
            {c.member_count.toLocaleString()} members
            {c.role ? ` · ${c.role}` : ""}
          </Text>
          <Cluster gap="sm">
            {canManage ? (
              <Button variant="primary" onClick={onManage}>
                Manage
              </Button>
            ) : null}
            {c.joined ? (
              <Button
                variant="ghost"
                disabled={busyId === c.id}
                onClick={() => onRequestLeave(c)}
              >
                Leave
              </Button>
            ) : (
              <Button
                variant="primary"
                disabled={busyId === c.id}
                onClick={() => onJoin(c)}
              >
                Join
              </Button>
            )}
          </Cluster>
        </div>
      </header>

      <Cluster gap="sm" className="hw-communities-app__hub-tabs">
        {tabs.map((tab) => (
          <button
            key={tab}
            type="button"
            className={`hw-communities-app__chip${roomTab === tab ? " is-active" : ""}`}
            onClick={() => onRoomTab(tab)}
          >
            {ROOM_TAB_LABELS[tab] || tab}
          </button>
        ))}
      </Cluster>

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
                  <textarea
                    value={composer}
                    onChange={(e) => onComposerChange(e.target.value)}
                    rows={3}
                    placeholder="Share with the community…"
                  />
                  <input
                    className="hw-communities-app__composer-tags"
                    value={composerTags}
                    onChange={(e) => onComposerTagsChange(e.target.value)}
                    placeholder="Tags (comma separated)"
                  />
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

              {room.discussion.length === 0 ? (
                <p className="hw-communities-app__empty">
                  No posts yet. Start the conversation.
                </p>
              ) : (
                room.discussion.map((post) => (
                  <SocialPost
                    key={post.id}
                    post={post}
                    showReason={false}
                    onVote={loggedIn ? onVote : undefined}
                    onVoteComment={loggedIn ? onVoteComment : undefined}
                    onReply={loggedIn && !isTimedOut ? onReply : undefined}
                    onDelete={onDelete}
                    onDeleteComment={onDeleteComment}
                    voting={busyId === post.id}
                    commenting={busyId === post.id}
                  />
                ))
              )}
            </Stack>
          ) : roomTab === "about" ? (
            <Surface tone="soft" className="hw-communities-app__about">
              <Text variant="body" as="p">
                {room.about?.description || c.description || "No description yet."}
              </Text>
              <Text variant="meta" as="p">
                {room.about?.member_count ?? c.member_count} members
                {room.about?.created_at ? ` · Created ${room.about.created_at}` : ""}
              </Text>
            </Surface>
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
                  <Surface key={prompt.id} tone="soft" className="hw-communities-app__content-card">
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
                  <Surface key={event.id} tone="soft" className="hw-communities-app__content-card">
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
          ) : (
            <p className="hw-communities-app__empty">
              {ROOM_TAB_LABELS[roomTab] || roomTab} is coming soon.
            </p>
          )}
        </div>

        <aside className="hw-communities-app__room-aside">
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
          </Surface>
        </aside>
      </div>
    </div>
  );
}
