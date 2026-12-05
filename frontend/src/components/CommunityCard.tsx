import { formatCommunityActivity } from "../lib/formatCommunityActivity";
import { Button } from "../primitives/Button";
import { Text } from "../primitives/Text";
import type { CommunityDTO } from "../types/social";
import "./community-card.css";

type CommunityCardProps = {
  community: CommunityDTO;
  categoryLabel?: string;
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
  categoryLabel = "",
  onJoin,
  onOpen,
  joining = false,
}: CommunityCardProps) {
  const activeLabel = formatCommunityActivity(community.last_active_at);
  const openCommunity = () => {
    if (onOpen) onOpen(community);
    else if (community.url) window.location.href = community.url;
  };
  const joinControl = community.joined ? (
    <Button variant="ghost" size="small" onClick={openCommunity}>
      Open
    </Button>
  ) : onJoin ? (
    <Button
      variant="primary"
      size="small"
      disabled={joining}
      onClick={() => onJoin(community)}
      className="hw-community-card__join"
    >
      {joining ? "Joining…" : "Join"}
    </Button>
  ) : (
    <Button variant="ghost" size="small" onClick={openCommunity}>
      View
    </Button>
  );

  return (
    <article
      className="hw-community-card hw-community-card--compact"
      data-hw-community-id={community.id}
    >
      <a
        className="hw-community-card__icon-link"
        href={community.url}
        aria-label={community.name}
        onClick={(event) => {
          if (!onOpen) return;
          event.preventDefault();
          onOpen(community);
        }}
      >
        {community.icon ? (
          <img className="hw-community-card__icon" src={community.icon} alt="" />
        ) : (
          <span className="hw-community-card__icon hw-community-card__icon--fallback" aria-hidden="true">
            {community.name.slice(0, 1).toUpperCase()}
          </span>
        )}
      </a>
      <div className="hw-community-card__body">
        {categoryLabel ? (
          <Text variant="label" as="p" className="hw-community-card__category">
            {categoryLabel}
          </Text>
        ) : null}
        <Text variant="title" as="h3" className="hw-community-card__title">
          <a
            href={community.url}
            onClick={(event) => {
              if (!onOpen) return;
              event.preventDefault();
              onOpen(community);
            }}
          >
            {community.name}
          </a>
        </Text>
        {community.description ? (
          <Text variant="body" as="p" className="hw-community-card__desc">
            {community.description}
          </Text>
        ) : null}
        <Text variant="meta" as="p" className="hw-community-card__meta">
          {formatMembers(community.member_count)}
          {activeLabel ? ` · ${activeLabel}` : ""}
        </Text>
      </div>
      <div className="hw-community-card__actions">{joinControl}</div>
    </article>
  );
}
