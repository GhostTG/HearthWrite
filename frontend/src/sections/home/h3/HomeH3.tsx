/**
 * H3 homepage — cinematic layout.
 * Order: S hero · New this week (+ Sponsored) · Trending · Weekly prompt + Latest updates split row ·
 * Story shelf · footer. Top genres / Quick reads / Author Collections removed from Home.
 * Follow never Like; overlays stay inside the cover.
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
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
import { Book, Cap, Caps, CapStats, CoverFace, H3ShelfProvider, Lnk, ShelfRail, SHELF_VARS } from "../../../shared/h3/shelf";
import { WantToReadPin } from "../../../shared/h3/wantToReadKit";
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
      <div className="shelf" style={CIN_SHELF_VARS}>
        <ShelfRail label={label}>
          <div className="rail-track">
            <div className="books books--cin">
              {items.map((s, i) => (
                <Book key={s.id} card={s} w={COVER_W} rank={ranks ? i + 1 : undefined} />
              ))}
            </div>
            <Plank l={1} lx="30%" />
            <Caps items={items} cw={COVER_W} stats />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

function NewThisWeek({ items, promos }: { items: CardDTO[]; promos: PromoCardDTO[] }) {
  if (items.length < 4) return null;
  // Slot 6 (after 5 organics): Sponsored tile when ads placement returns a home unit.
  // Covers → plank → captions (same as FaceRail) so CapStats never sit under the plank.
  const mixed = insertPromoSlots(items, promos, { offset: 5, every: 1, max: 1 });
  return (
    <section className="sec first" aria-label="New this week">
      <div className="sh">
        <h2 className="st">New this week</h2>
        <Lnk href={exploreUrl()} label="See all" />
      </div>
      <div className="shelf" style={CIN_SHELF_VARS}>
        <ShelfRail label="New this week">
          <div className="rail-track">
            <div className="books books--cin">
              {mixed.map((slot, i) => {
                if (slot.kind === "promo") {
                  const p = slot.item;
                  const title = decode(p.title || "Sponsored");
                  return (
                    <div className="bk cin-ad" key={`promo-${p.id}-${i}`} style={{ width: COVER_W, flex: `0 0 ${COVER_W}px` }}>
                      <a className="cov adcv" href={p.url || exploreUrl()} aria-label={title}>
                        <span className="adtag">Ad</span>
                        {p.cover ? (
                          <img className="ad-cover-img" src={p.cover} alt="" loading="lazy" decoding="async" />
                        ) : null}
                      </a>
                    </div>
                  );
                }
                return <Book key={slot.item.id} card={slot.item} w={COVER_W} />;
              })}
            </div>
            <Plank l={1} lx="30%" />
            <div className="caps caps--cin" style={{ ["--cw" as string]: `${COVER_W}px` }}>
              {mixed.map((slot, i) => {
                if (slot.kind === "promo") {
                  const p = slot.item;
                  const title = decode(p.title || "Sponsored");
                  const host = (() => {
                    try {
                      return p.url ? new URL(p.url, "https://hearthwrite.local").hostname.replace(/^www\./, "") : "";
                    } catch {
                      return "";
                    }
                  })();
                  return (
                    <div className="cap ad-cap" key={`promo-cap-${p.id}-${i}`}>
                      <div className="t">
                        <a href={p.url || exploreUrl()} title={title}>
                          {title}
                        </a>
                      </div>
                      {host ? <div className="a">{host}</div> : null}
                      <div className="r sp">{p.sponsorLabel || "Sponsored"}</div>
                    </div>
                  );
                }
                const s = slot.item;
                return <Cap key={s.id} card={s} />;
              })}
            </div>
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/**
 * Compact Weekly Prompt card — solid panel; real meta only (theme, time left, response count).
 * No hourglass. Section title sits above the card so it lines up with Latest updates.
 */
function PromptBand({ prompt }: { prompt?: PromptDTO }) {
  if (!prompt || !(prompt.title || "").trim()) return null;
  const body = decode((prompt.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  const showBody = body !== "" && !/will appear here soon/i.test(body);
  const viewHref = promptViewLink(prompt);
  const writeHref = promptWriteLink(prompt);
  const tag = decode(prompt.theme || "");
  const remaining = decode(prompt.time_remaining || "");
  const responses = Math.max(0, Math.round(Number(prompt.participants) || 0));
  return (
    <div className="pband">
      {tag || remaining || responses > 0 ? (
        <div className="pb-meta" aria-label="Prompt details">
          {tag ? <span className="ptime">{tag}</span> : null}
          {remaining ? <span className="ptime">{remaining}</span> : null}
          {responses > 0 ? (
            <span className="ptime">
              {responses === 1 ? "1 response" : `${responses.toLocaleString()} responses`}
            </span>
          ) : null}
        </div>
      ) : null}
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
            </a>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

type UpdateCard = CardDTO & { cloth?: [string, string] };
type UpdatesTab = "all" | "following";

/** Dense Latest updates rows — CoverFace, CapStats, relative time, Follow + WantToReadPin. */
function LatestUpdatesList({ items, emptyMessage }: { items: UpdateCard[]; emptyMessage?: string }) {
  if (!items.length) {
    return (
      <div className="ublk">
        <p className="u-empty">{emptyMessage || "No updates yet."}</p>
      </div>
    );
  }
  const rows = items.slice(0, 8);
  return (
    <div className="ublk">
      <div className="ulist">
        {rows.map((s) => (
          <div className="u8" key={s.id}>
            <a className="uth" href={s.chapter_url || s.url} aria-label={decode(s.title)}>
              <CoverFace s={s} w={44} />
            </a>
            <div className="um">
              <a className="ut" href={s.url}>
                {decode(s.title)}
              </a>
              {s.last_chapter ? (
                <a className="uc" href={s.chapter_url || s.url}>
                  {tidyCaps(decode(s.last_chapter))}
                </a>
              ) : null}
              <div className="u-meta">
                <CapStats card={s} />
                {s.updated_label ? <span className="uw">{decode(s.updated_label)}</span> : null}
              </div>
            </div>
            <div className="u-actions">
              <WantToReadPin card={s} className="u-wtr" />
              {s.author_id ? <FollowPill uid={s.author_id} name={s.author || ""} /> : null}
            </div>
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
    <section className="sec cin-split" aria-label="Weekly prompt and latest updates">
      {hasPrompt ? (
        <div className="cin-split__prompt">
          <div className="sh">
            <h2 className="st">Weekly prompt</h2>
          </div>
          <PromptBand prompt={prompt} />
        </div>
      ) : null}
      <div className="cin-split__updates">
        <div className="sh">
          <h2 className="st">Latest updates</h2>
          <div className="cin-split__updates-tools">
            <div className="seg" role="group" aria-label="Filter latest updates">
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
      <div className="shelf ssh">
        <ShelfRail label="Story shelf spines" className="rail ssclip">
          <div className="rail-track">
            <div className="ssrow">
              {items.map(({ s, w, h, cw }) => (
                <ShelfSpine key={s.id} s={s} w={w} h={h} cw={cw} isOpen={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
              ))}
            </div>
            <Plank l={0.42} lx="50%" />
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
          <div className="grain" aria-hidden="true" style={{ position: "fixed" }} />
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

