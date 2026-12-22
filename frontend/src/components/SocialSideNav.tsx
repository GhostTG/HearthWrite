import type { WpSocialBootCommon } from "../islands/communities/bootstrap";
import { Icon } from "../primitives/Icon";
import type { CommunityDTO } from "../types/social";
import "./social-side-nav.css";

type SocialNavKey = "activity" | "communities" | "messages" | "profile";

type SocialSideNavProps = {
  boot: Pick<
    WpSocialBootCommon,
    "homeUrl" | "profileUrl" | "communitiesUrl" | "messagesUrl" | "feedUrl"
  >;
  active?: SocialNavKey;
  /** Communities the signed-in user has joined. */
  myCommunities?: CommunityDTO[];
  /** Highlight this slug in the room switcher. */
  activeCommunitySlug?: string;
  /** Unread DM count shown on the Messages link. */
  messagesUnread?: number;
  /** Client-side room open (Communities hub). Fall back to `href` when omitted. */
  onOpenCommunity?: (community: CommunityDTO) => void;
};

const ITEMS: Array<{
  key: SocialNavKey;
  label: string;
  urlKey: keyof SocialSideNavProps["boot"];
  fallback: string;
  icon: "flameLine" | "people" | "envelope" | "user";
}> = [
  { key: "activity", label: "Activity", urlKey: "feedUrl", fallback: "/social/", icon: "flameLine" },
  {
    key: "communities",
    label: "Communities",
    urlKey: "communitiesUrl",
    fallback: "/communities/",
    icon: "people",
  },
  { key: "messages", label: "Messages", urlKey: "messagesUrl", fallback: "/messages/", icon: "envelope" },
  { key: "profile", label: "Profile", urlKey: "profileUrl", fallback: "/profile/", icon: "user" },
];

export function SocialSideNav({
  boot,
  active = "communities",
  myCommunities = [],
  activeCommunitySlug = "",
  messagesUnread = 0,
  onOpenCommunity,
}: SocialSideNavProps) {
  const communitiesHref = String(boot.communitiesUrl || "/communities/");

  return (
    <aside className="hw-social-side-nav" aria-label="Social">
      <nav className="hw-social-side-nav__primary" aria-label="Primary">
        <ul className="hw-social-side-nav__list">
          {ITEMS.map((item) => {
            const href = String(boot[item.urlKey] || item.fallback);
            const isActive = active === item.key;
            return (
              <li key={item.key}>
                <a
                  className={`hw-social-side-nav__link${isActive ? " is-active" : ""}`}
                  href={href}
                  aria-current={isActive ? "page" : undefined}
                >
                  <Icon name={item.icon} className="hw-social-side-nav__icon" />
                  <span className="hw-social-side-nav__label">{item.label}</span>
                  {item.key === "messages" && messagesUnread > 0 ? (
                    <span className="hw-social-side-nav__badge">
                      {messagesUnread > 99 ? "99+" : messagesUnread}
                    </span>
                  ) : null}
                </a>
              </li>
            );
          })}
        </ul>
      </nav>

      <div className="hw-social-side-nav__mine">
        <div className="hw-social-side-nav__mine-head">
          <h2 className="hw-social-side-nav__mine-title">Communities</h2>
          <a className="hw-social-side-nav__mine-all" href={`${communitiesHref}?tab=mine`}>
            All
          </a>
        </div>
        {myCommunities.length === 0 ? (
          <p className="hw-social-side-nav__mine-empty">Join a community to see it here.</p>
        ) : (
          <ul className="hw-social-side-nav__mine-list">
            {myCommunities.slice(0, 12).map((c) => {
              const isRoom = activeCommunitySlug === c.slug;
              return (
                <li key={c.id}>
                  <a
                    className={`hw-social-side-nav__mine-link${isRoom ? " is-active" : ""}`}
                    href={c.url}
                    title={c.name}
                    aria-current={isRoom ? "page" : undefined}
                    onClick={(e) => {
                      if (!onOpenCommunity) return;
                      e.preventDefault();
                      onOpenCommunity(c);
                    }}
                  >
                    {c.icon ? (
                      <img className="hw-social-side-nav__mine-icon" src={c.icon} alt="" />
                    ) : (
                      <span
                        className="hw-social-side-nav__mine-icon hw-social-side-nav__mine-icon--fallback"
                        aria-hidden="true"
                      >
                        {c.name.slice(0, 1).toUpperCase()}
                      </span>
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
