/**
 * H3 homepage (approved by Tre 2026-11-18; brief hw-home-r10/h3/final/BUILD-BRIEF.md).
 * Order: hero · New this week (+ Weekly prompt) · trio · genre stacks · Quick reads ·
 * Author Collections · Story shelf · footer. Titles only, real numbers only, Follow
 * never Like, cover overlays stay inside the cover, CSS/SVG art + real covers only.
 * Colours come from the reader palette tokens (CSS/HearthWriteReaderPalettes.css).
 */
import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from "react";
import { createPortal } from "react-dom";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import { postRegistryAction } from "../../../lib/registryAjax";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import type { HomePayload, MostBoostedItemDTO, PromptDTO, RisingWriterDTO } from "../../../types/home";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import { RoomFollowButton } from "../RoomFollowButton";
import { overlayBlurb } from "../roomFormat";
import "../../explore/room/explore-room.css";
import { HeroH3 } from "./HeroH3";
import {
  FLATC,
  cardFromStory,
  countLine,
  decode,
  fitCount,
  hashStr,
  heat,
  isRealCover,
  randInt,
  real,
  rng,
  shortTitle,
  spineSpec,
  stackH,
  tidyCaps,
  type H3Payload,
  type H3Story,
} from "./h3data";
import { Arrow, Flame, FollowGlyph, FollowingGlyph, Plank } from "./icons";
import "./home-h3.css";

type Props = { payload: HomePayload & { h3?: H3Payload } };

/* ---------------- shared context ---------------- */

