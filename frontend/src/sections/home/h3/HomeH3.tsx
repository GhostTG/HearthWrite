/**
 * H3 homepage (approved by Tre 2026-11-18; brief hw-home-r10/h3/final/BUILD-BRIEF.md).
 * Order: hero · Trending (+ Weekly prompt) · Recently updated · Top genres · Quick reads ·
 * Author Collections · Story shelf · footer. Titles and authors under cards; stats on hover. Follow
 * never Like, cover overlays stay inside the cover, CSS/SVG art + real covers only.
 * Colours come from the reader palette tokens (CSS/HearthWriteReaderPalettes.css).
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import type { HomePayload, PromptDTO } from "../../../types/home";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import "../../explore/room/explore-room.css";
import { HeroH3 } from "./HeroH3";
import {
  cardFromStory,
  countLine,
  decode,
  hashStr,
  heat,
  randInt,
  real,
  rng,
  shortTitle,
  stackH,
  type H3Payload,
  type H3Story,
} from "./h3data";
import { coverWFor, mixedTier, parseWidthMode, shelfVarsFor, WIDTH_COVER, type WidthMode } from "./widthLayout";

import { currentTheme } from "../../../shared/h3/reader-theme";
import { SiteFooterH3 } from "../../../shared/h3/footer";
import { Plank } from "../../../shared/h3/icons";
import { FollowPill as FollowPillKit } from "../../../shared/h3/follow-pill";
import { ShelfSpine } from "../../../shared/h3/spine";
import { Book, Caps, H3ShelfProvider, Lnk, Sh, ShelfRail, SHELF_COVER_W, SHELF_VARS } from "../../../shared/h3/shelf";
import "./home-h3.css";
import "./home-width-mockups.css";

/** One cover size for every face-out list (Trending, Recently updated, Quick reads); spines and stacks scale from it. */
const COVER_W = SHELF_COVER_W;

type Props = { payload: HomePayload & { h3?: H3Payload } };
type ShelfStyle = Record<string, string>;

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
/* ---------------- Trending + Weekly prompt ---------------- */

function promptLink(p: PromptDTO): string {
  if (p.has_active) return p.url || p.prompt_url || String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  return p.prompt_url || p.past_url || p.url || "";
}

