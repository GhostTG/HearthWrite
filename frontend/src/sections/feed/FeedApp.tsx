import { useEffect, useRef, useState } from "react";
import { SocialPost } from "../../components/SocialPost";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { TaggedStoryOption } from "../../components/StoryTagPicker";
import { useToast } from "../../components/useToast";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { postAjax } from "../../lib/socialAjax";
import { PostFocusView } from "../social/PostFocusView";
import { FeedComposer } from "./FeedComposer";
import { FeedRightRail } from "./FeedRightRail";
import { initials } from "./feedUtils";
import { cache, cacheGet, cacheSet, getJson, loadSwr, slash, useFeedSidebar, withAbort } from "./useFeedSidebar";
import type { FeedPayload, FeedTab, PostCommentDTO, PostDTO } from "../../types/social";
import "./feed-app.css";

const EMPTY_LIST: never[] = [];
const TABS: Array<[FeedTab, string]> = [
  ["for_you", "For You"],
  ["following", "Following"],
  ["communities", "Communities"],
];

const mkFocus = (id: number) => ({ id, post: null as PostDTO | null, loading: id > 0, error: "" });
const needLogin = (b: WpFeedBootstrap) => {
  if (b.loggedIn) return false;
  if (b.loginUrl) location.href = b.loginUrl;
  return true;
};
const fetchPost = (b: WpFeedBootstrap, id: number, signal?: AbortSignal) =>
  getJson<{ post?: PostDTO }>(`${slash(b.restPosts || `${slash(b.restUrl)}hw/v1/social/posts`)}${id}`, b.restNonce, signal).then((d) => {
    if (!d.post) throw 0;
    return d.post;
  });

