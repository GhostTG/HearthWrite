import { useCallback, useEffect, useState } from "react";
import { EmberField } from "../../components/EmberField";
import { SocialPost } from "../../components/SocialPost";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { fetchFeed } from "../../islands/feed/fetchFeed";
import { fetchCommunitiesDiscovery } from "../../islands/communities/fetchCommunities";
import { postAjax } from "../../lib/socialAjax";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Stage } from "../../primitives/Stage";
import { Text } from "../../primitives/Text";
import type { CommunityDTO, FeedPayload, FeedTab, PostDTO } from "../../types/social";
import "./feed-app.css";

type FeedAppProps = {
  boot: WpFeedBootstrap;
};

const TABS: { key: FeedTab; label: string }[] = [
  { key: "for_you", label: "For You" },
  { key: "following", label: "Following" },
  { key: "communities", label: "Communities" },
];

export function FeedApp({ boot }: FeedAppProps) {
  const [tab, setTab] = useState<FeedTab>("for_you");
  const [payload, setPayload] = useState<FeedPayload | null>(null);
  const [myCommunities, setMyCommunities] = useState<CommunityDTO[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busyId, setBusyId] = useState<number | null>(null);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError("");
    void fetchFeed(boot.restFeed, tab, 1, boot.restNonce)
      .then((data) => {
        if (!cancelled) setPayload(data);
      })
      .catch((err) => {
        console.error(err);
        if (!cancelled) setError("Could not load feed.");
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restFeed, boot.restNonce, tab]);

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

  return (
    <div className="hw-feed-app hw-atmosphere-canvas hw-stage--ad-aware" data-hw-feed="react">
      <Stage density="wide" adAware pad={false} className="hw-feed-app__stage">
        <div className="hw-feed-app__shell">
          <SocialSideNav boot={boot} active="home" myCommunities={myCommunities} />
          <div className="hw-feed-app__main">
            <header className="hw-feed-app__hero">
              <Text variant="hero" as="h1">
                Social
              </Text>
              <Text variant="body" as="p" className="hw-feed-app__lede">
                Updates from people, communities, and topics you follow.
              </Text>
            </header>

            <Cluster gap="sm" className="hw-feed-app__tabs" data-hw-section="feed.stream">
              {TABS.map((t) => (
                <button
                  key={t.key}
                  type="button"
                  className={`hw-feed-app__chip${tab === t.key ? " is-active" : ""}`}
                  onClick={() => setTab(t.key)}
                >
                  {t.label}
                </button>
              ))}
            </Cluster>

            {error ? <p className="hw-feed-app__status">{error}</p> : null}
            {loading ? <p className="hw-feed-app__status">Loading…</p> : null}

            {!loading && payload ? (
              <Stack gap="md" className="hw-feed-app__list">
                {payload.items.length === 0 ? (
                  <p className="hw-feed-app__status">
                    {tab === "following"
                      ? "Follow writers to see their posts here."
                      : tab === "communities"
                        ? "Join communities to fill this tab."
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
                    />
                  ))
                )}
              </Stack>
            ) : null}
          </div>
        </div>
      </Stage>
      <EmberField density="dense" className="hw-feed-app__embers" />
    </div>
  );
}
