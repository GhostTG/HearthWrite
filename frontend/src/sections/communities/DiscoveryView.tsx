import { useEffect, useMemo, useRef, useState } from "react";
import { CommunityCard } from "../../components/CommunityCard";
import { SocialSideNav } from "../../components/SocialSideNav";
import { formatCommunityActivity } from "../../lib/formatCommunityActivity";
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
  const hero = discovery.hero ?? { title: "Communities", subtitle: "", blurb: "" };
  const categoryLabelFor = (c: CommunityDTO) =>
    discovery.categories.find((cat) => cat.key === c.category_key)?.label ?? "";
  const mostActive = useMemo(() => {
    const stamp = (c: CommunityDTO) => {
      const raw = c.last_active_at || "";
      const t = Date.parse(raw.includes("T") ? raw : raw.replace(" ", "T"));
      return Number.isNaN(t) ? 0 : t;
    };
    return [...discovery.communities]
      .filter((c) => stamp(c) > 0)
      .sort((a, b) => stamp(b) - stamp(a))
      .slice(0, 5);
  }, [discovery.communities]);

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

  return (
    <div className="hw-communities-app__shell" data-hw-section="communities.discovery">
      <aside className="hw-communities-app__discovery-sidebar">
        <SocialSideNav
          boot={boot}
          active="communities"
          myCommunities={discovery.my_communities}
          onOpenCommunity={onOpen}
        />
        {hubTab === "discover" && inviteCount > 0 ? (
          <Surface tone="soft" className="hw-communities-app__discovery-rail">
            <div className="hw-communities-app__discovery-rail-head">
              <Text variant="title" as="h2">
                Invites
              </Text>
              <span className="hw-communities-app__pill-badge">{inviteCount}</span>
            </div>
            <Stack gap="sm">
              {discovery.pending_invites.map((inv) => (
                <div key={inv.id} className="hw-communities-app__discovery-invite">
                  <Text variant="body" as="strong">
                    {inv.community.name}
                  </Text>
                  <Text variant="meta" as="span">
                    from {inv.inviter?.name || "a member"}
                  </Text>
                  <Cluster gap="xs">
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
                </div>
              ))}
            </Stack>
          </Surface>
        ) : null}
        {hubTab === "discover" && discovery.popular_topics.length > 0 ? (
          <Surface tone="soft" className="hw-communities-app__discovery-rail">
            <Text variant="title" as="h2">
              Topics
            </Text>
            <ul className="hw-communities-app__topic-list">
              {discovery.popular_topics.map((topic) => (
                <li key={topic.id}>
                  <span>#{topic.name}</span>
                  <span>{topic.count.toLocaleString()}</span>
                </li>
              ))}
            </ul>
          </Surface>
        ) : null}
      </aside>
      <div className="hw-communities-app__layout">
        <header className="hw-communities-app__hall">
          <div className="hw-communities-app__hall-top">
            <div className="hw-communities-app__hero-copy">
              <Text variant="title" as="h1" className="hw-communities-app__hero-title">
                {hero.title}
              </Text>
            </div>
          </div>

          <div className="hw-communities-app__hall-controls">
            <div className="hw-communities-app__search-row">
              <div className="hw-communities-app__searchbar">
                <svg
                  className="hw-communities-app__searchbar-icon"
                  viewBox="0 0 24 24"
                  width="18"
                  height="18"
                  aria-hidden="true"
                  focusable="false"
                >
                  <path
                    d="M11 5a6 6 0 1 1 0 12 6 6 0 0 1 0-12z M16.4 16.4 20 20"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.7"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                  />
                </svg>
                <input
                  type="search"
                  placeholder="Search communities…"
                  aria-label="Search communities"
                  value={search}
                  onChange={(e) => onSearch(e.target.value)}
                />
              </div>
              {canCreate ? (
                <Button
                  variant="primary"
                  size="small"
                  className="hw-communities-app__create"
                  onClick={onOpenCreate}
                >
                  Create community
                </Button>
              ) : null}
            </div>

            <div
              className="hw-communities-app__control-band"
              role="group"
              aria-label="Community filters"
            >
              <div className="hw-communities-app__seg" role="tablist" aria-label="Community views">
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
                    <span className="hw-communities-app__filter-label">
                      {category !== "all" ? activeCategoryLabel : "Filter"}
                    </span>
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

              {hubTab === "discover" ? (
                <label className="hw-communities-app__sort">
                  <span className="hw-communities-app__sr-only">Sort communities</span>
                  <select
                    value={sortBy}
                    onChange={(e) => onSortBy(e.target.value as "active" | "members" | "name")}
                  >
                    <option value="active">Most active</option>
                    <option value="members">Most members</option>
                    <option value="name">Name</option>
                  </select>
                </label>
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
        </header>

        {hubTab === "discover" && discovery.featured.length ? (
          <section
            className="hw-communities-app__section hw-communities-app__featured-hero"
            id="hw-communities-featured"
          >
            {discovery.featured.slice(0, 3).map((community) => (
              <CommunityCard
                key={community.id}
                community={community}
                categoryLabel={categoryLabelFor(community)}
                onJoin={community.joined ? undefined : onJoin}
                onOpen={onOpen}
                joining={busyId === community.id}
              />
            ))}
          </section>
        ) : null}

        <div className="hw-communities-app__grid-wrap">
          <div className="hw-communities-app__main">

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
                  <span className="hw-communities-app__empty-mark" aria-hidden="true" />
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
                      categoryLabel={categoryLabelFor(c)}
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
            <Surface
              tone="soft"
              className="hw-communities-app__rail hw-communities-app__rail--active"
            >
              <div className="hw-communities-app__section-head">
                <Text variant="title" as="h2">
                  Most active now
                </Text>
              </div>
              <div className="hw-communities-app__active-list">
                {mostActive.map((c) => {
                  const active = formatCommunityActivity(c.last_active_at);
                  return (
                    <button
                      key={c.id}
                      type="button"
                      className="hw-communities-app__active-item"
                      onClick={() => onOpen(c)}
                    >
                      {c.icon ? (
                        <img
                          className="hw-communities-app__active-icon"
                          src={c.icon}
                          alt=""
                        />
                      ) : (
                        <span className="hw-communities-app__active-icon" aria-hidden="true">
                          {c.name.slice(0, 1).toUpperCase()}
                        </span>
                      )}
                      <span className="hw-communities-app__active-copy">
                        <Text
                          variant="body"
                          as="span"
                          className="hw-communities-app__active-name"
                        >
                          {c.name}
                        </Text>
                        <Text
                          variant="meta"
                          as="span"
                          className="hw-communities-app__active-meta"
                        >
                          {c.member_count === 1
                            ? "1 member"
                            : `${c.member_count.toLocaleString()} members`}
                        </Text>
                      </span>
                      {active ? (
                        <span className="hw-communities-app__active-live">
                          <i aria-hidden="true" />
                          {active}
                        </span>
                      ) : null}
                    </button>
                  );
                })}
                {mostActive.length === 0 ? (
                  <Text variant="meta" as="p">
                    Activity will appear here.
                  </Text>
                ) : null}
              </div>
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
