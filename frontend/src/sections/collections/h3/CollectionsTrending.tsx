/**
 * Tightened Cohesive Live Collections Hero.
 * Left vertical `Collections` sidebar switches the active board live (defaulting to Popular).
 * Right sunken stage binds #1's 224×336 cover tightly with naturally spaced copy + open gilded
 * Crown lockup beside a widened 446px 2×3 mini bookshelf (#2–#7 on two brass planks).
 */
import { useMemo, useState, type MouseEvent } from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import type { CardDTO } from "../../../types/card";
import type { CollectionsH3HeroBoard } from "../../../types/collections";
import { FollowButton } from "../../../components/FollowButton";
import { decode } from "../../home/h3/h3data";
import { overlayBlurb } from "../../../lib/storyFormat";
import { Arrow, Plank } from "../../../shared/h3/icons";
import { CrownIcon, OpenBookIcon } from "../../../shared/h3/discoveryIcons";
import { CoverFace, formatCompact as compact } from "../../../shared/h3/shelf";
import { WantToReadPin } from "../../../shared/h3/wantToReadKit";
import { openStoryPreview, useStoryModal } from "../../../shared/story-modal";

export type CollectionsHeroCard = CardDTO & {
  chapters?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  supporters?: number;
  fandom_score?: number;
};

function EyeIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" aria-hidden="true">
      <path d="M2 12s3.8-6.5 10-6.5S22 12 22 12s-3.8 6.5-10 6.5S2 12 2 12z" />
      <circle cx="12" cy="12" r="2.8" />
    </svg>
  );
}

function ChaptersIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M4 7h16M4 12h16M4 17h12" />
    </svg>
  );
}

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
          <a
            key={s.id}
            className="ch-mini-cov"
            href={s.url || "#"}
            aria-label={decode(s.title)}
            onClick={(e) => onOpen(s, e.currentTarget, e)}
          >
            <CoverFace s={s} w={92} />
          </a>
        ))}
      </div>
      <Plank l={1} lx="30%" className="cplank ch-mini-plank" />
      <div className="ch-mini-meta">
        {items.map((s, i) => {
          const rank = startRank + i;
          const title = decode(s.title);
          const views = Math.max(0, Math.round(Number(s.views) || 0));
          const ch = Math.max(0, Math.round(Number(s.chapters) || 0));
          return (
            <div className="ch-mm" key={s.id}>
              <a href={s.url || "#"} title={title} onClick={(e) => onOpen(s, e.currentTarget, e)}>
                <i className="rk">{rank}</i>
                {title}
              </a>
              {views > 0 || ch > 0 ? (
                <span className="ch-mm-st">
                  {views > 0 ? (
                    <span className="ch-mm-bit">
                      <EyeIcon />
                      {compact(views)}
                    </span>
                  ) : null}
                  {ch > 0 ? (
                    <span className="ch-mm-bit">
                      <ChaptersIcon />
                      {ch}
                    </span>
                  ) : null}
                </span>
              ) : null}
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
  const leadViews = Math.max(0, Math.round(Number(lead.views) || 0));
  const leadChapters = Math.max(0, Math.round(Number(lead.chapters) || 0));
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
          <div className="ch-lead">
            <div className="ch-lead-cov">
              <div className="ch-cov-halo" aria-hidden="true" />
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
              {leadViews > 0 || leadChapters > 0 || boardStat ? (
                <div className="ch-stat-pill">
                  {boardStat ? <span className="ch-stat-hi">{boardStat}</span> : null}
                  {leadViews > 0 ? (
                    <span>
                      <EyeIcon />
                      {compact(leadViews)}
                    </span>
                  ) : null}
                  {leadChapters > 0 ? (
                    <span>
                      <ChaptersIcon />
                      {leadChapters} {leadChapters === 1 ? "chapter" : "chapters"}
                    </span>
                  ) : null}
                </div>
              ) : null}
              <div className="ch-acts">
                <a className="ch-btn pri" href={lead.chapter_url || lead.url || "#"}>
                  <OpenBookIcon />
                  Start reading
                </a>
                <FollowButton storyId={lead.id} title={leadTitle} boot={boot} className="ch-btn fol" variant="text" />
              </div>
            </div>
          </div>

          {row1.length ? (
            <div className="ch-right-shelves">
              <MiniTier items={row1} startRank={2} onOpen={openOrGo} />
              <MiniTier items={row2} startRank={5} onOpen={openOrGo} />
            </div>
          ) : null}
        </div>
      </div>
    </section>
  );
}
