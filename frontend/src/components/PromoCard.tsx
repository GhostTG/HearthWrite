import { Text } from "../primitives/Text";
import "./promo-card.css";
import "./room-cards.css";

export type PromoCardVariant =
  | "external"
  | "internal"
  | "story"
  | "arena"
  | "competition"
  | "feature";

export type PromoCardDTO = {
  id: string;
  title: string;
  url: string;
  cover?: string;
  excerpt?: string;
  variant?: PromoCardVariant;
  ctaLabel?: string;
  sponsorLabel?: string;
  /** Network unit id (AdSense / GPT / etc.) */
  adSlot?: string;
  networkUnit?: string;
  /** Pre-sanitized server HTML for the cover frame (optional). */
  adHtml?: string;
};

const VARIANT_LABEL: Record<PromoCardVariant, string> = {
  external: "Sponsored",
  internal: "Hearthwrite",
  story: "Promoted story",
  arena: "Weekly Prompts",
  competition: "Competition",
  feature: "Featured",
};

type PromoCardProps = {
  promo: PromoCardDTO;
  className?: string;
};

export function PromoCard({ promo, className = "" }: PromoCardProps) {
  const variant = promo.variant ?? "internal";
  const label = promo.sponsorLabel ?? VARIANT_LABEL[variant];
  const hasAdFrame = Boolean(promo.adHtml || promo.adSlot || promo.networkUnit);
  const hasCover = Boolean(promo.cover && !promo.adHtml);
  const isTextPromo = !hasCover && !hasAdFrame;

  const body = (
    <>
      <Text variant="title" as="span" className="hw-promo-card__title">
        {promo.title}
      </Text>
      {promo.excerpt ? (
        <Text variant="meta" as="span" className="hw-promo-card__excerpt">
          {promo.excerpt}
        </Text>
      ) : null}
      {promo.ctaLabel ? (
        <Text variant="label" as="span" className="hw-promo-card__cta">
          {promo.ctaLabel}
        </Text>
      ) : null}
    </>
  );

  const badge = <span className="hw-promo-card__badge">{label}</span>;

  return (
    <a
      className={`hw-promo-card hw-promo-card--${variant}${isTextPromo ? " hw-promo-card--text" : ""} ${className}`.trim()}
      href={promo.url}
      data-hw-promo-id={promo.id}
      data-hw-promo-variant={variant}
      data-hw-ad-slot={promo.adSlot || undefined}
      data-hw-network-unit={promo.networkUnit || undefined}
    >
      {!isTextPromo ? badge : null}
      <span
        className={`hw-promo-card__cover${hasAdFrame ? " hw-promo-card__cover--ad" : ""}${isTextPromo ? " hw-promo-card__cover--text" : ""}`}
        style={{ backgroundImage: hasCover ? `url(${promo.cover})` : undefined }}
        aria-hidden={isTextPromo || promo.adHtml ? undefined : true}
      >
        {promo.adHtml ? (
          <span
            className="hw-promo-card__ad-frame"
            // Server-owned creative HTML (option / filter). Keep themed chrome outside.
            dangerouslySetInnerHTML={{ __html: promo.adHtml }}
          />
        ) : null}
        {isTextPromo ? (
          <>
            {badge}
            <span className="hw-promo-card__body hw-promo-card__body--stage">{body}</span>
          </>
        ) : null}
      </span>
      {!isTextPromo ? <span className="hw-promo-card__body">{body}</span> : null}
    </a>
  );
}
