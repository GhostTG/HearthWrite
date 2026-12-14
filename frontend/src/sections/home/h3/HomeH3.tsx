/**
 * H3 homepage — locked clay discovery layout.
 * Order: S hero · Continue reading (2+ stories read) · New this week (+ Sponsored) ·
 * Browse by genre (serif tabs + 5-card strip) · Trending (continuous shared plank) ·
 * Latest updates + Weekly prompt split row · Story shelf.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { PromoCardDTO } from "../../../components/PromoCard";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import type { CardDTO } from "../../../types/card";
import type { HomePayload, PromptDTO } from "../../../types/home";
import { HeroCinematic } from "./HeroCinematic";
import {
  decode,
  randInt,
  real,
  rng,
  tidyCaps,
  type H3ContinueItem,
  type H3Genre,
  type H3Payload,
  type H3Story,
} from "./h3data";
import { readLaterAria } from "./readLater";
import { currentTheme } from "../../../shared/h3/reader-theme";
import { Arrow, Plank } from "../../../shared/h3/icons";
import { CrownIcon, OpenBookIcon } from "../../../shared/h3/discoveryIcons";
import { ShelfSpine } from "../../../shared/h3/spine";
import { HubWantToReadProvider } from "../../../shared/h3/hubWantToRead";
import { useWantToReadKit } from "../../../shared/h3/wantToReadKit";
import { Book, Cap, CoverFace, formatCompact, Lnk, ShelfRail, SHELF_VARS } from "../../../shared/h3/shelf";
import { openStoryPreview, StoryModalProvider, useStoryModal } from "../../../shared/story-modal";
import "../../../tokens/h3-home.css";
import "./home-h3.css";
import "./home-cinematic.css";
import "./home-cinematic-rails.css";

const COVER_W = 156;
const CIN_SHELF_VARS = { ...SHELF_VARS, ["--cw" as string]: `${COVER_W}px`, ["--sg" as string]: "24px" } as typeof SHELF_VARS;

type Props = { payload: HomePayload & { h3?: H3Payload } };

const homeUrl = (path = "") => (getWpBootstrap().homeUrl || "/").replace(/\/?$/, "/") + path.replace(/^\//, "");
const exploreUrl = () => String(getWpBootstrap().exploreUrl || homeUrl("explore/"));

function ReadLaterButton({ card }: { card: CardDTO }) {
  const kit = useWantToReadKit();
  if (!kit?.active || card.id <= 0 || card.is_dummy) return null;
  const saved = kit.isSaved(card.id);
  const aria = readLaterAria(saved);
  return (
    <button
      type="button"
      className={saved ? "urlater is-on" : "urlater"}
      aria-pressed={aria.pressed}
      aria-label={aria.label}
      disabled={kit.isBusy(card.id)}
      onClick={(e) => {
        e.preventDefault();
        e.stopPropagation();
        kit.toggle(card);
      }}
    >
      <svg viewBox="0 0 16 16" aria-hidden="true">
        <path
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          strokeLinecap="round"
          strokeLinejoin="round"
          d={saved ? "M3.4 8.2 6.6 11.4 12.6 4.6" : "M8 3.2v9.6M3.2 8h9.6"}
        />
      </svg>
    </button>
  );
}

/* ---------------- Continue reading (2+ stories read) ---------------- */

