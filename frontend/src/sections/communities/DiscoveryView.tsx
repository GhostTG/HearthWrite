import { useEffect, useRef, useState } from "react";
import { CommunityCard } from "../../components/CommunityCard";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { usePhone } from "../../phone";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CommunitiesDiscoveryPayload, CommunityDTO } from "../../types/social";

type HubTab = "discover" | "mine";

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
  onOpen: (c: CommunityDTO) => void;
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
  onOpen,
  onInviteRespond,
  onOpenCreate,
  busyId,
  canCreate,
}: DiscoveryViewProps) {
  // Browse grid must stay populated when featured ≡ catalog (do not strip featured ids).
  const secondary = communities;
  const inviteCount = discovery.pending_invites.length;
  const isPhone = usePhone();
  const [filterOpen, setFilterOpen] = useState(false);
  const filterRef = useRef<HTMLDivElement>(null);
  const activeCategoryLabel =
    discovery.categories.find((c) => c.key === category)?.label ?? "Filter";

  useEffect(() => {
    if (!filterOpen) return;
    const onDoc = (e: MouseEvent) => {
      if (filterRef.current && !filterRef.current.contains(e.target as Node)) {
        setFilterOpen(false);
      }
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setFilterOpen(false);
    };
    document.addEventListener("mousedown", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [filterOpen]);

  const featuredCards = discovery.featured.map((c) => (
    <CommunityCard
      key={c.id}
      community={c}
      variant="featured"
      onJoin={c.joined ? undefined : onJoin}
      onOpen={onOpen}
      joining={busyId === c.id}
    />
  ));

  return (
    <div className="hw-communities-app__shell" data-hw-section="communities.discovery">
      <SocialSideNav
        boot={boot}
        active="communities"
        myCommunities={discovery.my_communities}
        onOpenCommunity={onOpen}
      />
      <div className="hw-communities-app__layout">
        <header className="hw-communities-app__hall">
          <div className="hw-communities-app__hall-top">
            <div className="hw-communities-app__hall-copy">
              <Text variant="title" as="h1" className="hw-communities-app__hall-title">
                Communities
              </Text>
              <Text variant="body" as="p" className="hw-communities-app__hall-lede">
                Find a circle, join the table, write together.
              </Text>
            </div>
            {canCreate ? (
              <Button
                variant="ghost"
                className="hw-communities-app__create--desktop"
                onClick={onOpenCreate}
              >
                Create community
              </Button>
            ) : null}
          </div>

          <div className="hw-communities-app__hall-controls">
            {hubTab === "discover" ? (
              <div className="hw-communities-app__toolbar">
                <label className="hw-communities-app__search">
                  <span className="hw-communities-app__sr-only">Search communities</span>
                  <input
                    type="search"
                    placeholder="Search communities…"
                    value={search}
                    onChange={(e) => onSearch(e.target.value)}
                  />
                </label>
                {canCreate ? (
                  <Button
                    variant="primary"
                    size="small"
                    className="hw-communities-app__create--inline"
                    onClick={onOpenCreate}
                    aria-label="Create community"
                  >
                    Create
                  </Button>
                ) : null}
                <label className="hw-communities-app__sort">
                  <span>Sort</span>
                  <select
                    value={sortBy}
                    onChange={(e) => onSortBy(e.target.value as "active" | "members" | "name")}
                  >
                    <option value="active">Most active</option>
                    <option value="members">Most members</option>
                    <option value="name">Name</option>
                  </select>
                </label>
              </div>
            ) : canCreate ? (
              <div className="hw-communities-app__toolbar hw-communities-app__toolbar--mine">
                <Button
                  variant="primary"
                  size="small"
                  className="hw-communities-app__create--inline"
                  onClick={onOpenCreate}
                  aria-label="Create community"
                >
                  Create
                </Button>
              </div>
            ) : null}

            <div
              className="hw-communities-app__control-band"
              role="group"
              aria-label="Community filters"
            >
              <div className="hw-communities-app__control-band-row">
                <div className="hw-communities-app__pills" role="tablist" aria-label="Community views">
                  <button
                    type="button"
                    role="tab"
                    aria-selected={hubTab === "discover"}
                    className={`hw-communities-app__pill${hubTab === "discover" ? " is-active" : ""}`}
                    onClick={() => onHubTab("discover")}
                  >
                    All
                  </button>
                  <button
                    type="button"
                    role="tab"
                    aria-selected={hubTab === "mine"}
                    className={`hw-communities-app__pill${hubTab === "mine" ? " is-active" : ""}`}
                    onClick={() => onHubTab("mine")}
                  >
                    Mine
                    {inviteCount ? (
                      <span className="hw-communities-app__pill-badge">{inviteCount}</span>
                    ) : null}
                  </button>
                </div>

                {hubTab === "discover" ? (
                  <div className="hw-communities-app__filter" ref={filterRef}>
                    <button
                      type="button"
                      className={`hw-communities-app__filter-btn${category !== "all" ? " is-active" : ""}`}
                      aria-label="Filter"
                      aria-haspopup="menu"
                      aria-expanded={filterOpen}
                      aria-controls="hw-communities-filter-menu"
                      onClick={() => setFilterOpen((v) => !v)}
                    >
                      <svg
                        className="hw-communities-app__filter-icon"
                        viewBox="0 0 24 24"
                        width="16"
                        height="16"
                        aria-hidden="true"
                        focusable="false"
                      >
                        <path
                          d="M4 5h16l-6.2 7.2V19l-3.6 1.8v-8.6L4 5z"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="1.6"
                          strokeLinecap="round"
                          strokeLinejoin="round"
                        />
                      </svg>
                      {category !== "all" ? (
                        <span className="hw-communities-app__filter-value">{activeCategoryLabel}</span>
                      ) : null}
                    </button>
                    {filterOpen ? (
                      <div
                        id="hw-communities-filter-menu"
                        className="hw-communities-app__filter-menu"
                        role="menu"
                        aria-label="Categories"
                      >
                        {discovery.categories.map((cat) => (
                          <button
                            key={cat.key}
                            type="button"
                            role="menuitemradio"
                            aria-checked={category === cat.key}
                            className={`hw-communities-app__filter-item${category === cat.key ? " is-active" : ""}`}
                            onClick={() => {
                              onCategory(cat.key);
                              setFilterOpen(false);
                            }}
                          >
                            {cat.label}
                          </button>
                        ))}
                      </div>
                    ) : null}
                  </div>
                ) : null}
              </div>

              {/* Desktop category chips (≥721). Phone uses Filter dropdown above. */}
              {hubTab === "discover" && !isPhone ? (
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
              ) : null}
            </div>
          </div>
        </header>

        <div className="hw-communities-app__grid-wrap">
          <div className="hw-communities-app__main">
            {hubTab === "discover" && discovery.featured.length ? (
              <section className="hw-communities-app__section" id="hw-communities-featured">
                <div className="hw-communities-app__section-head">
                  <Text variant="title" as="h2">
                    Featured
                  </Text>
                </div>
                {isPhone ? (
                  <div className="hw-communities-app__featured-stack">{featuredCards}</div>
                ) : (
                  <div className="hw-communities-app__featured-rail">
                    <div className="hw-communities-app__featured-track">{featuredCards}</div>
                  </div>
                )}
              </section>
            ) : null}

            {hubTab === "mine" && inviteCount ? (
              <section className="hw-communities-app__section">
                <Text variant="title" as="h2">
                  Pending invites
                </Text>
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
              </section>
            ) : null}

            <section className="hw-communities-app__section" id="hw-communities-all">
              <div className="hw-communities-app__section-head">
                <Text variant="title" as="h2">
                  {hubTab === "mine" ? "Your communities" : "All communities"}
                </Text>
              </div>
              {secondary.length === 0 ? (
                <div className="hw-communities-app__empty-vessel">
                  <span className="hw-community-vessel hw-communities-app__empty-mark" aria-hidden="true" />
                  <p className="hw-communities-app__empty">
                    {hubTab === "mine"
                      ? "You have not joined a circle yet."
                      : "No communities match that search."}
                  </p>
                  {hubTab === "mine" ? (
                    <Button variant="primary" size="small" onClick={() => onHubTab("discover")}>
                      Discover communities
                    </Button>
                  ) : null}
                </div>
              ) : (
                <div className="hw-communities-app__cards hw-communities-app__cards--compact">
                  {secondary.map((c) => (
                    <CommunityCard
                      key={c.id}
                      community={c}
                      variant="compact"
                      onJoin={c.joined ? undefined : onJoin}
                      onOpen={onOpen}
                      joining={busyId === c.id}
                    />
                  ))}
                </div>
              )}
            </section>
          </div>

          <aside className="hw-communities-app__rails">
            <Surface tone="soft" className="hw-communities-app__rail hw-communities-app__rail--topics">
              <div className="hw-communities-app__section-head">
                <Text variant="title" as="h2">
                  Topics
                </Text>
              </div>
              <Stack gap="xs">
                {discovery.popular_topics.map((topic) => (
                  <button
                    key={topic.id}
                    type="button"
                    className="hw-communities-app__topic"
                    onClick={() => {
                      onHubTab("discover");
                      onSearch(topic.name);
                    }}
                  >
                    <Text variant="body" as="span" className="hw-communities-app__topic-name">
                      {topic.name}
                    </Text>
                    <Text variant="meta" as="span" className="hw-communities-app__topic-count">
                      {topic.count.toLocaleString()} stories
                    </Text>
                  </button>
                ))}
                {discovery.popular_topics.length === 0 ? (
                  <Text variant="meta" as="p">
                    Topics will appear here.
                  </Text>
                ) : null}
              </Stack>
            </Surface>

            <Surface tone="soft" className="hw-communities-app__rail hw-communities-app__rail--recommended">
              <Text variant="title" as="h2">
                Recommended
              </Text>
              <Stack gap="sm">
                {discovery.recommended.map((c) => (
                  <div key={c.id} className="hw-communities-app__rec-card">
                    <a
                      className="hw-communities-app__rec"
                      href={c.url}
                      onClick={(e) => {
                        e.preventDefault();
                        onOpen(c);
                      }}
                    >
                      <strong>{c.name}</strong>
                      <span>{c.member_count.toLocaleString()} members</span>
                    </a>
                    {!c.joined ? (
                      <div className="hw-communities-app__rec-actions">
                        <Button
                          variant="primary"
                          size="small"
                          disabled={busyId === c.id}
                          onClick={() => onJoin(c)}
                        >
                          Join
                        </Button>
                      </div>
                    ) : null}
                  </div>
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