type Ctx = {
  h3: H3Payload;
  opened: Set<number>;
  width: number;
  narrow: boolean;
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

/* ---------------- theme dots (header, same four as the reader) ---------------- */

type Theme = "dark" | "ember" | "light" | "sepia";
const THEMES: { id: Theme; label: string; swatch: string }[] = [
  { id: "dark", label: "Dark", swatch: "#1f140f" },
  { id: "ember", label: "Ember", swatch: "#372016" },
  { id: "light", label: "Light", swatch: "#f6f0e2" },
  { id: "sepia", label: "Sepia", swatch: "#f8e9cd" },
];

function currentTheme(): Theme {
  const t = document.documentElement.getAttribute("data-hw-palette");
  return t === "ember" || t === "light" || t === "sepia" ? t : "dark";
}

function applyTheme(t: Theme) {
  const html = document.documentElement;
  html.setAttribute("data-hw-palette", t);
  html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
  // Persist exactly as the chapter reader does, so Home and the reader stay in step.
  try {
    window.localStorage.setItem("hw:readerTheme", t === "ember" ? "hw-reader-theme-ember" : t === "light" || t === "sepia" ? "hw-reader-theme-light" : "");
    const raw = window.localStorage.getItem("hw:roomReader:v1");
    const st = (raw ? JSON.parse(raw) : {}) || {};
    st.paper = t === "sepia" ? "sepia" : "";
    window.localStorage.setItem("hw:roomReader:v1", JSON.stringify(st));
  } catch {
    /* storage blocked: the choice lasts for this page view */
  }
}

function ThemeDots() {
  const [host] = useState<HTMLElement | null>(() => {
    if (!document.querySelector(".hw-global-nav__actions")) return null;
    const el = document.createElement("div");
    el.className = "hw-h3-themes-host";
    return el;
  });
  const [theme, setTheme] = useState<Theme>(currentTheme);
  useEffect(() => {
    const actions = document.querySelector<HTMLElement>(".hw-global-nav__actions");
    if (!actions || !host) return;
    actions.insertBefore(host, actions.firstChild);
    return () => host.remove();
  }, [host]);
  if (!host) return null;
  return createPortal(
    <div className="hw-h3-themes" role="radiogroup" aria-label="Reading theme">
      {THEMES.map((t) => (
        <button
          key={t.id}
          type="button"
          role="radio"
          aria-checked={theme === t.id}
          aria-label={t.label}
          title={t.label}
          className={theme === t.id ? "on" : undefined}
          onClick={() => {
            applyTheme(t.id);
            setTheme(t.id);
          }}
        >
          <b style={{ background: t.swatch }} />
        </button>
      ))}
    </div>,
    host,
  );
}

/* ---------------- primitives ---------------- */

function Sh({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="sh">
      <h2 className="st">{title}</h2>
      {children}
    </div>
  );
}

function Lnk({ href, label = "See all" }: { href: string; label?: string }) {
  return (
    <a className="lnk" href={href}>
      {label}
      <Arrow />
    </a>
  );
}

type Coverable = { id: number; title: string; url: string; cover?: string; author?: string; genre?: string; excerpt?: string; cloth?: [string, string] };

function CoverFace({ s, w }: { s: Coverable; w: number }) {
  if (isRealCover(s.cover)) return <img src={s.cover} alt="" loading="lazy" decoding="async" />;
  const [bg, fg] = s.cloth || ["#4a3428", "#f1d2a0"];
  return (
    <div
      className={`ccov${w < 70 ? " tiny" : ""}`}
      style={{ fontSize: `${Math.max(8, w * 0.125).toFixed(1)}px`, background: `radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,#fff 8%),${bg})`, color: fg }}
    >
      <b>{decode(s.title)}</b>
      {s.author ? <em>{decode(s.author)}</em> : null}
    </div>
  );
}

/** Face-out cover with the existing description overlay (genre, blurb, View more, Follow) inside it. */
function Book({ card, w, cls = "", img = false, h }: { card: CardDTO & { cloth?: [string, string] }; w: number; cls?: string; img?: boolean; h?: number }) {
  const { openPreview, boot } = useH3();
  const title = decode(card.title);
  const blurb = overlayBlurb(card.excerpt);
  const genre = card.genre || card.genres?.[0] || "";
  const inner = (
    <>
      <a className="cvl" href={card.url} aria-label={title}>
        <CoverFace s={card} w={w} />
      </a>
      <div className="ov">
        {/* .ov is a size container: small covers get a smaller layout instead of clipping */}
        <div className="ovi">
          {genre ? <span className="g">{decode(genre)}</span> : null}
          {blurb ? <p>{blurb}</p> : null}
          <div className="bt">
            <button type="button" className="vm" onClick={(e) => openPreview(card, e.currentTarget)}>
              <span className="vw">View </span>more<span className="hw-h3-sr">{` about ${title}`}</span>
            </button>
            {card.id > 0 ? <RoomFollowButton storyId={card.id} title={title} boot={boot} className="fo" variant="icon" /> : null}
          </div>
        </div>
      </div>
    </>
  );
  if (img) {
    return (
      <div className={`bk ${cls}`}>
        <div className="cimg" style={{ width: w, height: h }}>
          {inner}
        </div>
      </div>
    );
  }
  return (
    <div className={`bk ${cls}`}>
      <div className="cov">{inner}</div>
    </div>
  );
}

function Spine({ s, w, h, rib = false }: { s: H3Story; w: number; h: number; rib?: boolean }) {
  const sp = spineSpec(s, w, h);
  return (
    <div className={sp.cls} style={sp.style as CSSProperties}>
      <i className="face" />
      {sp.coverless ? (
        <>
          <i className="bd" style={{ top: 14 }} />
          <i className="bd" style={{ top: 19 }} />
          <i className="bd" style={{ bottom: 16 }} />
        </>
      ) : (
        <i className="lab" />
      )}
      <b style={{ fontSize: `${sp.fs.toFixed(1)}px` }}>{sp.title}</b>
      {rib ? <span className="rib" /> : null}
    </div>
  );
}

function Caps({ items, cw, sg }: { items: CardDTO[]; cw?: number; sg?: number }) {
  return (
    <div className="caps" style={{ ...(cw ? { ["--cw" as string]: `${cw}px` } : {}), ...(sg ? { ["--sg" as string]: `${sg}px` } : {}) }}>
      {items.map((s) => (
        <div className="cap" key={s.id}>
          <div className="t">
            <a href={s.url}>{decode(s.title)}</a>
          </div>
          {s.author ? <div className="a">{decode(s.author)}</div> : null}
          <div className="r">{countLine(s.readers, "read")}</div>
        </div>
      ))}
    </div>
  );
}

/** Real member follow (hw_social_follow_toggle). Imported authors have no pill. */
function FollowPill({ uid, name }: { uid: number; name: string }) {
  const { h3, boot } = useH3();
  const st = h3.follow[String(uid)];
  const [on, setOn] = useState(Boolean(st?.following));
  const [busy, setBusy] = useState(false);
  if (!st?.followable) return null;
  const label = on ? "Following" : "Follow";
  if (!h3.logged_in) {
    return (
      <a className="fol" href={h3.login_url} aria-label={`Follow ${name}`}>
        <FollowGlyph />
        Follow
      </a>
    );
  }
  return (
    <button
      type="button"
      className={`fol${on ? " on" : ""}`}
      aria-pressed={on}
      aria-label={`${label} ${name}`}
      disabled={busy}
      onClick={() => {
        setBusy(true);
        void postRegistryAction<{ success?: boolean; data?: { following?: boolean } }>("hw_social_follow_toggle", { user_id: uid }, boot)
          .then(({ data }) => {
            if (data?.success && typeof data.data?.following === "boolean") {
              setOn(data.data.following);
              st.following = data.data.following;
            }
          })
          .catch((err) => console.error(err))
          .finally(() => setBusy(false));
      }}
    >
      {on ? <FollowingGlyph /> : <FollowGlyph />}
      {label}
    </button>
  );
}

/* ---------------- New this week + Weekly prompt ---------------- */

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

function NewThisWeek({ items, prompt }: { items: CardDTO[]; prompt?: PromptDTO }) {
  const { width, narrow } = useH3();
  const hasPrompt = Boolean(prompt && (prompt.title || "").trim());
  const n = narrow ? items.length : fitCount(width - 52, 128, 28, Math.min(6, items.length), hasPrompt ? 328 : 0);
  const shown = items.slice(0, n);
  if (!shown.length && !hasPrompt) return null;
  const headW = shown.length ? shown.length * 156 - 28 + 8 : 300;
  return (
    <section className="sec first" aria-label="New this week">
      <div className="sh" style={{ width: narrow ? undefined : headW }}>
        <h2 className="st">New this week</h2>
        <Lnk href={exploreUrl()} />
      </div>
      <div className="shelf" style={{ ["--cw" as string]: "128px", ["--sg" as string]: "28px", ["--pin" as string]: "26px" }}>
        <div className="books" style={{ gap: 28 }}>
          {shown.map((s) => (
            <Book key={s.id} card={s} w={128} />
          ))}
          <PromptCard prompt={prompt} />
        </div>
        <Plank l={1} lx="30%" />
        <Caps items={shown} />
      </div>
    </section>
  );
}

/* ---------------- Trio ---------------- */

function LatestUpdates({ latest, following }: { latest: CardDTO[]; following: CardDTO[] }) {
  const { h3 } = useH3();
  const [mode, setMode] = useState<"all" | "following">("all");
  const rows = (mode === "following" ? following : latest).slice(0, 4);
  return (
    <section aria-label="Latest updates">
      <div className="sh">
        <h2 className="st">Latest updates</h2>
        <div className="shc">
          <div className="seg" role="tablist" aria-label="Latest updates">
            {(["all", "following"] as const).map((m) => (
              <button key={m} type="button" role="tab" aria-selected={mode === m} className={mode === m ? "on" : undefined} onClick={() => setMode(m)}>
                {m === "all" ? "All" : "Following"}
              </button>
            ))}
          </div>
          <Lnk href={exploreUrl()} />
        </div>
      </div>
      <div className="body">
        {rows.length ? (
          rows.map((s) => (
            <a className="lr" key={s.id} href={s.chapter_url || s.url}>
              <div className="cov">
                <CoverFace s={{ ...s, cloth: h3.stories[String(s.id)]?.cloth }} w={32} />
              </div>
              <div style={{ minWidth: 0 }}>
                <div className="t ell">{decode(s.title)}</div>
                {s.last_chapter ? <div className="c ell">{tidyCaps(decode(s.last_chapter))}</div> : null}
              </div>
            </a>
          ))
        ) : (
          <p className="none">{mode === "following" ? "Nothing new from stories you follow yet." : "No new chapters yet."}</p>
        )}
      </div>
    </section>
  );
}

function MostBoosted({ items }: { items: MostBoostedItemDTO[] }) {
  const { h3 } = useH3();
  const rows = items
    .filter((r) => r?.story?.id && !r.story.is_dummy)
    .map((r, i) => ({ r, i }))
    .sort((a, b) => (Number(b.r.embers) || 0) - (Number(a.r.embers) || 0) || a.i - b.i)
    .map(({ r }) => r)
    .slice(0, 5);
  if (!rows.length) return null;
  const max = Math.max(0, ...rows.map((r) => Number(r.embers) || 0));
  return (
    <section aria-label="Most boosted">
      <Sh title="Most boosted">
        <Lnk href={h3.boost_help_url} label="How boosting works" />
      </Sh>
      <div className="body">
        <div className="mb">
          {rows.map((r, i) => {
            const v = Math.max(0, Number(r.embers) || 0);
            // Bar length is proportional to real boosts (boosts / max); 0 boosts is a thin stub.
            const pct = max > 0 ? (100 * v) / max : 0;
            const inBar = pct >= 60;
            const sp = i === 0 && v > 0 ? h3.stories[String(r.story.id)]?.spine : null;
            const [bg, fg] = FLATC[i % FLATC.length];
            const style: CSSProperties = { width: v > 0 ? `max(${pct.toFixed(1)}%, 18px)` : "6px", backgroundColor: bg, color: fg };
            if (sp) Object.assign(style, { backgroundImage: `url("${sp.flat}")`, backgroundSize: "100% 100%" });
            const tStyle: CSSProperties = inBar ? { left: "24px", color: fg } : { left: v > 0 ? `calc(max(${pct.toFixed(1)}%, 18px) + 12px)` : "18px" };
            return (
              <a className="mbr" key={r.story.id} href={r.story.url}>
                <span className={`mbn${i === 0 ? " top" : ""}`}>{i + 1}</span>
                <div className="mbt">
                  <div className={`flat${i === 0 && v > 0 ? " top" : ""}${sp ? " cvf" : ""}${v > 0 ? "" : " stub"}`} style={style} aria-hidden="true" />
                  <span className={`mtl${inBar ? " in" : ""}${inBar && sp ? " cvf" : ""}`} style={tStyle}>
                    {decode(r.story.title)}
                  </span>
                </div>
                <span className={`mbv${i === 0 ? " top" : ""}`}>
                  <b>{v.toLocaleString("en-US")}</b>
                  {v === 1 ? "boost" : "boosts"}
                </span>
              </a>
            );
          })}
        </div>
      </div>
    </section>
  );
}

function RisingWriters({ writers }: { writers: RisingWriterDTO[] }) {
  const rows = writers.filter((w) => w && w.id > 0).slice(0, 5);
  if (!rows.length) return null;
  return (
    <section aria-label="Rising writers">
      <Sh title="Rising writers">
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="body">
        {rows.map((w) => (
          <div className="rw" key={w.id}>
            <a className="ini" href={w.url} aria-hidden="true" tabIndex={-1}>
              {w.initials || decode(w.name).slice(0, 1)}
            </a>
            <div style={{ minWidth: 0 }}>
              <a className="nm ell" href={w.url}>
                {decode(w.name)}
              </a>
              <div className="rd">{countLine(w.readers, "reader")}</div>
            </div>
            <FollowPill uid={w.id} name={decode(w.name)} />
          </div>
        ))}
      </div>
    </section>
  );
}

/* ---------------- Genre stacks ---------------- */

function GenreStacks() {
  const { h3, width, narrow } = useH3();
  const items = h3.genres.items.filter((g) => g.stories > 0);
  const n = narrow ? items.length : fitCount(width - 44, 128, 8, Math.min(9, items.length));
  const shown = items.slice(0, n);
  if (!shown.length) return null;
  const max = Math.max(0, ...shown.map((g) => g.views));
  return (
    <section className="sec gs" aria-label="What’s burning right now?">
      <Sh title="What’s burning right now?">
        <Lnk href={h3.genres_url || exploreUrl()} label="Explore genres" />
      </Sh>
      <div className="shelf">
        <div className="ggrow">
          {shown.map((g) => {
            const r = rng(hashStr(g.slug) + 3);
            const H = stackH(g.views, max);
            const T = 18;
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
                  {top ? <Book card={cardFromStory(top)} w={100} h={150} img /> : null}
                  <div className="gfl">
                    {flats.map((s) => {
                      const L = randInt(r, 114, 124);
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
                          style={{ height: t, width: randInt(r, 120, 128), marginLeft: randInt(r, -4, 4), ["--hc" as string]: hc }}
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
    </section>
  );
}

/* ---------------- Quick reads ---------------- */

function QuickReads({ items }: { items: CardDTO[] }) {
  const { width, narrow } = useH3();
  const n = narrow ? items.length : fitCount(width - 52, 112, 22, Math.min(9, items.length));
  const shown = items.slice(0, n);
  if (!shown.length) return null;
  return (
    <section className="sec" aria-label="Quick reads">
      <Sh title="Quick reads">
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="shelf" style={{ ["--cw" as string]: "112px", ["--sg" as string]: "22px", ["--pin" as string]: "26px" }}>
        <div className="books">
          {shown.map((s) => (
            <Book key={s.id} card={s} w={112} />
          ))}
        </div>
        <Plank l={0.6} lx="30%" />
        <Caps items={shown} />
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

/** Spine that turns to its real cover on the first click; the second click (on the cover) opens the story. */
function ShelfSpine({ s, w, h, cw, isOpen, rib, onOpen, onClose }: { s: H3Story; w: number; h: number; cw: number; isOpen: boolean; rib: boolean; onOpen: () => void; onClose: () => void }) {
  const title = decode(s.title);
  return (
    <div
      className={`ssi${isOpen ? " open" : ""}`}
      style={{ ["--w" as string]: `${w}px`, ["--h" as string]: `${h}px`, ["--cw" as string]: `${cw}px` }}
      role="button"
      tabIndex={0}
      aria-expanded={isOpen}
      aria-label={title}
      onClick={(e) => {
        if (isOpen && (e.target as HTMLElement).closest(".cvf")) return; // second click follows the link
        e.preventDefault();
        e.stopPropagation();
        onOpen();
      }}
      onKeyDown={(e) => {
        if (e.key === "Escape") {
          onClose();
          (e.currentTarget as HTMLElement).focus();
          return;
        }
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          if (isOpen) window.location.href = s.url;
          else onOpen();
        }
      }}
    >
      <div className="turn">
        <div className="spf">
          <Spine s={s} w={w} h={h} rib={rib} />
        </div>
        <a className="cvf" href={s.url} tabIndex={isOpen ? 0 : -1} aria-label={`Open ${title}`}>
          {isRealCover(s.cover) ? (
            <img src={s.cover} alt="" loading="lazy" decoding="async" />
          ) : (
            <div className="cov" style={{ height: "100%" }}>
              <CoverFace s={s} w={cw} />
            </div>
          )}
          {rib ? <span className="drib" /> : null}
        </a>
      </div>
    </div>
  );
}

/* ---------------- Author Collections ---------------- */

function AuthorCollections() {
  const { h3, width, narrow, opened } = useH3();
  const [openId, setOpenId] = useShelfOpen("authors");
  const rowRef = useRef<HTMLDivElement | null>(null);
  const sets = h3.authors
    .map((a) => ({ a, stories: a.ids.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[] }))
    .filter((x) => x.stories.length >= 2);
  // Fit whole sets (face 138 + up to 4 spines) with at least 24px (or 16px with 38px spines) between them.
  const laid = sets.map(({ a, stories }) => {
    const r = rng(a.author_id * 13 + 8);
    const rest = stories.slice(1, 5).map((s) => ({ s, w: [38, 40, 42, 44][randInt(r, 0, 3)], h: randInt(r, 196, 214) }));
    return { a, face: stories[0], rest };
  });
  const setW = (x: { rest: { w: number }[] }) => 143 + x.rest.reduce((t, y) => t + y.w + 3, 0);
  const avail = Math.max(0, width - 44);
  let n = laid.length;
  let tight = false;
  if (!narrow) {
    n = Math.min(5, laid.length);
    const need = (k: number, gap: number, wOf: (x: (typeof laid)[number]) => number) => laid.slice(0, k).reduce((t, x) => t + wOf(x), 0) + (k - 1) * gap;
    const tightW = (x: (typeof laid)[number]) => 143 + x.rest.length * 41;
    while (n > 1 && need(n, 24, setW) > avail) {
      if (!tight && need(n, 16, tightW) <= avail) {
        tight = true;
        break;
      }
      n -= 1;
    }
  }
  const shown = laid.slice(0, n).map((x) => (tight ? { ...x, rest: x.rest.map((r) => ({ ...r, w: 38 })) } : x));

  // Same open behaviour as the Story shelf. The opened cover widens its set; the gaps give way first
  // (down to 12px), then the whole row shifts left so nothing runs past the right edge.
  let gap = 0;
  let shift = 0;
  if (!narrow && shown.length) {
    const total = shown.reduce((t, x) => t + setW(x), 0);
    const k = Math.max(1, shown.length - 1);
    gap = shown.length > 1 ? Math.max(16, (avail - total) / k) : 0;
    if (openId) {
      let left = 0;
      let extra = 0;
      let openLeft = 0;
      shown.forEach((x) => {
        let inner = 143;
        for (const y of x.rest) {
          if (y.s.id === openId) {
            extra = Math.round(y.h / 1.5) - y.w;
            openLeft = left + inner;
          }
          inner += y.w + 3;
        }
        left += setW(x);
      });
      if (extra > 0) {
        gap = shown.length > 1 ? Math.max(12, Math.min(gap, (avail - total - extra) / k)) : 0;
        const totalOpen = total + extra + gap * (shown.length - 1);
        if (totalOpen > avail) {
          // openLeft counted without gaps; add the gaps before the open set.
          const before = shown.findIndex((x) => x.rest.some((y) => y.s.id === openId));
          shift = Math.max(avail - totalOpen, -(openLeft + before * gap));
        }
      }
    }
  }

  useEffect(() => {
    if (!openId || !narrow) return;
    rowRef.current?.querySelector<HTMLElement>(".ssi.open")?.scrollIntoView({ block: "nearest", inline: "nearest", behavior: "smooth" });
  }, [openId, narrow]);

  if (!shown.length) return null;
  const rowStyle: CSSProperties | undefined = narrow ? undefined : { gap: `${gap.toFixed(1)}px`, transform: shift ? `translateX(${shift.toFixed(1)}px)` : undefined };
  return (
    <section className="sec d2" aria-label="Author Collections">
      <Sh title="Author Collections">
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="shelf">
        <div className="aclip">
          <div className="arow" ref={rowRef} style={rowStyle}>
            {shown.map(({ a, face, rest }) => (
              <div className="aset" key={a.author_id}>
                <div className="abooks">
                  <Book card={{ ...cardFromStory(face), cloth: face.cloth }} w={138} h={207} img />
                  {rest.map(({ s, w, h }) => (
                    <ShelfSpine key={s.id} s={s} w={w} h={h} cw={Math.round(h / 1.5)} isOpen={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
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
            ))}
          </div>
        </div>
        <Plank l={0.6} lx="30%" />
      </div>
    </section>
  );
}

/* ---------------- Story shelf ---------------- */

type SortMode = "date" | "readers" | "genre";

function StoryShelf() {
  const { h3, opened, narrow } = useH3();
  const [sort, setSort] = useState<SortMode>("date");
  const [openId, setOpenId] = useShelfOpen("story");
  const clipRef = useRef<HTMLDivElement | null>(null);
  const [clipW, setClipW] = useState(0);

  useLayoutEffect(() => {
    const el = clipRef.current;
    if (!el) return;
    const read = () => setClipW(el.clientWidth);
    read();
    const ro = new ResizeObserver(read);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const all = useMemo(() => {
    const list = h3.order.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[];
    const byReads = (a: H3Story, b: H3Story) => b.readers - a.readers || b.views - a.views || a.title.localeCompare(b.title);
    if (sort === "readers") return [...list].sort(byReads);
    if (sort === "genre") {
      return [...list].sort((a, b) => (a.genre || "~").localeCompare(b.genre || "~") || byReads(a, b));
    }
    return [...list].sort((a, b) => b.published_ts - a.published_ts || b.id - a.id);
  }, [h3, sort]);

  const avail = Math.max(0, clipW - 52);
  const items = useMemo(() => {
    // Spines 42–58px (normalised to fill the row exactly, 3px gaps), 196–228px tall.
    const count = narrow ? all.length : Math.max(1, Math.min(all.length, Math.floor((avail + 3) / 53)));
    const picked = all.slice(0, count).map((s) => {
      const r = rng(s.id * 97 + 21);
      return { s, w0: randInt(r, 42, 58), h: randInt(r, 196, 228) };
    });
    if (!narrow && avail > 0 && picked.length) {
      const space = avail - 3 * (picked.length - 1);
      const sum = picked.reduce((t, x) => t + x.w0, 0);
      const f = space / sum;
      let used = 0;
      const out = picked.map((x) => {
        const w = Math.floor(x.w0 * f);
        used += w;
        return { ...x, w };
      });
      out[out.length - 1].w += space - used;
      return out.map((x) => ({ ...x, cw: Math.round(x.h / 1.5) }));
    }
    return picked.map((x) => ({ ...x, w: x.w0, cw: Math.round(x.h / 1.5) }));
  }, [all, avail, narrow]);

  // Row shift so the opened cover never overflows the right edge (summed widths, not offsetLeft).
  let shift = 0;
  if (openId && !narrow) {
    let left = 0;
    for (const it of items) {
      if (it.s.id === openId) {
        const right = left + it.cw;
        shift = right > avail ? avail - right : 0;
        break;
      }
      left += it.w + 3;
    }
  }

  useEffect(() => {
    if (!openId || !narrow) return;
    clipRef.current?.querySelector<HTMLElement>(".ssi.open")?.scrollIntoView({ block: "nearest", inline: "nearest", behavior: "smooth" });
  }, [openId, narrow]);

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
        <div className="ssclip" ref={clipRef}>
          <div className="ssrow" style={{ transform: shift ? `translateX(${shift}px)` : undefined }}>
            {items.map(({ s, w, h, cw }) => (
              <ShelfSpine key={s.id} s={s} w={w} h={h} cw={cw} isOpen={openId === s.id} rib={opened.has(s.id)} onOpen={() => setOpenId(s.id)} onClose={() => setOpenId(0)} />
            ))}
          </div>
        </div>
        <Plank l={0.42} lx="50%" />
      </div>
    </section>
  );
}

/* ---------------- footer ---------------- */

function Footer() {
  const { h3 } = useH3();
  const year = new Date().getFullYear();
  return (
    <footer className="foot">
      <a className="flogo" href={homeUrl()}>
        <Flame />
        Hearthwrite
      </a>
      <nav aria-label="Footer">
        {(h3.footer || []).map((l) => (
          <a key={l.label} href={l.url}>
            {l.label}
          </a>
        ))}
      </nav>
      <span className="meta">© {year} Hearthwrite</span>
    </footer>
  );
}

/* ---------------- page ---------------- */

/** Space left under the New this week captions at the fold, in screen px. */
const FOLD_GAP = 20;

export function HomeH3({ payload }: Props) {
  const h3 = payload.h3;
  const boot = useMemo(() => getWpBootstrap(), []);
  const wRef = useRef<HTMLDivElement | null>(null);
  const pageRef = useRef<HTMLDivElement | null>(null);
  const [width, setWidth] = useState(1296);
  const [narrow, setNarrow] = useState(() => window.matchMedia("(max-width: 767px)").matches);
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);

  useLayoutEffect(() => {
    const el = wRef.current;
    if (!el) return;
    const read = () => {
      const cs = window.getComputedStyle(el);
      setWidth(el.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight));
      setNarrow(window.matchMedia("(max-width: 767px)").matches);
    };
    read();
    const ro = new ResizeObserver(read);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  // "Moved closer": on desktop the page is zoomed so the hero + New this week fill the first screen
  // (the New this week captions end just above the fold; the trio starts below it). Never below 1,
  // never so far that the layout width drops under 1240px.
  useLayoutEffect(() => {
    const page = pageRef.current;
    if (!page) return;
    let raf = 0;
    const fit = () => {
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      if (vw < 1181) {
        page.style.removeProperty("zoom");
        return;
      }
      const nw = page.querySelector<HTMLElement>('section[aria-label="New this week"]');
      if (!nw) return;
      const box = page.getBoundingClientRect();
      const cur = box.width / (page.offsetWidth || 1) || 1;
      const top = box.top + window.scrollY;
      const bottom = (nw.getBoundingClientRect().bottom - box.top) / cur;
      if (bottom <= 0) return;
      const z = Math.max(1, Math.min((vh - top - FOLD_GAP) / bottom, vw / 1240, 1.8));
      const next = z.toFixed(3);
      if (page.style.zoom !== next) {
        page.style.zoom = next;
        // The new layout width can re-wrap captions; settle once more on the next frame.
        raf = requestAnimationFrame(fit);
      }
    };
    const onResize = () => {
      cancelAnimationFrame(raf);
      raf = requestAnimationFrame(fit);
    };
    fit();
    void document.fonts?.ready.then(fit);
    window.addEventListener("resize", onResize);
    return () => {
      cancelAnimationFrame(raf);
      window.removeEventListener("resize", onResize);
    };
  }, []);

  // Sticky header: transparent over the hero, --head 88% + blur + hairline once scrolled.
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
  const ctx = useMemo<Ctx | null>(() => (h3 ? { h3, opened, width, narrow, openPreview, boot } : null), [h3, opened, width, narrow, openPreview, boot]);

  const heroStories = useMemo(() => (h3 ? (h3.hero.map((id) => h3.stories[String(id)]).filter(Boolean) as H3Story[]) : []), [h3]);
  const cloth = useCallback(
    (list?: CardDTO[]) => real(list).map((c) => ({ ...c, cloth: h3?.stories[String(c.id)]?.cloth })),
    [h3],
  );

  // Top 5: real boost totals first, then real stories with 0 boosts as honest "0 boosts" rows
  // (the server sends every boosted story, so the rest of the catalogue really has 0).
  const boosted = useMemo<MostBoostedItemDTO[]>(() => {
    const realRows = (payload.most_boosted ?? []).filter((r) => r?.story?.id && !r.story.is_dummy && Number(r.embers) > 0).slice(0, 5);
    const ids = new Set(realRows.map((r) => r.story.id));
    const onShelf = new Set(real(payload.new_this_week).slice(0, 6).map((s) => s.id));
    const pool: CardDTO[] = [];
    for (const s of [...real(payload.popular), ...real(payload.trending), ...real(payload.featured_stories), ...real(payload.latest)]) {
      if (!ids.has(s.id) && !pool.some((p) => p.id === s.id)) pool.push(s);
    }
    pool.sort((a, b) => Number(onShelf.has(a.id)) - Number(onShelf.has(b.id)));
    return [...realRows, ...pool.slice(0, Math.max(0, 5 - realRows.length)).map((story) => ({ story, embers: 0, supporters: 0 }))];
  }, [payload]);

  if (!h3 || !ctx) {
    return <div className="hw-h3" />;
  }
  return (
    <H3Ctx.Provider value={ctx}>
      <div className="hw-h3" data-hw-homepage="react-h3">
        <div className="wallglow" aria-hidden="true" />
        <div className="grain" aria-hidden="true" style={{ position: "fixed" }} />
        <ThemeDots />
        <div className="page" ref={pageRef}>
          <HeroH3 stories={heroStories} meta={h3.hero_meta} ritual={payload.reading_ritual} />
          <div className="W" ref={wRef}>
            <NewThisWeek items={cloth(payload.new_this_week)} prompt={payload.prompt} />
            <div className="sec">
              <div className="trio">
                <LatestUpdates latest={real(payload.latest)} following={real(payload.followed_updates)} />
                <MostBoosted items={boosted} />
                <RisingWriters writers={payload.rising_writers || []} />
              </div>
              <Plank l={0.85} lx="35%" />
            </div>
            <GenreStacks />
            <QuickReads items={cloth(payload.quick_reads)} />
            <AuthorCollections />
            <StoryShelf />
          </div>
          <Footer />
        </div>
      </div>
      {preview ? <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={() => setPreview(null)} /> : null}
    </H3Ctx.Provider>
  );
}

export default HomeH3;
