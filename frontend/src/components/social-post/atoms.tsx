import { Icon } from "../../primitives/Icon";
import type { SocialUserCard } from "../../types/social";
import type { VoteValue } from "./shared";

export function CosmeticBadge({ author }: { author?: SocialUserCard | null }) {
  if (author?.cosmetic_badge_url) {
    return (
      <span className="hw-cosmetic-badge" aria-hidden="true">
        <img className="hw-cosmetic-badge__img" src={author.cosmetic_badge_url} alt="" />
      </span>
    );
  }
  if (author?.cosmetic_badge_key) {
    return (
      <span
        className={`hw-cosmetic-badge hw-cosmetic-badge--glyph hw-cosmetic-badge--${author.cosmetic_badge_key}`}
        aria-hidden="true"
      />
    );
  }
  return null;
}

export function FlairAvatar({
  author,
  name,
  className,
}: {
  author?: SocialUserCard | null;
  name: string;
  className?: string;
}) {
  const pack = author?.cosmetic_pack ? ` hw-cosmetic-pack hw-cosmetic-pack--${author.cosmetic_pack}` : "";
  if (!author?.avatar) {
    return (
      <span
        className={`hw-flair-avatar ${className || ""} hw-social-post__avatar--fallback`}
        aria-hidden="true"
      >
        {name.slice(0, 1).toUpperCase()}
      </span>
    );
  }
  return (
    <span className={`hw-flair-avatar${pack} ${className || ""}`}>
      <img className="hw-profile__avatar" src={author.avatar} alt="" />
      {author.frame_url ? (
        <span className="hw-cosmetic-frame" aria-hidden="true">
          <img className="hw-cosmetic-frame__img" src={author.frame_url} alt="" />
        </span>
      ) : null}
    </span>
  );
}

export type VoteControlsProps = {
  score: number;
  myVote: -1 | 0 | 1;
  disabled?: boolean;
  onVote?: (vote: VoteValue) => void;
  size?: "sm" | "md";
  label: string;
};

export function VoteControls({ score, myVote, disabled, onVote, size = "md", label }: VoteControlsProps) {
  return (
    <div
      className={`hw-social-vote hw-social-vote--${size}`}
      role="group"
      aria-label={label}
    >
      <button
        type="button"
        className={`hw-social-vote__btn hw-social-vote__btn--up${myVote === 1 ? " is-active" : ""}`}
        disabled={!onVote || disabled}
        aria-pressed={myVote === 1}
        aria-label="Upvote"
        onClick={() => onVote?.(1)}
      >
        <Icon name="chevron-up" size="sm" />
      </button>
      <span className="hw-social-vote__score" aria-live="polite">
        {score}
      </span>
      <button
        type="button"
        className={`hw-social-vote__btn hw-social-vote__btn--down${myVote === -1 ? " is-active" : ""}`}
        disabled={!onVote || disabled}
        aria-pressed={myVote === -1}
        aria-label="Downvote"
        onClick={() => onVote?.(-1)}
      >
        <Icon name="chevron-down" size="sm" />
      </button>
    </div>
  );
}
