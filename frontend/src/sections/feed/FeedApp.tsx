import { useCallback, useEffect, useRef, useState } from "react";
import { SocialPost } from "../../components/SocialPost";
import { SocialSideNav } from "../../components/SocialSideNav";
import { useToast } from "../../components/Toast";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { fetchFeed } from "../../islands/feed/fetchFeed";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { postAjax } from "../../lib/socialAjax";
import { Segmented } from "../../primitives/Segmented";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Text } from "../../primitives/Text";
import { PostFocusView } from "../social/PostFocusView";
import type { HomePayload } from "../../types/home";
import type {
  CommunityDTO,
  CommunityPromptDTO,
  FeedPayload,
  FeedTab,
  PostCommentDTO,
  PostDTO,
} from "../../types/social";
import "./feed-app.css";
type FeedAppProps = {
  boot: WpFeedBootstrap;
};

export function FeedApp({ boot }: FeedAppProps) {
  const [tab, setTab] = useState<FeedTab>("for_you");
  const [payload, setPayload] = useState<FeedPayload | null>(null);
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [weeklyPrompt, setWeeklyPrompt] = useState<HomePayload["prompt"] | null>(null);
  const [communityPrompts, setCommunityPrompts] = useState<
    Array<{ prompt: CommunityPromptDTO; community: CommunityDTO }>
  >([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busyId, setBusyId] = useState<number | null>(null);
  const [postId, setPostId] = useState(() => Number(boot.postId || 0));
  const [focusPost, setFocusPost] = useState<PostDTO | null>(null);
  const [focusLoading, setFocusLoading] = useState(() => Number(boot.postId || 0) > 0);
  const [focusError, setFocusError] = useState("");
  const [composerType, setComposerType] = useState("writing_update");
  const [composerBody, setComposerBody] = useState("");
  const [posting, setPosting] = useState(false);
  const composerFieldRef = useRef<HTMLTextAreaElement>(null);
  const { showToast, ToastSlot } = useToast();

  useEffect(() => {
    let cancelled = false;
    void fetchFeed(boot.restFeed, tab, 1, boot.restNonce)
      .then((data) => {
        if (cancelled) return;
        setPayload(data);
        setError("");
      })
      .catch((err) => {
        if (cancelled) return;
        console.error(err);
        const message = String((err as Error)?.message || "");
        const msg = /\b429\b/.test(message)
          ? "Too many requests. Wait a moment, then retry."
          : "Could not load feed.";
        setError(msg);
        showToast(msg, "err");
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restFeed, boot.restNonce, showToast, tab]);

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
        if (!cancelled) setWeeklyPrompt(data.prompt || null);
      })
      .catch(() => {
        if (!cancelled) setWeeklyPrompt(null);
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restUrl]);

  useEffect(() => {
    const onPop = () => {
      const n = Number(new URLSearchParams(window.location.search).get("hw_post") || 0);
      const nextPostId = Number.isFinite(n) && n > 0 ? Math.floor(n) : 0;
      setFocusPost(null);
      setFocusLoading(nextPostId > 0);
      setFocusError("");
      setPostId(nextPostId);
    };
    window.addEventListener("popstate", onPop);
    return () => window.removeEventListener("popstate", onPop);
  }, []);

  useEffect(() => {
    if (postId <= 0) return;
    let cancelled = false;
    const restPosts = boot.restPosts || `${String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/")}hw/v1/social/posts`;
    void fetchSocialPost(restPosts, postId, boot.restNonce)
      .then((post) => {
        if (!cancelled) setFocusPost(post);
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

  const syncFeedPostUrl = (id: number, mode: "push" | "replace" = "push") => {
    const url = new URL(window.location.href);
    if (id > 0) url.searchParams.set("hw_post", String(id));
    else url.searchParams.delete("hw_post");
    const qs = url.searchParams.toString();
    const next = `${url.pathname}${qs ? `?${qs}` : ""}`;
    if (mode === "push") window.history.pushState({}, "", next);
    else window.history.replaceState({}, "", next);
  };

  const votePost = useCallback(
    async (post: PostDTO, vote: 1 | -1) => {
      if (!boot.loggedIn) {
        if (boot.loginUrl) window.location.href = boot.loginUrl;
        return;
      }
      setBusyId(post.id);
      const result = await postAjax<{
        mine: -1 | 0 | 1;
        score: number;
        up_count: number;
        down_count: number;
      }>("hw_social_vote", { target_type: "post", target_id: post.id, vote }, boot);
      setBusyId(null);
      if (!result.ok || !result.data) return;
      const data = result.data;
      setFocusPost((prev) =>
        prev && prev.id === post.id
          ? { ...prev, my_vote: data.mine, score: data.score, up_count: data.up_count, down_count: data.down_count }
          : prev,
      );
      setPayload((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          items: prev.items.map((row) =>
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
    [boot],
  );

  const replyToPost = useCallback(
    async (post: PostDTO, body: string, parentId?: number) => {
      if (!boot.loggedIn) {
        if (boot.loginUrl) window.location.href = boot.loginUrl;
        return;
      }
      setBusyId(post.id);
      const result = await postAjax<{ comment: PostCommentDTO }>(
        "hw_social_post_comment",
        { post_id: post.id, body, parent_id: parentId },
        boot,
      );
      setBusyId(null);
      if (!result.ok || !result.data?.comment) {
        showToast(result.message || "Could not post reply.", "err");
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
    },
    [boot, showToast],
  );

  async function submitPost() {
    if (posting || !composerBody.trim()) return;
    if (!boot.loggedIn) {
      if (boot.loginUrl) window.location.href = boot.loginUrl;
      return;
    }
    setPosting(true);
    const result = await postAjax<{ post?: PostDTO }>(
      "hw_social_post_create",
      { body: composerBody.trim(), post_type: composerType },
      boot,
    );
    setPosting(false);
    if (!result.ok || !result.data?.post) {
      showToast(result.message || "Could not publish your post.", "err");
      return;
    }
    setPayload((previous) =>
      previous ? { ...previous, items: [result.data!.post!, ...previous.items] } : previous,
    );
    setComposerBody("");
  }

  return (
    <div className="hw-feed-app" data-hw-feed="react">
      <ToastSlot />
      <Stage density="wide" adAware pad={false} className="hw-feed-app__stage">
        {postId > 0 ? (
          <PostFocusView
            boot={boot}
            post={focusPost}
            loading={focusLoading}
            error={focusError}
            navActive="activity"
            myCommunities={myCommunities}
            backLabel="Back to feed"
            onBack={() => {
              setPostId(0);
              setFocusPost(null);
              setFocusLoading(false);
              setFocusError("");
              syncFeedPostUrl(0, "push");
            }}
            currentUserId={Number(boot.userId || 0)}
            loggedIn={!!boot.loggedIn}
            busyId={busyId}
            onVote={votePost}
            onReply={replyToPost}
          />
        ) : (
          <>
          <header className="hw-feed-app__header">
            <Text variant="hero" as="h1">Feed</Text>
            <div className="hw-feed-app__header-actions">
              <a className="hw-feed-app__button hw-feed-app__button--quiet" href={boot.messagesUrl || "/messages/"}>
                Messages
              </a>
              <button
                type="button"
                className="hw-feed-app__button hw-feed-app__button--primary"
                onClick={() => composerFieldRef.current?.focus()}
              >
                + New post
              </button>
            </div>
          </header>
          <div className="hw-feed-app__shell">
            <SocialSideNav boot={boot} active="activity" myCommunities={myCommunities} />
            <main className="hw-feed-app__main">
              <div className="hw-feed-app__tabs" data-hw-section="feed.stream">
                <Segmented
                  ariaLabel="Feed view"
                  value={tab}
                  onChange={(nextTab) => {
                    setLoading(true);
                    setError("");
                    setTab(nextTab);
                  }}
                  options={[
                    { value: "for_you", label: "For You" },
                    { value: "following", label: "Following" },
                    { value: "communities", label: "Communities" },
                  ]}
                />
              </div>

              <section className="hw-feed-app__composer" aria-label="Create a post">
                  <div className="hw-feed-app__composer-types" role="group" aria-label="Post type">
                    {[
                      ["writing_update", "Writing update"],
                      ["reading_update", "Reading update"],
                      ["discussion", "Discussion"],
                      ["poll", "Poll"],
                    ].map(([value, label]) => (
                      <button
                        key={value}
                        type="button"
                        className={composerType === value ? "is-active" : ""}
                        aria-pressed={composerType === value}
                        onClick={() => setComposerType(value)}
                      >
                        {label}
                      </button>
                    ))}
                  </div>
                  <label className="hw-feed-app__composer-field">
                    <span className="hw-feed-app__sr-only">Share a writing update</span>
                    <textarea
                      ref={composerFieldRef}
                      value={composerBody}
                      onChange={(event) => setComposerBody(event.target.value)}
                      placeholder="Share a writing update…"
                      rows={2}
                    />
                  </label>
                  <div className="hw-feed-app__composer-actions">
                    <button
                      type="button"
                      className="hw-feed-app__button hw-feed-app__button--primary"
                      disabled={posting || !composerBody.trim()}
                      onClick={() => void submitPost()}
                    >
                      {posting ? "Posting…" : "Post"}
                    </button>
                  </div>
              </section>

              {error ? <p className="hw-feed-app__status" role="alert">{error}</p> : null}
              {loading ? <p className="hw-feed-app__status" role="status">Loading…</p> : null}

              {!loading && payload ? (
                <Stack gap="md" className="hw-feed-app__list">
                  {payload.items.length === 0 ? (
                    <p className="hw-feed-app__status">
                      {tab === "following"
                        ? "Follow writers to see their posts here."
                        : "Nothing here yet — explore communities to get started."}
                    </p>
                  ) : (
                    payload.items.map((post) => (
                      <SocialPost
                        key={post.id}
                        post={post}
                        showReason
                        onVote={boot.loggedIn ? votePost : undefined}
                        voting={busyId === post.id}
                        onOpenPost={(p) => {
                          setFocusPost(null);
                          setFocusLoading(true);
                          setFocusError("");
                          setPostId(p.id);
                          syncFeedPostUrl(p.id, "push");
                        }}
                        fetchComments={async (p) => {
                          const restPosts =
                            boot.restPosts ||
                            `${String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/")}hw/v1/social/posts`;
                          const full = await fetchSocialPost(restPosts, p.id, boot.restNonce);
                          const rows = full.comments || [];
                          setPayload((prev) => {
                            if (!prev) return prev;
                            return {
                              ...prev,
                              items: prev.items.map((row) =>
                                row.id === p.id
                                  ? {
                                      ...row,
                                      comments: rows,
                                      comment_count: full.comment_count ?? rows.length,
                                    }
                                  : row,
                              ),
                            };
                          });
                          return rows;
                        }}
                      />
                    ))
                  )}
                </Stack>
              ) : null}
            </main>
            <aside className="hw-feed-app__rail">
              <section className="hw-feed-app__rail-panel">
                <header className="hw-feed-app__rail-heading">
                  <h2>Prompts</h2>
                  <a href={boot.homeUrl ? `${boot.homeUrl.replace(/\/?$/, "/")}writing-arena/` : "/writing-arena/"}>
                    All →
                  </a>
                </header>
                {weeklyPrompt?.has_active ? (
                  <article className="hw-feed-app__prompt">
                    <p className="hw-feed-app__prompt-kicker">Official · Weekly Prompt</p>
                    <h3>{weeklyPrompt.title}</h3>
                    {weeklyPrompt.time_remaining ? <p>{weeklyPrompt.time_remaining}</p> : null}
                    <a href={weeklyPrompt.url}>Write</a>
                  </article>
                ) : null}
                {communityPrompts.map(({ prompt, community }) => (
                  <article className="hw-feed-app__prompt" key={`${community.id}-${prompt.id}`}>
                    <p className="hw-feed-app__prompt-kicker">{community.name}</p>
                    <h3>{prompt.title}</h3>
                    <p>{prompt.closes_at ? `Closes ${prompt.closes_at}` : "Open"}</p>
                    <a href={community.url}>Write</a>
                  </article>
                ))}
                {!weeklyPrompt?.has_active && communityPrompts.length === 0 ? (
                  <p className="hw-feed-app__status">No open prompts.</p>
                ) : null}
              </section>
            </aside>
          </div>
          </>
        )}
      </Stage>
    </div>
  );
}
