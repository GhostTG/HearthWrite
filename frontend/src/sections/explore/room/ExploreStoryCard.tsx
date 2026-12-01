import type { ComponentProps } from "react";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import type { ExploreItem } from "../../../types/explore";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { RoomTitleCover } from "../../home/RoomTitleCover";
import { decodeTitle, isRealCover } from "../../home/roomFormat";
import { openStoryPreview, useStoryModal } from "../../../shared/story-modal";

type RoomFollowBoot = NonNullable<ComponentProps<typeof RoomFollowButton>["boot"]>;

function RoomCover({
  item,
  onOpen,
}: {
  item: ExploreItem;
  onOpen: (el: HTMLElement) => void;
}) {
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const url = card?.url || item.url;
  return (
    <a
      className="hw-exr__cover"
      href={url}
      tabIndex={-1}
      aria-hidden="true"
      onClick={(e) => {
        e.preventDefault();
        onOpen(e.currentTarget);
      }}
    >
      {isRealCover(card?.cover) ? (
        <img src={card!.cover} alt="" loading="lazy" width={400} height={600} />
      ) : (
        <RoomTitleCover title={title} author={card?.author || ""} genre={card?.genre || ""} />
      )}
    </a>
  );
}

export type ExploreStoryCardProps = {
  item: ExploreItem;
  /** Trending ribbon number; 0 hides the ribbon. */
  rank?: number;
  /** Where Follow posts. Explore passes its boot; Home passes its own (or none). */
  boot?: WpExploreBootstrap | RoomFollowBoot;
  /** Extra class on the item, for the host grid/shelf to size it. Hover stays the shared one. */
  className?: string;
};

/**
 * Explore/Room story card: cover + lift hover, title/author meta.
 * Click opens the shared M1c story preview (hover-reveal overlay removed).
 */
export function ExploreStoryCard({ item, rank = 0, boot, className = "" }: ExploreStoryCardProps) {
  void boot;
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const url = card?.url || item.url;
  const modal = useStoryModal();

  const openFrom = (el: HTMLElement) => {
    if (card && openStoryPreview(modal, card, el)) return;
    if (url) window.location.href = url;
  };

  return (
    <div className={`hw-exr__item${className ? ` ${className}` : ""}`} role="listitem">
      <div className="hw-exr__book">
        <div className="hw-exr__body">
          <RoomCover item={item} onOpen={openFrom} />
          <span className="hw-exr__dim" aria-hidden="true" />
          {rank > 0 ? (
            <span className={`hw-exr__rk${rank <= 3 ? " is-top" : ""}`} aria-hidden="true">
              <i data-wide={rank >= 10 ? "" : undefined}>{rank}</i>
            </span>
          ) : null}
        </div>
      </div>
      <h3 className="hw-exr__nm">
        <a
          href={url}
          onClick={(e) => {
            e.preventDefault();
            openFrom(e.currentTarget);
          }}
        >
          {title}
        </a>
      </h3>
      {card?.author ? <p className="hw-exr__au">{card.author}</p> : null}
    </div>
  );
}
