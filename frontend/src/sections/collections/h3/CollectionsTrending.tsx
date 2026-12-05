import { useLayoutEffect, useRef, type CSSProperties, type RefObject } from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import type { CardDTO } from "../../../types/card";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { decode } from "../../home/h3/h3data";
import { Book, CapStats, Lnk, Sh } from "../../../shared/h3/shelf";
import { Plank } from "../../../shared/h3/icons";
import { overlayBlurb } from "../../home/roomFormat";

type RichCard = CardDTO & {
  chapters?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  supporters?: number;
};

/** D1: ranks 2–5 on the list (lead is #1) — mockup A / brief §12. */
const TRENDING_DISPLAY_MAX = 5;
const LEAD_COVER_W = 280;
const LIST_THUMB_W = 56;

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

/** Genre / Length / Readers — only when each value is present and > 0. */
function leadFacts(s: RichCard): { label: string; value: string }[] {
  const out: { label: string; value: string }[] = [];
  const genre = s.genre || s.genres?.[0] || "";
  if (genre) out.push({ label: "Genre", value: decode(genre) });
  const chapters = s.chapters ?? 0;
  if (chapters > 0) {
    out.push({ label: "Length", value: `${fmt(chapters)} ${chapters === 1 ? "chapter" : "chapters"}` });
  }
  if (s.readers > 0) out.push({ label: "Readers", value: fmt(s.readers) });
  return out;
}

function FollowText({ card }: { card: CardDTO }) {
  const boot = getWpCollectionsBootstrap();
  const title = decode(card.title);
  return <RoomFollowButton storyId={card.id} title={title} boot={boot} className="fol" variant="text" />;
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
      if (window.matchMedia("(max-width:720px)").matches) {
        if (lead) lead.style.height = "";
        if (list) list.style.height = "";
        return;
      }
      // 1441–1920: keep the dense list (no stretch). Above 1920: match list to lead cover.
      if (window.matchMedia("(min-width:1441px) and (max-width:1920px)").matches) {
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
  const facts = leadFacts(lead);

  return (
    <section className="block hw-coll-trending" aria-label="Trending">
      <Sh title="Trending">{href ? <Lnk href={href} /> : null}</Sh>
      <div className="hw-coll-trending__split" ref={splitRef}>
        <div className="hw-coll-trending__lead-wrap">
          <article className="hw-coll-trending__lead">
            <div className="hw-coll-trending__stage">
              <div className="hw-coll-trending__cov" ref={covRef}>
                <Book card={{ ...lead, cloth: undefined }} w={LEAD_COVER_W} lead overlay={false} rank={1} wtrPin />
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
                {facts.length ? (
                  <div className="hw-coll-trending__facts">
                    {facts.map((f) => (
                      <span key={f.label}>
                        <i>{f.label}</i>
                        {f.value}
                      </span>
                    ))}
                  </div>
                ) : null}
                <CapStats card={lead} />
                <div className="gact">
                  <a className="btn pri" href={lead.url}>
                    Start reading<span className="hw-h3-sr">{` ${title}`}</span>
                  </a>
                  <FollowText card={lead} />
                </div>
              </div>
            </div>
            <Plank l={1} lx="22%" />
          </article>
        </div>
        {rest.length ? (
          <ol className="hw-coll-trending__list">
            {rest.map((s, i) => {
              const rank = i + 2;
              const genre = s.genre || s.genres?.[0] || "";
              const meta = [s.author ? decode(s.author) : "", genre ? decode(genre) : ""].filter(Boolean).join(" · ");
              return (
                <li
                  className="hw-coll-trending__row"
                  style={{ ["--d" as string]: i } as CSSProperties}
                  key={s.id}
                >
                  <Book card={{ ...s, cloth: undefined }} w={LIST_THUMB_W} overlay={false} rank={rank} />
                  <div className="hw-coll-trending__rt">
                    <div className="t">
                      <a href={s.url}>
                        <span className="hw-h3-sr">{`Number ${rank}: `}</span>
                        {decode(s.title)}
                      </a>
                    </div>
                    {meta ? <div className="a">{meta}</div> : null}
                    <CapStats card={s} />
                  </div>
                  <FollowText card={s} />
                </li>
              );
            })}
          </ol>
        ) : null}
      </div>
    </section>
  );
}
