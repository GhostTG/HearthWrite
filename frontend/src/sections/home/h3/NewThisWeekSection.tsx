import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { AdSenseUnit, DEFAULT_ADSENSE_CLIENT } from "../../../components/AdSenseUnit";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import { insertPromoSlots, type PromoInsertRules } from "../../../lib/insertPromoSlots";
import type { CardDTO } from "../../../types/card";
import { decode } from "./h3data";
import { CIN_SHELF_VARS, COVER_W, exploreUrl } from "./homeH3Urls";
import { Plank } from "../../../shared/h3/icons";
import { Book, Cap, Lnk, ShelfRail } from "../../../shared/h3/shelf";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "./HomeShelfSceneOverlay";

type HomePromoItem = PromoCardDTO & {
  cta_label?: string;
  sponsor_label?: string;
  ad_client?: string;
  ad_slot?: string;
  ad_format?: string;
  network_unit?: string;
};

function HomeNativeAdSlot({ promo }: { promo: HomePromoItem }) {
  const [unfilled, setUnfilled] = useState(false);
  const handleUnfilled = useCallback(() => setUnfilled(true), []);

  const sponsor = decode(promo.sponsorLabel || promo.sponsor_label || "Sponsored");
  const adClient = promo.adClient || promo.ad_client || DEFAULT_ADSENSE_CLIENT;
  const adSlot = promo.adSlot || promo.ad_slot || "";
  const adFormat = promo.adFormat || promo.ad_format || "auto";
  const networkUnit = promo.networkUnit || promo.network_unit || "home_native";

  if (adSlot) {
    if (unfilled) {
      return null;
    }
    return (
      <div className="bk-col bk-col--adsense" data-hw-ad-slot={adSlot} data-hw-network-unit={networkUnit}>
        <div className="bk cin-ad cin-ad--adsense">
          <div className="adcv adcv--adsense" aria-label={sponsor}>
            <span className="adtag">Ad</span>
            <div className="ad-unit-wrap">
              <AdSenseUnit
                adClient={adClient}
                adSlot={adSlot}
                adFormat={adFormat}
                surface={networkUnit}
                onUnfilled={handleUnfilled}
              />
            </div>
          </div>
        </div>
        <div className="cap ad-cap">
          <div className="r sp">{sponsor}</div>
        </div>
      </div>
    );
  }

  const title = decode(promo.title || "") || sponsor;
  const excerpt = decode(promo.excerpt || "");
  const cta = decode(promo.ctaLabel || promo.cta_label || "");
  const url = promo.url || exploreUrl();
  return (
    <div className="bk-col">
      <div className="bk cin-ad">
        <a className="adcv" href={url} aria-label={title}>
          <span className="adtag">Ad</span>
          {promo.cover ? (
            <img className="adart" src={promo.cover} alt="" loading="lazy" decoding="async" />
          ) : (
            <svg className="adart" viewBox="0 0 120 120" aria-hidden="true">
              <rect x="30" y="18" width="60" height="84" rx="4" fill="none" stroke="currentColor" strokeWidth="3" />
              <path d="M42 40h36M42 52h36M42 64h24" stroke="currentColor" strokeWidth="3" />
              <rect x="24" y="24" width="8" height="72" fill="currentColor" opacity="0.35" />
            </svg>
          )}
          <span className="adtx">
            <b>{title}</b>
            {excerpt ? <span>{excerpt}</span> : null}
          </span>
          {cta ? <span className="adbtn">{cta}</span> : null}
        </a>
      </div>
      <div className="cap ad-cap">
        <div className="t"><a href={url} title={title}>{title}</a></div>
        <div className="r sp">{sponsor}</div>
      </div>
    </div>
  );
}

export function NewThisWeek({
  items,
  promos,
  promoRules,
  restUrl,
  first,
}: {
  items: CardDTO[];
  promos: PromoCardDTO[];
  promoRules?: PromoInsertRules;
  restUrl?: string;
  first: boolean;
}) {
  const secRef = useRef<HTMLElement | null>(null);
  const sentFreshInk = useRef(false);

  const mixed = useMemo(
    () =>
      insertPromoSlots(items, promos, {
        every: promoRules?.every ?? 5,
        offset: promoRules?.offset ?? 4,
        max: promoRules?.max ?? 2,
        section: promoRules?.section ?? "home_new",
      }),
    [items, promos, promoRules],
  );

  // Record viewport impressions for Fresh Ink stories in New this week (instead of cron-tick burn).
  useEffect(() => {
    const el = secRef.current;
    if (!el || sentFreshInk.current || items.length < 4) return;
    if (typeof IntersectionObserver !== "function") return;
    const ids = items.slice(0, 6).map((s) => s.id).filter((id) => id > 0);
    if (!ids.length) return;
    const obs = new IntersectionObserver(
      (entries) => {
        if (!entries[0]?.isIntersecting || sentFreshInk.current) return;
        sentFreshInk.current = true;
        obs.disconnect();
        const base = (restUrl || "/wp-json/").replace(/\/+$/, "");
        void fetch(`${base}/hw/v1/discovery/fresh-ink-impression`, {
          method: "POST",
          credentials: "same-origin",
          keepalive: true,
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ story_ids: ids }),
        }).catch(() => {});
      },
      { threshold: [0.25] },
    );
    obs.observe(el);
    return () => obs.disconnect();
  }, [items, restUrl]);

  if (items.length < 4) return null;

  return (
    <section ref={secRef} className={"sec" + (first ? " first" : "")} aria-label="New this week">
      <div className="sh">
        <h2 className="st">New this week</h2>
        <Lnk href={exploreUrl()} label="See all" />
      </div>
      <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
        <ShelfRail label="New this week" decor={<><HomeShelfCorners compact /><HomeShelfLedgeDecor /></>}>
          <div className="rail-track">
            <div className="books books--cin">
              {mixed.map((slot, i) => {
                if (slot.kind === "promo") {
                  const p = slot.item as HomePromoItem;
                  const isAdSenseOnly = p.variant === "external" && Boolean(p.adSlot || p.ad_slot) && !p.adHtml;
                  if (isAdSenseOnly) {
                    return <HomeNativeAdSlot key={"promo-" + p.id + "-" + i} promo={p} />;
                  }
                  return (
                    <PromoCard
                      key={"promo-" + p.id + "-" + i}
                      promo={p}
                      layout="shelf"
                      className="bk-col bk-col--promo"
                      surface="home"
                      restUrl={restUrl}
                    />
                  );
                }
                return (
                  <div className="bk-col" key={slot.item.id}>
                    <Book card={slot.item} w={COVER_W} />
                    <Cap card={slot.item}>
                      {slot.item.has_atlas ? <span className="hw-atlas-pill">Interactive Atlas</span> : null}
                    </Cap>
                  </div>
                );
              })}
            </div>
            <Plank l={1} lx="30%" className="cplank" />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}
