/**
 * Collections H3 hub — locked clay discovery layout.
 * Order: Tightened Live Collections Hero · Genre spotlight (04 Continuous Mantel Spread) ·
 * Strongest Fans (Fan Score) · Hidden Gems · Critically Acclaimed · Bingeable · Consistently Updated.
 * Singular LeadersRow cards and duplicate Trending / Most Views / Most Readers / Want to Read rails removed.
 */
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from "react";
import { PromoCard, type PromoCardDTO } from "../../../components/PromoCard";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { insertPromoSlots, type PromoInsertRules } from "../../../lib/insertPromoSlots";
import { usePhone } from "../../../phone";
import type {
  CollectionsH3Payload,
  CollectionsH3Section,
  CollectionsWantToRead,
  PublicRecListDTO,
} from "../../../types/collections";
import type { BecauseYouReadDTO } from "../../../types/home";
import { BecauseYouReadSection } from "../../home/h3/BecauseYouReadSection";
import { decode, isRealCover } from "../../home/h3/h3data";
import {
  Book,
  Cap,
  CapStats,
  CoverFace,
  EmberLayer,
  formatCompact as compactNum,
  H3ShelfProvider,
  Lnk,
  Sh,
  SHELF_VARS,
  ShelfRail,
} from "../../../shared/h3/shelf";
import { Plank } from "../../../shared/h3/icons";
import { CrownIcon, OpenBookIcon } from "../../../shared/h3/discoveryIcons";
import { HubWantToReadProvider } from "../../../shared/h3/hubWantToRead";
import { currentTheme } from "../../../shared/h3/reader-theme";
import { useCinematicViewport } from "../../../shared/h3/cinematicViewport";
import { overlayBlurb } from "../../../lib/storyFormat";
import { StoryModalProvider } from "../../../shared/story-modal";
import { CollectionsTrending, type CollectionsHeroCard } from "./CollectionsTrending";
import { HomeShelfCorners, HomeShelfLedgeDecor } from "../../home/h3/HomeShelfSceneOverlay";
import "../../home/h3/home-shelf-scenes.css";
import "../../../tokens/h3-home.css";
import "../../home/h3/home-h3.css";
import "./collections-h3.css";

/** Dense cinematic rail covers — sized by CSS container query to match Home rails. */
const COVER_W = 180;

function collectionsStoryVisible(card: CollectionsHeroCard): boolean {
  const t = decode(card.title);
  if (/\[LOCAL TEST\]/i.test(t) || /\bdelete me\b/i.test(t) || /\bprobe\b/i.test(t)) {
    return false;
  }
  return true;
}

type Props = {
  h3: CollectionsH3Payload;
  wantToRead?: CollectionsWantToRead | null;
  activeRecList?: PublicRecListDTO | null;
  publicRecLists?: PublicRecListDTO[];
  promos?: PromoCardDTO[];
  promoRules?: PromoInsertRules;
  becauseYouRead?: BecauseYouReadDTO | null;
};

function ActiveRecListSection({ list }: { list: PublicRecListDTO }) {
  const [copied, setCopied] = useState(false);
  const stories = ((list.stories ?? []) as CollectionsHeroCard[]).filter(collectionsStoryVisible);
  const notes = list.notes ?? {};

  const copyLink = () => {
    const abs = list.share_url.startsWith("http")
      ? list.share_url
      : `${window.location.origin}${list.share_url.startsWith("/") ? "" : "/"}${list.share_url}`;
    if (navigator.clipboard?.writeText) {
      void navigator.clipboard.writeText(abs).then(() => {
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1800);
      });
    }
  };

  return (
    <section className="block rail-sec hw-rec-spotlight" aria-label={decode(list.title)}>
      <div className="hw-rec-spotlight__head">
        <div className="hw-rec-spotlight__copy">
          <div className="hw-rec-spotlight__byline">
            <span>Curated by </span>
            {list.curator_url ? (
              <a href={list.curator_url}>{decode(list.curator_name)}</a>
            ) : (
              <b>{decode(list.curator_name)}</b>
            )}
            <span> · {stories.length} {stories.length === 1 ? "story" : "stories"}</span>
          </div>
          <h2 className="st">{decode(list.title)}</h2>
          {list.description ? <p className="hw-rec-spotlight__desc">{decode(list.description)}</p> : null}
        </div>
        <div className="hw-rec-spotlight__actions">
          <button type="button" className="cbtn pri" onClick={copyLink}>
            {copied ? "Link copied" : "Copy share link"}
          </button>
          <a className="cbtn" href="/collections/">
            All Collections
          </a>
        </div>
      </div>
      {stories.length ? (
        <div className="shelf clay-rail" style={SHELF_VARS}>
          <ShelfRail label={decode(list.title)} decor={<><HomeShelfCorners compact /><HomeShelfLedgeDecor /></>}>
            <div className="rail-track">
              <div className="books books--cin">
                {stories.map((s) => {
                  const recNote = notes[String(s.id)] || "";
                  return (
                    <div className="bk-col" key={s.id}>
                      <Book card={{ ...s, cloth: undefined }} w={COVER_W} wtrPin />
                      <Cap card={s} stats>
                        {recNote ? <p className="hw-rec-note">“{decode(recNote)}”</p> : null}
                      </Cap>
                    </div>
                  );
                })}
              </div>
              <Plank l={1} lx="30%" className="cplank" />
            </div>
          </ShelfRail>
        </div>
      ) : null}
    </section>
  );
}

