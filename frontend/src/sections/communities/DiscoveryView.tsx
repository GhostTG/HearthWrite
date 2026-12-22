import { useEffect, useMemo, useState } from "react";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { communityShortDate, parseCommunityTime } from "../../lib/formatCommunityActivity";
import type { CommunitiesDiscoveryPayload, CommunityDTO, PopularTopic } from "../../types/social";
import "./communities-browse.css";

type CatalogBookSample = {
  id: number;
  title: string;
  url: string;
  cover: string;
  genre: string;
  chapters: number;
};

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

function genreName(name: string): string {
  const stripped = name.replace(/^#+/, "").trim();
  return stripped || name;
}

function shortStamp(iso?: string): string {
  const parsed = parseCommunityTime(iso);
  if (!parsed) return "";
  const mins = Math.max(0, parsed.mins);
  if (mins < 1) return "now";
  if (mins < 60) return `${mins}m`;
  const hours = Math.round(mins / 60);
  if (hours < 48) return `${hours}h`;
  const days = Math.round(hours / 24);
  if (days < 14) return `${days}d`;
  return communityShortDate(parsed.date);
}

function isCoverArt(url: string) {
  return url !== "" && !/\/hw-icons\/|\.svg(?:$|\?)/i.test(url);
}

function Medallion({ community, large = false }: { community: CommunityDTO; large?: boolean }) {
  const mark = initials(community.name);
  const src = isCoverArt(community.cover) ? community.cover : community.icon;
  const book = isCoverArt(src);
  return (
    <span className={`${large ? "h-cmed lg" : "h-cmed"}${book ? " is-cover" : ""}`}>
      {src ? <img src={src} alt="" /> : mark}
    </span>
  );
}

function pickBookPair(
  community: CommunityDTO,
  idx: number,
  books: CatalogBookSample[],
): [string, string] | null {
  const withCovers = books.filter((b) => b.cover);
  if (!withCovers.length) return null;
  const hay = `${community.name} ${community.description || ""}`.toLowerCase();
  const matched = withCovers.filter((b) => b.genre && hay.includes(b.genre.toLowerCase()));
  const pool = matched.length >= 2 ? matched : [...matched, ...withCovers];
  const first = pool[idx % pool.length]?.cover || withCovers[0].cover;
  const second = pool[(idx + 1) % pool.length]?.cover || withCovers[Math.min(1, withCovers.length - 1)].cover;
  if (isCoverArt(community.cover)) {
    return [second, community.cover];
  }
  return [first, second];
}

function BookFanEmblem({
  community,
  idx,
  books,
}: {
  community: CommunityDTO;
  idx: number;
  books: CatalogBookSample[];
}) {
  const pair = pickBookPair(community, idx, books);
  if (pair) {
    return (
      <span className="h-book-fan" aria-hidden="true">
        <img src={pair[0]} alt="" loading="lazy" />
        <img src={pair[1]} alt="" loading="lazy" />
      </span>
    );
  }
  return <Medallion community={community} large />;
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
      className={joined ? "cbtn sm h-join-quiet" : "cbtn sm"}
      disabled={busy}
      aria-label={
        busy && !joined ? `Joining ${community.name}` : `${joined ? "Open" : "Join"} ${community.name}`
      }
      onClick={() => {
        if (joined) onOpen(community);
        else onJoin(community);
      }}
    >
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
  const [catalogBooks, setCatalogBooks] = useState<CatalogBookSample[]>([]);

  useEffect(() => {
    let cancelled = false;
    const base = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
    void fetch(`${base}hw/v1/explore/stories?per_page=12`, { credentials: "same-origin" })
      .then((res) => (res.ok ? res.json() : null))
      .then(
        (
          data: {
            items?: Array<{
              id?: number;
              title?: string;
              url?: string;
              chapter_count?: number;
              card?: { cover?: string; genre?: string; chapters?: number; url?: string };
            }>;
          } | null,
        ) => {
          if (cancelled || !data?.items) return;
          const mapped = data.items
            .filter((it) => Number(it.id) > 0 && it.title)
            .map((it) => ({
              id: Number(it.id),
              title: String(it.title || ""),
              url: String(it.card?.url || it.url || "#"),
              cover: String(it.card?.cover || ""),
              genre: String(it.card?.genre || ""),
              chapters: Math.max(0, Number(it.chapter_count || it.card?.chapters || 0)),
            }));
          setCatalogBooks(mapped);
        },
      )
      .catch(() => {
        /* fallback gracefully to community emblems */
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restUrl]);

  const discussStories = useMemo(() => catalogBooks.filter((b) => b.cover).slice(0, 3), [catalogBooks]);
  const arenaHref = `${String(boot.homeUrl || "/").replace(/\/?$/, "/")}writing-arena/`;
  const unread = discovery.messages_unread ?? 0;
  const title = discovery.hero?.title || "Communities";

  return (
    <div className="hw-co hw-co--unified" data-hw-section="communities.discovery">
      <div className="h-cols h-cols--hall h-cols--unified">
        <SocialSideNav
          boot={boot}
          active="communities"
          myCommunities={discovery.my_communities || []}
          messagesUnread={unread}
          onOpenCommunity={onOpen}
        />

        <div className="h-mid">
          <div className="h-hall-top">
            <h1 className="h-hall-title">{title}</h1>
            <div className="h-hall-top-r">
              <label className="md-search h-tsearch">
                <i className="ico ico-search" aria-hidden="true" />
                <input
                  type="search"
                  placeholder="Search communities…"
                  aria-label="Search communities"
                  value={search}
                  onChange={(e) => onSearch(e.target.value)}
                />
              </label>
              {canCreate ? (
                <button type="button" className="cbtn pri sm" onClick={onOpenCreate}>
                  <i className="ico ico-plus" aria-hidden="true" />
                  Create
                </button>
              ) : null}
            </div>
          </div>

          {discovery.pending_invites.length > 0 ? (
            <section className="lib-slab h-invs-bar" aria-label="Invites">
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

          <section className="h-hall-main" aria-label={hubTab === "mine" ? "Your communities" : "All communities"}>
            <div className="h-dirh h-dirh--v3">
              <div className="h-cat-bar" role="tablist" aria-label="Community categories">
                <button
                  type="button"
                  className={hubTab === "discover" && category === "all" ? "h-cat on" : "h-cat"}
                  onClick={() => {
                    onHubTab("discover");
                    onCategory("all");
                  }}
                >
                  All
                </button>
                {mineCount > 0 ? (
                  <button
                    type="button"
                    className={hubTab === "mine" ? "h-cat on" : "h-cat"}
                    onClick={() => onHubTab("mine")}
                  >
                    Mine ({mineCount})
                  </button>
                ) : null}
                {discovery.categories
                  .filter((cat) => cat.key !== "all")
                  .slice(0, 5)
                  .map((cat) => (
                    <button
                      key={cat.key}
                      type="button"
                      className={hubTab === "discover" && category === cat.key ? "h-cat on" : "h-cat"}
                      onClick={() => {
                        onHubTab("discover");
                        onCategory(cat.key);
                      }}
                    >
                      {cat.label}
                    </button>
                  ))}
              </div>
              <div className="md-tools">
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
              <p className="hw-co__empty">{emptyCopy}</p>
            ) : (
              <div className="h-rooms-v3">
                {communities.map((community, idx) => {
                  const chip = categoryLabelFor(community);
                  const blurb = community.description.trim();
                  const memberText =
                    community.member_count > 1
                      ? `${compactCount(community.member_count)} members`
                      : chip || "Open to all writers";
                  const subtitle = chip || "Writer salon";
                  return (
                    <article key={community.id} className="h-room-v3">
                      <div className="h-room-v3__top">
                        <a
                          href={community.url}
                          className="h-room-v3__emblem"
                          onClick={(e) => {
                            e.preventDefault();
                            onOpen(community);
                          }}
                        >
                          <BookFanEmblem community={community} idx={idx} books={catalogBooks} />
                        </a>
                        <div className="h-room-v3__id">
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
                          <span className="h-room-v3__sub">{subtitle}</span>
                        </div>
                      </div>
                      {blurb ? <p className="h-room-v3__desc">{blurb}</p> : null}
                      <div className="h-room-v3__foot">
                        <span className="h-room-v3__meta">{memberText}</span>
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
            )}
            <div className="m2c-pager">
              <span className="m2c-shown">
                Showing <b>{communities.length}</b> of <b>{shownOf}</b>
              </span>
            </div>
          </section>
        </div>

        <aside className="m2-rail h-right-v3" aria-label="Community highlights">
          <section className="lib-slab h-prompt-v3">
            <span className="h-prompt-v3__label">Weekly Prompt</span>
            <h2 className="h-prompt-v3__title">Join this week’s writing prompt</h2>
            <p className="h-prompt-v3__desc">
              Write a standalone piece or tie it into your active serial. Featured entries appear on the homepage shelf.
            </p>
            <a className="cbtn pri sm h-prompt-v3__cta" href={arenaHref}>
              Open Weekly Prompts
            </a>
          </section>

          {discussStories.length > 0 ? (
            <section className="lib-slab h-discuss-v3" aria-label="Stories to discuss">
              <header className="csh">
                <h2 className="cst">Stories to Discuss</h2>
              </header>
              <div className="h-discuss-v3__list">
                {discussStories.map((story) => (
                  <a key={story.id} className="h-discuss-v3__item" href={story.url}>
                    <img src={story.cover} alt="" className="h-discuss-v3__cov" loading="lazy" />
                    <div className="h-discuss-v3__meta">
                      <b>{story.title}</b>
                      <span>
                        {[story.genre, story.chapters > 0 ? `${story.chapters} ch` : ""]
                          .filter(Boolean)
                          .join(" · ")}
                      </span>
                    </div>
                  </a>
                ))}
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
      </div>
    </div>
  );
}

function Caret() {
  return <i className="ico ico-caret" aria-hidden="true" />;
}
