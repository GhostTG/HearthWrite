import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import type { CommunitiesDiscoveryPayload, CommunityDTO, PopularTopic } from "../../types/social";
import "./communities-browse.css";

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
  busyId: string | null;
  canCreate: boolean;
};

function compactCount(n: number): string {
  return new Intl.NumberFormat(undefined, {
    notation: n >= 1000 ? "compact" : "standard",
    maximumFractionDigits: n >= 1000 ? 1 : 0,
  }).format(n);
}

function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "?";
  const first = parts[0] ?? "";
  if (parts.length === 1) return first.slice(0, 2).toUpperCase();
  const second = parts[1] ?? "";
  return `${first.slice(0, 1)}${second.slice(0, 1)}`.toUpperCase();
}

function lastPostLabel(iso?: string): string {
  const stamp = shortStamp(iso);
  if (!stamp) return "";
  if (stamp === "now") return "Last post just now";
  return `Last post ${stamp}`;
}

function genreName(name: string): string {
  const stripped = name.replace(/^#+/, "").trim();
  return stripped || name;
}

function shortStamp(iso?: string): string {
  if (!iso) return "";
  const d = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return "";
  const mins = Math.max(0, Math.round((Date.now() - d.getTime()) / 60000));
  if (mins < 1) return "now";
  if (mins < 60) return `${mins}m`;
  const hours = Math.round(mins / 60);
  if (hours < 48) return `${hours}h`;
  const days = Math.round(hours / 24);
  if (days < 14) return `${days}d`;
  return d.toLocaleDateString(undefined, { month: "short", day: "numeric" });
}

function Medallion({ community, large = false }: { community: CommunityDTO; large?: boolean }) {
  const mark = initials(community.name);
  return (
    <span className={large ? "h-cmed lg" : "h-cmed"}>
      {community.icon ? <img src={community.icon} alt="" /> : mark}
    </span>
  );
}

function JoinButton({
  community,
  busy,
  onJoin,
  onOpen,
}: {
  community: CommunityDTO;
  busy: boolean;
  onJoin: (c: CommunityDTO) => void;
  onOpen: (c: CommunityDTO) => void;
}) {
  const joined = community.joined;
  return (
    <button
      type="button"
      className={joined ? "cbtn sm on" : "cbtn pri sm"}
      disabled={busy}
      aria-label={
        busy && !joined ? `Joining ${community.name}` : `${joined ? "Open" : "Join"} ${community.name}`
      }
      onClick={() => {
        if (joined) onOpen(community);
        else onJoin(community);
      }}
    >
      {joined ? (
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="m3.5 8.5 3 3 6-7" />
        </svg>
      ) : (
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true">
          <path d="M8 3v10M3 8h10" />
        </svg>
      )}
      {busy && !joined ? "Joining…" : joined ? "Joined" : "Join"}
    </button>
  );
}

function TopicRow({ topic }: { topic: PopularTopic }) {
  const label = genreName(topic.name);
  const count = topic.count.toLocaleString();
  const unit = topic.count === 1 ? "story" : "stories";
  const body = (
    <>
      <span>{label}</span>
      <span className="h-topic-n">
        <b>{count}</b> {unit}
      </span>
    </>
  );
  if (topic.url) {
    return (
      <a className="m2f-cm" href={topic.url}>
        {body}
      </a>
    );
  }
  return <div className="m2f-cm">{body}</div>;
}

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
  const stats = discovery.stats;
  const categoryLabelFor = (c: CommunityDTO) =>
    discovery.categories.find((cat) => cat.key === c.category_key)?.label ?? "";
  const directoryLoaded = discovery.communities.length;
  const siteTotal = stats?.communities ?? directoryLoaded;
  const directoryCapped = directoryLoaded < siteTotal;
  const allBadge = directoryCapped
    ? `${directoryLoaded.toLocaleString()} of ${siteTotal.toLocaleString()}`
    : compactCount(siteTotal);
  const mineCount = discovery.my_communities.length;
  const listFiltered = category !== "all" || search.trim() !== "";
  const shownOf =
    hubTab === "mine" ? mineCount : listFiltered ? directoryLoaded : directoryCapped ? siteTotal : directoryLoaded;
  const emptyCopy = (() => {
    const q = search.trim();
    if (hubTab === "mine") {
      if (mineCount === 0) return "You have not joined a community yet.";
      return "None of your communities match that filter.";
    }
    if (q) return "No communities match that search.";
    if (category !== "all") return "No communities in that category.";
    return "No communities yet.";
  })();
  const unread = discovery.messages_unread ?? 0;
  const title = discovery.hero?.title || "Communities";
  const nav = [
    { key: "activity", label: "Activity", href: boot.feedUrl || "/social/" },
    { key: "communities", label: "Communities", href: boot.communitiesUrl || "/communities/" },
    { key: "messages", label: "Messages", href: boot.messagesUrl || "/messages/" },
    { key: "profile", label: "Profile", href: boot.profileUrl || "/profile/" },
  ] as const;

  return (
    <div className="hw-communities-browse" data-hw-section="communities.discovery">
      <div className="lib-top">
        <h1 className="lib-h1">{title}</h1>
        <div className="lib-top-r">
          <label className="md-search h-tsearch">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <circle cx="7" cy="7" r="4.2" />
              <path d="m10.3 10.3 3.2 3.2" />
            </svg>
            <input
              type="search"
              placeholder="Search communities…"
              aria-label="Search communities"
              value={search}
              onChange={(e) => onSearch(e.target.value)}
            />
          </label>
          {canCreate ? (
            <button type="button" className="cbtn pri" onClick={onOpenCreate}>
              <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true">
                <path d="M8 3v10M3 8h10" />
              </svg>
              Create a community
            </button>
          ) : null}
        </div>
      </div>

      <div className="h-cols">
        <aside className="m2-rail h-left">
          <section className="lib-slab">
            <nav className="m2f-nav" aria-label="Social">
              {nav.map((item) => (
                <a
                  key={item.key}
                  className={item.key === "communities" ? "m2f-nv on" : "m2f-nv"}
                  href={item.href}
                  aria-current={item.key === "communities" ? "page" : undefined}
                >
                  <NavIcon name={item.key} />
                  {item.label}
                  {item.key === "messages" && unread > 0 ? (
                    <b className="h-nb">{unread > 99 ? "99+" : unread}</b>
                  ) : null}
                </a>
              ))}
            </nav>
          </section>

          {discovery.pending_invites.length > 0 ? (
            <section className="lib-slab" aria-label="Invites">
              <header className="csh">
                <h2 className="cst">Invites</h2>
                <div className="cshr">
                  <span className="clay-pill lib-count" aria-label={`${discovery.pending_invites.length} pending`}>
                    {discovery.pending_invites.length}
                  </span>
                </div>
              </header>
              <div className="md-well h-invs">
                {discovery.pending_invites.map((inv) => {
                  const who = inv.inviter?.name || "a member";
                  const when = shortStamp(inv.created_at);
                  return (
                    <div key={inv.id} className="h-inv">
                      <span className="md-ini sm" aria-hidden="true">
                        {initials(who)}
                      </span>
                      <div>
                        <b>{inv.community.name}</b>
                        <span>{when ? `from ${who} · ${when}` : `from ${who}`}</span>
                      </div>
                      <div className="h-ia">
                        <button
                          type="button"
                          className="cbtn pri sm"
                          disabled={busyId === `invite:${inv.id}`}
                          aria-label={`Accept invite to ${inv.community.name}`}
                          onClick={() => onInviteRespond(inv.id, true)}
                        >
                          Accept
                        </button>
                        <button
                          type="button"
                          className="cbtn sm"
                          disabled={busyId === `invite:${inv.id}`}
                          aria-label={`Decline invite to ${inv.community.name}`}
                          onClick={() => onInviteRespond(inv.id, false)}
                        >
                          Decline
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </section>
          ) : null}

          {discovery.popular_topics.length > 0 ? (
            <section className="lib-slab" aria-label="Genres">
              <header className="csh">
                <h2 className="cst">Genres</h2>
              </header>
              <div className="md-well m2f-cms">
                {discovery.popular_topics.map((topic) => (
                  <TopicRow key={topic.id} topic={topic} />
                ))}
              </div>
            </section>
          ) : null}
        </aside>

        <div className="h-mid">
          <section className="lib-slab h-hero" aria-label="Communities">
            <div className="h-hstats">
              <Stat
                label="Communities"
                value={compactCount(siteTotal)}
                icon="communities"
              />
              <Stat label="People" value={compactCount(stats?.members ?? 0)} icon="members" />
              <Stat
                label="Open prompts"
                value={compactCount(stats?.open_prompts ?? 0)}
                icon="prompts"
              />
            </div>
            {discovery.featured.length > 0 ? (
              <div className="h-feats">
                {discovery.featured.slice(0, 3).map((community) => {
                  const lastLabel = lastPostLabel(community.last_active_at);
                  const blurb = community.description.trim();
                  return (
                    <article key={community.id} className="md-well h-feat">
                      <div className="h-fh">
                        <Medallion community={community} large />
                        <div>
                          <h3>
                            <a
                              href={community.url}
                              onClick={(e) => {
                                e.preventDefault();
                                onOpen(community);
                              }}
                            >
                              {community.name}
                            </a>
                          </h3>
                        </div>
                      </div>
                      {blurb ? <p>{blurb}</p> : null}
                      <div className="h-fs">
                        <span>
                          <b>{compactCount(community.member_count)}</b> members
                        </span>
                        <span>
                          <b>{compactCount(community.posts_week ?? 0)}</b> posts / wk
                        </span>
                        <span>
                          <b>{compactCount(community.open_prompts ?? 0)}</b> open prompts
                        </span>
                      </div>
                      <div className="h-ff">
                        {lastLabel ? <span className="h-last">{lastLabel}</span> : <span />}
                        <JoinButton
                          community={community}
                          busy={busyId === `community:${community.id}`}
                          onJoin={onJoin}
                          onOpen={onOpen}
                        />
                      </div>
                    </article>
                  );
                })}
              </div>
            ) : null}
          </section>

          <section className="lib-slab" aria-label={hubTab === "mine" ? "Your communities" : "All communities"}>
            <div className="h-dirh">
              <div className="lib-tabs" aria-label="Community views">
                <button
                  type="button"
                  className={hubTab === "discover" ? "lib-tab on" : "lib-tab"}
                  aria-pressed={hubTab === "discover"}
                  onClick={() => onHubTab("discover")}
                >
                  <span className="lt">All</span>
                  <b className="ln">{allBadge}</b>
                </button>
                <button
                  type="button"
                  className={hubTab === "mine" ? "lib-tab on" : "lib-tab"}
                  aria-pressed={hubTab === "mine"}
                  onClick={() => onHubTab("mine")}
                >
                  <span className="lt">Mine</span>
                  <b className="ln">{mineCount}</b>
                </button>
              </div>
              <div className="md-tools">
                <label className="lib-sort">
                  <span>Category</span>
                  <select
                    aria-label="Category"
                    value={category}
                    onChange={(e) => onCategory(e.target.value)}
                  >
                    <option value="all">All categories</option>
                    {discovery.categories
                      .filter((cat) => cat.key !== "all")
                      .map((cat) => (
                        <option key={cat.key} value={cat.key}>
                          {cat.label}
                        </option>
                      ))}
                  </select>
                  <Caret />
                </label>
                <label className="lib-sort">
                  <span>Sort</span>
                  <select
                    aria-label="Sort"
                    value={sortBy}
                    onChange={(e) => onSortBy(e.target.value as "active" | "members" | "name")}
                  >
                    <option value="active">Most active</option>
                    <option value="members">Most members</option>
                    <option value="name">Name</option>
                  </select>
                  <Caret />
                </label>
              </div>
            </div>

            {communities.length === 0 ? (
              <p className="hw-communities-browse__empty">{emptyCopy}</p>
            ) : (
              <ul className="md-well h-rows">
                {communities.map((community) => {
                  const chip = categoryLabelFor(community);
                  const blurb = community.description.trim();
                  const last = shortStamp(community.last_active_at);
                  return (
                    <li key={community.id} className="h-crow">
                      <Medallion community={community} />
                      <div className="h-ct">
                        <h3>
                          <a
                            href={community.url}
                            onClick={(e) => {
                              e.preventDefault();
                              onOpen(community);
                            }}
                          >
                            {community.name}
                          </a>
                        </h3>
                        {blurb ? <p>{blurb}</p> : null}
                      </div>
                      <div className="h-cm">{chip ? <span className="md-chip">{chip}</span> : null}</div>
                      <div className="h-cn">
                        <b>{compactCount(community.member_count)}</b>
                        <span>members</span>
                      </div>
                      <div className="h-cn">
                        <b>{compactCount(community.posts_week ?? 0)}</b>
                        <span>posts / wk</span>
                      </div>
                      <div className="h-cn">
                        <b>{compactCount(community.open_prompts ?? 0)}</b>
                        <span>prompts</span>
                      </div>
                      <div className="h-cn act">
                        {last ? <b>{last}</b> : null}
                        {last ? <span>last post</span> : null}
                      </div>
                      <JoinButton
                        community={community}
                        busy={busyId === `community:${community.id}`}
                        onJoin={onJoin}
                        onOpen={onOpen}
                      />
                    </li>
                  );
                })}
              </ul>
            )}
            <div className="m2c-pager">
              <span className="m2c-shown">
                Showing <b>{communities.length}</b> of <b>{shownOf}</b>
              </span>
            </div>
          </section>
        </div>
      </div>
    </div>
  );
}

function Caret() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="m4 6 4 4 4-4" />
    </svg>
  );
}

function Stat({ label, value, icon }: { label: string; value: string; icon: "communities" | "members" | "prompts" }) {
  return (
    <div className="jc-stat">
      <span className="jc-si">
        <NavIcon name={icon} />
      </span>
      <div>
        <b>{value}</b>
        <span>{label}</span>
      </div>
    </div>
  );
}

function NavIcon({ name }: { name: "activity" | "communities" | "messages" | "profile" | "members" | "prompts" }) {
  if (name === "activity") {
    return (
      <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M8 1.8c.5 2.5 3.8 3.9 3.8 7.3A3.8 3.8 0 0 1 8 13a3.8 3.8 0 0 1-3.8-3.9c0-1.8 1-2.7 1.8-3.7.3 1.3.8 1.9 1.4 2.2C7.1 6 7.4 4 8 1.8z" />
      </svg>
    );
  }
  if (name === "messages") {
    return (
      <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="2" y="3.5" width="12" height="9" rx="1.5" />
        <path d="m2.5 4.5 5.5 4.5 5.5-4.5" />
      </svg>
    );
  }
  if (name === "profile" || name === "members") {
    return (
      <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <circle cx="8" cy="5.5" r="2.6" />
        <path d="M3 13.5c.8-2.6 2.8-3.8 5-3.8s4.2 1.2 5 3.8" />
      </svg>
    );
  }
  if (name === "prompts") {
    return (
      <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M3 13l.7-3L11 2.7 13.3 5 6 12.3z" />
      </svg>
    );
  }
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M2.5 3.5h11v7h-6l-3 2.5v-2.5h-2z" />
    </svg>
  );
}
