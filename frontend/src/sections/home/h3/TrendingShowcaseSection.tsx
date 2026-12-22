import type { CardDTO } from "../../../types/card";
import { decode } from "./h3data";
import { Plank } from "../../../shared/h3/icons";
import { CrownIcon, OpenBookIcon } from "../../../shared/h3/discoveryIcons";
import { Book, formatCompact, Lnk } from "../../../shared/h3/shelf";
import { openStoryPreview, useStoryModal } from "../../../shared/story-modal";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "./HomeShelfSceneOverlay";

export function TrendingShowcase({
  title,
  href,
  items,
  ranked,
  first = false,
}: {
  title: string;
  href: string;
  items: (CardDTO & { cloth?: [string, string] })[];
  ranked: boolean;
  first?: boolean;
}) {
  const modal = useStoryModal();
  if (items.length < 2) return null;

  const [lead, ...rest] = items.slice(0, 5);
  const leadGenre = decode(lead.genre || "");
  const leadExcerpt = decode((lead.excerpt || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim());
  const leadRating = Number(lead.rating) || 0;
  const leadViews = Math.max(0, Math.round(Number(lead.views) || 0));
  const leadCh = Math.max(0, Math.round(Number(lead.chapters) || 0));
  const leadBits = [
    leadViews > 0 ? `${formatCompact(leadViews)} views` : "",
    leadCh > 0 ? `${leadCh} ${leadCh === 1 ? "chapter" : "chapters"}` : "",
  ].filter(Boolean);

  return (
    <section className={`sec tr1-sec${first ? " first" : ""}`} aria-label={title}>
      <div className="sh">
        <h2 className="st">{title}</h2>
        <Lnk href={href} label="See all" />
      </div>
      <div className="tr1-well">
        <HomeShelfCorners />
        <div className="tr1-stage">
          <div className="tr1-lead">
            <Book card={lead} w={204} cls="tr1-lead-cov" dramaticEmbers={ranked} />
            <div className="tr1-lead-copy">
              <div className="crown-open">
                <span className="cr-ico"><CrownIcon /></span>
                <b className="cr-no">{ranked ? "No. 1" : "Featured"}</b>
                {leadGenre ? <><span className="cr-dot" aria-hidden="true">·</span><span className="cr-gn">{leadGenre}</span></> : null}
              </div>
              <h3>
                <a href={lead.url || "#"} onClick={(e) => { if (openStoryPreview(modal, lead, e.currentTarget)) e.preventDefault(); }}>
                  <span>{decode(lead.title)}</span>
                </a>
              </h3>
              {lead.author ? <div className="tr1-lead-au">{decode(lead.author)}</div> : null}
              {leadExcerpt ? <p className="tr1-lead-blurb">{leadExcerpt}</p> : null}
              <div className="tr1-lead-st">
                {leadRating > 0 ? <><i className="star" aria-hidden="true">★</i> {leadRating.toFixed(1)}{leadBits.length ? " · " : ""}</> : null}
                {leadBits.join(" · ")}
              </div>
              <div className="tr1-lead-act">
                <a className="tr1-lead-btn" href={lead.chapter_url || lead.url || "#"}>
                  <OpenBookIcon />
                  Start reading
                </a>
              </div>
            </div>
          </div>
          <div className="tr1-rest">
            {rest.map((s) => <Book key={s.id} card={s} w={173} cls="tr1-cov" />)}
          </div>
        </div>
        <Plank l={1} lx="30%" className="cplank tr1-plank">
          <HomeShelfLedgeDecor />
        </Plank>
        <div className="tr1-under">
          <div className="tr1-lead-under" aria-hidden="true" />
          <div className="tr1-rest-meta">
            {rest.map((s, idx) => {
              const rank = idx + 2;
              const rRating = Number(s.rating) || 0;
              const rGenre = decode(s.genre || "");
              const rCh = Math.max(0, Math.round(Number(s.chapters) || 0));
              return (
                <div className={`tr1-m${rank <= 3 ? " top" : ""}`} key={s.id}>
                  <span className="num">{rank}</span>
                  <div className="tx">
                    <b>
                      <a href={s.url || "#"} onClick={(e) => { if (openStoryPreview(modal, s, e.currentTarget)) e.preventDefault(); }}>
                        {decode(s.title)}
                      </a>
                    </b>
                    <span>
                      {rGenre ? <i className="gn">{rGenre}</i> : null}
                      {rGenre && (rRating > 0 || rCh > 0) ? " · " : ""}
                      {rRating > 0 ? <><i className="star" aria-hidden="true">★</i> {rRating.toFixed(1)}</> : rCh > 0 ? `${rCh} ch` : null}
                    </span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );
}
