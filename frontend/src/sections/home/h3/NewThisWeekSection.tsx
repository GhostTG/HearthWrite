import { useCallback, useState } from "react";
import { AdSenseUnit, DEFAULT_ADSENSE_CLIENT } from "../../../components/AdSenseUnit";
import type { PromoCardDTO } from "../../../components/PromoCard";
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

export function NewThisWeek({ items, promos, first }: { items: CardDTO[]; promos: PromoCardDTO[]; first: boolean }) {
  if (items.length < 4) return null;
  type Slot = { kind: "story"; item: CardDTO } | { kind: "promo"; item: PromoCardDTO };
  const mixed: Slot[] = items.map((item) => ({ kind: "story", item }));
  if (promos[0] && mixed.length >= 5) mixed.splice(5, 0, { kind: "promo", item: promos[0] });
  return (
    <section className={"sec" + (first ? " first" : "")} aria-label="New this week">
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
                  return <HomeNativeAdSlot key={"promo-" + slot.item.id + "-" + i} promo={slot.item as HomePromoItem} />;
                }
                return (
                  <div className="bk-col" key={slot.item.id}>
                    <Book card={slot.item} w={COVER_W} />
                    <Cap card={slot.item} />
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
