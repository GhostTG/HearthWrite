import { useCallback, useEffect, useRef, useState } from "react";
import { SocialPost } from "../../components/SocialPost";
import { useToast } from "../../components/Toast";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { fetchFeed } from "../../islands/feed/fetchFeed";
import {
  fetchCommunitiesDiscovery,
  fetchCommunityRoom,
} from "../../islands/communities/fetchCommunities";
import { fetchSocialPost } from "../../islands/social/fetchSocialPost";
import { postAjax } from "../../lib/socialAjax";
import { Icon } from "../../primitives/Icon";
import type { IconName } from "../../primitives/Icon";
import { FollowPill } from "../../shared/h3/follow-pill";
import { PostFocusView } from "../social/PostFocusView";
import type { HomePayload, RisingWriterDTO } from "../../types/home";
import type {
  CommunityDTO,
  CommunityPromptDTO,
  FeedPayload,
  FeedTab,
  PostCommentDTO,
  PostDTO,
} from "../../types/social";
import "./feed-app.css";

const FEED_NAV: Array<{ key: string; label: string; icon: IconName; hrefKey: "feedUrl" | "communitiesUrl" | "messagesUrl" | "profileUrl"; fallback: string }> = [
  { key: "activity", label: "Activity", icon: "flameLine", hrefKey: "feedUrl", fallback: "/social/" },
  { key: "communities", label: "Communities", icon: "people", hrefKey: "communitiesUrl", fallback: "/communities/" },
  { key: "messages", label: "Messages", icon: "envelope", hrefKey: "messagesUrl", fallback: "/messages/" },
  { key: "profile", label: "Profile", icon: "user", hrefKey: "profileUrl", fallback: "/profile/" },
];

const COMPOSER_TYPES: Array<[string, string]> = [
  ["writing_update", "Writing update"],
  ["reading_update", "Reading update"],
  ["discussion", "Discussion"],
  ["poll", "Poll"],
];

function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return "";
  const first = parts[0]?.[0] || "";
  const last = parts.length > 1 ? parts[parts.length - 1]?.[0] || "" : parts[0]?.[1] || "";
  return `${first}${last}`.toUpperCase();
}
type FeedAppProps = {
  boot: WpFeedBootstrap;
};