export function ContinueReadingRow({ items, libraryUrl }: { items: H3ContinueItem[]; libraryUrl: string }) {
  const trackRef = useRef<HTMLDivElement>(null);
  if (items.length < 2) return null;
  const step = (dir: -1 | 1) => trackRef.current?.scrollBy({ left: dir * 640, behavior: "smooth" });
  const multi = items.length > 4;

  return (
    <section className="sec first cr-sec" aria-label="Continue reading">
      <div className="sh">
        <h2 className="st">Continue reading</h2>
        <Lnk href={libraryUrl} label="Your library" />
      </div>
      <div className="shelf-band cr-band">
        {multi && (
          <button type="button" className="snav snav--prev" aria-label="Previous continue reading" onClick={() => step(-1)}>
            <Arrow />
          </button>
        )}
        <div className="cr-well">
          <div ref={trackRef} className="cr-track" tabIndex={0} aria-label="Continue reading list">
            {items.map((item) => {
              const pct = Math.max(0, Math.min(100, Math.round(Number(item.pct) || 0)));
              return (
                <a className="cr-card" href={item.read_url || item.url} key={item.id}>
                  <span className="cr-cov">
                    <CoverFace s={item} w={54} />
                    <span className="cr-rib" aria-hidden="true" />
                  </span>
                  <span className="cr-body">
                    <span className="cr-top">
                      <b>{decode(item.title)}</b>
                      {item.has_new ? <span className="cr-new">New</span> : null}
                    </span>
                    {item.chapter ? <span className="cr-ch">{tidyCaps(decode(item.chapter))}</span> : null}
                    <span className="cr-prog">
                      <span className="cr-bar" aria-hidden="true">
                        <i style={{ width: `${Math.max(4, pct)}%` }} />
                      </span>
                      <span className="cr-meta">
                        <em>{pct}%</em>
                        {item.left ? ` · ${item.left}` : ""}
                      </span>
                    </span>
                  </span>
                </a>
              );
            })}
          </div>
        </div>
        {multi && (
          <button type="button" className="snav snav--next" aria-label="Next continue reading" onClick={() => step(1)}>
            <Arrow />
          </button>
        )}
      </div>
    </section>
  );
}

/* ---------------- New this week ---------------- */

