import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import type { CardDTO } from "../../../types/card";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { decode } from "../../home/h3/h3data";
import { CapStats, CoverFace, Lnk, Sh } from "../../../shared/h3/shelf";

type RichCard = CardDTO & { chapters?: number };

const MAX = 5;

function shown(card: RichCard): boolean {
  const t = decode(card.title);
  return !/\[LOCAL TEST\]/i.test(t) && !/\bdelete me\b/i.test(t) && !/\bprobe\b/i.test(t);
}

function genre(card: RichCard): string {
  return decode(card.genre || card.genres?.[0] || "");
}

function Fol({ card }: { card: CardDTO }) {
  return (
    <RoomFollowButton
      storyId={card.id}
      title={decode(card.title)}
      boot={getWpCollectionsBootstrap()}
      className="fol"
      variant="text"
    />
  );
}

export function CollectionsTrending({ items, href }: { items: RichCard[]; href: string }) {
  const visible = items.filter(shown).slice(0, MAX);
  if (visible.length < 1) return null;
  const [lead, ...rest] = visible;
  const title = decode(lead.title);
  const author = lead.author ? decode(lead.author) : "";
  const g = genre(lead);
  const blurb = decode(lead.excerpt || "").replace(/\s+/g, " ").trim();
  return (
    <section className="block hw-coll-trending hct" aria-label="Trending">
      <Sh title="Trending">{href ? <Lnk href={href} /> : null}</Sh>
      <div className="tray">
        <div className="grain" />
        <div className="band">
          <article className="lead">
            <span className="rank">1</span>
            <div className="cover">
              <CoverFace s={lead} w={268} />
            </div>
            <div className="copy">
              <h3 className="title">
                <a href={lead.url}>{title}</a>
              </h3>
              {author ? <p className="by">{author}</p> : null}
              {g ? <span className="pill">{g}</span> : null}
              {blurb ? <p className="blurb">{blurb}</p> : null}
              <CapStats card={lead} />
              <div className="acts">
                <a className="btn pri" href={lead.url}>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
                    <path d="M12 6c-2-1.4-4.6-2-8-2v13c3.4 0 6 .6 8 2 2-1.4 4.6-2 8-2V4c-3.4 0-6 .6-8 2zM12 6v13" />
                  </svg>
                  Start reading
                </a>
                <Fol card={lead} />
              </div>
            </div>
          </article>
          {rest.length ? (
            <div className="list">
              {rest.map((s, i) => {
                const by = s.author ? decode(s.author) : "";
                const kind = genre(s);
                return (
                  <article className="row" key={s.id}>
                    <span className="rank">{i + 2}</span>
                    <div className="cover">
                      <CoverFace s={s} w={64} />
                    </div>
                    <div className="tx">
                      <h3>
                        <a href={s.url}>{decode(s.title)}</a>
                      </h3>
                      {by ? <p className="by">{by}</p> : null}
                      <div className="meta">
                        <CapStats card={s} />
                        {kind ? <span className="kind">{kind}</span> : null}
                      </div>
                    </div>
                    <Fol card={s} />
                  </article>
                );
              })}
            </div>
          ) : null}
        </div>
        <div className="plank" aria-hidden="true">
          <div className="top" />
          <div className="lip" />
          <div className="face" />
        </div>
      </div>
    </section>
  );
}
