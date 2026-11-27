import { useLayoutEffect, useRef, type CSSProperties, type RefObject } from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import type { CardDTO } from "../../../types/card";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { decode, isRealCover } from "../../home/h3/h3data";
import { Book, Lnk, Sh } from "../../../shared/h3/shelf";
import { H3_CLOTH_BLEND, H3_CLOTH_FALLBACK } from "../../../tokens/readerThemeSwatches";
import { overlayBlurb } from "../../home/roomFormat";

type RichCard = CardDTO & {
  chapters?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  supporters?: number;
};

const TRENDING_DISPLAY_MAX = 8;
const LEAD_COVER_W = 280;

function collectionsStoryVisible(card: RichCard): boolean {
  const t = decode(card.title);
  if (/\[LOCAL TEST\]/i.test(t) || /\bdelete me\b/i.test(t) || /\bprobe\b/i.test(t)) {
    return false;
  }
  return true;
}

function fmt(n: number): string {
  return new Intl.NumberFormat("en-US").format(n);
}

function synopsis(text: string): string {
  const t = text.replace(/[\s\u2014\u2013-]+$/u, "");
  return /[.!?"\u201d']$/u.test(t) ? t : `${t}…`;
}

function statFacts(s: RichCard) {
  const f: { v: string; l: string }[] = [];
  if (s.readers > 0) f.push({ v: fmt(s.readers), l: s.readers === 1 ? "read" : "reads" });
  if (s.views > 0) f.push({ v: fmt(s.views), l: s.views === 1 ? "view" : "views" });
  if (s.rating > 0) f.push({ v: s.rating.toFixed(1), l: "rating" });
  if ((s.chapters ?? 0) > 0) f.push({ v: fmt(s.chapters!), l: (s.chapters ?? 0) === 1 ? "chapter" : "chapters" });
  if ((s.words ?? 0) > 0) f.push({ v: fmt(s.words!), l: "words" });
  return f;
}

function FollowText({ card }: { card: CardDTO }) {
  const boot = getWpCollectionsBootstrap();
  const title = decode(card.title);
  return <RoomFollowButton storyId={card.id} title={title} boot={boot} className="fol" variant="text" />;
}

function FollowIcon({ card }: { card: CardDTO }) {
  const boot = getWpCollectionsBootstrap();
  const title = decode(card.title);
  return <RoomFollowButton storyId={card.id} title={title} boot={boot} className="fo" variant="icon" />;
}

function Thumb({ card }: { card: RichCard }) {
  const title = decode(card.title);
  const [bg, fg] = H3_CLOTH_FALLBACK;
  return (
    <div className="bk">
      <a className="cov" href={card.url} tabIndex={-1} aria-hidden="true" aria-label={title}>
        {isRealCover(card.cover) ? (
          <img src={card.cover} alt="" loading="lazy" decoding="async" />
        ) : (
          <span
            className="ccov tiny"
            style={{
              background: `radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,${H3_CLOTH_BLEND} 8%),${bg})`,
              color: fg,
            }}
          >
            {title}
          </span>
        )}
      </a>
    </div>
  );
}

function useEqualHalves(
  splitRef: RefObject<HTMLDivElement | null>,
  covRef: RefObject<HTMLDivElement | null>,
) {
  useLayoutEffect(() => {
    const split = splitRef.current;
    const cov = covRef.current;
    if (!split || !cov) return;
    const lead = split.querySelector<HTMLElement>(".hw-coll-trending__lead");
    const list = split.querySelector<HTMLElement>(".hw-coll-trending__list");

    const apply = () => {
      if (window.matchMedia("(max-width:767px)").matches) {
        if (lead) lead.style.height = "";
        if (list) list.style.height = "";
        return;
      }
      const h = Math.ceil(cov.getBoundingClientRect().height);
      if (h < 120) return;
      if (lead) lead.style.height = `${h}px`;
      if (list) list.style.height = `${h}px`;
    };

    apply();
    requestAnimationFrame(apply);
    const ro = new ResizeObserver(apply);
    ro.observe(cov);
    window.addEventListener("resize", apply);
    return () => {
      ro.disconnect();
      window.removeEventListener("resize", apply);
    };
  });
}

export function CollectionsTrending({ items, href }: { items: RichCard[]; href: string }) {
  const visible = items.filter(collectionsStoryVisible).slice(0, TRENDING_DISPLAY_MAX);
  const splitRef = useRef<HTMLDivElement>(null);
  const covRef = useRef<HTMLDivElement>(null);
  useEqualHalves(splitRef, covRef);

  if (visible.length < 1) return null;

  const [lead, ...rest] = visible;
  const title = decode(lead.title);
  const facts = statFacts(lead);
  const genre = lead.genre || lead.genres?.[0] || "";

  return (
    <section className="block hw-coll-trending" aria-label="Trending">
      <Sh title="Trending">{href ? <Lnk href={href} /> : null}</Sh>
      <div className="hw-coll-trending__split" ref={splitRef}>
        <div className="hw-coll-trending__lead-wrap">
          <article className="hw-coll-trending__lead">
            <span className="hw-coll-trending__rn" aria-hidden="true">
              1
            </span>
            <div className="hw-coll-trending__cov" ref={covRef}>
              <Book card={{ ...lead, cloth: undefined }} w={LEAD_COVER_W} lead overlay={false} />
            </div>
            <div className="hw-coll-trending__copy">
              <div className="hw-coll-trending__head">
                <h3 className="hw-coll-trending__title">
                  <a href={lead.url}>
                    <span className="hw-h3-sr">Number 1: </span>
                    {title}
                  </a>
                </h3>
                {lead.author ? <div className="who">{decode(lead.author)}</div> : null}
              </div>
              {lead.excerpt ? <p className="syn">{synopsis(overlayBlurb(lead.excerpt))}</p> : null}
              {genre ? <div className="hw-coll-trending__genre">{decode(genre)}</div> : null}
            </div>
            <div className="hw-coll-trending__foot">
              {facts.length ? (
                <div className="strk">
                  {facts.map((f) => (
                    <span className="n" key={f.l}>
                      <b>{f.v}</b>
                      {f.l}
                    </span>
                  ))}
                </div>
              ) : null}
              <div className="gact">
                <a className="btn pri" href={lead.url}>
                  Start reading<span className="hw-h3-sr">{` ${title}`}</span>
                </a>
                <FollowText card={lead} />
              </div>
            </div>
          </article>
        </div>
        {rest.length ? (
          <ol className="hw-coll-trending__list">
            {rest.map((s, i) => {
              const rank = i + 2;
              return (
                <li
                  className="hw-coll-trending__row"
                  style={{ ["--d" as string]: i } as CSSProperties}
                  key={s.id}
                >
                  <span className="hw-coll-trending__rn" aria-hidden="true">
                    {rank}
                  </span>
                  <Thumb card={s} />
                  <div className="hw-coll-trending__rt">
                    <div className="t">
                      <a href={s.url}>
                        <span className="hw-h3-sr">{`Number ${rank}: `}</span>
                        {decode(s.title)}
                      </a>
                    </div>
                    {s.author ? <div className="a">{decode(s.author)}</div> : null}
                  </div>
                  <FollowIcon card={s} />
                </li>
              );
            })}
          </ol>
        ) : null}
      </div>
    </section>
  );
}
