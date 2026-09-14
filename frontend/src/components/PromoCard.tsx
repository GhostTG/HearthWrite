import { Text } from "../primitives/Text";
import "./promo-card.css";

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
  internal: "From Hearthwrite",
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

  return (
    <a
      className={`hw-promo-card hw-promo-card--${variant} ${className}`.trim()}
      href={promo.url}
      data-hw-promo-id={promo.id}
      data-hw-promo-variant={variant}
      data-hw-ad-slot={promo.adSlot || undefined}
      data-hw-network-unit={promo.networkUnit || undefined}
      role="listitem"
    >
      <span className="hw-promo-card__badge">{label}</span>
      <span
        className={`hw-promo-card__cover${hasAdFrame ? " hw-promo-card__cover--ad" : ""}`}
        style={{ backgroundImage: !promo.adHtml && promo.cover ? `url(${promo.cover})` : undefined }}
        aria-hidden={promo.adHtml ? undefined : true}
      >
        {promo.adHtml ? (
          <span
            className="hw-promo-card__ad-frame"
            // Server-owned creative HTML (option / filter). Keep themed chrome outside.
            dangerouslySetInnerHTML={{ __html: promo.adHtml }}
          />
        ) : null}
      </span>
      <span className="hw-promo-card__body">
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
      </span>
    </a>
  );
}