function CommunityRecListsSection({ lists }: { lists: PublicRecListDTO[] }) {
  const visible = lists.filter((l) => (l.stories ?? []).some((s) => collectionsStoryVisible(s as CollectionsHeroCard)));
  if (!visible.length) return null;

  return (
    <section className="block hw-rec-grid-sec" aria-label="Community reading lists">
      <Sh title="Community reading lists" />
      <div className="hw-rec-grid">
        {visible.map((list) => {
          const items = (list.stories as CollectionsHeroCard[]).filter(collectionsStoryVisible);
          return (
            <a key={list.id} className="hw-rec-card" href={list.share_url}>
              <span className="hw-rec-stack" aria-hidden="true">
                {items.slice(0, 4).map((story) => (
                  <span key={story.id} className="hw-rec-thumb">
                    <CoverFace s={story} w={56} />
                  </span>
                ))}
              </span>
              <span className="hw-rec-meta">
                <b className="hw-rec-title">{decode(list.title)}</b>
                <span className="hw-rec-sub">
                  Curated by {decode(list.curator_name)} · {items.length} {items.length === 1 ? "story" : "stories"}
                </span>
                {list.description ? <span className="hw-rec-blurb">{decode(list.description)}</span> : null}
              </span>
            </a>
          );
        })}
      </div>
    </section>
  );
}

