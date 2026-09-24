import { formatCommunityActivity } from "../lib/formatCommunityActivity";
import { Button } from "../primitives/Button";
import { Text } from "../primitives/Text";
import {
  communityColorTheme,
  communityCoverStyle,
} from "../lib/communityColorTheme";
import type { CommunityDTO } from "../types/social";
import "./community-card.css";

type CommunityCardProps = {
  community: CommunityDTO;
  /** Featured = occupancy rail card; compact = club row. */
  variant?: "featured" | "compact";
  onJoin?: (community: CommunityDTO) => void;
  onOpen?: (community: CommunityDTO) => void;
  joining?: boolean;
};

function formatMembers(n: number): string {
  if (n >= 1000) {
    const k = n / 1000;
    return `${k >= 10 ? Math.round(k) : k.toFixed(1).replace(/\.0$/, "")}K members`;
  }
  return n === 1 ? "1 member" : `${n.toLocaleString()} members`;
}

export function CommunityCard({
  community,
  variant = "compact",
  onJoin,
  onOpen,
  joining = false,
}: CommunityCardProps) {
  const membersLabel = formatMembers(community.member_count);
  const activeLabel = formatCommunityActivity(community.last_active_at);
  const featured = variant === "featured";
  const theme = communityColorTheme(community.id, community.slug);
  const hasCover = Boolean(community.cover?.trim());
  const hasIcon = Boolean(community.icon?.trim());

  const openCommunity = () => {
    if (onOpen) onOpen(community);
    else if (community.url) window.location.href = community.url;
  };

  const joinControl = community.joined ? (
    <Button
      variant={featured ? "primary" : "ghost"}
      size={featured ? "small" : "small"}
      onClick={openCommunity}
    >
      Open
    </Button>
  ) : onJoin ? (
    <Button
      variant="primary"
      size="small"
      disabled={joining}
      onClick={() => onJoin(community)}
      className={
        featured ? "hw-community-card__join hw-community-card__join--featured" : "hw-community-card__join"
      }
    >
      {joining ? "Joining…" : "Join"}
    </Button>
  ) : (
    <Button variant="ghost" size="small" onClick={openCommunity}>
      View
    </Button>
  );

  if (!featured) {
    return (
      <article
        className="hw-community-card hw-community-card--compact"
        data-hw-community-id={community.id}
      >
        <div className="hw-community-card__layout">
          <a
            className="hw-community-card__icon-link"
            href={community.url}
            aria-label={community.name}
            onClick={(e) => {
              if (!onOpen) return;
              e.preventDefault();
              onOpen(community);
            }}
          >
            {hasIcon ? (
              <img className="hw-community-card__icon" src={community.icon} alt="" />
            ) : (
              <span
                className="hw-community-card__icon hw-community-card__icon--fallback hw-community-vessel"
                style={{ background: theme.base, color: theme.ink }}
                aria-hidden="true"
              >
                {community.name.slice(0, 1).toUpperCase()}
              </span>
            )}
          </a>
          <div className="hw-community-card__body">
            <Text variant="title" as="h3" className="hw-community-card__title">
              <a
                href={community.url}
                onClick={(e) => {
                  if (!onOpen) return;
                  e.preventDefault();
                  onOpen(community);
                }}
              >
                {community.name}
              </a>
            </Text>
            <Text variant="meta" as="p" className="hw-community-card__meta">
              {membersLabel}
              {activeLabel ? ` · ${activeLabel}` : ""}
            </Text>
            {community.description ? (
              <Text variant="body" as="p" className="hw-community-card__desc">
                {community.description}
              </Text>
            ) : null}
          </div>
          <div className="hw-community-card__actions">{joinControl}</div>
        </div>
      </article>
    );
  }

  return (
    <article
      className="hw-community-card hw-community-card--featured"
      data-hw-community-id={community.id}
    >
      <a
        className="hw-community-card__media"
        href={community.url}
        onClick={(e) => {
          if (!onOpen) return;
          e.preventDefault();
          onOpen(community);
        }}
      >
        <div
          className={`hw-community-card__cover${hasCover ? "" : " hw-community-card__cover--swatch"}`}
          style={communityCoverStyle(theme, hasCover ? community.cover : undefined)}
          role="img"
          aria-label={community.name}
        />
      </a>
      <div className="hw-community-card__body">
        <Text variant="title" as="h3" className="hw-community-card__title">
          <a
            href={community.url}
            onClick={(e) => {
              if (!onOpen) return;
              e.preventDefault();
              onOpen(community);
            }}
          >
            {community.name}
          </a>
        </Text>
        <Text variant="meta" as="p" className="hw-community-card__meta">
          {membersLabel}
          {activeLabel ? ` · ${activeLabel}` : ""}
        </Text>
        {community.description ? (
          <Text variant="body" as="p" className="hw-community-card__desc">
            {community.description}
          </Text>
        ) : null}
        <div className="hw-community-card__actions">{joinControl}</div>
      </div>
    </article>
  );
}
