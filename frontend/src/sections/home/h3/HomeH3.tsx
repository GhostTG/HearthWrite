/**
 * H3 homepage — cinematic layout.
 * Order: S hero · New this week (+ Sponsored) · Trending · Weekly prompt + Latest updates split row ·
 * Story shelf · footer. Top genres / Quick reads / Author Collections removed from Home.
 * Follow never Like; overlays stay inside the cover.
 */
import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useRef, useState, type ReactNode } from "react";
import type { PromoCardDTO } from "../../../components/PromoCard";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { insertPromoSlots } from "../../../lib/insertPromoSlots";
import type { CardDTO } from "../../../types/card";
import type { HomePayload, PromptDTO } from "../../../types/home";
import { HeroCinematic } from "./HeroCinematic";
import {
  decode,
  randInt,
  real,
  rng,
  tidyCaps,
  type H3Payload,
  type H3Story,
} from "./h3data";

import { currentTheme } from "../../../shared/h3/reader-theme";
import { SiteFooterH3 } from "../../../shared/h3/footer";
import { Plank } from "../../../shared/h3/icons";
import { FollowPill as FollowPillKit } from "../../../shared/h3/follow-pill";
import { ShelfSpine } from "../../../shared/h3/spine";
import { HubWantToReadProvider } from "../../../shared/h3/hubWantToRead";
import { Book, Cap, CoverFace, H3ShelfProvider, Lnk, ShelfRail, SHELF_VARS } from "../../../shared/h3/shelf";
import { StoryModalProvider } from "../../../shared/story-modal";
import "../../../tokens/h3-home.css";
import "./home-h3.css";
import "./home-cinematic.css";
import "./home-cinematic-rails.css";

/** Cinematic face-out covers are 156×234 (Home + Collections rails). Shared kit default remains 144. */
const COVER_W = 156;
const CIN_SHELF_VARS = { ...SHELF_VARS, ["--cw" as string]: `${COVER_W}px`, ["--sg" as string]: "24px" } as typeof SHELF_VARS;

type Props = { payload: HomePayload & { h3?: H3Payload } };

/* ---------------- shared context ---------------- */

type Ctx = {
  h3: H3Payload;
  opened: Set<number>;
  boot: ReturnType<typeof getWpBootstrap>;
};
const H3Ctx = createContext<Ctx | null>(null);
function useH3(): Ctx {
  const c = useContext(H3Ctx);
  if (!c) throw new Error("H3 context missing");
  return c;
}

