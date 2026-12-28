import type { WpSocialBootCommon } from "../islands/communities/bootstrap";
import { Icon } from "../primitives/Icon";
import type { CommunityDTO } from "../types/social";
import "./social-side-nav.css";

type SocialNavKey = "activity" | "communities" | "messages" | "profile";
type SocialSideNavProps = {
  boot: Pick<WpSocialBootCommon, "homeUrl" | "profileUrl" | "communitiesUrl" | "messagesUrl" | "feedUrl">;
  active?: SocialNavKey;
  myCommunities?: CommunityDTO[];
  activeCommunitySlug?: string;
  messagesUnread?: number;
  onOpenCommunity?: (community: CommunityDTO) => void;
};

const ITEMS: Array<[SocialNavKey, string, keyof SocialSideNavProps["boot"], string, "flameLine" | "people" | "envelope" | "user"]> = [
  ["activity", "Activity", "feedUrl", "/social/", "flameLine"],
  ["communities", "Communities", "communitiesUrl", "/communities/", "people"],
  ["messages", "Messages", "messagesUrl", "/messages/", "envelope"],
  ["profile", "Profile", "profileUrl", "/profile/", "user"],
];

export function SocialSideNav({ boot, active = "communities", myCommunities = [], activeCommunitySlug = "", messagesUnread = 0, onOpenCommunity }: SocialSideNavProps) {
  const communitiesHref = String(boot.communitiesUrl || "/communities/");
  return (
    <aside className="hw-social-side-nav" aria-label="Social">
      <nav className="hw-social-side-nav__primary" aria-label="Primary">
        <ul className="hw-social-side-nav__list">
          {ITEMS.map(([key, label, urlKey, fallback, icon]) => {
            const on = active === key;
            return (
              <li key={key}>
                <a className={`hw-social-side-nav__link${on ? " is-active" : ""}`} href={String(boot[urlKey] || fallback)} aria-current={on ? "page" : undefined}>
                  <Icon name={icon} className="hw-social-side-nav__icon" />
                  <span className="hw-social-side-nav__label">{label}</span>
                  {key === "messages" && messagesUnread > 0 && <span className="hw-social-side-nav__badge">{messagesUnread > 99 ? "99+" : messagesUnread}</span>}
                </a>
              </li>
            );
          })}
        </ul>
      </nav>
      <div className="hw-social-side-nav__mine">
        <div className="hw-social-side-nav__mine-head">
          <h2 className="hw-social-side-nav__mine-title">Communities</h2>
          <a className="hw-social-side-nav__mine-all" href={`${communitiesHref}?tab=mine`}>All</a>
        </div>
        {!myCommunities.length ? (
          <p className="hw-social-side-nav__mine-empty">Join a community to see it here.</p>
        ) : (
          <ul className="hw-social-side-nav__mine-list">
            {myCommunities.slice(0, 12).map((c) => {
              const on = activeCommunitySlug === c.slug;
              return (
                <li key={c.id}>
                  <a
                    className={`hw-social-side-nav__mine-link${on ? " is-active" : ""}`}
                    href={c.url}
                    title={c.name}
                    aria-current={on ? "page" : undefined}
                    onClick={onOpenCommunity ? (e) => { e.preventDefault(); onOpenCommunity(c); } : undefined}
                  >
                    {c.icon ? <img className="hw-social-side-nav__mine-icon" src={c.icon} alt="" /> : (
                      <span className="hw-social-side-nav__mine-icon hw-social-side-nav__mine-icon--fallback" aria-hidden="true">{c.name.slice(0, 1).toUpperCase()}</span>
                    )}
                    <span className="hw-social-side-nav__mine-name">{c.name}</span>
                  </a>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </aside>
  );
}

