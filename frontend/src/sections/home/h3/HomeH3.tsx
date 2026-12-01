/**
 * H3 homepage — cinematic layout.
 * Order: S hero · New this week (+ Sponsored) · Trending · Weekly prompt band + Latest updates ·
 * Story shelf · footer. Top genres / Quick reads / Author Collections removed from Home.
 * Follow never Like; overlays stay inside the cover.
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import type { PromoCardDTO } from "../../../components/PromoCard";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import { insertPromoSlots } from "../../../lib/insertPromoSlots";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import type { HomePayload, PromptDTO } from "../../../types/home";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import "../../explore/room/explore-room.css";
import { HeroCinematic } from "./HeroCinematic";
import {
  decode,
  isRealCover,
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
import { Book, CapStats, Caps, H3ShelfProvider, Lnk, ShelfRail, SHELF_VARS } from "../../../shared/h3/shelf";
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
  openPreview: (card: CardDTO, opener: HTMLButtonElement | null) => void;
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
                return (
                  <div className="cap" key={s.id}>
                    <div className="t">
                      <a href={s.url} title={decode(s.title)}>
                        {decode(s.title)}
                      </a>
                    </div>
                    {s.author ? <div className="a">{decode(s.author)}</div> : null}
                    <CapStats card={s} />
                  </div>
                );
              })}
            </div>
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

function PromptBand({ prompt }: { prompt?: PromptDTO }) {
  if (!prompt || !(prompt.title || "").trim()) return null;
  const body = decode((prompt.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  const showBody = body !== "" && !/will appear here soon/i.test(body);
  const viewHref = promptViewLink(prompt);
  const writeHref = promptWriteLink(prompt);
  const tag = decode(prompt.theme || "");
  const remaining = decode(prompt.time_remaining || "");
  return (
    <div className="pband">
      <div className="pb1">
        <span className="ptag">Weekly prompt</span>
        {remaining ? <span className="ptime">{remaining}</span> : null}
        {tag ? <span className="ptime">{tag}</span> : null}
      </div>
      <div className="pb2">
        <h3 className="ptitle">{decode(prompt.title)}</h3>
        {showBody ? <p className="pexcerpt">{body}</p> : null}
      </div>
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

function LatestUpdates({ items }: { items: CardDTO[] }) {
  if (!items.length) return null;
  const rows = items.length >= 8 ? items.slice(0, 8) : items.slice(0, Math.min(4, items.length));
  return (
    <div className="ublk">
      <div className="sh">
        <h2 className="st">Latest updates</h2>
        <Lnk href={exploreUrl()} label="See all" />
      </div>
      <div className="ugrid4">
        {rows.map((s) => {
          const thumb = isRealCover(s.cover) ? s.cover : "";
          return (
            <div className="u8" key={s.id}>
              <a className="uth" href={s.chapter_url || s.url} aria-label={decode(s.title)}>
                {thumb ? <img src={thumb} alt="" loading="lazy" decoding="async" /> : <span className="uth-empty" />}
              </a>
              <div className="um">
                <a className="ut" href={s.url}>
                  {decode(s.title)}
                </a>
                {s.author ? <div className="ua">{decode(s.author)}</div> : null}
                {s.last_chapter ? (
                  <a className="uc" href={s.chapter_url || s.url}>
                    {tidyCaps(decode(s.last_chapter))}
                  </a>
                ) : null}
                {s.updated_label ? <div className="uw">{decode(s.updated_label)}</div> : null}
              </div>
              {s.author_id ? <FollowPill uid={s.author_id} name={s.author || ""} /> : null}
            </div>
          );
        })}
      </div>
    </div>
  );
}

function UpdatesSection({ prompt, items }: { prompt?: PromptDTO; items: CardDTO[] }) {
  if (!prompt?.title?.trim() && !items.length) return null;
  return (
    <section className="sec cin-updates" aria-label="Weekly prompt and latest updates">
      <PromptBand prompt={prompt} />
      <LatestUpdates items={items} />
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
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);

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

  // ExploreRoomModal CSS is scoped to html[data-hw-room="1"]; set it only while the preview is open.
  const open = Boolean(preview);
  useEffect(() => {
    if (!open) return;
    const root = document.documentElement;
    const prev = root.getAttribute("data-hw-room");
    root.setAttribute("data-hw-room", "1");
    return () => {
      if (prev === null) root.removeAttribute("data-hw-room");
      else root.setAttribute("data-hw-room", prev);
    };
  }, [open]);

  const openPreview = useCallback((card: CardDTO, opener: HTMLButtonElement | null) => {
    if (!card?.id) return;
    setPreview({ item: cardToExploreItem(card), opener });
  }, []);
  const modalBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce, restStories: storiesPreviewUrl(boot.restUrl) }),
    [boot],
  );

  const opened = useMemo(() => new Set((h3?.opened || []).map(Number)), [h3]);
  const ctx = useMemo<Ctx | null>(() => (h3 ? { h3, opened, openPreview, boot } : null), [h3, opened, openPreview, boot]);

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
  const latestMerged = useMemo(() => {
    const followed = real(payload.followed_updates);
    const all = real(payload.latest);
    const seen = new Set<number>();
    const out: CardDTO[] = [];
    for (const s of [...followed, ...all]) {
      if (seen.has(s.id)) continue;
      seen.add(s.id);
      out.push(s);
    }
    return out;
  }, [payload.followed_updates, payload.latest]);
  const shelfBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }),
    [boot],
  );

  if (!h3 || !ctx) {
    return <div className="hw-h3" />;
  }

  return (
    <H3Ctx.Provider value={ctx}>
      <H3ShelfProvider value={{ openPreview, boot: shelfBoot }}>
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
              <UpdatesSection prompt={payload.prompt} items={latestMerged} />
              <StoryShelf />
            </div>
            <Footer />
          </div>
        </div>
        {preview ? <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={() => setPreview(null)} /> : null}
      </H3ShelfProvider>
    </H3Ctx.Provider>
  );
}

