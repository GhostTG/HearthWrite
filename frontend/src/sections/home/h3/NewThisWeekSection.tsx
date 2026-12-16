import type { PromoCardDTO } from "../../../components/PromoCard";
import type { CardDTO } from "../../../types/card";
import { decode } from "./h3data";
import { CIN_SHELF_VARS, COVER_W, exploreUrl } from "./homeH3Urls";
import { Plank } from "../../../shared/h3/icons";
import { Book, Cap, Lnk, ShelfRail } from "../../../shared/h3/shelf";

export function NewThisWeek({ items, promos, first }: { items: CardDTO[]; promos: PromoCardDTO[]; first: boolean }) {
  if (items.length < 4) return null;
  type Slot = { kind: "story"; item: CardDTO } | { kind: "promo"; item: PromoCardDTO };
  const mixed: Slot[] = items.map((item) => ({ kind: "story", item }));
  if (promos[0] && mixed.length >= 5) mixed.splice(5, 0, { kind: "promo", item: promos[0] });
  return (
    <section className={`sec${first ? " first" : ""}`} aria-label="New this week">
      <div className="sh">
        <h2 className="st">New this week</h2>
        <Lnk href={exploreUrl()} label="See all" />
      </div>
      <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
        <ShelfRail label="New this week">
          <div className="rail-track">
            <div className="books books--cin">
              {mixed.map((slot, i) => {
                if (slot.kind === "promo") {
                  const p = slot.item as PromoCardDTO & { cta_label?: string; sponsor_label?: string };
                  const sponsor = decode(p.sponsorLabel || p.sponsor_label || "Sponsored");
                  const title = decode(p.title || "") || sponsor;
                  const excerpt = decode(p.excerpt || "");
                  const cta = decode(p.ctaLabel || p.cta_label || "");
                  const url = p.url || exploreUrl();
                  return (
                    <div className="bk-col" key={`promo-${p.id}-${i}`}>
                      <div className="bk cin-ad">
                        <a className="adcv" href={url} aria-label={title}>
                          <span className="adtag">Ad</span>
                          {p.cover ? (
                            <img className="adart" src={p.cover} alt="" loading="lazy" decoding="async" />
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