function PromptCard({ prompt }: { prompt?: PromptDTO }) {
  if (!prompt || !(prompt.title || "").trim()) return null;
  const body = decode((prompt.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  const showBody = body !== "" && !/will appear here soon/i.test(body);
  const href = promptLink(prompt);
  const tag = decode(prompt.theme || "");
  return (
    <section className="prompt" aria-label="Weekly prompt">
      <div className="h">
        <h2 className="st">Weekly prompt</h2>
        {tag ? <span className="meta">{tag}</span> : null}
      </div>
      <div className="pt">{decode(prompt.title)}</div>
      {showBody ? <p>{body}</p> : null}
      {href ? <Lnk href={href} label="View prompt" /> : null}
    </section>
  );
}

function Trending({
  items,
  prompt,
  cw = COVER_W,
  vars = SHELF_VARS as ShelfStyle,
  first = true,
  className = "",
}: {
  items: CardDTO[];
  prompt?: PromptDTO;
  cw?: number;
  vars?: ShelfStyle;
  first?: boolean;
  className?: string;
}) {
  const hasPrompt = Boolean(prompt && (prompt.title || "").trim());
  if (!items.length && !hasPrompt) return null;
  return (
    <section className={`sec${first ? " first" : ""}${className ? ` ${className}` : ""}`} aria-label="Trending">
      <div className="sh">
        <h2 className="st">Trending</h2>
        <Lnk href={exploreUrl()} />
      </div>
      <div className={`shelf${hasPrompt ? " shelf--prompt" : ""}`} style={vars}>
        <ShelfRail
          label="Trending stories"
          aside={
            hasPrompt ? (
              <div className="prompt-stack">
                <PromptCard prompt={prompt} />
                <Plank l={1} lx="70%" />
              </div>
            ) : null
          }
        >
          <div className="rail-track">
            <div className="books">
              {items.map((s) => (
                <Book key={s.id} card={s} w={cw} />
              ))}
            </div>
            <Plank l={1} lx="30%" />
            <Caps items={items} cw={cw} />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/* ---------------- Recently updated ---------------- */

function RecentlyUpdated({
  latest,
  following,
  cw = COVER_W,
  vars = SHELF_VARS as ShelfStyle,
  first = false,
}: {
  latest: CardDTO[];
  following: CardDTO[];
  cw?: number;
  vars?: ShelfStyle;
  first?: boolean;
}) {
  const [mode, setMode] = useState<"all" | "following">("all");
  const items = mode === "following" ? following : latest;
  return (
    <section className={`sec${first ? " first" : ""}`} aria-label="Recently updated">
      <div className="sh">
        <h2 className="st">Recently updated</h2>
        <div className="shc">
          <div className="seg" role="tablist" aria-label="Recently updated">
            {(["all", "following"] as const).map((m) => (
              <button key={m} type="button" role="tab" aria-selected={mode === m} className={mode === m ? "on" : undefined} onClick={() => setMode(m)}>
                {m === "all" ? "All" : "Following"}
              </button>
            ))}
          </div>
          <Lnk href={exploreUrl()} />
        </div>
      </div>
      {items.length ? (
        <div className="shelf" style={vars}>
          <ShelfRail label="Recently updated stories">
            <div className="rail-track">
              <div className="books">
                {items.map((s) => (
                  <Book key={s.id} card={s} w={cw} />
                ))}
              </div>
              <Plank l={0.85} lx="35%" />
              <Caps items={items} cw={cw} />
            </div>
          </ShelfRail>
        </div>
      ) : (
        <p className="none">{mode === "following" ? "Nothing new from stories you follow yet." : "No new chapters yet."}</p>
      )}
    </section>
  );
}

/* ---------------- Genre stacks ---------------- */

function GenreStacks() {
  const { h3 } = useH3();
  const items = h3.genres.items.filter((g) => g.stories > 0);
  if (!items.length) return null;
  const max = Math.max(0, ...items.map((g) => g.views));
  return (
    <section className="sec gs" aria-label="Top genres">
      <Sh title="Top genres">
        <Lnk href={h3.genres_url || exploreUrl()} label="Explore genres" />
      </Sh>
      <div className="shelf">
        <ShelfRail label="Top genre stacks" className="rail rail--genres">
          <div className="rail-track">
            <div className="ggrow">
              {items.map((g) => {
                const r = rng(hashStr(g.slug) + 3);
                const H = stackH(g.views, max);
                const T = 20;
                const top = g.top ? h3.stories[String(g.top)] : undefined;
                const flats = g.flats.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[];
                let fill = H - T * flats.length;
                if (fill < 16) fill = 16;
                const nv = Math.max(1, Math.round(fill / 24));
                const th = Array.from({ length: nv }, (_, i) => Math.floor(fill / nv) + (i < fill % nv ? 1 : 0));
                const hc = heat(g.views, max);
                return (
                  <div className="gg" key={g.slug} data-g={g.name}>
                    <div className="gstk">
                      {top ? <Book card={cardFromStory(top)} w={112} h={168} img /> : null}
                      <div className="gfl">
                        {flats.map((s) => {
                          const L = randInt(r, 128, 140);
                          const dx = randInt(r, -5, 5);
                          const bg = s.spine ? `url("${s.spine.flat}") center/100% 100% no-repeat,${s.spine.dom}` : s.cloth[0];
                          const pc = s.spine ? s.spine.panel : s.cloth[0];
                          const tc = s.spine ? s.spine.tc : "gilt";
                          return (
                            <a className="gf" key={s.id} href={s.url} title={decode(s.title)} style={{ width: L, height: T, marginLeft: dx, background: bg }}>
                              <span className={`gl ${tc}`} style={{ ["--pc" as string]: pc }}>
                                <b>{shortTitle(decode(s.title))}</b>
                              </span>
                            </a>
                          );
                        })}
                        {th.map((t, i) => {
                          const last = i === nv - 1;
                          return (
                            <div
                              key={i}
                              className={`gv${last ? " lab" : ""}`}
                              style={{ height: t, width: randInt(r, 135, 144), marginLeft: randInt(r, -4, 4), ["--hc" as string]: hc }}
                            >
                              {last ? (
                                <b>
                                  <a href={g.url || h3.genres_url}>{decode(g.name)}</a>
                                </b>
                              ) : null}
                            </div>
                          );
                        })}
                      </div>
                    </div>
                    <div className="gcap">
                      <div className="r">
                        {countLine(g.views, "view")} · {countLine(g.stories, "story", "stories")}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
            <Plank l={0.7} lx="12%" />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/* ---------------- Quick reads ---------------- */

function QuickReads({
  items,
  cw = COVER_W,
  vars = SHELF_VARS as ShelfStyle,
  first = false,
}: {
  items: CardDTO[];
  cw?: number;
  vars?: ShelfStyle;
  first?: boolean;
}) {
  if (!items.length) return null;
  return (
    <section className={`sec${first ? " first" : ""}`} aria-label="Quick reads">
      <Sh title="Quick reads">
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="shelf" style={vars}>
        <ShelfRail label="Quick reads">
          <div className="rail-track">
            <div className="books">
              {items.map((s) => (
                <Book key={s.id} card={s} w={cw} />
              ))}
            </div>
            <Plank l={0.6} lx="30%" />
            <Caps items={items} cw={cw} />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/** Dense 2-col cover grid for the asymmetric rail — only when there are enough real stories. */
function RailCoverGrid({
  title,
  items,
  cw = 148,
  min = 6,
}: {
  title: string;
  items: CardDTO[];
  cw?: number;
  min?: number;
}) {
  const list = items.filter((s) => s?.id);
  if (list.length < min) return null;
  const shown = list.slice(0, Math.max(min, Math.min(8, list.length)));
  return (
    <section className="sec hw-width-rail-unit" aria-label={title}>
      <Sh title={title}>
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="hw-width-rail-grid" style={{ ["--cw" as string]: `${cw}px` }}>
        {shown.map((s) => (
          <div key={s.id} className="hw-width-rail-cell">
            <Book card={s} w={cw} />
            <div className="cap">
              <div className="t">
                <a href={s.url} title={decode(s.title)}>
                  {decode(s.title)}
                </a>
              </div>
              {s.author ? <div className="a">{decode(s.author)}</div> : null}
            </div>
          </div>
        ))}
      </div>
      <Plank l={0.7} lx="40%" />
    </section>
  );
}

/** Mixed-tier face-out wall on one plank (large + medium only — third tier stays on genre stacks). */
function MixedWall({
  items,
  prompt,
  first = true,
}: {
  items: CardDTO[];
  prompt?: PromptDTO;
  first?: boolean;
}) {
  const hasPrompt = Boolean(prompt && (prompt.title || "").trim());
  const list = items.filter((s) => s?.id);
  if (!list.length && !hasPrompt) return null;
  const tiers = mixedTier(list.length);
  const vars = {
    ["--cw"]: `${WIDTH_COVER.w5}px`,
    ["--sg"]: "18px",
    ["--sg-min"]: "16px",
    ["--pin"]: "16px",
  } as ShelfStyle;
  return (
    <section className={`sec${first ? " first" : ""} hw-width-mixed`} aria-label="On the wall">
      <div className="sh">
        <h2 className="st">On the wall</h2>
        <Lnk href={exploreUrl()} />
      </div>
      <div className={`shelf hw-width-mixed${hasPrompt ? " shelf--prompt" : ""}`} style={vars}>
        <ShelfRail
          label="Mixed shelf wall"
          aside={
            hasPrompt ? (
              <div className="prompt-stack">
                <PromptCard prompt={prompt} />
                <Plank l={1} lx="70%" />
              </div>
            ) : null
          }
        >
          <div className="rail-track">
            <div className="books">
              {list.map((s, i) => {
                const large = tiers[i] === "large";
                const w = large ? WIDTH_COVER.w5Large : WIDTH_COVER.w5;
                return <Book key={s.id} card={s} w={w} cls={large ? "bk--lg" : "bk--md"} />;
              })}
            </div>
            <Plank l={1} lx="28%" />
            <div className="caps">
              {list.map((s, i) => {
                const large = tiers[i] === "large";
                return (
                  <div className={`cap${large ? " cap--lg" : " cap--md"}`} key={s.id}>
                    <div className="t">
                      <a href={s.url} title={decode(s.title)}>
                        {decode(s.title)}
                      </a>
                    </div>
                    {s.author ? <div className="a">{decode(s.author)}</div> : null}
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

/* ---------------- shelf spines (Story shelf + Author Collections share this) ---------------- */

const SHELF_OPEN = "hw-h3-shelf-open";

/** One open book per shelf; opening a book on another shelf closes this one. Escape / outside click close. */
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

/* ---------------- Author Collections ---------------- */

function AuthorCollections() {
  const { h3, opened } = useH3();
  const [openId, setOpenId] = useShelfOpen("authors");
  const sets = h3.authors
    .map((a) => ({ a, stories: a.ids.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[] }))
    .filter((x) => x.stories.length >= 2);
  // One cover plus up to 4 spines. Opening a spine collapses that set's cover back to a spine.
  const shown = sets.map(({ a, stories }) => {
    const r = rng(a.author_id * 13 + 8);
    const face = stories[0];
    const faceSpine = { w: [43, 45, 47, 50][randInt(r, 0, 3)], h: randInt(r, 220, 240) };
    const rest = stories.slice(1, 5).map((s) => ({ s, w: [43, 45, 47, 50][randInt(r, 0, 3)], h: randInt(r, 220, 240) }));
    return { a, face, faceSpine, rest };
  });

  if (!shown.length) return null;
  return (
    <section className="sec d2" aria-label="Author Collections">
      <Sh title="Author Collections">
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="shelf">
        <ShelfRail label="Author collections" className="rail aclip">
          <div className="rail-track">
            <div className="arow" style={{ gap: "30px" }}>
              {shown.map(({ a, face, faceSpine, rest }) => {
                const faceOpen = !rest.some((y) => y.s.id === openId);
                return (
                  <div className="aset" key={a.author_id}>
                    <div className="abooks">
                      <ShelfSpine
                        s={face}
                        w={faceOpen ? 155 : faceSpine.w}
                        h={faceOpen ? 232 : faceSpine.h}
                        cw={155}
                        isOpen={faceOpen}
                        rib={opened.has(face.id)}
                        onOpen={() => setOpenId(0)}
                        onClose={() => setOpenId(0)}
                      />
                      {rest.map(({ s, w, h }) => (
                        <ShelfSpine key={s.id} s={s} w={w} h={h} cw={Math.round(h / 1.5)} isOpen={openId === s.id} picked={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
                      ))}
                    </div>
                    <div className="acap">
                      <div className="nm">
                        <a href={a.url}>{decode(a.name)}</a>
                      </div>
                      <div className="rw2">
                        <span className="r">
                          {countLine(a.stories, "story", "stories")} · {countLine(a.reads, "read")}
                        </span>
                        <FollowPill uid={a.author_id} name={decode(a.name)} />
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
            <Plank l={0.6} lx="30%" />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/* ---------------- Story shelf ---------------- */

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
  const [widthMode, setWidthMode] = useState<WidthMode | "">(() => parseWidthMode());

  // At scroll 0 the bar is clear (no fill, blur, or hairline). Past 8px the scroll vignette fades in.
  useEffect(() => {
    const html = document.documentElement;
    html.classList.add("hw-h3-home");
    const mode = parseWidthMode();
    setWidthMode(mode);
    if (mode) html.setAttribute("data-hw-width", mode);
    else html.removeAttribute("data-hw-width");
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
      html.removeAttribute("data-hw-width");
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

  const trending = cloth(payload.trending);
  const trendingItems = trending.length ? trending : cloth(payload.new_this_week);
  const latest = real(payload.latest);
  const following = real(payload.followed_updates);
  const quick = cloth(payload.quick_reads);
  const railCw = coverWFor(widthMode, "rail");
  const railVars = widthMode ? shelfVarsFor(widthMode, "rail") : (SHELF_VARS as ShelfStyle);
  const wallItems = [...trendingItems, ...latest.filter((s) => !trendingItems.some((t) => t.id === s.id))];
  const shelfBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }),
    [boot],
  );

  if (!h3 || !ctx) {
    return <div className="hw-h3" />;
  }

  const defaultBody = (
    <>
      <Trending items={trendingItems} prompt={payload.prompt} cw={railCw} vars={railVars} />
      <RecentlyUpdated latest={latest} following={following} cw={railCw} vars={railVars} />
      <GenreStacks />
      <QuickReads items={quick} cw={railCw} vars={railVars} />
      <AuthorCollections />
      <StoryShelf />
    </>
  );

  let body = defaultBody;
  if (widthMode === "w3") {
    body = (
      <>
        <Trending items={trendingItems} prompt={payload.prompt} cw={railCw} vars={railVars} />
        <RecentlyUpdated latest={latest} following={following} cw={railCw} vars={railVars} />
        <div className="hw-width-pair">
          <GenreStacks />
          <QuickReads items={quick} cw={railCw} vars={railVars} first />
        </div>
        <AuthorCollections />
        <StoryShelf />
      </>
    );
  } else if (widthMode === "w4") {
    // Main rails stay dense; rail uses prompt + cover grids from modules with enough rows.
    body = (
      <>
        <div className="hw-width-main">
          <Trending items={trendingItems} cw={railCw} vars={railVars} />
          <RecentlyUpdated latest={latest} following={following} cw={railCw} vars={railVars} />
          <AuthorCollections />
          <StoryShelf />
        </div>
        <aside className="hw-width-rail" aria-label="Sidebar">
          <PromptCard prompt={payload.prompt} />
          <RailCoverGrid
            title={quick.length >= 4 ? "Quick reads" : "Recently updated"}
            items={quick.length >= 4 ? quick : latest}
            cw={152}
            min={4}
          />
          <GenreStacks />
        </aside>
      </>
    );
  } else if (widthMode === "w5") {
    body = (
      <>
        <MixedWall items={wallItems.slice(0, 16)} prompt={payload.prompt} />
        <RecentlyUpdated latest={latest} following={following} cw={railCw} vars={railVars} />
        <div className="hw-width-pair">
          <QuickReads items={quick} cw={railCw} vars={railVars} first />
          <GenreStacks />
        </div>
        <AuthorCollections />
        <StoryShelf />
      </>
    );
  } else if (widthMode === "w6") {
    // Equal split of two dense face-out shelves — never a one-row module.
    body = (
      <>
        <div className="hw-width-split">
          <RecentlyUpdated latest={latest} following={following} cw={railCw} vars={railVars} first />
          <Trending items={trendingItems} prompt={payload.prompt} cw={railCw} vars={railVars} first />
        </div>
        <div className="hw-width-pair">
          <QuickReads items={quick} cw={railCw} vars={railVars} first />
          <GenreStacks />
        </div>
        <AuthorCollections />
        <StoryShelf />
      </>
    );
  }

  const wrapClass =
    widthMode === "w3"
      ? "W hw-width-eff"
      : widthMode === "w4"
        ? "W hw-width-asymm"
        : "W";

  return (
    <H3Ctx.Provider value={ctx}>
      <H3ShelfProvider value={{ openPreview, boot: shelfBoot }}>
      <div className="hw-h3" data-hw-homepage="react-h3" data-hw-width-mode={widthMode || undefined}>
        <div className="grain" aria-hidden="true" style={{ position: "fixed" }} />
        <div className="page">
          <HeroH3 stories={heroStories} meta={h3.hero_meta} ritual={payload.reading_ritual} />
          <div className={wrapClass}>{body}</div>
          <Footer />
        </div>
      </div>
      {preview ? <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={() => setPreview(null)} /> : null}
      </H3ShelfProvider>
    </H3Ctx.Provider>
  );
}

