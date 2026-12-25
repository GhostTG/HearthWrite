/**
 * Tightened Cohesive Live Collections Hero.
 * Left vertical `Collections` sidebar switches the active board live (defaulting to Popular).
 * Right sunken stage binds #1's 224×336 cover tightly with naturally spaced copy + open gilded
 * Crown lockup beside a widened 446px 2×3 mini bookshelf (#2–#7 on two brass planks).
 */
import { useMemo, useState, type MouseEvent } from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { useMediaMax } from "../../../lib/useSwipeNav";
import type { CardDTO } from "../../../types/card";
import type { CollectionsH3HeroBoard } from "../../../types/collections";
import { FollowButton } from "../../../components/FollowButton";
import { decode } from "../../home/h3/h3data";
import { overlayBlurb } from "../../../lib/storyFormat";
import { Arrow, Plank } from "../../../shared/h3/icons";
import { CrownIcon, OpenBookIcon } from "../../../shared/h3/discoveryIcons";
import { CapStats, CoverFace, EmberLayer, formatCompact as compact } from "../../../shared/h3/shelf";
import { WantToReadPin } from "../../../shared/h3/wantToReadKit";
import { openStoryPreview, useStoryModal } from "../../../shared/story-modal";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "../../home/h3/HomeShelfSceneOverlay";

export type CollectionsHeroCard = CardDTO & {
  chapters?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  supporters?: number;
  fandom_score?: number;
};

function leadBoardStat(card: CollectionsHeroCard, statKind?: string): string {
  const kind = card.stat_kind || statKind || "";
  if (kind === "fandom_score") {
    const score = Number(card.stat || card.fandom_score || 0);
    if (score > 0) return `Fan ${Math.round(score)}`;
  }
  if (kind === "rating" && card.rating > 0) return `★ ${card.rating.toFixed(1)}`;
  if (kind === "embers" && (card.stat ?? 0) > 0) return `${compact(card.stat!)} Embers`;
  if (kind === "follow_count") {
    const n = Number(card.follow_count ?? card.stat ?? 0);
    if (n > 0) return `${compact(n)} followers`;
  }
  return "";
}

