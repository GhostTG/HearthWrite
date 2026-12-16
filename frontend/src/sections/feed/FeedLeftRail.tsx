import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { Icon } from "../../primitives/Icon";
import type { IconName } from "../../primitives/Icon";
import type { CommunityDTO } from "../../types/social";

const FEED_NAV: Array<{ key: string; label: string; icon: IconName; hrefKey: "feedUrl" | "communitiesUrl" | "messagesUrl" | "profileUrl"; fallback: string }> = [
  { key: "activity", label: "Activity", icon: "flameLine", hrefKey: "feedUrl", fallback: "/social/" },
  { key: "communities", label: "Communities", icon: "people", hrefKey: "communitiesUrl", fallback: "/communities/" },
  { key: "messages", label: "Messages", icon: "envelope", hrefKey: "messagesUrl", fallback: "/messages/" },
  { key: "profile", label: "Profile", icon: "user", hrefKey: "profileUrl", fallback: "/profile/" },
];

type FeedLeftRailProps = {
  boot: WpFeedBootstrap;
  myCommunities: CommunityDTO[];
};

export function FeedLeftRail({ boot, myCommunities }: FeedLeftRailProps) {
  return (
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
  );
}
