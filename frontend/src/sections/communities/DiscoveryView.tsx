import bannerDesk from "../../assets/communities/banner-desk.webp";
import { CommunityCard } from "../../components/CommunityCard";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CommunitiesDiscoveryPayload, CommunityDTO } from "../../types/social";

type HubTab = "discover" | "mine" | "invites";

type DiscoveryViewProps = {
  boot: WpCommunitiesBootstrap;
  discovery: CommunitiesDiscoveryPayload;
  hubTab: HubTab;
  category: string;
  communities: CommunityDTO[];
  search: string;
  sortBy: "active" | "members" | "name";
  onHubTab: (t: HubTab) => void;
  onCategory: (k: string) => void;
  onSearch: (v: string) => void;
  onSortBy: (v: "active" | "members" | "name") => void;
  onJoin: (c: CommunityDTO) => void;
  onInviteRespond: (id: number, accept: boolean) => void;
  onOpenCreate: () => void;
  busyId: number | null;
  canCreate: boolean;
};

export function DiscoveryView({
  boot,
  discovery,
  hubTab,
  category,
  communities,
  search,
  sortBy,
  onHubTab,
  onCategory,
  onSearch,
  onSortBy,
  onJoin,
  onInviteRespond,
  onOpenCreate,
  busyId,
  canCreate,
}: DiscoveryViewProps) {
  const hero = discovery.hero;
  const featuredIds = new Set(discovery.featured.map((c) => c.id));
  const secondary =
    hubTab === "discover"
      ? communities.filter((c) => !featuredIds.has(c.id))
      : communities;

  return (
    <div className="hw-communities-app__shell" data-hw-section="communities.discovery">
      <SocialSideNav
        boot={boot}
        active="communities"
        myCommunities={discovery.my_communities}
      />
      <div className="hw-communities-app__layout">
        <header
          className="hw-communities-app__banner"
          style={{ backgroundImage: `url(${bannerDesk})` }}
        >
          <div className="hw-communities-app__banner-veil" aria-hidden="true" />
          <div className="hw-communities-app__banner-copy">
            <Text variant="hero" as="h1" className="hw-communities-app__hero-title">
              {hero?.title || "Communities"}
            </Text>
            {hero?.subtitle ? (
              <Text variant="title" as="p" className="hw-communities-app__hero-sub">
                {hero.subtitle}
              </Text>
            ) : null}
          </div>
          {hero?.blurb ? (
            <div className="hw-communities-app__banner-blurb">
              <Text variant="body" as="p">
                {hero.blurb}
              </Text>
            </div>
          ) : null}
        </header>

        <div className="hw-communities-app__hub-tabs" role="tablist" aria-label="Community views">
          {(
            [
              ["discover", "Discover"],
              ["mine", "My Communities"],
              ["invites", "Pending Invites"],
            ] as const
          ).map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={hubTab === key}
              className={`hw-communities-app__tab${hubTab === key ? " is-active" : ""}`}
              onClick={() => onHubTab(key)}
            >
              {label}
              {key === "invites" && discovery.pending_invites.length
                ? ` (${discovery.pending_invites.length})`
                : ""}
            </button>
          ))}
        </div>

        {hubTab === "discover" ? (
          <>
            <div className="hw-communities-app__toolbar">
              <label className="hw-communities-app__search">
                <span className="hw-communities-app__sr-only">Search communities</span>
                <input
                  type="search"
                  placeholder="Search communities..."
                  value={search}
                  onChange={(e) => onSearch(e.target.value)}
                />
              </label>
              <label className="hw-communities-app__sort">
                <span>Sort by:</span>
                <select
                  value={sortBy}
                  onChange={(e) =>
                    onSortBy(e.target.value as "active" | "members" | "name")
                  }
                >
                  <option value="active">Most Active</option>
                  <option value="members">Most Members</option>
                  <option value="name">Name</option>
                </select>
              </label>
            </div>

            <div className="hw-communities-app__categories" role="group" aria-label="Categories">
              {discovery.categories.map((cat) => (
                <button
                  key={cat.key}
                  type="button"
                  className={`hw-communities-app__chip hw-communities-app__chip--soft${category === cat.key ? " is-active" : ""}`}
                  onClick={() => onCategory(cat.key)}
                >
                  {cat.label}
                </button>
              ))}
            </div>
          </>
        ) : null}

        <div className="hw-communities-app__grid-wrap">
          <div className="hw-communities-app__main">
            {hubTab === "discover" && discovery.featured.length ? (
              <section className="hw-communities-app__section">
                <div className="hw-communities-app__section-head">
                  <Text variant="title" as="h2">
                    Featured Communities
                  </Text>
                  <Button variant="link" href="#hw-communities-all">
                    View all
                  </Button>
                </div>
                <div className="hw-communities-app__cards hw-communities-app__cards--featured">
                  {discovery.featured.map((c) => (
                    <CommunityCard
                      key={c.id}
                      community={c}
                      variant="featured"
                      onJoin={c.joined ? undefined : onJoin}
                      joining={busyId === c.id}
                    />
                  ))}
                </div>
              </section>
            ) : null}

            {hubTab === "invites" ? (
              <section className="hw-communities-app__section">
                <Text variant="title" as="h2">
                  Pending Invites
                </Text>
                {discovery.pending_invites.length === 0 ? (
                  <p className="hw-communities-app__empty">No pending invites.</p>
                ) : (
                  <Stack gap="sm">
                    {discovery.pending_invites.map((inv) => (
                      <Surface key={inv.id} tone="soft" className="hw-communities-app__invite">
                        <Text variant="title" as="h3">
                          {inv.community.name}
                        </Text>
                        <Text variant="meta" as="p">
                          Invited by {inv.inviter?.name || "a member"}
                        </Text>
                        <Cluster gap="sm">
                          <Button
                            variant="primary"
                            size="small"
                            disabled={busyId === inv.id}
                            onClick={() => onInviteRespond(inv.id, true)}
                          >
                            Accept
                          </Button>
                          <Button
                            variant="ghost"
                            size="small"
                            disabled={busyId === inv.id}
                            onClick={() => onInviteRespond(inv.id, false)}
                          >
                            Decline
                          </Button>
                        </Cluster>
                      </Surface>
                    ))}
                  </Stack>
                )}
              </section>
            ) : (
              <section className="hw-communities-app__section" id="hw-communities-all">
                <div className="hw-communities-app__section-head">
                  <Text variant="title" as="h2">
                    {hubTab === "mine" ? "Your communities" : "All communities"}
                  </Text>
                </div>
                {secondary.length === 0 ? (
                  <p className="hw-communities-app__empty">
                    {hubTab === "mine"
                      ? "You have not joined any communities yet."
                      : "No communities found."}
                  </p>
                ) : (
                  <div className="hw-communities-app__cards hw-communities-app__cards--compact">
                    {secondary.map((c) => (
                      <CommunityCard
                        key={c.id}
                        community={c}
                        variant="compact"
                        onJoin={c.joined ? undefined : onJoin}
                        joining={busyId === c.id}
                      />
                    ))}
                  </div>
                )}
              </section>
            )}
          </div>

          <aside className="hw-communities-app__rails">
            {canCreate ? (
              <button
                type="button"
                className="hw-communities-app__create-box"
                onClick={onOpenCreate}
              >
                <span className="hw-communities-app__create-icon" aria-hidden="true">
                  +
                </span>
                <span className="hw-communities-app__create-copy">
                  <strong>Create Community</strong>
                  <span>Start a room for your writers and readers</span>
                </span>
              </button>
            ) : null}

            <Surface tone="soft" className="hw-communities-app__rail hw-communities-app__rail--topics">
              <div className="hw-communities-app__section-head">
                <Text variant="title" as="h2">
                  Popular Topics
                </Text>
                <Button variant="link" href="/explore/">
                  View all
                </Button>
              </div>
              <Stack gap="xs">
                {discovery.popular_topics.map((topic) => (
                  <div key={topic.id} className="hw-communities-app__topic">
                    <Text variant="body" as="span" className="hw-communities-app__topic-name">
                      {topic.name}
                    </Text>
                    <Text variant="meta" as="span" className="hw-communities-app__topic-count">
                      {topic.count.toLocaleString()} posts
                    </Text>
                  </div>
                ))}
                {discovery.popular_topics.length === 0 ? (
                  <Text variant="meta" as="p">
                    Topics will appear here.
                  </Text>
                ) : null}
              </Stack>
            </Surface>

            <Surface tone="soft" className="hw-communities-app__rail">
              <Text variant="title" as="h2">
                Recommended for You
              </Text>
              <Stack gap="sm">
                {discovery.recommended.map((c) => (
                  <a key={c.id} className="hw-communities-app__rec" href={c.url}>
                    <strong>{c.name}</strong>
                    <span>{c.member_count.toLocaleString()} members</span>
                  </a>
                ))}
                {discovery.recommended.length === 0 ? (
                  <Text variant="meta" as="p">
                    Join a few communities to unlock recommendations.
                  </Text>
                ) : null}
              </Stack>
            </Surface>
          </aside>
        </div>
      </div>
    </div>
  );
}