function NewThisWeek({ items, promos, first }: { items: CardDTO[]; promos: PromoCardDTO[]; first: boolean }) {
  if (items.length < 4) return null;
  type Slot = { kind: "story"; item: CardDTO } | { kind: "promo"; item: PromoCardDTO };
  const mixed: Slot[] = items.map((item) => ({ kind: "story", item }));
  if (promos[0] && mixed.length >= 5) mixed.splice(5, 0, { kind: "promo", item: promos[0] });
  return (
    <section className={`sec${first ? " first" : ""}`} aria-label="New this week">
      <div className="sh">
        <h2 className="st">New this week</h2>
        <Lnk href={exploreUrl()} label="See all" />
      </div>
      <div className="shelf clay-rail" style={CIN_SHELF_VARS}>
        <ShelfRail label="New this week">
          <div className="rail-track">
            <div className="books books--cin">
              {mixed.map((slot, i) => {
                if (slot.kind === "promo") {
                  const p = slot.item as PromoCardDTO & { cta_label?: string; sponsor_label?: string };
                  const sponsor = decode(p.sponsorLabel || p.sponsor_label || "Sponsored");
                  const title = decode(p.title || "") || sponsor;
                  const excerpt = decode(p.excerpt || "");
                  const cta = decode(p.ctaLabel || p.cta_label || "");
                  const url = p.url || exploreUrl();
                  return (
                    <div className="bk-col" key={`promo-${p.id}-${i}`}>
                      <div className="bk cin-ad">
                        <a className="adcv" href={url} aria-label={title}>
                          <span className="adtag">Ad</span>
                          {p.cover ? (
                            <img className="adart" src={p.cover} alt="" loading="lazy" decoding="async" />
                          ) : (
                            <svg className="adart" viewBox="0 0 120 120" aria-hidden="true">
                              <rect x="30" y="18" width="60" height="84" rx="4" fill="none" stroke="currentColor" strokeWidth="3" />
                              <path d="M42 40h36M42 52h36M42 64h24" stroke="currentColor" strokeWidth="3" />
                              <rect x="24" y="24" width="8" height="72" fill="currentColor" opacity="0.35" />
                            </svg>
                          )}
                          <span className="adtx">
                            <b>{title}</b>
                            {excerpt ? <span>{excerpt}</span> : null}
                          </span>
                          {cta ? <span className="adbtn">{cta}</span> : null}
                        </a>
                      </div>
                      <div className="cap ad-cap">
                        <div className="t"><a href={url} title={title}>{title}</a></div>
                        <div className="r sp">{sponsor}</div>
                      </div>
                    </div>
                  );
                }
                return (
                  <div className="bk-col" key={slot.item.id}>
                    <Book card={slot.item} w={COVER_W} />
                    <Cap card={slot.item} />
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

/* ---------------- Browse by genre (v21 02: Serif tabs + 5-card strip, no All genres CTA) ---------------- */

export function BrowseByGenre({ genres, stories }: { genres: H3Genre[]; stories: Record<string, H3Story> }) {
  const modal = useStoryModal();
  const tabs = useMemo(() => {
    const out: { genre: H3Genre; picks: H3Story[] }[] = [];
    const all = Object.values(stories);
    for (const g of genres) {
      const ids = g.ids?.length ? g.ids : [g.top, ...(g.flats || [])].filter((id) => id > 0);
      const picks = [...new Set(ids)].map((id) => stories[String(id)]).filter(Boolean).slice(0, 5);
      if (!picks.length) picks.push(...all.filter((s) => s.genres?.some((t) => t.slug === g.slug)).slice(0, 5));
      if (picks.length) out.push({ genre: g, picks });
      if (out.length >= 8) break;
    }
    return out;
  }, [genres, stories]);

  const [activeSlug, setActiveSlug] = useState("");
  const current = tabs.find((t) => t.genre.slug === activeSlug) ?? tabs[0];
  if (!current) return null;

  const base = exploreUrl();
  const exploreGenreHref = current.genre.url || `${base}${base.includes("?") ? "&" : "?"}genre=${encodeURIComponent(current.genre.slug)}`;

  return (
    <section className="sec bg-sec" aria-label="Browse by genre">
      <div className="sh">
        <h2 className="st">Browse by genre</h2>
      </div>
      <div className="bg-tabs-row" role="tablist" aria-label="Story genres">
        <div className="bg-tabs-scroll">
          {tabs.map(({ genre }) => {
            const on = genre.slug === current.genre.slug;
            return (
              <button
                key={genre.slug}
                type="button"
                role="tab"
                aria-selected={on}
                className={`bg-tab${on ? " on" : ""}`}
                onClick={() => setActiveSlug(genre.slug)}
              >
                {decode(genre.name)}
                <span>{genre.stories}</span>
              </button>
            );
          })}
        </div>
        <a className="bg-tab-go" href={exploreGenreHref}>
          Explore {decode(current.genre.name)}
          <Arrow />
        </a>
      </div>
      <div className="bg-strip-well" role="tabpanel" aria-label={`${decode(current.genre.name)} stories`}>
        <div className="bg-strip-row">
          {current.picks.map((s) => {
            const rating = Number(s.rating) || 0;
            const ch = Math.max(0, Math.round(Number(s.chapters) || 0));
            return (
              <a
                key={s.id}
                className="bg-scard"
                href={s.url}
                onClick={(e) => {
                  if (!openStoryPreview(modal, { ...s, rating, chapters: ch, genres: s.genres.map((g) => g.name) }, e.currentTarget)) return;
                  e.preventDefault();
                }}
              >
                <span className="bg-scov">
                  <CoverFace s={s} w={46} />
                </span>
                <span className="bg-stx">
                  <b>{decode(s.title)}</b>
                  {s.author ? <span className="au">{decode(s.author)}</span> : null}
                  <span className="st">
                    {rating > 0 ? <><i className="star" aria-hidden="true">★</i> {rating.toFixed(1)}</> : null}
                    {rating > 0 && ch > 0 ? " · " : ""}
                    {ch > 0 ? `${ch} ch` : rating <= 0 && s.views > 0 ? `${formatCompact(s.views)} views` : ""}
                  </span>
                </span>
              </a>
            );
          })}
        </div>
      </div>
    </section>
  );
}

/* ---------------- Trending (Continuous brass plank: #1 Crown + #2-#5 Covers) ---------------- */

export function TrendingShowcase({
  title,
  href,
  items,
  ranked,
  first = false,
}: {
  title: string;
  href: string;
  items: (CardDTO & { cloth?: [string, string] })[];
  ranked: boolean;
  first?: boolean;
}) {
  const modal = useStoryModal();
  if (items.length < 2) return null;

  const [lead, ...rest] = items.slice(0, 5);
  const leadGenre = decode(lead.genre || "");
  const leadExcerpt = decode((lead.excerpt || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim());
  const leadRating = Number(lead.rating) || 0;
  const leadViews = Math.max(0, Math.round(Number(lead.views) || 0));
  const leadCh = Math.max(0, Math.round(Number(lead.chapters) || 0));
  const leadBits = [
    leadViews > 0 ? `${formatCompact(leadViews)} views` : "",
    leadCh > 0 ? `${leadCh} ${leadCh === 1 ? "chapter" : "chapters"}` : "",
  ].filter(Boolean);

  return (
    <section className={`sec tr1-sec${first ? " first" : ""}`} aria-label={title}>
      <div className="sh">
        <h2 className="st">{title}</h2>
        <Lnk href={href} label="See all" />
      </div>
      <div className="tr1-well">
        <div className="tr1-stage">
          <div className="tr1-lead">
            <Book card={lead} w={204} cls="tr1-lead-cov" />
            <div className="tr1-lead-copy">
              <div className="crown-open">
                <span className="cr-ico"><CrownIcon /></span>
                <b className="cr-no">{ranked ? "No. 1" : "Featured"}</b>
                {leadGenre ? <><span className="cr-dot" aria-hidden="true">·</span><span className="cr-gn">{leadGenre}</span></> : null}
              </div>
              <h3>
                <a href={lead.url || "#"} onClick={(e) => { if (openStoryPreview(modal, lead, e.currentTarget)) e.preventDefault(); }}>
                  {decode(lead.title)}
                </a>
              </h3>
              {lead.author ? <div className="tr1-lead-au">{decode(lead.author)}</div> : null}
              {leadExcerpt ? <p className="tr1-lead-blurb">{leadExcerpt}</p> : null}
              <div className="tr1-lead-st">
                {leadRating > 0 ? <><i className="star" aria-hidden="true">★</i> {leadRating.toFixed(1)}{leadBits.length ? " · " : ""}</> : null}
                {leadBits.join(" · ")}
              </div>
            </div>
          </div>
          <div className="tr1-rest">
            {rest.map((s) => <Book key={s.id} card={s} w={173} cls="tr1-cov" />)}
          </div>
        </div>
        <Plank l={1} lx="30%" className="cplank tr1-plank" />
        <div className="tr1-under">
          <div className="tr1-lead-under">
            <a className="tr1-lead-btn" href={lead.chapter_url || lead.url || "#"}>
              <OpenBookIcon />
              Start reading
            </a>
            {leadGenre ? <span className="tr1-lead-note">{leadGenre}</span> : null}
          </div>
          <div className="tr1-rest-meta">
            {rest.map((s, idx) => {
              const rank = idx + 2;
              const rRating = Number(s.rating) || 0;
              const rGenre = decode(s.genre || "");
              const rCh = Math.max(0, Math.round(Number(s.chapters) || 0));
              return (
                <div className={`tr1-m${rank <= 3 ? " top" : ""}`} key={s.id}>
                  <span className="num">{rank}</span>
                  <div className="tx">
                    <b>
                      <a href={s.url || "#"} onClick={(e) => { if (openStoryPreview(modal, s, e.currentTarget)) e.preventDefault(); }}>
                        {decode(s.title)}
                      </a>
                    </b>
                    <span>
                      {rGenre ? <i className="gn">{rGenre}</i> : null}
                      {rGenre && (rRating > 0 || rCh > 0) ? " · " : ""}
                      {rRating > 0 ? <><i className="star" aria-hidden="true">★</i> {rRating.toFixed(1)}</> : rCh > 0 ? `${rCh} ch` : null}
                    </span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );
}

/* ---------------- Prompt / Latest updates ---------------- */

function PromptBand({ prompt }: { prompt?: PromptDTO }) {
  if (!prompt?.title?.trim()) return null;
  const body = decode((prompt.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  const arena = String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  const viewHref = prompt.has_active ? prompt.url || arena : prompt.prompt_url || prompt.past_url || prompt.url || arena;
  const pid = Number(prompt.prompt_id) || 0;
  const writeHref = prompt.has_active || pid > 0
    ? `${arena}${arena.includes("?") ? "&" : "?"}hw_arena_view=write${pid > 0 ? `&hw_arena_prompt=${pid}` : ""}`
    : "";
  const tag = decode(prompt.theme || "");
  const entries = Math.max(0, Math.round(Number(prompt.participants) || 0));
  const timeLeft = decode((prompt.time_remaining || "").trim());
  return (
    <div className="pcol">
      <div className="pc1">
        <h2 className="cst">Weekly prompt</h2>
        {tag ? <span className="ptag">{tag}</span> : null}
      </div>
      <h3 className="ptitle">{decode(prompt.title)}</h3>
      {body && !/will appear here soon/i.test(body) ? <p className="pexcerpt">{body}</p> : null}
      {(entries > 0 || timeLeft) && (
        <div className="ppulse">
          {entries > 0 ? <span>{entries} {entries === 1 ? "entry" : "entries"}</span> : null}
          {entries > 0 && timeLeft ? <span className="dot" aria-hidden="true">·</span> : null}
          {timeLeft ? <span>{timeLeft}</span> : null}
        </div>
      )}
      {(writeHref || viewHref) && (
        <div className="pb3">
          {writeHref ? <a className="pbtn" href={writeHref}>Write to this prompt</a> : null}
          {viewHref ? <a className="plk" href={viewHref}>View prompt<Arrow /></a> : null}
        </div>
      )}
    </div>
  );
}

type UpdateCard = CardDTO & { cloth?: [string, string] };

function PromptUpdatesSplit({
  prompt,
  all,
  followed,
  loggedIn,
  loginUrl,
}: {
  prompt?: PromptDTO;
  all: UpdateCard[];
  followed: UpdateCard[];
  loggedIn: boolean;
  loginUrl: string;
}) {
  const [tab, setTab] = useState<"all" | "following">("all");
  const hasPrompt = Boolean(prompt?.title?.trim());
  if (!all.length && !followed.length && !hasPrompt) return null;
  const items = tab === "following" ? followed : all;
  return (
    <section className="sec cin-split" id="upd" aria-label="Latest updates and weekly prompt">
      <div className="cin-split__updates ul">
        <div className="sh csh">
          <h2 className="st cst">Latest updates</h2>
          <div className="cin-split__updates-tools cshr">
            <div className="seg clay" role="group" aria-label="Filter latest updates">
              <button type="button" className={tab === "all" ? "on" : undefined} aria-pressed={tab === "all"} onClick={() => setTab("all")}>All</button>
              <button
                type="button"
                className={tab === "following" ? "on" : undefined}
                aria-pressed={tab === "following"}
                onClick={() => {
                  if (!loggedIn) {
                    window.location.href = loginUrl || "/wp-login.php";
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
        <div className="ublk">
          {!items.length ? (
            <p className="u-empty">{tab === "following" ? "No updates from followed stories." : "No updates yet."}</p>
          ) : (
            <div className="ulist ugrid2">
              {items.slice(0, 6).map((s) => (
                <div className="u8" key={s.id}>
                  <a className="uth ccv th" href={s.chapter_url || s.url} aria-label={decode(s.title)}>
                    <CoverFace s={s} w={56} />
                  </a>
                  <div className="um m">
                    <a className="ut t" href={s.url}>{decode(s.title)}</a>
                    {(s.last_chapter || s.updated_label) && (
                      <div className="u-meta">
                        {s.last_chapter ? <a className="uc c" href={s.chapter_url || s.url}>{tidyCaps(decode(s.last_chapter))}</a> : null}
                        {s.updated_label ? <time className="uc udate" title={s.updated_title || undefined}>{s.updated_label}</time> : null}
                      </div>
                    )}
                  </div>
                  <ReadLaterButton card={s} />
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
      {hasPrompt ? <div className="cin-split__prompt"><PromptBand prompt={prompt} /></div> : null}
    </section>
  );
}

/* ---------------- Story shelf ---------------- */

const SHELF_OPEN = "hw-h3-shelf-open";
type SortMode = "date" | "readers" | "genre";

function StoryShelf({ h3, opened }: { h3: H3Payload; opened: Set<number> }) {
  const [sort, setSort] = useState<SortMode>("date");
  const [openId, setRaw] = useState(0);
  const setOpenId = useCallback((id: number) => {
    setRaw(id);
    if (id) window.dispatchEvent(new CustomEvent(SHELF_OPEN, { detail: "story" }));
  }, []);

  useEffect(() => {
    const other = (e: Event) => { if ((e as CustomEvent<string>).detail !== "story") setRaw(0); };
    window.addEventListener(SHELF_OPEN, other);
    return () => window.removeEventListener(SHELF_OPEN, other);
  }, []);
  useEffect(() => {
    if (!openId) return;
    const onDoc = (e: MouseEvent) => { if (!(e.target as HTMLElement).closest(".ssi.open")) setRaw(0); };
    const onKey = (e: KeyboardEvent) => { if (e.key === "Escape") setRaw(0); };
    document.addEventListener("click", onDoc);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("click", onDoc);
      document.removeEventListener("keydown", onKey);
    };
  }, [openId]);

  const items = useMemo(() => {
    const list = h3.order.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[];
    const byReads = (a: H3Story, b: H3Story) => b.readers - a.readers || b.views - a.views || a.title.localeCompare(b.title);
    const sorted = sort === "readers"
      ? [...list].sort(byReads)
      : sort === "genre"
        ? [...list].sort((a, b) => (a.genre || "~").localeCompare(b.genre || "~") || byReads(a, b))
        : [...list].sort((a, b) => b.published_ts - a.published_ts || b.id - a.id);
    return sorted.map((s) => {
      const r = rng(s.id * 97 + 21);
      const w = randInt(r, 47, 65);
      const h = randInt(r, 220, 256);
      return { s, w, h, cw: Math.round(h / 1.5) };
    });
  }, [h3, sort]);

  if (!items.length) return null;
  const SORTS: [SortMode, string][] = [["date", "Date published"], ["readers", "Most readers"], ["genre", "Genre"]];
  return (
    <section className="sec" aria-label="Story shelf">
      <div className="sh">
        <h2 className="st">Story shelf</h2>
        <div className="shc">
          <div className="seg" role="group" aria-label="Sort the story shelf">
            {SORTS.map(([id, label]) => (
              <button key={id} type="button" aria-pressed={sort === id} className={sort === id ? "on" : undefined} onClick={() => { setOpenId(0); setSort(id); }}>
                {label}
              </button>
            ))}
          </div>
          <Lnk href={exploreUrl()} />
        </div>
      </div>
      <div className="shelf ssh clay-rail">
        <ShelfRail label="Story shelf spines" className="rail ssclip cspr" ledge={<Plank l={0.42} lx="50%" className="cplank full" />}>
          <div className="ssrow">
            {items.map(({ s, w, h, cw }) => (
              <ShelfSpine key={s.id} s={s} w={w} h={h} cw={cw} isOpen={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
            ))}
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/* ---------------- page ---------------- */

export function HomeH3({ payload }: Props) {
  const h3 = payload.h3;
  const boot = useMemo(() => getWpBootstrap(), []);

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

  const opened = useMemo(() => new Set((h3?.opened || []).map(Number)), [h3]);
  const heroStories = useMemo(() => (h3 ? (h3.hero.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[]) : []), [h3]);
  const continueItems = useMemo(() => (Array.isArray(h3?.continue_reading) ? h3.continue_reading : []), [h3]);
  const cloth = useCallback(
    (list?: CardDTO[]) => real(list).map((c) => ({ ...c, cloth: h3?.stories[String(c.id)]?.cloth })),
    [h3],
  );

  const newWeek = cloth(payload.new_this_week);
  const newIds = useMemo(() => new Set(newWeek.map((s) => s.id)), [newWeek]);
  const trendingRaw = cloth(payload.trending).filter((s) => !newIds.has(s.id));
  const trendingRanked = trendingRaw.length >= 2;
  const trendingItems = useMemo(() => {
    if (trendingRanked) return trendingRaw.slice(0, 5);
    const seen = new Set<number>();
    return [...cloth(payload.popular), ...cloth(payload.featured_stories), ...cloth(payload.trending)]
      .filter((s) => !newIds.has(s.id) && !seen.has(s.id) && Boolean(seen.add(s.id)))
      .slice(0, 5);
  }, [trendingRanked, trendingRaw, cloth, payload.popular, payload.featured_stories, payload.trending, newIds]);
  const promos = useMemo(() => (Array.isArray(payload.promos) ? payload.promos.filter((p) => p?.variant === "external") : []), [payload.promos]);
  const latestAll = useMemo(() => cloth(payload.latest) as UpdateCard[], [cloth, payload.latest]);
  const latestFollowed = useMemo(() => cloth(payload.followed_updates) as UpdateCard[], [cloth, payload.followed_updates]);
  const shelfBoot = useMemo(() => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }), [boot]);
  const wtrIds = useMemo(() => {
    const fromMeta = Object.entries(h3?.hero_meta || {}).filter(([, m]) => m?.status === "want_to_read").map(([id]) => Number(id));
    return [...new Set([...fromMeta, ...(h3?.saved_ids || []).map(Number)].filter((id) => id > 0))];
  }, [h3]);

  if (!h3) return <div className="hw-h3" />;

  return (
    <HubWantToReadProvider loggedIn={Boolean(h3.logged_in)} loginUrl={h3.login_url || "/wp-login.php"} boot={shelfBoot} initialIds={wtrIds}>
      <StoryModalProvider heroMeta={h3.hero_meta}>
        <div className="hw-h3" data-hw-homepage="react-h3">
          <div className="page">
            <HeroCinematic
              key={heroStories.map((s) => s.id).join("-") || "empty"}
              stories={heroStories}
              meta={h3.hero_meta}
              ritual={payload.reading_ritual}
              loggedIn={Boolean(h3.logged_in)}
            />
            <div className="W">
              <ContinueReadingRow items={continueItems} libraryUrl={h3.library_url || homeUrl("library/")} />
              <NewThisWeek items={newWeek} promos={promos} first={continueItems.length < 2} />
              <BrowseByGenre genres={h3.genres?.items || []} stories={h3.stories} />
              <TrendingShowcase
                first={continueItems.length < 2 && newWeek.length < 4}
                title={trendingRanked ? "Trending" : "Popular"}
                href={trendingRanked ? homeUrl("collections/trending/") : exploreUrl()}
                items={trendingItems}
                ranked={trendingRanked}
              />
              <PromptUpdatesSplit
                prompt={payload.prompt}
                all={latestAll}
                followed={latestFollowed}
                loggedIn={Boolean(h3.logged_in)}
                loginUrl={h3.login_url || "/wp-login.php"}
              />
              <StoryShelf h3={h3} opened={opened} />
            </div>
          </div>
        </div>
      </StoryModalProvider>
    </HubWantToReadProvider>
  );
}