export function FeedApp({ boot }: { boot: WpFeedBootstrap }) {
  const [tab, setTab] = useState<FeedTab>("for_you");
  const [feed, setFeed] = useState<{ data: FeedPayload | null; loading: boolean; error: string }>({ data: null, loading: true, error: "" });
  const sidebar = useFeedSidebar(boot);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [focus, setFocus] = useState(() => mkFocus(Number(boot.postId || 0)));
  const [composerType, setComposerType] = useState("writing_update");
  const [composerBody, setComposerBody] = useState("");
  const [composerStory, setComposerStory] = useState<TaggedStoryOption | null>(null);
  const [posting, setPosting] = useState(false);
  const composerFieldRef = useRef<HTMLTextAreaElement>(null);
  const { showToast, ToastSlot } = useToast();

  useEffect(() => loadSwr<FeedPayload>(
    `${boot.restFeed}|${tab}`,
    `${boot.restFeed}${boot.restFeed.includes("?") ? "&" : "?"}tab=${tab}&page=1`,
    boot.restNonce,
    (data) => setFeed({ data, loading: false, error: "" }),
    (err) => {
      const msg = err === 429 ? "Too many requests. Wait a moment, then retry." : "Could not load feed.";
      setFeed((f) => ({ ...f, loading: false, error: msg }));
      showToast(msg, "err");
    },
  ), [boot.restFeed, boot.restNonce, showToast, tab]);

  const openFocus = (id: number, push?: boolean) => {
    setFocus(mkFocus(id));
    if (push) {
      const p = new URLSearchParams(location.search);
      if (id > 0) p.set("hw_post", `${id}`);
      else p.delete("hw_post");
      history.pushState({}, "", location.pathname + (p.size ? `?${p}` : ""));
    }
  };

  useEffect(() => {
    const onPop = () => openFocus(Math.max(0, Number(new URLSearchParams(location.search).get("hw_post")) | 0));
    addEventListener("popstate", onPop);
    return () => removeEventListener("popstate", onPop);
  }, []);

  useEffect(() => {
    if (focus.id <= 0) return;
    return withAbort((s) => {
      void fetchPost(boot, focus.id, s)
        .then((post) => { if (!s.aborted) setFocus((f) => ({ ...f, post, loading: false })); })
        .catch(() => { if (!s.aborted) setFocus((f) => ({ ...f, post: null, loading: false, error: "This post is unavailable." })); });
    });
  }, [boot, focus.id]);

  async function runPostAction<T>(id: number, action: string, params: Record<string, string | number | undefined>) {
    if (needLogin(boot)) return null;
    setBusyId(id);
    const res = await postAjax<T>(action, params, boot);
    setBusyId(null);
    return res;
  }

  const patchFocus = (id: number, fn: (p: PostDTO) => PostDTO) =>
    setFocus((f) => (f.post?.id === id ? { ...f, post: fn(f.post) } : f));

  const patchItems = (id: number, fn: (r: PostDTO) => PostDTO, save?: boolean) =>
    setFeed((f) => {
      if (!f.data) return f;
      const data = { ...f.data, items: f.data.items.map((r) => (r.id === id ? fn(r) : r)) };
      if (save) cacheSet(`${boot.restFeed}|${f.data.tab || tab}`, data);
      return { ...f, data };
    });

  async function votePost(post: PostDTO, vote: 1 | -1) {
    const res = await runPostAction<{ mine: -1 | 0 | 1; score: number; up_count: number; down_count: number }>(
      post.id,
      "hw_social_vote",
      { target_type: "post", target_id: post.id, vote },
    );
    if (!res?.ok || !res.data) return;
    const { mine: my_vote, score, up_count, down_count } = res.data;
    const patch = (r: PostDTO) => ({ ...r, my_vote, score, up_count, down_count });
    patchFocus(post.id, patch);
    patchItems(post.id, patch, true);
  }

  async function replyToPost(post: PostDTO, body: string, parentId?: number) {
    const res = await runPostAction<{ comment: PostCommentDTO }>(
      post.id,
      "hw_social_post_comment",
      { post_id: post.id, body, parent_id: parentId },
    );
    if (!res) return;
    if (!res.ok || !res.data?.comment) return showToast(res.message || "Could not post reply.", "err");
    const comment = res.data.comment;
    patchFocus(post.id, (p) => ({ ...p, comments: [...(p.comments || EMPTY_LIST), comment], comment_count: (p.comment_count || 0) + 1 }));
  }

  async function submitPost() {
    const body = composerBody.trim();
    if (posting || !body || needLogin(boot)) return;
    setPosting(true);
    const res = await postAjax<{ post?: PostDTO }>(
      "hw_social_post_create",
      { body, post_type: composerType, story_id: composerStory?.id },
      boot,
    );
    setPosting(false);
    if (!res.ok || !res.data?.post) return showToast(res.message || "Could not publish your post.", "err");
    cache.clear();
    setFeed((f) => ({
      ...f,
      data: f.data ? cacheSet(`${boot.restFeed}|${tab}`, { ...f.data, items: [res.data!.post!, ...f.data.items] }) : f.data,
    }));
    setComposerBody("");
    setComposerStory(null);
  }

  const uid = Number(boot.userId || 0);
  const myCommunities = sidebar.my_communities || EMPTY_LIST;
  const communityPrompts = (sidebar.community_prompts || EMPTY_LIST).slice(0, 3);
  const weeklyPrompt = sidebar.weekly_prompt || null;
  const writers = (sidebar.rising_writers || EMPTY_LIST).filter((w) => w && w.id > 0 && w.id !== uid && w.name).slice(0, 3);
  const promptCount = (weeklyPrompt?.has_active ? 1 : 0) + communityPrompts.length;

  return (
    <main className="hw-feed-app lib md md-m2 md-feed" data-hw-feed="react">
      <ToastSlot />
      {focus.id > 0 ? (
        <PostFocusView
          boot={boot}
          post={focus.post}
          loading={focus.loading}
          error={focus.error}
          navActive="activity"
          myCommunities={myCommunities}
          backLabel="Back to feed"
          onBack={() => openFocus(0, true)}
          currentUserId={uid}
          loggedIn={!!boot.loggedIn}
          busyId={busyId}
          onVote={votePost}
          onReply={replyToPost}
        />
      ) : (
        <div className="m2f-cols m2f-cols--shell">
          <SocialSideNav boot={boot} active="activity" myCommunities={myCommunities} />
          <div className="m2f-mid m2f-stream" data-hw-section="feed.stream">
            <div className="m2f-stream-head">
              <div className="m2f-stream-tabs" role="tablist" aria-label="Activity feed">
                {TABS.map(([value, label]) => (
                  <button
                    key={value}
                    type="button"
                    role="tab"
                    className={`m2f-stream-tab${tab === value ? " is-active" : ""}`}
                    aria-selected={tab === value}
                    onClick={() => {
                      if (value === tab) return;
                      setFeed((f) => ({ ...f, loading: !cacheGet(`${boot.restFeed}|${value}`), error: "" }));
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
              mine={initials(boot.displayName || "")}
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

            {feed.error && <p className="hw-feed-app__status" role="alert">{feed.error}</p>}
            {feed.loading && <p className="hw-feed-app__status" role="status">Loading…</p>}

            {!feed.loading && feed.data && (
              feed.data.items.length === 0 ? (
                <p className="hw-feed-app__status">
                  {tab === "following"
                    ? "Follow writers to see their posts here."
                    : "Nothing here yet — explore communities to get started."}
                </p>
              ) : (
                <div className="m2f-stream-list">
                  {feed.data.items.map((post) => (
                    <SocialPost
                      key={post.id}
                      className="m2f-post m2f-post--stream"
                      post={post}
                      showReason
                      onVote={boot.loggedIn ? votePost : undefined}
                      voting={busyId === post.id}
                      onOpenPost={(p) => openFocus(p.id, true)}
                      fetchComments={async (p) => {
                        const full = await fetchPost(boot, p.id);
                        const rows = full.comments || EMPTY_LIST;
                        patchItems(p.id, (r) => ({ ...r, comments: rows, comment_count: full.comment_count ?? rows.length }));
                        return rows;
                      }}
                    />
                  ))}
                </div>
              )
            )}
          </div>
          <FeedRightRail
            boot={boot}
            writers={writers}
            weeklyPrompt={weeklyPrompt}
            communityPrompts={communityPrompts}
            promptCount={promptCount}
            arenaHref={`${slash(boot.homeUrl, "/")}writing-arena/`}
          />
        </div>
      )}
    </main>
  );
}
