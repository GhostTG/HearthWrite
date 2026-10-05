import { useCallback, useEffect, useState } from "react";
import { EmberField } from "../../components/EmberField";
import { SocialPost } from "../../components/SocialPost";
import { SocialSideNav } from "../../components/SocialSideNav";
import { useToast } from "../../components/Toast";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { fetchFeed } from "../../islands/feed/fetchFeed";
import { fetchCommunitiesDiscovery } from "../../islands/communities/fetchCommunities";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { postAjax } from "../../lib/socialAjax";
import { Segmented } from "../../primitives/Segmented";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Text } from "../../primitives/Text";
import { PostFocusView } from "../social/PostFocusView";
import type { CommunityDTO, FeedPayload, FeedTab, PostCommentDTO, PostDTO } from "../../types/social";
import "./feed-app.css";
type FeedAppProps = {
  boot: WpFeedBootstrap;
};

export function FeedApp({ boot }: FeedAppProps) {
  const [tab, setTab] = useState<FeedTab>("for_you");
  const [payload, setPayload] = useState<FeedPayload | null>(null);
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busyId, setBusyId] = useState<number | null>(null);
  const [postId, setPostId] = useState(() => Number(boot.postId || 0));
  const [focusPost, setFocusPost] = useState<PostDTO | null>(null);
  const [focusLoading, setFocusLoading] = useState(false);
  const [focusError, setFocusError] = useState("");
  const { showToast, ToastSlot } = useToast();

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError("");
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
      .then((data) => {
        if (!cancelled) setMyCommunities(data.my_communities || []);
      })
      .catch(() => {
        /* sidebar list is optional */
      });
    return () => {
      cancelled = true;
    };
  }, [boot.loggedIn, boot.restCommunities, boot.restNonce]);

  useEffect(() => {
    const onPop = () => {
      const n = Number(new URLSearchParams(window.location.search).get("hw_post") || 0);
      setPostId(Number.isFinite(n) && n > 0 ? Math.floor(n) : 0);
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

  return (
    <div className="hw-feed-app hw-atmosphere-canvas hw-stage--ad-aware" data-hw-feed="react">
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
              syncFeedPostUrl(0, "push");
            }}
            currentUserId={Number(boot.userId || 0)}
            loggedIn={!!boot.loggedIn}
            busyId={busyId}
            onVote={votePost}
            onReply={replyToPost}
          />
        ) : (
        <div className="hw-feed-app__shell">
          <SocialSideNav boot={boot} active="activity" myCommunities={myCommunities} />
          <div className="hw-feed-app__main">
            <header className="hw-feed-app__hero">
              <Text variant="hero" as="h1">
                Social
              </Text>
              <Text variant="body" as="p" className="hw-feed-app__lede">
                Updates from people, communities, and topics you follow.
              </Text>
            </header>

            <div className="hw-feed-app__tabs" data-hw-section="feed.stream">
              <Segmented
                ariaLabel="Feed view"
                value={tab}
                onChange={setTab}
                options={[
                  { value: "for_you", label: "For You" },
                  { value: "following", label: "Following" },
                ]}
              />
            </div>

            {error ? <p className="hw-feed-app__status">{error}</p> : null}
            {loading ? <p className="hw-feed-app__status">Loading…</p> : null}

            {!loading && payload ? (
              <Stack gap="md" className="hw-feed-app__list">
                {payload.items.length === 0 ? (
                  <p className="hw-feed-app__status">
                    {tab === "following"
                      ? "Follow writers to see their posts here."
                      : "Nothing in For You yet — explore communities to get started."}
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
          </div>
        </div>
        )}
      </Stage>
      <EmberField density="sparse" className="hw-feed-app__embers" />
    </div>
  );
}