function MiniTier({
  items,
  startRank,
  onOpen,
}: {
  items: CollectionsHeroCard[];
  startRank: number;
  onOpen: (card: CollectionsHeroCard, el: HTMLElement, e: MouseEvent) => void;
}) {
  if (!items.length) return null;
  return (
    <div className="ch-mini-tier">
      <div className="ch-mini-covers">
        {items.map((s) => (
          <div className="ch-mini-cov-wrap" key={s.id}>
            <a
              className="ch-mini-cov"
              href={s.url || "#"}
              aria-label={decode(s.title)}
              onClick={(e) => onOpen(s, e.currentTarget, e)}
            >
              <CoverFace s={s} w={104} />
            </a>
            <WantToReadPin card={s} />
          </div>
        ))}
      </div>
      <Plank l={1} lx="30%" className="cplank ch-mini-plank">
        <HomeShelfLedgeDecor />
      </Plank>
      <div className="ch-mini-meta">
        {items.map((s, i) => {
          const rank = startRank + i;
          const title = decode(s.title);
          return (
            <div className="ch-mm" key={s.id}>
              <a href={s.url || "#"} title={title} onClick={(e) => onOpen(s, e.currentTarget, e)}>
                <i className="rk">{rank}</i>
                {title}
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
  boards,
  items = [],
  href = "",
}: {
  boards?: CollectionsH3HeroBoard[];
  items?: CollectionsHeroCard[];
  href?: string;
}) {
  const modal = useStoryModal();
  const phone = useMediaMax("(max-width: 720px), (max-height: 500px) and (max-width: 960px)");
  const boot = useMemo(() => getWpCollectionsBootstrap(), []);

  const list = useMemo<CollectionsH3HeroBoard[]>(() => {
    const valid = (boards || []).filter((b) => (b.stories?.length ?? 0) > 0);
    if (valid.length) return valid;
    if (items.length) {
      return [
        {
          id: "popular",
          title: "Popular",
          href,
          count: items.length,
          stories: items.slice(0, 7),
        },
      ];
    }
    return [];
  }, [boards, items, href]);

  const [activeId, setActiveId] = useState("");
  const current = useMemo(
    () => list.find((b) => b.id === activeId) ?? list[0] ?? null,
    [list, activeId],
  );

  if (!current || !current.stories.length) return null;

  const stories = current.stories as CollectionsHeroCard[];
  const lead = stories[0];
  const row1 = stories.slice(1, 4);
  const row2 = stories.slice(4, 7);
  const leadTitle = decode(lead.title);
  const leadAuthor = decode(lead.author);
  const leadGenre = decode(lead.genre || "");
  const leadBlurb = lead.excerpt ? overlayBlurb(lead.excerpt) : "";
  const boardStat = leadBoardStat(lead, current.stat_kind);

  const openOrGo = (card: CollectionsHeroCard, el: HTMLElement, e: MouseEvent) => {
    if (!openStoryPreview(modal, card, el)) return;
    e.preventDefault();
  };

  return (
    <section className="block ch-hero-sec" aria-label="Collections">
      <div className="ch-shell">
        <aside className="ch-side">
          <div className="ch-side-top">
            <h1>Collections</h1>
            <div className="ch-nav" role="tablist" aria-label="Collection boards">
              {list.map((board) => {
                const on = board.id === current.id;
                return (
                  <button
                    key={board.id}
                    type="button"
                    role="tab"
                    aria-selected={on}
                    className={`ch-nav-item${on ? " on" : ""}`}
                    onClick={() => setActiveId(board.id)}
                  >
                    <span>{board.title}</span>
                    <b>{board.count}</b>
                  </button>
                );
              })}
            </div>
          </div>
          {current.href ? (
            <a className="ch-side-all" href={current.href}>
              See all {current.title}
              <Arrow />
            </a>
          ) : null}
        </aside>

        <div className="ch-stage" role="tabpanel" aria-label={current.title}>
          {!phone ? <HomeShelfCorners compact /> : null}
          <div className="ch-lead">
            <div
              className={`ch-lead-cov hw-fx-embers hw-fx-embers--dramatic${
                current.id === "most_boosted" || current.stat_kind === "boost"
                  ? " hw-fx-sparkles"
                  : ""
              }`}
            >
              <div className="ch-cov-halo" aria-hidden="true" />
              <EmberLayer dramatic />
              {current.id === "most_boosted" || current.stat_kind === "boost" ? (
                <span className="hw-fx-sparkles__layer" aria-hidden="true">
                  <i className="hw-fx-sparkles__glint" />
                  <i className="hw-fx-sparkles__glint" />
                  <i className="hw-fx-sparkles__glint" />
                  <i className="hw-fx-sparkles__glint" />
                </span>
              ) : null}
              <div className="ch-cov-frame">
                <a
                  className="cvl"
                  href={lead.url || "#"}
                  aria-label={leadTitle}
                  onClick={(e) => openOrGo(lead, e.currentTarget, e)}
                >
                  <CoverFace s={lead} w={224} />
                </a>
                <WantToReadPin card={lead} />
              </div>
            </div>

            <div className="ch-lead-copy">
              <div className="crown-open lg">
                <span className="cr-ico">
                  <CrownIcon />
                </span>
                <b className="cr-no">No. 1</b>
                {leadGenre ? (
                  <>
                    <span className="cr-dot" aria-hidden="true">·</span>
                    <span className="cr-gn">{leadGenre}</span>
                  </>
                ) : null}
              </div>
              <h2 className="ch-tl">
                <a href={lead.url || "#"} onClick={(e) => openOrGo(lead, e.currentTarget, e)}>
                  {leadTitle}
                </a>
              </h2>
              {leadAuthor ? <div className="ch-au">{leadAuthor}</div> : null}
              {leadBlurb ? <p className="ch-blurb">{leadBlurb}</p> : null}
              <div className="ch-stat-pill">
                {boardStat ? <span className="ch-stat-hi">{boardStat}</span> : null}
                <CapStats card={lead} />
              </div>
              <div className="ch-acts">
                <a className="ch-btn pri" href={lead.chapter_url || lead.url || "#"}>
                  <OpenBookIcon />
                  Start reading
                </a>
                <FollowButton storyId={lead.id} title={leadTitle} boot={boot} className="ch-btn fol" variant="text" />
              </div>
            </div>
          </div>

          {row1.length && !phone ? (
            <div className="ch-right-shelves">
              <MiniTier items={row1} startRank={2} onOpen={openOrGo} />
              <MiniTier items={row2} startRank={5} onOpen={openOrGo} />
            </div>
          ) : null}

          {stories.length > 1 && phone ? (
            <div className="ch-phone-rail" aria-label={`More in ${current.title}`}>
              {stories.slice(1, 7).map((s, idx) => {
                const rank = idx + 2;
                const title = decode(s.title);
                return (
                  <a
                    key={s.id}
                    className="ch-phone-card"
                    href={s.url || "#"}
                    onClick={(e) => openOrGo(s, e.currentTarget, e)}
                  >
                    <span className="ch-phone-cov">
                      <span className="ch-phone-rk">{rank}</span>
                      <CoverFace s={s} w={128} />
                    </span>
                    <b className="ch-phone-title">{title}</b>
                    <CapStats card={s} />
                  </a>
                );
              })}
            </div>
          ) : null}
        </div>
      </div>
    </section>
  );
}
