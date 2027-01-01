/** Dedicated mobile Home composition (≤767px portrait & short touch landscape). */
import { useCallback, useMemo, useRef, useState, type TouchEvent } from "react";
import { fireAdClickBeacon, PromoCard, useAdViewabilityBeacon, type PromoCardDTO } from "../../../components/PromoCard";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { insertPromoSlots } from "../../../lib/insertPromoSlots";
import type { CardDTO } from "../../../types/card";
import type { HomePayload } from "../../../types/home";
import { FollowGlyph, FollowingGlyph } from "../../../shared/h3/icons";
import { CoverFace, formatCompact } from "../../../shared/h3/shelf";
import { useWantToReadKit } from "../../../shared/h3/wantToReadKit";
import { BecauseYouReadSection } from "./BecauseYouReadSection";
import { decode, tidyCaps, type H3Genre, type H3HeroMeta, type H3Story } from "./h3data";
import { exploreUrl, homeUrl } from "./homeH3Urls";

type Props = {
  payload: HomePayload;
  heroStories: H3Story[];
  heroMeta: Record<string, H3HeroMeta>;
  genres: H3Genre[];
  storiesMap: Record<string, H3Story>;
  newWeek: CardDTO[];
  promos?: PromoCardDTO[];
  trending: CardDTO[];
  trendingRanked: boolean;
  latestAll: CardDTO[];
  latestFollowed: CardDTO[];
  loggedIn: boolean;
  loginUrl: string;
  restUrl?: string;
  restNonce?: string;
};

const clean = (raw?: string | null) => decode(raw).replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();