function homeUrl(path = ""): string {
  const base = (getWpBootstrap().homeUrl || "/").replace(/\/?$/, "/");
  return base + path.replace(/^\//, "");
}
function exploreUrl(): string {
  return String(getWpBootstrap().exploreUrl || homeUrl("explore/"));
}

/** Real member follow (hw_social_follow_toggle). Imported authors have no pill. */
function FollowPill({ uid, name }: { uid: number; name: string }) {
  const { h3, boot } = useH3();
  const st = h3.follow[String(uid)];
  if (!st?.followable) return null;
  return (
    <FollowPillKit
      uid={uid}
      name={name}
      followable
      following={Boolean(st.following)}
      loggedIn={h3.logged_in}
      loginUrl={h3.login_url}
      boot={boot}
    />
  );
}
/* ---------------- New this week / Trending / Prompt / Latest updates ---------------- */

function promptViewLink(p: PromptDTO): string {
  if (p.has_active) return p.url || String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  return p.prompt_url || p.past_url || p.url || String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
}

/**
 * Arena write view (`?hw_arena_view=write`) with prompt preselected when known.
 * Show whenever the band has a prompt id (active or latest archive) — mockup dual CTAs.
 */
function promptWriteLink(p: PromptDTO): string {
  const id = Number(p.prompt_id) || 0;
  if (!p.has_active && id <= 0) return "";
  const base = String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  try {
    const u = new URL(base, typeof window !== "undefined" ? window.location.origin : "https://hearthwrite.local");
    u.searchParams.set("hw_arena_view", "write");
    if (id > 0) u.searchParams.set("hw_arena_prompt", String(id));
    return `${u.pathname}${u.search}${u.hash}`;
  } catch {
    const q = id > 0 ? `hw_arena_view=write&hw_arena_prompt=${id}` : "hw_arena_view=write";
    return `${base}${base.includes("?") ? "&" : "?"}${q}`;
  }
}

function FaceRail({
  label,
  title,
  href,
  items,
  ranks = false,
  first = false,
}: {
  label: string;
  title: string;
  href: string;
  items: CardDTO[];
  ranks?: boolean;
  first?: boolean;
}) {
  if (items.length < 4) return null;
  return (
    <section className={`sec${first ? " first" : ""}`} aria-label={title}>
      <div className="sh">
        <h2 className="st">{title}</h2>
        <Lnk href={href} />
      </div>
      <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
        <ShelfRail label={label}>
          <div className="rail-track">
            <div className="books books--cin books--fit-h">
              {items.map((s, i) => (
                <FitCol key={s.id}>
                  <Book card={s} w={COVER_W} rank={ranks ? i + 1 : undefined} />
                  <Cap card={s} stats />
                </FitCol>
              ))}
            </div>
            <Plank l={1} lx="30%" className="cplank" />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

function promoCopy(p: PromoCardDTO) {
  const raw = p as PromoCardDTO & { cta_label?: string; sponsor_label?: string };
  const sponsor = decode(raw.sponsorLabel || raw.sponsor_label || "Sponsored");
  const title = decode(raw.title || "") || sponsor;
  const excerpt = decode(raw.excerpt || "");
  const cta = decode(raw.ctaLabel || raw.cta_label || "");
  return { title, excerpt, cta, sponsor, url: raw.url || exploreUrl(), cover: raw.cover || "" };
}

/** Geometric book mark from the locked ad card (chrome, not a cover). */
function AdMark() {
  return (
    <svg className="adart" viewBox="0 0 120 120" aria-hidden="true">
      <rect x="30" y="18" width="60" height="84" rx="4" fill="none" stroke="currentColor" strokeWidth="3" />
      <path d="M42 40h36M42 52h36M42 64h24" stroke="currentColor" strokeWidth="3" />
      <rect x="24" y="24" width="8" height="72" fill="currentColor" opacity="0.35" />
    </svg>
  );
}

/** Column width follows the cover. Flex max-content collapses here, so the frame's used width is copied onto the column. */
function FitCol({ children }: { children: ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    const col = ref.current;
    if (!col) return;
    const size = () => {
      const img = col.querySelector<HTMLImageElement>(".cov img");
      const box = col.querySelector<HTMLElement>(".cov, .adcv");
      const imgW = img && img.naturalWidth > 0 ? img.getBoundingClientRect().width : 0;
      const w = imgW > 1 ? imgW : box?.getBoundingClientRect().width || 0;
      if (w > 40) {
        const px = `${Math.round(w)}px`;
        col.style.width = px;
        col.style.flexBasis = px;
      }
    };
    size();
    const img = col.querySelector("img");
    img?.addEventListener("load", size);
    return () => img?.removeEventListener("load", size);
  }, []);
  return (
    <div className="fit-col" ref={ref}>
      {children}
    </div>
  );
}

function NewThisWeek({ items, promos }: { items: CardDTO[]; promos: PromoCardDTO[] }) {
  if (items.length < 4) return null;
  // Slot 6 (after 5 organics): Sponsored card when ads placement returns a home unit.
  // Height-locked covers (shared .books--fit-h); caption sits in the same column as its cover.
  const mixed = insertPromoSlots(items, promos, { offset: 5, every: 1, max: 1 });
  return (
    <section className="sec first" aria-label="New this week">
      <div className="sh">
        <h2 className="st">New this week</h2>
        <Lnk href={exploreUrl()} label="See all" />
      </div>
      <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
        <ShelfRail label="New this week">
          <div className="rail-track">
            <div className="books books--cin books--fit-h">
              {mixed.map((slot, i) => {
                if (slot.kind === "promo") {
                  const ad = promoCopy(slot.item);
                  return (
                    <FitCol key={`promo-${slot.item.id}-${i}`}>
                      <div className="bk cin-ad">
                        <a className="adcv" href={ad.url} aria-label={ad.title}>
                          <span className="adtag">Ad</span>
                          {ad.cover ? (
                            <img className="adart" src={ad.cover} alt="" loading="lazy" decoding="async" />
                          ) : (
                            <AdMark />
                          )}
                          <span className="adtx">
                            <b>{ad.title}</b>
                            {ad.excerpt ? <span>{ad.excerpt}</span> : null}
                          </span>
                          {ad.cta ? <span className="adbtn">{ad.cta}</span> : null}
                        </a>
                      </div>
                      <div className="cap ad-cap">
                        <div className="t">
                          <a href={ad.url} title={ad.title}>
                            {ad.title}
                          </a>
                        </div>
                        <div className="r sp">{ad.sponsor}</div>
                      </div>
                    </FitCol>
                  );
                }
                const s = slot.item;
                return (
                  <FitCol key={s.id}>
                    <Book card={s} w={COVER_W} />
                    <Cap card={s} />
                  </FitCol>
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

/**
 * Compact Weekly Prompt clay slab (W1c): title + theme chip inside the ember card.
 * Cream "Write to this prompt" with dark ink; cream "View prompt" link. Real meta only.
 */
function PromptBand({ prompt }: { prompt?: PromptDTO }) {
  if (!prompt || !(prompt.title || "").trim()) return null;
  const body = decode((prompt.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  const showBody = body !== "" && !/will appear here soon/i.test(body);
  const viewHref = promptViewLink(prompt);
  const writeHref = promptWriteLink(prompt);
  const tag = decode(prompt.theme || "");
  return (
    <div className="pcol">
      <div className="pc1">
        <h2 className="cst">Weekly prompt</h2>
        {tag ? <span className="ptag">{tag}</span> : null}
      </div>
      <h3 className="ptitle">{decode(prompt.title)}</h3>
      {showBody ? <p className="pexcerpt">{body}</p> : null}
      {writeHref || viewHref ? (
        <div className="pb3">
          {writeHref ? (
            <a className="pbtn" href={writeHref}>
              Write to this prompt
            </a>
          ) : null}
          {viewHref ? (
            <a className="plk" href={viewHref}>
              View prompt
              <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
                <path d="M3 8h10M9 4l4 4-4 4" />
              </svg>
            </a>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

type UpdateCard = CardDTO & { cloth?: [string, string] };
type UpdatesTab = "all" | "following";

/** Dense Latest updates rows (W1c): cover · title · chapter · Follow. No CapStats / WTR pins. */
function LatestUpdatesList({ items, emptyMessage }: { items: UpdateCard[]; emptyMessage?: string }) {
  if (!items.length) {
    return (
      <div className="ublk">
        <p className="u-empty">{emptyMessage || "No updates yet."}</p>
      </div>
    );
  }
  const rows = items.slice(0, 4);
  const pairs: UpdateCard[][] = [];
  for (let i = 0; i < rows.length; i += 2) pairs.push(rows.slice(i, i + 2));
  return (
    <div className="ublk">
      <div className="ulist ugrid2">
        {pairs.map((pair) => (
          <div className="u8row" key={pair.map((s) => s.id).join("-")}>
            {pair.map((s) => (
              <div className="u8" key={s.id}>
                <a className="uth ccv th" href={s.chapter_url || s.url} aria-label={decode(s.title)}>
                  <CoverFace s={s} w={48} />
                </a>
                <div className="um m">
                  <a className="ut t" href={s.url}>
                    {decode(s.title)}
                  </a>
                  {s.last_chapter ? (
                    <a className="uc c" href={s.chapter_url || s.url}>
                      {tidyCaps(decode(s.last_chapter))}
                    </a>
                  ) : null}
                </div>
                {s.author_id ? <FollowPill uid={s.author_id} name={s.author || ""} /> : null}
              </div>
            ))}
          </div>
        ))}
      </div>
    </div>
  );
}

/** Equal-height split (~1/3 prompt · 2/3 updates). Shared titles; Following/All seg. */
function PromptUpdatesSplit({
  prompt,
  all,
  followed,
}: {
  prompt?: PromptDTO;
  all: UpdateCard[];
  followed: UpdateCard[];
}) {
  const { h3 } = useH3();
  const loggedIn = Boolean(h3.logged_in);
  const loginUrl = h3.login_url || "/wp-login.php";
  const [tab, setTab] = useState<UpdatesTab>("all");
  const hasPrompt = Boolean(prompt?.title?.trim());
  const hasAny = all.length > 0 || followed.length > 0 || hasPrompt;
  if (!hasAny) return null;

  const items = tab === "following" ? followed : all;
  const emptyMessage =
    tab === "following" ? "No updates from followed stories." : "No updates yet.";

  return (
    <section className="sec cin-split" id="upd" aria-label="Latest updates and weekly prompt">
      <div className="cin-split__updates ul">
        <div className="sh csh">
          <h2 className="st cst">Latest updates</h2>
          <div className="cin-split__updates-tools cshr">
            <div className="seg clay" role="group" aria-label="Filter latest updates">
              <button
                type="button"
                className={tab === "all" ? "on" : undefined}
                aria-pressed={tab === "all"}
                onClick={() => setTab("all")}
              >
                All
              </button>
              <button
                type="button"
                className={tab === "following" ? "on" : undefined}
                aria-pressed={tab === "following"}
                onClick={() => {
                  if (!loggedIn) {
                    window.location.href = loginUrl;
                    return;
                  }
                  setTab("following");
                }}
              >
                Following
              </button>
            </div>
            <Lnk href={exploreUrl()} label="See all" />
          </div>
        </div>
        <LatestUpdatesList items={items} emptyMessage={emptyMessage} />
      </div>
      {hasPrompt ? (
        <div className="cin-split__prompt">
          <PromptBand prompt={prompt} />
        </div>
      ) : null}
    </section>
  );
}

/* ---------------- Story shelf ---------------- */

const SHELF_OPEN = "hw-h3-shelf-open";

/** One open book per shelf; Escape / outside click close. */
function useShelfOpen(key: string) {
  const [openId, setRaw] = useState(0);
  const setOpenId = useCallback(
    (id: number) => {
      setRaw(id);
      if (id) window.dispatchEvent(new CustomEvent(SHELF_OPEN, { detail: key }));
    },
    [key],
  );
  useEffect(() => {
    const other = (e: Event) => {
      if ((e as CustomEvent<string>).detail !== key) setRaw(0);
    };
    window.addEventListener(SHELF_OPEN, other);
    return () => window.removeEventListener(SHELF_OPEN, other);
  }, [key]);
  useEffect(() => {
    if (!openId) return;
    const onDoc = (e: MouseEvent) => {
      if (!(e.target as HTMLElement).closest(".ssi.open")) setRaw(0);
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setRaw(0);
    };
    document.addEventListener("click", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("click", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [openId]);
  return [openId, setOpenId] as const;
}

type SortMode = "date" | "readers" | "genre";

function StoryShelf() {
  const { h3, opened } = useH3();
  const [sort, setSort] = useState<SortMode>("date");
  const [openId, setOpenId] = useShelfOpen("story");

  const all = useMemo(() => {
    const list = h3.order.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[];
    const byReads = (a: H3Story, b: H3Story) => b.readers - a.readers || b.views - a.views || a.title.localeCompare(b.title);
    if (sort === "readers") return [...list].sort(byReads);
    if (sort === "genre") {
      return [...list].sort((a, b) => (a.genre || "~").localeCompare(b.genre || "~") || byReads(a, b));
    }
    return [...list].sort((a, b) => b.published_ts - a.published_ts || b.id - a.id);
  }, [h3, sort]);

  const items = useMemo(
    () =>
      all.map((s) => {
        const r = rng(s.id * 97 + 21);
        const w = randInt(r, 47, 65);
        const h = randInt(r, 220, 256);
        return { s, w, h, cw: Math.round(h / 1.5) };
      }),
    [all],
  );

  if (!all.length) return null;
  const SORTS: { id: SortMode; label: string }[] = [
    { id: "date", label: "Date published" },
    { id: "readers", label: "Most readers" },
    { id: "genre", label: "Genre" },
  ];
  return (
    <section className="sec" aria-label="Story shelf">
      <div className="sh">
        <h2 className="st">Story shelf</h2>
        <div className="shc">
          <div className="seg" role="group" aria-label="Sort the story shelf">
            {SORTS.map((o) => (
              <button
                key={o.id}
                type="button"
                aria-pressed={sort === o.id}
                className={sort === o.id ? "on" : undefined}
                onClick={() => {
                  setOpenId(0);
                  setSort(o.id);
                }}
              >
                {o.label}
              </button>
            ))}
          </div>
          <Lnk href={exploreUrl()} />
        </div>
      </div>
      <div className="shelf ssh clay-rail">
        <ShelfRail label="Story shelf spines" className="rail ssclip cspr">
          <div className="rail-track">
            <div className="ssrow">
              {items.map(({ s, w, h, cw }) => (
                <ShelfSpine key={s.id} s={s} w={w} h={h} cw={cw} isOpen={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
              ))}
            </div>
            <Plank l={0.42} lx="50%" className="cplank" />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/* ---------------- footer ---------------- */

function Footer() {
  const { h3 } = useH3();
  return <SiteFooterH3 homeHref={homeUrl()} links={h3.footer || []} />;
}

/* ---------------- page ---------------- */

export function HomeH3({ payload }: Props) {
  const h3 = payload.h3;
  const boot = useMemo(() => getWpBootstrap(), []);

  // At scroll 0 the bar is clear (no fill, blur, or hairline). Past 8px the scroll vignette fades in.
  useEffect(() => {
    const html = document.documentElement;
    html.classList.add("hw-h3-home");
    const on = () => html.classList.toggle("hw-h3-scrolled", window.scrollY > 8);
    on();
    window.addEventListener("scroll", on, { passive: true });
    // Re-assert the palette after other chrome scripts ran (they may reset data-hw-scheme).
    const t = currentTheme();
    html.setAttribute("data-hw-palette", t);
    html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
    return () => {
      window.removeEventListener("scroll", on);
      html.classList.remove("hw-h3-home", "hw-h3-scrolled");
    };
  }, []);

  const opened = useMemo(() => new Set((h3?.opened || []).map(Number)), [h3]);
  const ctx = useMemo<Ctx | null>(() => (h3 ? { h3, opened, boot } : null), [h3, opened, boot]);

  const heroStories = useMemo(() => (h3 ? (h3.hero.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[]) : []), [h3]);
  const cloth = useCallback(
    (list?: CardDTO[]) => real(list).map((c) => ({ ...c, cloth: h3?.stories[String(c.id)]?.cloth })),
    [h3],
  );

  const newWeek = cloth(payload.new_this_week);
  const newIds = useMemo(() => new Set(newWeek.map((s) => s.id)), [newWeek]);
  const trendingRaw = cloth(payload.trending).filter((s) => !newIds.has(s.id));
  const trendingRanked = trendingRaw.length >= 4;
  const trendingFallback = useMemo(() => {
    if (trendingRanked) return [] as CardDTO[];
    const pool = [...cloth(payload.popular), ...cloth(payload.featured_stories), ...cloth(payload.trending)];
    const seen = new Set<number>();
    const out: CardDTO[] = [];
    for (const s of pool) {
      if (newIds.has(s.id) || seen.has(s.id)) continue;
      seen.add(s.id);
      out.push(s);
      if (out.length >= 10) break;
    }
    return out;
  }, [trendingRanked, cloth, payload.popular, payload.featured_stories, payload.trending, newIds]);
  const trendingItems = trendingRanked ? trendingRaw.slice(0, 10) : trendingFallback;
  const promos = useMemo(() => {
    const raw = payload.promos;
    return Array.isArray(raw) ? raw.filter((p) => p && p.variant === "external") : [];
  }, [payload.promos]);
  const withCloth = useCallback(
    (list?: CardDTO[]) =>
      real(list).map((s) => ({ ...s, cloth: h3?.stories[String(s.id)]?.cloth }) as UpdateCard),
    [h3?.stories],
  );
  const latestAll = useMemo(() => withCloth(payload.latest), [withCloth, payload.latest]);
  const latestFollowed = useMemo(
    () => withCloth(payload.followed_updates),
    [withCloth, payload.followed_updates],
  );
  const shelfBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }),
    [boot],
  );
  const wtrIds = useMemo(() => {
    const meta = h3?.hero_meta || {};
    return Object.entries(meta)
      .filter(([, m]) => m?.status === "want_to_read")
      .map(([id]) => Number(id))
      .filter((id) => id > 0);
  }, [h3?.hero_meta]);

  if (!h3 || !ctx) {
    return <div className="hw-h3" />;
  }

  return (
    <H3Ctx.Provider value={ctx}>
      <H3ShelfProvider value={{ boot: shelfBoot }}>
        <HubWantToReadProvider
          loggedIn={Boolean(h3.logged_in)}
          loginUrl={h3.login_url || "/wp-login.php"}
          boot={shelfBoot}
          initialIds={wtrIds}
        >
        <StoryModalProvider heroMeta={h3.hero_meta}>
        <div className="hw-h3" data-hw-homepage="react-h3">
          <div className="page">
            <HeroCinematic
              key={heroStories.map((s) => s.id).join("-") || "empty"}
              stories={heroStories}
              meta={h3.hero_meta}
              ritual={payload.reading_ritual}
              loggedIn={Boolean(h3.logged_in)}
              loginUrl={h3.login_url || ""}
            />
            <div className="W">
              <NewThisWeek items={newWeek} promos={promos} />
              <FaceRail
                first={!newWeek.length || newWeek.length < 4}
                title={trendingRanked ? "Trending" : "Popular"}
                label={trendingRanked ? "Trending stories" : "Popular stories"}
                href={exploreUrl()}
                items={trendingItems}
                ranks={trendingRanked}
              />
              <PromptUpdatesSplit prompt={payload.prompt} all={latestAll} followed={latestFollowed} />
              <StoryShelf />
            </div>
            <Footer />
          </div>
        </div>
        </StoryModalProvider>
        </HubWantToReadProvider>
      </H3ShelfProvider>
    </H3Ctx.Provider>
  );
}

