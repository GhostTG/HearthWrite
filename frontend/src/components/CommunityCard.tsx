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
  /** Featured = cover hero card; compact = icon row for secondary lists. */
  variant?: "featured" | "compact";
  onJoin?: (community: CommunityDTO) => void;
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
  joining = false,
}: CommunityCardProps) {
  const membersLabel = formatMembers(community.member_count);
  const featured = variant === "featured";
  const theme = communityColorTheme(community.id, community.slug);
  const hasCover = Boolean(community.cover?.trim());
  const hasIcon = Boolean(community.icon?.trim());

  const joinControl = community.joined ? (
    <Button variant="ghost" size={featured ? "lg" : "small"} href={community.url}>
      Open
    </Button>
  ) : onJoin ? (
    <Button
      variant={featured ? "primary" : "ghost"}
      size={featured ? "lg" : "small"}
      disabled={joining}
      onClick={() => onJoin(community)}
      className={
        featured ? "hw-community-card__join hw-community-card__join--featured" : "hw-community-card__join"
      }
    >
      {joining ? "Joining…" : "Join"}
    </Button>
  ) : (
    <Button variant="ghost" size={featured ? "lg" : "small"} href={community.url}>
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
          <a className="hw-community-card__icon-link" href={community.url} aria-label={community.name}>
            {hasIcon ? (
              <img className="hw-community-card__icon" src={community.icon} alt="" />
            ) : (
              <span
                className="hw-community-card__icon hw-community-card__icon--fallback"
                style={{ background: theme.base, color: theme.ink }}
                aria-hidden="true"
              >
                {community.name.slice(0, 1).toUpperCase()}
              </span>
            )}
          </a>
          <div className="hw-community-card__body">
            <Text variant="title" as="h3" className="hw-community-card__title">
              <a href={community.url}>{community.name}</a>
            </Text>
            <Text variant="meta" as="p" className="hw-community-card__meta">
              {membersLabel}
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
      <a className="hw-community-card__media" href={community.url}>
        <div
          className={`hw-community-card__cover${hasCover ? "" : " hw-community-card__cover--swatch"}`}
          style={communityCoverStyle(theme, hasCover ? community.cover : undefined)}
          role="img"
          aria-label={community.name}
        />
      </a>
      <div className="hw-community-card__body">
        <Text variant="title" as="h3" className="hw-community-card__title">
          <a href={community.url}>{community.name}</a>
        </Text>
        <Text variant="meta" as="p" className="hw-community-card__meta">
          {membersLabel}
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