export function HomeMobile({
  payload,
  heroStories,
  heroMeta,
  genres,
  storiesMap,
  newWeek,
  promos = [],
  trending,
  trendingRanked,
  latestAll,
  latestFollowed,
  loggedIn,
  loginUrl,
  restUrl,
  restNonce,
}: Props) {
  const kit = useWantToReadKit();
  const [idx, setIdx] = useState(0);
  const [genreSlug, setGenreSlug] = useState("");
  const [updTab, setUpdTab] = useState<"all" | "following">("all");
  const touchX = useRef<number | null>(null);

  const cont = useMemo(() => {
    const arr = payload.continue_items?.length ? payload.continue_items : payload.continue ? [payload.continue] : [];
    return arr.find((c) => c && !c.is_dummy && c.title?.trim()) || null;
  }, [payload.continue, payload.continue_items]);

  const gTabs = useMemo(() => {
    const all = Object.values(storiesMap);
    return genres
      .map((g) => {
        const ids = g.ids?.length ? g.ids : [g.top, ...(g.flats || [])].filter((id) => id > 0);
        let picks = [...new Set(ids)].map((id) => storiesMap[String(id)]).filter(Boolean).slice(0, 8);
        if (!picks.length) picks = all.filter((s) => s.genres?.some((t) => t.slug === g.slug)).slice(0, 8);
        return { genre: g, picks: picks as unknown as CardDTO[] };
      })
      .filter((x) => x.picks.length)
      .slice(0, 8);
  }, [genres, storiesMap]);

  const total = Math.min(heroStories.length, 7);
  const cur = total ? ((idx % total) + total) % total : 0;
  const hero = heroStories[cur];
  const hm = hero ? heroMeta[String(hero.id)] : undefined;
  const heroSponsored = Boolean(hero && (hero.sponsored || (hero.campaign_id && hero.campaign_id > 0) || hero.imp_token));
  const curGenre = gTabs.find((t) => t.genre.slug === genreSlug) ?? gTabs[0];
  const updates = updTab === "following" ? latestFollowed : latestAll;
  const pr = payload.prompt;
  const baseEx = exploreUrl();

  const heroImpToken = heroSponsored ? String(hero?.imp_token || "") : "";
  const heroClickToken = heroSponsored ? String(hero?.click_token || "") : "";
  const heroBeaconRef = useAdViewabilityBeacon(heroImpToken || undefined, { surface: "home", restUrl });

  const onHeroSponsoredClick = useCallback(() => {
    if (!heroClickToken) return;
    fireAdClickBeacon(heroClickToken, { surface: "home", restUrl });
  }, [heroClickToken, restUrl]);

  const bmkBtn = (card: CardDTO, cls: string, iconOnly = true) => {
    if (!kit?.active || card.id <= 0 || card.is_dummy) return null;
    const on = kit.isSaved(card.id);
    return (
      <button
        type="button"
        className={`${cls}${on ? " is-on" : ""}`}
        aria-pressed={on}
        aria-label={on ? `Saved ${decode(card.title)}` : `Save ${decode(card.title)}`}
        disabled={kit.isBusy(card.id)}
        onClick={(e) => {
          e.preventDefault();
          e.stopPropagation();
          kit.toggle(card);
        }}
      >
        {iconOnly ? (on ? <FollowingGlyph /> : <FollowGlyph />) : <>{on ? <FollowingGlyph /> : <FollowGlyph />}<span>{on ? "Saved" : "Follow"}</span></>}
      </button>
    );
  };

  const renderRail = (title: string, href: string, hrefLabel: string, items: CardDTO[], railPromos?: PromoCardDTO[]) => {
    if (!items.length) return null;
    const slots = railPromos?.length
      ? insertPromoSlots(items.slice(0, 10), railPromos, { every: 4, offset: 3, max: 2, section: "home_mobile" })
      : items.slice(0, 10).map((item) => ({ kind: "organic" as const, item }));
    return (
      <section className="hw-mob-sec" aria-label={title}>
        <div className="hw-mob-sec__head">
          <h2 className="hw-mob-sec__title">{title}</h2>
          <a className="hw-mob-see-all" href={href}>{hrefLabel} ›</a>
        </div>
        <div className="hw-mob-rail">
          {slots.map((slot, i) => {
            if (slot.kind === "promo") {
              return (
                <PromoCard
                  key={`mpromo-${slot.item.id}-${i}`}
                  promo={slot.item}
                  layout="shelf"
                  className="hw-mob-card hw-mob-promo-slot"
                  surface="home"
                  restUrl={restUrl}
                />
              );
            }
            const s = slot.item;
            const rt = Number(s.rating || 0);
            const ch = Math.max(0, Math.round(Number(s.chapters) || 0));
            return (
              <a key={s.id} className="hw-mob-card" href={s.url}>
                <div className="hw-mob-card__cov">
                  <CoverFace s={s} w={106} />
                  {bmkBtn(s, "hw-mob-pin")}
                </div>
                <span className="hw-mob-card__title">{decode(s.title)}</span>
                <span className="hw-mob-card__meta">
                  {rt > 0 ? <span className="hw-mob-star">★ {rt.toFixed(1)}</span> : null}
                  {rt > 0 && ch > 0 ? <span>·</span> : null}
                  {ch > 0 ? <span>{ch} ch</span> : rt <= 0 && s.views > 0 ? <span>{formatCompact(s.views)} views</span> : null}
                </span>
                {s.has_atlas ? <span className="hw-atlas-pill">Interactive Atlas</span> : null}
              </a>
            );
          })}
        </div>
      </section>
    );
  };

  const onSwipeStart = (e: TouchEvent<HTMLElement>) => { touchX.current = e.touches[0]?.clientX ?? null; };
  const onSwipeEnd = (e: TouchEvent<HTMLElement>) => {
    if (touchX.current === null || total <= 1) return;
    const dx = (e.changedTouches[0]?.clientX ?? touchX.current) - touchX.current;
    touchX.current = null;
    if (Math.abs(dx) >= 40) setIdx((i) => (((i + (dx < 0 ? 1 : -1)) % total) + total) % total);
  };

  const arena = String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  const pct = cont ? Math.max(0, Math.min(100, Math.round(Number(cont.progress) || 0))) : 0;

  return (
    <div className="hw-mob-home">
      {cont ? (
        <div className="hw-mob-continue">
          <a className="hw-mob-continue__cov" href={cont.url} aria-label={decode(cont.title)}>
            {cont.cover ? <img src={cont.cover} alt="" /> : null}
          </a>
          <a className="hw-mob-continue__mid" href={cont.url}>
            <span className="hw-mob-continue__title">{decode(cont.title)}</span>
            <span className="hw-mob-continue__sub">{cont.last_chapter ? `${tidyCaps(decode(cont.last_chapter))} · ` : ""}{pct}%</span>
            <span className="hw-mob-prog" aria-hidden="true"><i style={{ width: `${pct}%` }} /></span>
          </a>
          <a className="hw-mob-resume" href={cont.url}>Resume</a>
        </div>
      ) : null}

      {hero ? (
        <section ref={heroBeaconRef} className="hw-mob-hero-wrap" aria-label="Featured stories" onTouchStart={onSwipeStart} onTouchEnd={onSwipeEnd}>
          <div className="hw-mob-hero">
            <a className="hw-mob-hero__cov" href={hero.url} aria-label={decode(hero.title)} onClick={onHeroSponsoredClick}>
              <CoverFace s={hero} w={96} priority />
            </a>
            <div className="hw-mob-hero__copy">
              {heroSponsored ? <span className="hw-mob-sponsored">{decode(hero.sponsor_label || "Sponsored")}</span> : null}
              <h1 className="hw-mob-hero__title"><a href={hero.url} onClick={onHeroSponsoredClick}>{decode(hero.title)}</a></h1>
              {hero.author ? <div className="hw-mob-hero__au">by {decode(hero.author)}</div> : null}
              <div className="hw-mob-hero__meta">
                {Number(hero.rating) > 0 ? <span className="hw-mob-star">★ {Number(hero.rating).toFixed(1)}</span> : null}
                {Number(hm?.chapter_count || hero.chapters) > 0 ? <span>· {Math.round(Number(hm?.chapter_count || hero.chapters))} ch</span> : null}
                {(hero.genres?.[0]?.name || hero.genre) ? <span className="hw-mob-pill-mini">{decode(hero.genres?.[0]?.name || hero.genre)}</span> : null}
              </div>
              {(hero.hook || hero.excerpt) ? <p className="hw-mob-hero__desc">{clean(hero.hook || hero.excerpt)}</p> : null}
            </div>
          </div>
          <div className="hw-mob-hero__acts">
            <a className="hw-mob-btn-pri" href={(heroSponsored && hero.read_now_url) || hm?.read_url || hero.url || "#"} onClick={onHeroSponsoredClick}>{hm?.opened ? "Continue Reading" : "Start Reading"}</a>
            {bmkBtn(hero as unknown as CardDTO, "hw-mob-btn-sec", false)}
          </div>
          {total > 1 ? (
            <div className="hw-mob-dots" role="tablist" aria-label="Featured slides">
              {heroStories.slice(0, total).map((s, i) => (
                <button key={s.id} type="button" role="tab" aria-selected={i === cur} aria-label={`Slide ${i + 1}`} className={`hw-mob-dot${i === cur ? " is-on" : ""}`} onClick={() => setIdx(i)} />
              ))}
            </div>
          ) : null}
        </section>
      ) : null}

      {renderRail("New this week", baseEx, "See all", newWeek, promos)}

      <BecauseYouReadSection
        becauseYouRead={payload.because_you_read}
        forYou={payload.for_you}
        loggedIn={loggedIn}
        restUrl={restUrl}
        restNonce={restNonce}
        mobile
      />

      {curGenre ? (
        <section className="hw-mob-sec hw-mob-sec--genres" aria-label="Browse by genre">
          <div className="hw-mob-chips" role="tablist" aria-label="Story genres">
            {gTabs.map(({ genre: g }) => (
              <button key={g.slug} type="button" role="tab" aria-selected={g.slug === curGenre.genre.slug} className={`hw-mob-chip${g.slug === curGenre.genre.slug ? " is-on" : ""}`} onClick={() => setGenreSlug(g.slug)}>
                {decode(g.name)}
              </button>
            ))}
          </div>
          {renderRail(
            decode(curGenre.genre.name),
            curGenre.genre.url || `${baseEx}${baseEx.includes("?") ? "&" : "?"}genre=${encodeURIComponent(curGenre.genre.slug)}`,
            `Explore ${decode(curGenre.genre.name)}`,
            curGenre.picks,
          )}
        </section>
      ) : null}

      {trending.length ? (
        <section className="hw-mob-sec" aria-label={trendingRanked ? "Trending" : "Popular"}>
          <div className="hw-mob-sec__head">
            <h2 className="hw-mob-sec__title">{trendingRanked ? "Trending" : "Popular"}</h2>
            <a className="hw-mob-see-all" href={trendingRanked ? homeUrl("collections/trending/") : homeUrl("collections/")}>Top chart ›</a>
          </div>
          <div className="hw-mob-ranks">
            {trending.slice(0, 5).map((s, i) => (
              <div key={s.id} className="hw-mob-rank-row">
                <span className={`hw-mob-rank-num${i < 3 ? " is-top" : ""}`}>{i + 1}</span>
                <a className="hw-mob-thumb" href={s.url} aria-label={decode(s.title)}><CoverFace s={s} w={48} /></a>
                <a className="hw-mob-rank-info" href={s.url}>
                  <span className="hw-mob-rank-title">{decode(s.title)}</span>
                  <span className="hw-mob-rank-sub">{decode(s.author)}{s.genre ? ` · ${decode(s.genre)}` : ""}</span>
                  <span className="hw-mob-rank-stats">
                    {Number(s.rating) > 0 ? <span className="hw-mob-star">★ {Number(s.rating).toFixed(1)}</span> : null}
                    {s.views > 0 ? <span>{formatCompact(s.views)} views</span> : null}
                    {Number(s.chapters) > 0 ? <span>{Math.round(Number(s.chapters))} ch</span> : null}
                  </span>
                </a>
                {bmkBtn(s, "hw-mob-bmk")}
              </div>
            ))}
          </div>
        </section>
      ) : null}

      {latestAll.length || latestFollowed.length ? (
        <section className="hw-mob-sec" aria-label="Latest updates">
          <div className="hw-mob-sec__head">
            <h2 className="hw-mob-sec__title">Latest updates</h2>
            <div className="hw-mob-seg" role="group" aria-label="Filter updates">
              <button type="button" className={updTab === "all" ? "is-on" : undefined} aria-pressed={updTab === "all"} onClick={() => setUpdTab("all")}>All</button>
              <button type="button" className={updTab === "following" ? "is-on" : undefined} aria-pressed={updTab === "following"} onClick={() => (loggedIn ? setUpdTab("following") : (window.location.href = loginUrl || "/wp-login.php"))}>Following</button>
            </div>
          </div>
          {updates.length ? (
            <div className="hw-mob-ranks">
              {updates.slice(0, 5).map((s) => (
                <div key={s.id} className="hw-mob-upd-row">
                  <a className="hw-mob-thumb hw-mob-thumb--sm" href={s.chapter_url || s.url} aria-label={decode(s.title)}><CoverFace s={s} w={42} /></a>
                  <div className="hw-mob-rank-info">
                    <a className="hw-mob-rank-title" href={s.url}>{decode(s.title)}</a>
                    <div className="hw-mob-rank-sub">
                      {s.last_chapter ? <a href={s.chapter_url || s.url}>{tidyCaps(decode(s.last_chapter))}</a> : null}
                      {s.updated_label ? <span>{s.last_chapter ? " · " : ""}{s.updated_label}</span> : null}
                    </div>
                  </div>
                  {bmkBtn(s, "hw-mob-bmk")}
                </div>
              ))}
            </div>
          ) : (
            <p className="hw-mob-empty">{updTab === "following" ? "No updates from followed stories." : "No updates yet."}</p>
          )}
        </section>
      ) : null}

      {pr?.title?.trim() ? (
        <section className="hw-mob-prompt" aria-label="Weekly prompt">
          <div className="hw-mob-prompt__top">
            <span className="hw-mob-prompt__kicker">Weekly prompt</span>
            {pr.time_remaining ? <span className="hw-mob-prompt__time">{decode(pr.time_remaining)}</span> : null}
          </div>
          <h2 className="hw-mob-prompt__title">{decode(pr.title)}</h2>
          <div className="hw-mob-prompt__foot">
            <span>{Number(pr.participants) > 0 ? `${Math.round(Number(pr.participants))} entries` : ""}</span>
            <a className="hw-mob-see-all" href={pr.has_active ? pr.url || arena : pr.prompt_url || pr.past_url || pr.url || arena}>Open prompt ›</a>
          </div>
        </section>
      ) : null}
    </div>
  );
}
