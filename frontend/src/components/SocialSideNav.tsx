import type { WpSocialBootCommon } from "../islands/communities/bootstrap";
import type { CommunityDTO } from "../types/social";
import "./social-side-nav.css";

type SocialSideNavProps = {
  boot: Pick<
    WpSocialBootCommon,
    "homeUrl" | "profileUrl" | "communitiesUrl" | "messagesUrl" | "feedUrl"
  >;
  active?: "home" | "communities" | "messages" | "profile";
  /** Communities the signed-in user has joined. */
  myCommunities?: CommunityDTO[];
};

const ITEMS: Array<{
  key: NonNullable<SocialSideNavProps["active"]>;
  label: string;
  urlKey: keyof SocialSideNavProps["boot"];
  fallback: string;
  icon: string;
}> = [
  // Social activity home (/social/) — not the site discovery homepage (/).
  { key: "home", label: "Home", urlKey: "feedUrl", fallback: "/social/", icon: "⌂" },
  { key: "communities", label: "Communities", urlKey: "communitiesUrl", fallback: "/communities/", icon: "◎" },
  { key: "messages", label: "Messages", urlKey: "messagesUrl", fallback: "/messages/", icon: "✉" },
  { key: "profile", label: "Profile", urlKey: "profileUrl", fallback: "/profile/", icon: "☺" },
];

export function SocialSideNav({
  boot,
  active = "communities",
  myCommunities = [],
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
                  <span className="hw-social-side-nav__icon" aria-hidden="true">
                    {item.icon}
                  </span>
                  <span className="hw-social-side-nav__label">{item.label}</span>
                </a>
              </li>
            );
          })}
        </ul>
      </nav>

      <div className="hw-social-side-nav__mine">
        <div className="hw-social-side-nav__mine-head">
          <h2 className="hw-social-side-nav__mine-title">Your communities</h2>
          <a className="hw-social-side-nav__mine-all" href={`${communitiesHref}?tab=mine`}>
            View all
          </a>
        </div>
        {myCommunities.length === 0 ? (
          <p className="hw-social-side-nav__mine-empty">
            Join a community to see it here.
          </p>
        ) : (
          <ul className="hw-social-side-nav__mine-list">
            {myCommunities.slice(0, 12).map((c) => (
              <li key={c.id}>
                <a className="hw-social-side-nav__mine-link" href={c.url} title={c.name}>
                  {c.icon ? (
                    <img className="hw-social-side-nav__mine-icon" src={c.icon} alt="" />
                  ) : (
                    <span className="hw-social-side-nav__mine-icon hw-social-side-nav__mine-icon--fallback" aria-hidden="true">
                      {c.name.slice(0, 1).toUpperCase()}
                    </span>
                  )}
                  <span className="hw-social-side-nav__mine-name">{c.name}</span>
                </a>
              </li>
            ))}
          </ul>
        )}
      </div>
    </aside>
  );
}
