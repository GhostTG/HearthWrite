import type { ComponentProps } from "react";
import type { WpExploreBootstrap } from "../../../islands/explore/bootstrap";
import type { ExploreItem } from "../../../types/explore";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { RoomTitleCover } from "../../home/RoomTitleCover";
import { countLabel, decodeTitle, isRealCover, overlayBlurb } from "../../home/roomFormat";

type RoomFollowBoot = NonNullable<ComponentProps<typeof RoomFollowButton>["boot"]>;

function RoomCover({ item }: { item: ExploreItem }) {
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const url = card?.url || item.url;
  return (
    <a className="hw-exr__cover" href={url} tabIndex={-1} aria-hidden="true">
      {isRealCover(card?.cover) ? (
        <img src={card!.cover} alt="" loading="lazy" width={400} height={600} />
      ) : (
        <RoomTitleCover title={title} author={card?.author || ""} genre={card?.genre || ""} />
      )}
    </a>
  );
}

function coverTags(item: ExploreItem): string[] {
  const card = item.card;
  if (card?.tags && card.tags.length) return card.tags.slice(0, 3);
  if (card?.genres && card.genres.length) return card.genres.slice(0, 3);
  return card?.genre ? [card.genre] : [];
}

export type ExploreStoryCardProps = {
  item: ExploreItem;
  /** Trending ribbon number; 0 hides the ribbon. */
  rank?: number;
  /** Where Follow posts. Explore passes its boot; Home passes its own (or none). */
  boot?: WpExploreBootstrap | RoomFollowBoot;
  /** View more: opens ExploreRoomModal in the host. */
  onOpen: (opener: HTMLButtonElement) => void;
  /** Extra class on the item, for the host grid/shelf to size it. Hover stays the shared one. */
  className?: string;
};

/**
 * The live Explore story card (Room): cover, H1 overlay with status, blurb, View more and
 * Follow on hover/focus, then title, author and meta. Shared by Explore and Home shelves.
 * Styles: the host imports ../../home/room-buttons.css then ./explore-room.css (.hw-exr__item…);
 * the hover reveal needs a `.hw-exr` or `.hw-exr-cards` ancestor.
 */
export function ExploreStoryCard({ item, rank = 0, boot, onOpen, className = "" }: ExploreStoryCardProps) {
  const card = item.card;
  const title = decodeTitle(card?.title || item.title);
  const url = card?.url || item.url;
  const rating = item.rating_weighted > 0 ? item.rating_weighted : card?.rating ?? 0;
  const reads = item.readers || card?.readers || 0;
  const tags = coverTags(item);
  const blurb = card?.excerpt ? overlayBlurb(card.excerpt) : "";
  const status = item.status_label || "";

  return (
    <div className={`hw-exr__item${className ? ` ${className}` : ""}`} role="listitem">
      <div className="hw-exr__book">
        <div className="hw-exr__body">
          <RoomCover item={item} />
          <span className="hw-exr__dim" aria-hidden="true" />
          {rank > 0 ? (
            <span className={`hw-exr__rk${rank <= 3 ? " is-top" : ""}`} aria-hidden="true">
              <i data-wide={rank >= 10 ? "" : undefined}>{rank}</i>
            </span>
          ) : null}
          <div className="hw-exr__overlay">
            <p className="hw-exr__ost">{status || tags[0] || ""}</p>
            {rating > 0 || reads > 0 ? (
              <p className="hw-exr__ometa">
                {rating > 0 ? (
                  <>
                    <em>★</em> <b>{rating.toFixed(1)}</b>
                  </>
                ) : null}
                {rating > 0 && reads > 0 ? " · " : null}
                {reads > 0 ? countLabel(reads, "read") : null}
              </p>
            ) : null}
            {blurb ? <p className="hw-exr__ox">{blurb}</p> : <span className="hw-exr__ox" />}
            <div className="hw-exr__acts">
              <button type="button" className="hw-room-read hw-exr__more" onClick={(event) => onOpen(event.currentTarget)}>
                View more
                <span className="hw-room-sr">{` about ${title}`}</span>
              </button>
              {item.id > 0 ? (
                <RoomFollowButton storyId={item.id} title={title} boot={boot} className="hw-exr__follow" variant="icon" />
              ) : null}
            </div>
          </div>
        </div>
      </div>
      <h3 className="hw-exr__nm">
        <a href={url}>{title}</a>
      </h3>
      {card?.author ? <p className="hw-exr__au">{card.author}</p> : null}
    </div>
  );
}
