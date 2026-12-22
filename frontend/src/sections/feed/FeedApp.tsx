import { useCallback, useEffect, useRef, useState } from "react";
import { SocialPost } from "../../components/SocialPost";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { TaggedStoryOption } from "../../components/StoryTagPicker";
import { useToast } from "../../components/useToast";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { fetchFeed } from "../../islands/feed/fetchFeed";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { postAjax } from "../../lib/socialAjax";
import { PostFocusView } from "../social/PostFocusView";
import { FeedComposer } from "./FeedComposer";
import { FeedRightRail } from "./FeedRightRail";
import { initials } from "./feedUtils";
import { useFeedSidebar } from "./useFeedSidebar";
import type {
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
  const { myCommunities, weeklyPrompt, risingWriters, communityPrompts } = useFeedSidebar(boot);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busyId, setBusyId] = useState<number | null>(null);
  const [postId, setPostId] = useState(() => Number(boot.postId || 0));
  const [focusPost, setFocusPost] = useState<PostDTO | null>(null);
  const [focusLoading, setFocusLoading] = useState(() => Number(boot.postId || 0) > 0);
  const [focusError, setFocusError] = useState("");
  const [composerType, setComposerType] = useState("writing_update");
  const [composerBody, setComposerBody] = useState("");
  const [composerStory, setComposerStory] = useState<TaggedStoryOption | null>(null);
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
      {
        body: composerBody.trim(),
        post_type: composerType,
        story_id: composerStory ? composerStory.id : undefined,
      },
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
    setComposerStory(null);
  }

  const mine = initials(boot.displayName || "");
  const arenaHref = `${String(boot.homeUrl || "/").replace(/\/?$/, "/")}writing-arena/`;
  const promptCount = (weeklyPrompt?.has_active ? 1 : 0) + communityPrompts.length;
  const writers = risingWriters.filter((writer) => writer.id !== Number(boot.userId || 0)).slice(0, 3);

  return (
    <main className="hw-feed-app lib md md-m2 md-feed" data-hw-feed="react">
      <ToastSlot />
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
          <div className="m2f-cols m2f-cols--shell">
            <SocialSideNav boot={boot} active="activity" myCommunities={myCommunities} />
            <div className="m2f-mid m2f-stream" data-hw-section="feed.stream">
              <div className="m2f-stream-head">
                <div className="m2f-stream-tabs" role="tablist" aria-label="Activity feed">
                  {([
                    ["for_you", "For You"],
                    ["following", "Following"],
                    ["communities", "Communities"],
                  ] as Array<[FeedTab, string]>).map(([value, label]) => (
                    <button
                      key={value}
                      type="button"
                      role="tab"
                      className={tab === value ? "m2f-stream-tab is-active" : "m2f-stream-tab"}
                      aria-selected={tab === value}
                      onClick={() => {
                        setLoading(true);
                        setError("");
                        setTab(value);
                      }}
                    >
                      <span>{label}</span>
                    </button>
                  ))}
                </div>
                <button
                  type="button"
                  className="cbtn pri sm m2f-compose-jump"
                  onClick={() => composerFieldRef.current?.focus()}
                >
                  New post
                </button>
              </div>
              <FeedComposer
                restUrl={boot.restUrl}
                mine={mine}
                fieldRef={composerFieldRef}
                body={composerBody}
                onBodyChange={setComposerBody}
                type={composerType}
                onTypeChange={setComposerType}
                story={composerStory}
                onStoryChange={setComposerStory}
                posting={posting}
                onSubmit={() => void submitPost()}
              />

              {error ? <p className="hw-feed-app__status" role="alert">{error}</p> : null}
              {loading ? <p className="hw-feed-app__status" role="status">Loading…</p> : null}

              {!loading && payload ? (
                payload.items.length === 0 ? (
                  <p className="hw-feed-app__status">
                    {tab === "following"
                      ? "Follow writers to see their posts here."
                      : "Nothing here yet — explore communities to get started."}
                  </p>
                ) : (
                  <div className="m2f-stream-list">
                    {payload.items.map((post) => (
                      <SocialPost
                        key={post.id}
                        className="m2f-post m2f-post--stream"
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
                    ))}
                  </div>
                )
              ) : null}
            </div>
            <FeedRightRail
              boot={boot}
              writers={writers}
              weeklyPrompt={weeklyPrompt}
              communityPrompts={communityPrompts}
              promptCount={promptCount}
              arenaHref={arenaHref}
            />
          </div>
          </>
        )}
    </main>
  );
}
