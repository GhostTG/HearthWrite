import { useMemo, useState, type MouseEvent } from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import type { CardDTO } from "../../../types/card";
import type { CollectionsH3Section } from "../../../types/collections";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { decode } from "../../home/h3/h3data";
import { CapStats, CoverFace } from "../../../shared/h3/shelf";
import { HwPackIcon } from "../../../shared/hw-icons/HwPackIcon";
import { genrePackIconOrFallback } from "../../../shared/hw-icons/packNames";
import { openStoryPreview, useStoryModal } from "../../../shared/story-modal";

type RichCard = CardDTO & { chapters?: number };

type HeroCollection = {
  id: string;
  title: string;
  href: string;
  stories: RichCard[];
};

const HERO_MAX = 7;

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

function CrownIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
      <path d="M3 18h18v2H3v-2zm0-2 2-9 5 4 2-6 2 6 5-4 2 9H3z" />
    </svg>
  );
}

function ShelfRow({
  cards,
  startRank,
  onPreview,
}: {
  cards: RichCard[];
  startRank: number;
  onPreview: (e: MouseEvent<HTMLAnchorElement>, card: RichCard) => void;
}) {
  if (!cards.length) return null;
  return (
    <div className="hct-shelf-group">
      <div className="hct-row">
        {cards.map((s, idx) => {
          const title = decode(s.title);
          return (
            <div className="hct-col" key={s.id}>
              <a
                className="hct-cov"
                href={s.url}
                onClick={(e) => onPreview(e, s)}
                aria-label={`#${startRank + idx} ${title}`}
              >
                <CoverFace s={s} w={104} />
              </a>
            </div>
          );
        })}
      </div>
      <div className="hct-plank" aria-hidden="true" />
      <div className="hct-row">
        {cards.map((s, idx) => {
          const title = decode(s.title);
          return (
            <div className="hct-cap" key={s.id}>
              <a className="hct-cap-title" href={s.url} onClick={(e) => onPreview(e, s)}>
                <span className="hct-num">{startRank + idx}</span>
                <span className="hct-cap-name">{title}</span>
              </a>
              <CapStats card={s} />
            </div>
          );
        })}
      </div>
    </div>
  );
}

export function CollectionsTrending({
  items,
  href,
  sections = [],
}: {
  items: RichCard[];
  href: string;
  sections?: CollectionsH3Section[];
}) {
  const modal = useStoryModal();

  const lists = useMemo<HeroCollection[]>(() => {
    const out: HeroCollection[] = [];
    const seen = new Set<string>();
    const trendingVisible = items.filter(shown);
    if (trendingVisible.length > 0) {
      out.push({ id: "trending", title: "Trending", href, stories: trendingVisible });
      seen.add("trending");
    }
    for (const sec of sections) {
      if (sec.type !== "rail" || !sec.stories?.length || seen.has(sec.id)) continue;
      const vis = (sec.stories as RichCard[]).filter(shown);
      if (vis.length === 0) continue;
      seen.add(sec.id);
      out.push({
        id: sec.id,
        title: decode(sec.title),
        href: sec.href || "",
        stories: vis,
      });
    }
    return out;
  }, [items, href, sections]);

  const [activeId, setActiveId] = useState<string>(() => lists[0]?.id || "trending");
  if (lists.length < 1) return null;

  const active = lists.find((l) => l.id === activeId) || lists[0];
  const visible = active.stories.slice(0, HERO_MAX);
  const [lead, ...rest] = visible;
  if (!lead) return null;

  const title = decode(lead.title);
  const author = lead.author ? decode(lead.author) : "";
  const g = genre(lead);
  const genreIcon = g ? genrePackIconOrFallback(g) : null;
  const blurb = decode(lead.excerpt || "").replace(/\s+/g, " ").trim();
  const row1 = rest.slice(0, 3);
  const row2 = rest.slice(3, 6);

  const handlePreview = (e: MouseEvent<HTMLAnchorElement>, card: RichCard) => {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    if (openStoryPreview(modal, card)) {
      e.preventDefault();
    }
  };

  return (
    <section className="block hw-coll-trending hct" aria-label="Featured collections">
      <div className="hct-grid">
        <nav className="hct-rail" aria-label="Collections">
          <h2 className="hct-rail-title">Collections</h2>
          <div className="hct-rail-list" role="tablist" aria-label="Collection lists">
            {lists.map((list) => {
              const isOn = list.id === active.id;
              return (
                <button
                  key={list.id}
                  type="button"
                  role="tab"
                  aria-selected={isOn}
                  className={isOn ? "hct-tab is-on" : "hct-tab"}
                  onClick={() => setActiveId(list.id)}
                >
                  <span className="hct-tab-label">{list.title}</span>
                  <span className="hct-tab-cnt">{list.stories.length}</span>
                </button>
              );
            })}
          </div>
          {active.href ? (
            <a className="hct-rail-foot" href={active.href}>
              See all {active.title} →
            </a>
          ) : null}
        </nav>

        <div className="hct-stage" role="tabpanel" aria-label={active.title}>
          <article className="hct-lead">
            <div className="hct-gilt">
              <a className="hct-gilt-link" href={lead.url} aria-label={title}>
                <CoverFace s={lead} w={204} />
              </a>
            </div>
            <div className="hct-copy">
              <div className="hct-top">
                <span className="hct-crown">
                  <CrownIcon />
                  No. 1
                </span>
                {g ? (
                  <>
                    <span className="hct-dot" aria-hidden="true">
                      ·
                    </span>
                    <span className="hct-genre">
                      {genreIcon ? <HwPackIcon name={genreIcon} size={15} /> : null}
                      {g}
                    </span>
                  </>
                ) : null}
              </div>
              <h3 className="hct-title">
                <a href={lead.url}>{title}</a>
              </h3>
              {author ? <p className="hct-by">{author}</p> : null}
              {blurb ? <p className="hct-blurb">{blurb}</p> : null}
              <div className="hct-trough">
                <CapStats card={lead} />
              </div>
              <div className="hct-acts">
                <a className="btn pri" href={lead.url}>
                  <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.7"
                    aria-hidden="true"
                  >
                    <path d="M12 6c-2-1.4-4.6-2-8-2v13c3.4 0 6 .6 8 2 2-1.4 4.6-2 8-2V4c-3.4 0-6 .6-8 2zM12 6v13" />
                  </svg>
                  Start reading
                </a>
                <Fol card={lead} />
              </div>
            </div>
          </article>

          {rest.length > 0 ? (
            <div className="hct-shelves">
              <ShelfRow cards={row1} startRank={2} onPreview={handlePreview} />
              <ShelfRow cards={row2} startRank={5} onPreview={handlePreview} />
            </div>
          ) : null}
        </div>
      </div>
    </section>
  );
}