function RailSection({
  sec,
  promos = [],
  promoRules,
  restUrl,
}: {
  sec: CollectionsH3Section;
  promos?: PromoCardDTO[];
  promoRules?: PromoInsertRules;
  restUrl?: string;
}) {
  const stories = ((sec.stories ?? []) as CollectionsHeroCard[]).filter(collectionsStoryVisible);
  if (!stories.length) return null;
  const statKind = sec.stat_kind || (sec.id === "strongest_fans" ? "fandom_score" : undefined);
  const activePromos = promos.filter((p) => p?.variant === "story" || p?.variant === "external");
  const slots = activePromos.length
    ? insertPromoSlots(stories, activePromos, {
        every: promoRules?.every ?? 5,
        offset: promoRules?.offset ?? 3,
        max: promoRules?.max ?? 2,
        section: promoRules?.section ?? "collections",
      })
    : stories.map((item) => ({ kind: "organic" as const, item }));

  return (
    <section className="block rail-sec" aria-label={sec.title}>
      <Sh title={sec.title}>{sec.href ? <Lnk href={sec.href} /> : null}</Sh>
      <div className="shelf clay-rail" style={SHELF_VARS}>
        <ShelfRail label={sec.title} decor={<><HomeShelfCorners compact /><HomeShelfLedgeDecor /></>}>
          <div className="rail-track">
            <div className="books books--cin">
              {slots.map((slot, i) => {
                if (slot.kind === "promo") {
                  return (
                    <PromoCard
                      key={`cpromo-${slot.item.id}-${i}`}
                      promo={slot.item}
                      layout="shelf"
                      className="bk-col bk-col--promo"
                      surface="collections"
                      restUrl={restUrl}
                    />
                  );
                }
                const s = slot.item;
                return (
                  <div className="bk-col" key={s.id}>
                    <Book card={{ ...s, cloth: undefined }} w={COVER_W} wtrPin />
                    <Cap card={s} stats statKind={statKind}>
                      {s.has_atlas ? <span className="hw-atlas-pill">Interactive Atlas</span> : null}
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

/** Prefer snapshot active genre when it has enough stories; else richest genre. */
function pickSpotlightGenreSlug(
  genres: { slug: string; stories?: CollectionsHeroCard[] }[],
  preferred?: string,
  minStories = 5,
): string {
  const count = (g: { stories?: CollectionsHeroCard[] }) => g.stories?.length ?? 0;
  const preferredHit = genres.find((g) => g.slug === preferred && count(g) >= minStories);
  if (preferredHit) return preferredHit.slug;
  const ranked = [...genres].sort((a, b) => count(b) - count(a));
  return ranked[0]?.slug || preferred || genres[0]?.slug || "";
}

/**
 * Locked Genre Spotlight 04 (Continuous Mantel Spread):
 * Shared brass plank with oversized #1 pick + 4 companion covers.
 * Clicking redirects straight to the story page (no Read/Follow buttons, no repeated lower genre label),
 * and `Open story →` sits right-aligned on #1's stats row.
 */
export function GenreSpotlightH3({ payload }: { payload: CollectionsH3Payload }) {
  const phone = usePhone();
  const spot = payload.genre_spotlight;
  const genres = useMemo(() => {
    return (spot?.genres || [])
      .map((g) => ({
        ...g,
        stories: ((g.stories || []) as CollectionsHeroCard[]).filter(collectionsStoryVisible),
      }))
      .filter((g) => (g.stories?.length ?? 0) > 0);
  }, [spot]);

  const [active, setActive] = useState(() => pickSpotlightGenreSlug(genres, spot?.active_genre || ""));
  const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});

  const featuredByGenre = useMemo(() => {
    const used = new Set<number>();
    const map = new Map<string, CollectionsHeroCard>();
    for (const g of genres) {
      const pool = (g.stories as CollectionsHeroCard[]).filter((s) => !used.has(s.id));
      const pick = pool.find((s) => isRealCover(s.cover)) || pool[0] || g.stories[0];
      if (pick) {
        used.add(pick.id);
        map.set(g.slug, pick);
      }
    }
    return map;
  }, [genres]);

  if (!spot?.genres?.length || !genres.length) return null;

  const onTabKey = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
    let next: number | null = null;
    if (event.key === "Home") next = 0;
    else if (event.key === "End") next = genres.length - 1;
    else if (event.key === "ArrowRight") next = Math.min(genres.length - 1, index + 1);
    else if (event.key === "ArrowLeft") next = Math.max(0, index - 1);
    if (next === null) return;
    event.preventDefault();
    const g = genres[next];
    setActive(g.slug);
    tabRefs.current[g.slug]?.focus();
  };

  const panel = genres.find((g) => g.slug === active) || genres[0];
  const feat = featuredByGenre.get(panel.slug);
  if (!feat) return null;

  const companions = (panel.stories as CollectionsHeroCard[])
    .filter((s) => s.id !== feat.id)
    .slice(0, 4);
  const featTitle = decode(feat.title);
  const featBlurb = feat.excerpt ? overlayBlurb(feat.excerpt) : "";
  const growth7d = Math.max(0, Math.round(Number(panel.stats?.growth_7d) || 0));

  return (
    <section className="block gs-spot-sec" aria-label="Genre spotlight">
      <div className="sh gs-spot-hd">
        <h2 className="st">Genre spotlight</h2>
        <div className="gs-spot-tools">
          <div className="seg genre-seg" role="tablist" aria-label="Genres">
            {genres.map((g, i) => (
              <button
                key={g.slug}
                type="button"
                role="tab"
                id={`gt-${g.slug}`}
                aria-controls={`gp-${g.slug}`}
                aria-selected={panel.slug === g.slug}
                tabIndex={panel.slug === g.slug ? 0 : -1}
                className={panel.slug === g.slug ? "on" : undefined}
                ref={(el) => {
                  tabRefs.current[g.slug] = el;
                }}
                onClick={() => setActive(g.slug)}
                onKeyDown={(e) => onTabKey(e, i)}
              >
                {g.label}
              </button>
            ))}
          </div>
          {panel.browse_url ? <Lnk href={panel.browse_url} label={`All ${panel.label}`} /> : null}
        </div>
      </div>

      <div
        className="gs-well"
        id={`gp-${panel.slug}`}
        role="tabpanel"
        aria-labelledby={`gt-${panel.slug}`}
      >
        {!phone ? <HomeShelfCorners compact /> : null}
        <div className="gs-stage">
          <div className="gs-lead">
            <div className="gs-lead-cov-wrap hw-fx-embers hw-fx-embers--dramatic">
              <EmberLayer dramatic />
              <a className="gs-lead-cov" href={feat.url || "#"} aria-label={featTitle}>
                <CoverFace s={feat} w={218} priority />
              </a>
            </div>
            <div className="gs-lead-copy">
              <div className="crown-open">
                <span className="cr-ico">
                  <CrownIcon />
                </span>
                <b className="cr-no">No. 1</b>
                <span className="cr-dot" aria-hidden="true">·</span>
                <span className="cr-gn">{panel.label}</span>
                {growth7d > 0 ? (
                  <>
                    <span className="cr-dot" aria-hidden="true">·</span>
                    <span className="gs-lead-growth">+{compactNum(growth7d)} this week</span>
                  </>
                ) : null}
              </div>
              <h3>
                <a href={feat.url || "#"}>{featTitle}</a>
              </h3>
              {featBlurb ? <p className="gs-lead-blurb">{featBlurb}</p> : null}
              <CapStats card={feat} />
              <div className="tr1-lead-act">
                <a className="tr1-lead-btn" href={feat.chapter_url || feat.url || "#"}>
                  <OpenBookIcon />
                  Start reading
                </a>
              </div>
            </div>
          </div>

          {companions.length && !phone ? (
            <div className="gs-rest">
              {companions.map((s) => (
                <a className="gs-cov" href={s.url || "#"} key={s.id} aria-label={decode(s.title)}>
                  <CoverFace s={s} w={168} />
                </a>
              ))}
            </div>
          ) : null}
        </div>

        {!phone ? (
          <Plank l={1} lx="30%" className="cplank gs-plank">
            <HomeShelfLedgeDecor />
          </Plank>
        ) : null}

        {companions.length && phone ? (
          <div className="gs-phone-rail" aria-label={`More in ${panel.label}`}>
            {companions.map((s) => (
              <a className="gs-phone-card" href={s.url || "#"} key={s.id}>
                <span className="gs-phone-cov">
                  <CoverFace s={s} w={128} />
                </span>
                <b className="gs-phone-title">{decode(s.title)}</b>
                <CapStats card={s} />
              </a>
            ))}
          </div>
        ) : null}

        {companions.length && !phone ? (
          <div className="gs-under">
            <div className="gs-under-spacer" aria-hidden="true" />
            <div className="gs-a-meta">
              {companions.map((s) => (
                <div className="gs-cm" key={s.id}>
                  <a className="gs-cm-link" href={s.url || "#"}>
                    <b>{decode(s.title)}</b>
                  </a>
                  <CapStats card={s} />
                </div>
              ))}
            </div>
          </div>
        ) : null}
      </div>
    </section>
  );
}

export function CollectionsH3({
  h3,
  wantToRead = null,
  activeRecList = null,
  publicRecLists = [],
  promos = [],
  promoRules,
  becauseYouRead = null,
}: Props) {
  const boot = getWpCollectionsBootstrap();
  const pageRef = useRef<HTMLDivElement | null>(null);
  useCinematicViewport(pageRef);

  useEffect(() => {
    const html = document.documentElement;
    html.classList.add("hw-h3-home");
    const on = () => html.classList.toggle("hw-h3-scrolled", window.scrollY > 8);
    on();
    window.addEventListener("scroll", on, { passive: true });
    const t = currentTheme();
    html.setAttribute("data-hw-palette", t);
    html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    return () => {
      window.removeEventListener("scroll", on);
      html.classList.remove("hw-h3-home", "hw-h3-scrolled");
    };
  }, []);

  const shelfBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }),
    [boot],
  );
  const initialWtrIds = useMemo(() => {
    const ids = Array.isArray(wantToRead?.ids) ? wantToRead.ids : [];
    const fromItems = Array.isArray(wantToRead?.items) ? wantToRead.items.map((i) => i.id) : [];
    return [...new Set([...ids, ...fromItems].map(Number).filter((id) => id > 0))];
  }, [wantToRead]);

  return (
    <H3ShelfProvider value={{ boot: shelfBoot }}>
      <HubWantToReadProvider
        loggedIn={Boolean(boot.loggedIn)}
        loginUrl={boot.loginUrl || "/wp-login.php"}
        boot={shelfBoot}
        initialIds={initialWtrIds}
      >
        <StoryModalProvider>
          <div className="hw-h3 hw-shelf-host" data-hw-collections="h3-9c">
            <div className="page" ref={pageRef}>
              <div className="W">
                {activeRecList ? <ActiveRecListSection list={activeRecList} /> : null}
                <CollectionsTrending
                  boards={h3.hero_boards}
                  items={h3.trending as CollectionsHeroCard[]}
                  href={h3.trending_href || ""}
                />
                <GenreSpotlightH3 payload={h3} />
                <BecauseYouReadSection
                  becauseYouRead={becauseYouRead}
                  loggedIn={Boolean(boot.loggedIn)}
                  restUrl={boot.restUrl}
                  restNonce={boot.restNonce}
                />
                {(() => {
                  const firstRailId = (h3.sections || []).find((s) => s.type === "rail")?.id ?? "";
                  return (h3.sections || []).map((sec) => {
                    if (sec.type === "rail") {
                      const attachPromos = sec.id === firstRailId && promos.length > 0;
                      return (
                        <RailSection
                          key={sec.id}
                          sec={sec}
                          promos={attachPromos ? promos : undefined}
                          promoRules={attachPromos ? promoRules : undefined}
                          restUrl={boot.restUrl}
                        />
                      );
                    }
                    return null;
                  });
                })()}
                {publicRecLists.length ? <CommunityRecListsSection lists={publicRecLists} /> : null}
              </div>
            </div>
          </div>
        </StoryModalProvider>
      </HubWantToReadProvider>
    </H3ShelfProvider>
  );
}