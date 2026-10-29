import { Icon } from "../primitives/Icon";
import { Text } from "../primitives/Text";
import type { ContinueDTO } from "../types/home";
import { roomUiEnabled } from "../lib/roomUi";
import { chapterDisplayName } from "../sections/home/roomFormat";
import { Vessel } from "../visual";
import "./continue-card.css";
import "./room-cards.css";

type ContinueCardProps = {
  item: ContinueDTO;
  lastReadLabel?: string;
};

export function ContinueCard({ item, lastReadLabel = "" }: ContinueCardProps) {
  const pct = Math.max(0, Math.min(100, item.progress));
  const chapter = chapterDisplayName(item.last_chapter, null, { ifNumericOnly: "arabic" }) || "Continue";
  const className = `hw-continue-card${item.is_dummy ? " hw-continue-card--dummy" : ""}`;
  const body = (
    <>
      <span className="hw-continue-card__cover-wrap">
        <span
          className="hw-continue-card__cover"
          style={{ backgroundImage: item.cover ? `url(${item.cover})` : undefined }}
          role="img"
          aria-hidden="true"
        />
        {lastReadLabel ? (
          <span className="hw-continue-card__when">
            <Icon name="clock" className="hw-continue-card__when-icon" />
            {lastReadLabel}
          </span>
        ) : null}
      </span>
      <Text variant="title" as="h3" className="hw-continue-card__title">
        {item.title}
      </Text>
      <Text variant="meta" as="p" className="hw-continue-card__progress-line">
        {chapter} Â· {pct}%
      </Text>
      <span className="hw-continue-card__bar" aria-hidden="true">
        <span style={{ width: `${pct}%` }} />
      </span>
      <span className="hw-continue-card__cta">Continue</span>
    </>
  );

  if (item.is_dummy) {
    if (roomUiEnabled()) {
      return (
        <div className="hw-card-vessel-slot" role="img" aria-label="Open slot">
          <Vessel variant="portrait" motif="diamond" decorative />
        </div>
      );
    }
    return (
      <div className={className} aria-hidden="true">
        {body}
      </div>
    );
  }

  return (
    <a className={className} href={item.url}>
      {body}
    </a>
  );
}