export function FeedApp({ boot }: FeedAppProps) {
  const [tab, setTab] = useState<FeedTab>("for_you");
  const [payload, setPayload] = useState<FeedPayload | null>(null);
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [weeklyPrompt, setWeeklyPrompt] = useState<HomePayload["prompt"] | null>(null);
  const [risingWriters, setRisingWriters] = useState<RisingWriterDTO[]>([]);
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
          <div className="lib-top">
            <h1 className="lib-h1">Feed</h1>
            <div className="lib-top-r">
              <a className="cbtn" href={boot.messagesUrl || "/messages/"}>
                <Icon name="envelope" size="sm" />
                Messages
              </a>
              <button
                type="button"
                className="cbtn pri"
                onClick={() => composerFieldRef.current?.focus()}
              >
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true"><path d="M8 3v10M3 8h10" /></svg>
                New post
              </button>
            </div>
          </div>
          <div className="m2f-cols">
            <aside className="m2-rail m2f-left">
              <section className="lib-slab">
                <nav className="m2f-nav" aria-label="Social">
                  {FEED_NAV.map((item) => {
                    const href = String(boot[item.hrefKey] || item.fallback);
                    const on = item.key === "activity";
                    return (
                      <a key={item.key} className={on ? "m2f-nv on" : "m2f-nv"} href={href} aria-current={on ? "page" : undefined}>
                        <Icon name={item.icon} size="sm" />
                        {item.label}
                      </a>
                    );
                  })}
                </nav>
              </section>
              <section className="lib-slab">
                <header className="csh">
                  <h2 className="cst">Communities</h2>
                  <div className="cshr">
                    <span className="clay-pill lib-count" aria-label={`${myCommunities.length} communities`}>{myCommunities.length}</span>
                  </div>
                </header>
                <div className="md-well m2f-cms">
                  {myCommunities.length === 0 ? (
                    <p className="hw-feed-app__status">Join a community to see it here.</p>
                  ) : (
                    myCommunities.slice(0, 8).map((community) => (
                      <a className="m2f-cm" key={community.id} href={community.url}>
                        <span>{community.name}</span>
                        <b>{community.member_count.toLocaleString()}</b>
                      </a>
                    ))
                  )}
                </div>
              </section>
            </aside>
            <div className="m2f-mid">
              <div className="lib-tabs" role="tablist" aria-label="Feed" data-hw-section="feed.stream">
                {([
                  ["for_you", "For You"],
                  ["following", "Following"],
                  ["communities", "Communities"],
                ] as Array<[FeedTab, string]>).map(([value, label]) => (
                  <button
                    key={value}
                    type="button"
                    role="tab"
                    className={tab === value ? "lib-tab on" : "lib-tab"}
                    aria-selected={tab === value}
                    onClick={() => {
                      setLoading(true);
                      setError("");
                      setTab(value);
                    }}
                  >
                    <span className="lt">{label}</span>
                  </button>
                ))}
              </div>
              <div className="md-well m2f-comp" aria-label="Create a post">
                {mine ? <span className="md-ini" aria-hidden="true">{mine}</span> : <span className="md-ini" aria-hidden="true" />}
                <div>
                  <label>
                    <span className="hw-feed-app__sr-only">Share a writing update</span>
                    <textarea
                      className="e-in"
                      ref={composerFieldRef}
                      value={composerBody}
                      onChange={(event) => setComposerBody(event.target.value)}
                      placeholder="Share a writing update…"
                      rows={2}
                    />
                  </label>
                  <div className="m2-chips" role="group" aria-label="Post type">
                    {COMPOSER_TYPES.map(([value, label]) => (
                      <button
                        key={value}
                        type="button"
                        className="md-chip"
                        aria-pressed={composerType === value}
                        onClick={() => setComposerType(value)}
                      >
                        {label}
                      </button>
                    ))}
                  </div>
                </div>
                <button
                  type="button"
                  className="cbtn pri"
                  disabled={posting || !composerBody.trim()}
                  onClick={() => void submitPost()}
                >
                  {posting ? "Posting…" : "Post"}
                </button>
              </div>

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
                  payload.items.map((post) => (
                    <SocialPost
                      key={post.id}
                      className="lib-slab m2f-post"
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
                )
              ) : null}
            </div>
            <aside className="m2-rail m2f-right">
              {writers.length > 0 ? (
                <section className="lib-slab">
                  <header className="csh">
                    <h2 className="cst">Suggested writers</h2>
                    <div className="cshr" />
                  </header>
                  <div className="md-well m2f-sg">
                    {writers.map((writer) => (
                      <div className="m2f-s" key={writer.id}>
                        <span className="md-ini sm" aria-hidden="true">{writer.initials || initials(writer.name)}</span>
                        <div>
                          <b>{writer.name}</b>
                          <span>{[writer.story?.genre, `${writer.followers.toLocaleString()} followers`].filter(Boolean).join(" · ")}</span>
                        </div>
                        <FollowPill
                          uid={writer.id}
                          name={writer.name}
                          followable
                          following={false}
                          loggedIn={!!boot.loggedIn}
                          loginUrl={boot.loginUrl || "/login/"}
                          boot={boot}
                        />
                      </div>
                    ))}
                  </div>
                </section>
              ) : null}
              <section className="lib-slab">
                <header className="csh">
                  <h2 className="cst">Prompts</h2>
                  <div className="cshr">
                    <span className="clay-pill lib-count" aria-label={`${promptCount} open`}>{promptCount}</span>
                    <a className="clay-pill section-link" href={arenaHref}>
                      All
                      <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" /></svg>
                    </a>
                  </div>
                </header>
                <div className="md-well m2f-prs">
                  {weeklyPrompt?.has_active ? (
                    <article className="m2f-pr off">
                      <div>
                        <span className="m2f-prsrc off">Official</span>
                        <h3>{weeklyPrompt.title}</h3>
                        {weeklyPrompt.time_remaining ? (
                          <div className="md-meta"><span>{weeklyPrompt.time_remaining}</span></div>
                        ) : null}
                      </div>
                      <a className="cbtn pri sm" href={weeklyPrompt.url}>Write</a>
                    </article>
                  ) : null}
                  {communityPrompts.map(({ prompt, community }) => (
                    <article className="m2f-pr" key={`${community.id}-${prompt.id}`}>
                      <div>
                        <span className="m2f-prsrc">{community.name}</span>
                        <h3>{prompt.title}</h3>
                        <div className="md-meta"><span>{prompt.closes_at ? `Closes ${prompt.closes_at}` : "Open"}</span></div>
                      </div>
                      <a className="cbtn sm" href={community.url}>Write</a>
                    </article>
                  ))}
                  {promptCount === 0 ? <p className="hw-feed-app__status">No open prompts.</p> : null}
                </div>
              </section>
            </aside>
          </div>
          </>
        )}
    </main>
  );
}
