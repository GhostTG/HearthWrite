import { useCallback, useState } from "react";
import { Text } from "../primitives/Text";
import { AdSenseUnit, DEFAULT_ADSENSE_CLIENT } from "./AdSenseUnit";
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
  /** AdSense publisher client id (ca-pub-...) */
  adClient?: string;
  /** Network unit id (AdSense / GPT / etc.) */
  adSlot?: string;
  /** AdSense format (default "auto") */
  adFormat?: string;
  networkUnit?: string;
  /** Pre-sanitized server HTML for the cover frame (optional). */
  adHtml?: string;
};

type RawPromoExtras = PromoCardDTO & {
  ad_client?: string;
  ad_slot?: string;
  ad_format?: string;
  network_unit?: string;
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
  const [adUnfilled, setAdUnfilled] = useState(false);
  const handleUnfilled = useCallback(() => setAdUnfilled(true), []);

  const raw = promo as RawPromoExtras;
  const variant = promo.variant ?? "internal";
  const label = promo.sponsorLabel ?? VARIANT_LABEL[variant];
  const adClient = promo.adClient ?? raw.ad_client ?? DEFAULT_ADSENSE_CLIENT;
  const adSlot = promo.adSlot ?? raw.ad_slot ?? "";
  const adFormat = promo.adFormat ?? raw.ad_format ?? "auto";
  const networkUnit = promo.networkUnit ?? raw.network_unit ?? "";

  const isAdSenseUnit = Boolean(variant === "external" && adSlot && !promo.adHtml);

  if (isAdSenseUnit) {
    if (adUnfilled) {
      return null;
    }
    return (
      <aside
        className={["hw-promo-card", "hw-promo-card--" + variant, "hw-promo-card--adsense", className].filter(Boolean).join(" ")}
        aria-label={label}
        data-hw-promo-id={promo.id}
        data-hw-promo-variant={variant}
        data-hw-ad-slot={adSlot}
        data-hw-network-unit={networkUnit || undefined}
      >
        <span className="hw-promo-card__badge">{label}</span>
        <div className="hw-promo-card__cover hw-promo-card__cover--ad hw-promo-card__cover--adsense">
          <div className="hw-promo-card__ad-frame">
            <AdSenseUnit
              adClient={adClient}
              adSlot={adSlot}
              adFormat={adFormat}
              surface={networkUnit || "browse_native"}
              onUnfilled={handleUnfilled}
            />
          </div>
        </div>
      </aside>
    );
  }

  const hasAdFrame = Boolean(promo.adHtml || adSlot || networkUnit);
  const hasCover = Boolean(promo.cover && !promo.adHtml);
  const isTextPromo = !hasCover && !hasAdFrame;

  const body = (
    <>
      <Text variant="title" as="span" className="hw-promo-card__title">
        {promo.title}
      </Text>
      {!isTextPromo && promo.excerpt ? (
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
      className={["hw-promo-card", "hw-promo-card--" + variant, isTextPromo ? "hw-promo-card--text" : "", className].filter(Boolean).join(" ")}
      href={promo.url}
      data-hw-promo-id={promo.id}
      data-hw-promo-variant={variant}
      data-hw-ad-slot={adSlot || undefined}
      data-hw-network-unit={networkUnit || undefined}
    >
      {!isTextPromo ? badge : null}
      <span
        className={["hw-promo-card__cover", hasAdFrame ? "hw-promo-card__cover--ad" : "", isTextPromo ? "hw-promo-card__cover--text" : ""].filter(Boolean).join(" ")}
        style={{ backgroundImage: hasCover ? "url(" + promo.cover + ")" : undefined }}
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
          <span className="hw-promo-card__body hw-promo-card__body--stage">{body}</span>
        ) : null}
      </span>
      {!isTextPromo ? <span className="hw-promo-card__body">{body}</span> : null}
    </a>
  );
}
