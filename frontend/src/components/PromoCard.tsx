import { useCallback, useRef, useState } from "react";
import { Text } from "../primitives/Text";
import { AdSenseUnit, DEFAULT_ADSENSE_CLIENT } from "./AdSenseUnit";
import {
  fireAdClickBeacon,
  useAdViewabilityBeacon,
  type AdBeaconOptions,
} from "../lib/adViewabilityBeacon";
import "./promo-card.css";

export type { AdBeaconOptions };
// eslint-disable-next-line react-refresh/only-export-components
export { fireAdClickBeacon, useAdViewabilityBeacon };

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
  hook?: string;
  variant?: PromoCardVariant;
  ctaLabel?: string;
  cta_label?: string;
  sponsorLabel?: string;
  sponsor_label?: string;
  campaignId?: number;
  campaign_id?: number;
  storyId?: number;
  story_id?: number;
  impToken?: string;
  imp_token?: string;
  clickToken?: string;
  click_token?: string;
  clickUrl?: string;
  click_url?: string;
  surface?: string;
  /** AdSense publisher client id (ca-pub-...) */
  adClient?: string;
  ad_client?: string;
  /** Network unit id (AdSense / GPT / etc.) */
  adSlot?: string;
  ad_slot?: string;
  /** AdSense format (default "auto") */
  adFormat?: string;
  ad_format?: string;
  networkUnit?: string;
  network_unit?: string;
  /** Pre-sanitized server HTML for the cover frame (optional). */
  adHtml?: string;
  ad_html?: string;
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
  surface?: string;
  restUrl?: string;
  className?: string;
  onAdFilled?: () => void;
};

export function PromoCard({
  promo,
  surface,
  restUrl,
  className = "",
  onAdFilled,
}: PromoCardProps) {
  const [adUnfilled, setAdUnfilled] = useState(false);
  const clickSentRef = useRef(false);
  const handleUnfilled = useCallback(() => setAdUnfilled(true), []);

  const variant = promo.variant ?? "internal";
  const label = promo.sponsorLabel ?? promo.sponsor_label ?? VARIANT_LABEL[variant];
  const ctaLabel = promo.ctaLabel ?? promo.cta_label;
  const campaignId = promo.campaignId ?? promo.campaign_id;
  const storyId = promo.storyId ?? promo.story_id;
  const impToken = promo.impToken ?? promo.imp_token;
  const clickToken = promo.clickToken ?? promo.click_token;
  const effectiveSurface = surface ?? promo.surface;
  const adClient = promo.adClient ?? promo.ad_client ?? DEFAULT_ADSENSE_CLIENT;
  const adSlot = promo.adSlot ?? promo.ad_slot ?? "";
  const adFormat = promo.adFormat ?? promo.ad_format ?? "auto";
  const networkUnit = promo.networkUnit ?? promo.network_unit ?? "";
  const adHtml = promo.adHtml ?? promo.ad_html;
  const hook = promo.hook?.trim() || "";
  const blurb = hook || promo.excerpt || "";

  const viewabilityRef = useAdViewabilityBeacon(impToken, {
    surface: effectiveSurface,
    restUrl,
  });

  const handleClick = useCallback(() => {
    if (!clickToken || clickSentRef.current) return;
    clickSentRef.current = true;
    fireAdClickBeacon(clickToken, { surface: effectiveSurface, restUrl });
  }, [clickToken, effectiveSurface, restUrl]);

  const isAdSenseUnit = Boolean(variant === "external" && adSlot && !adHtml);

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
        data-hw-ad-surface={effectiveSurface || undefined}
      >
        <span className="hw-promo-card__badge">{label}</span>
        <div className="hw-promo-card__cover hw-promo-card__cover--ad hw-promo-card__cover--adsense">
          <div className="hw-promo-card__ad-frame">
            <AdSenseUnit
              adClient={adClient}
              adSlot={adSlot}
              adFormat={adFormat}
              surface={networkUnit || effectiveSurface || "browse_native"}
              onFilled={onAdFilled}
              onUnfilled={handleUnfilled}
            />
          </div>
        </div>
      </aside>
    );
  }

  const hasAdFrame = Boolean(adHtml || adSlot || networkUnit);
  const hasCover = Boolean(promo.cover && !adHtml);
  const isTextPromo = !hasCover && !hasAdFrame;

  const body = (
    <>
      <Text variant="title" as="span" className="hw-promo-card__title">
        {promo.title}
      </Text>
      {!isTextPromo && blurb ? (
        <Text
          variant="meta"
          as="span"
          className={["hw-promo-card__excerpt", hook ? "hw-promo-card__hook" : ""].filter(Boolean).join(" ")}
        >
          {blurb}
        </Text>
      ) : null}
      {ctaLabel ? (
        <Text variant="label" as="span" className="hw-promo-card__cta">
          {ctaLabel}
        </Text>
      ) : null}
    </>
  );

  const badge = <span className="hw-promo-card__badge">{label}</span>;

  return (
    <a
      ref={viewabilityRef}
      className={["hw-promo-card", "hw-promo-card--" + variant, isTextPromo ? "hw-promo-card--text" : "", className].filter(Boolean).join(" ")}
      href={promo.url}
      onClick={handleClick}
      onAuxClick={handleClick}
      data-hw-promo-id={promo.id}
      data-hw-promo-variant={variant}
      data-hw-campaign-id={campaignId || undefined}
      data-hw-story-id={storyId || undefined}
      data-hw-ad-surface={effectiveSurface || undefined}
      data-hw-ad-slot={adSlot || undefined}
      data-hw-network-unit={networkUnit || undefined}
    >
      {!isTextPromo ? badge : null}
      <span
        className={["hw-promo-card__cover", hasAdFrame ? "hw-promo-card__cover--ad" : "", isTextPromo ? "hw-promo-card__cover--text" : ""].filter(Boolean).join(" ")}
        style={{ backgroundImage: hasCover ? "url(" + promo.cover + ")" : undefined }}
        aria-hidden={isTextPromo || adHtml ? undefined : true}
      >
        {adHtml ? (
          <span
            className="hw-promo-card__ad-frame"
            // Server-owned creative HTML (option / filter). Keep themed chrome outside.
            dangerouslySetInnerHTML={{ __html: adHtml }}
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
