/**
 * H3 homepage (approved by Tre 2026-11-18; brief hw-home-r10/h3/final/BUILD-BRIEF.md).
 * Order: hero · Trending (+ Weekly prompt) · Recently updated · Top genres · Quick reads ·
 * Author Collections · Story shelf · footer. Titles and authors under cards; stats on hover. Follow
 * never Like, cover overlays stay inside the cover, CSS/SVG art + real covers only.
 * Colours come from the reader palette tokens (CSS/HearthWriteReaderPalettes.css).
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from "react";
import { createPortal } from "react-dom";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import { postRegistryAction } from "../../../lib/registryAjax";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import type { HomePayload, PromptDTO } from "../../../types/home";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import { RoomFollowButton } from "../RoomFollowButton";
import { overlayBlurb } from "../roomFormat";
import "../../explore/room/explore-room.css";
import { HeroH3 } from "./HeroH3";
import {
  cardFromStory,
  countLine,
  decode,
  hashStr,
  heat,
  isRealCover,
  randInt,
  real,
  rng,
  shortTitle,
  spineSpec,
  stackH,
  type H3Payload,
  type H3Story,
} from "./h3data";
import { Arrow, Flame, FollowGlyph, FollowingGlyph, Plank } from "./icons";
import "./home-h3.css";

/** One cover size for every face-out list (Trending, Recently updated, Quick reads); spines and stacks scale from it. */
const COVER_W = 144;
const SHELF_VARS = { ["--cw" as string]: `${COVER_W}px`, ["--sg" as string]: "30px", ["--pin" as string]: "26px" } as CSSProperties;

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
    <>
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
      </div>
    </>,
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
  const stat = [card.rating > 0 ? `★ ${card.rating.toFixed(1)}` : "", card.readers > 0 ? countLine(card.readers, "read") : ""].filter(Boolean).join(" · ");
  const inner = (
    <>
      <a className="cvl" href={card.url} aria-label={title}>
        <CoverFace s={card} w={w} />
      </a>
      <div className="ov">
        {/* .ov is a size container: small covers get a smaller layout instead of clipping */}
        <div className="ovi">
          {genre ? <span className="g">{decode(genre)}</span> : null}
          {stat ? <span className="stt">{stat}</span> : null}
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

/**
 * Full-width shelf rail. Side buttons turn a whole "page" of cards; mouse click-and-drag is the
 * secondary navigator; touch / trackpad swipe scroll natively. The wheel is left to the page.
 * No width shrinking, no ResizeObserver, no React state in the scroll path.
 */
function ShelfRail({
  label,
  className = "rail",
  children,
  aside = null,
}: {
  label: string;
  className?: string;
  children: ReactNode;
  aside?: ReactNode;
}) {
  const railRef = useRef<HTMLDivElement>(null);
  const prevRef = useRef<HTMLButtonElement>(null);
  const nextRef = useRef<HTMLButtonElement>(null);
  const lock = useRef(false);

  useEffect(() => {
    const rail = railRef.current;
    const prev = prevRef.current;
    const next = nextRef.current;
    if (!rail || !prev || !next) return;

    const cards = () => {
      const host = rail.querySelector<HTMLElement>(":scope .books, :scope .ggrow, :scope .ssrow, :scope .arow");
      if (!host) return [] as HTMLElement[];
      return [...host.children].filter((node): node is HTMLElement => {
        if (!(node instanceof HTMLElement)) return false;
        return node.classList.contains("bk") || node.classList.contains("gg") || node.classList.contains("aset") || node.classList.contains("ssi");
      });
    };

    const syncButtons = () => {
      const max = Math.max(0, rail.scrollWidth - rail.clientWidth);
      prev.disabled = rail.scrollLeft <= 2;
      next.disabled = rail.scrollLeft >= max - 2;
    };

    const maxScroll = () => Math.max(0, rail.scrollWidth - rail.clientWidth);

    /** Scroll position that puts a card at the rail's snap edge (CSS scroll-padding-left). */
    const pad = () => parseFloat(getComputedStyle(rail).scrollPaddingLeft) || 0;
    const edge = (c: HTMLElement) => c.offsetLeft - pad();

    /** Index of the card whose snap position is nearest to x. */
    const nearest = (list: HTMLElement[], x: number) => {
      let i = 0;
      let best = Infinity;
      for (let n = 0; n < list.length; n++) {
        const d = Math.abs(edge(list[n]) - x);
        if (d < best) {
          best = d;
          i = n;
        }
      }
      return i;
    };

    const goTo = (left: number) => {
      lock.current = true;
      rail.scrollTo({ left: Math.max(0, Math.min(maxScroll(), left)), behavior: "smooth" });
      window.setTimeout(() => {
        lock.current = false;
        syncButtons();
      }, 420);
    };

    /** Turn a page: the first clipped card becomes the left edge (or the last hidden one the right edge). */
    const step = (dir: -1 | 1) => {
      if (lock.current) return;
      const list = cards();
      if (!list.length) return;
      const x = rail.scrollLeft;
      const view = rail.clientWidth;
      const cur = nearest(list, x);
      if (dir > 0) {
        let j = list.findIndex((c) => c.offsetLeft + c.offsetWidth > x + view + 2);
        if (j <= cur) j = Math.min(list.length - 1, cur + 1);
        if (j < 0) j = list.length - 1;
        goTo(edge(list[j]));
      } else {
        const prev = list[Math.max(0, cur - 1)];
        const want = prev.offsetLeft + prev.offsetWidth - view;
        let k = list.findIndex((c) => edge(c) >= want - 2);
        if (k < 0 || k >= cur) k = Math.max(0, cur - 1);
        goTo(edge(list[k]));
      }
    };

    // Click-and-drag (mouse only). Window-level move/up, no pointer capture, so plain clicks still reach links.
    let startX = 0;
    let startScroll = 0;
    let lastX = 0;
    let lastT = 0;
    let vel = 0;
    let down = false;
    let dragged = false;
    const onDown = (event: PointerEvent) => {
      if (event.pointerType !== "mouse" || event.button !== 0 || maxScroll() < 4) return;
      if ((event.target as HTMLElement).closest("input, select, textarea")) return;
      down = true;
      dragged = false;
      startX = lastX = event.clientX;
      startScroll = rail.scrollLeft;
      lastT = performance.now();
      vel = 0;
      window.addEventListener("pointermove", onMove);
      window.addEventListener("pointerup", onUp);
      window.addEventListener("pointercancel", onUp);
    };
    const onMove = (event: PointerEvent) => {
      if (!down) return;
      const dx = event.clientX - startX;
      if (!dragged) {
        if (Math.abs(dx) < 6) return;
        dragged = true;
        rail.classList.add("is-dragging");
        window.getSelection()?.removeAllRanges();
      }
      const now = performance.now();
      if (now > lastT) vel = (event.clientX - lastX) / (now - lastT);
      lastX = event.clientX;
      lastT = now;
      rail.scrollLeft = startScroll - dx;
    };
    const onUp = () => {
      window.removeEventListener("pointermove", onMove);
      window.removeEventListener("pointerup", onUp);
      window.removeEventListener("pointercancel", onUp);
      if (!down) return;
      down = false;
      if (!dragged) return;
      // Settle on a card; a quick flick carries about 150ms further.
      const list = cards();
      const target = rail.scrollLeft - vel * 150;
      rail.classList.remove("is-dragging");
      if (list.length) goTo(edge(list[nearest(list, target)]));
      window.setTimeout(() => {
        dragged = false;
      }, 60);
    };
    const onClickCapture = (event: MouseEvent) => {
      if (dragged) {
        event.preventDefault();
        event.stopPropagation();
      }
    };
    const onDragStart = (event: Event) => event.preventDefault();
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "ArrowRight") {
        event.preventDefault();
        step(1);
      } else if (event.key === "ArrowLeft") {
        event.preventDefault();
        step(-1);
      }
    };
    const onScroll = () => syncButtons();
    const onPrev = () => step(-1);
    const onNext = () => step(1);

    syncButtons();
    // Styles / fonts / images can land after mount: re-read once the rail or its track changes size.
    // Writes only the buttons' disabled flag (no React state), so it stays cheap.
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(syncButtons) : null;
    ro?.observe(rail);
    if (rail.firstElementChild) ro?.observe(rail.firstElementChild);
    prev.addEventListener("click", onPrev);
    next.addEventListener("click", onNext);
    rail.addEventListener("pointerdown", onDown);
    rail.addEventListener("click", onClickCapture, true);
    rail.addEventListener("dragstart", onDragStart);
    rail.addEventListener("keydown", onKey);
    rail.addEventListener("scroll", onScroll, { passive: true });
    return () => {
      ro?.disconnect();
      prev.removeEventListener("click", onPrev);
      next.removeEventListener("click", onNext);
      rail.removeEventListener("pointerdown", onDown);
      rail.removeEventListener("click", onClickCapture, true);
      rail.removeEventListener("dragstart", onDragStart);
      rail.removeEventListener("keydown", onKey);
      rail.removeEventListener("scroll", onScroll);
      window.removeEventListener("pointermove", onMove);
      window.removeEventListener("pointerup", onUp);
      window.removeEventListener("pointercancel", onUp);
    };
  }, []);

  return (
    <div className="shelf-band">
      <button ref={prevRef} type="button" className="snav snav--prev" aria-label={`Previous ${label}`} disabled>
        <Arrow />
      </button>
      <div ref={railRef} className={className} tabIndex={0} aria-label={label}>
        {children}
      </div>
      {aside ? <div className="shelf-aside">{aside}</div> : null}
      <button ref={nextRef} type="button" className="snav snav--next" aria-label={`Next ${label}`} disabled>
        <Arrow />
      </button>
    </div>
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

function Trending({ items, prompt }: { items: CardDTO[]; prompt?: PromptDTO }) {
  const hasPrompt = Boolean(prompt && (prompt.title || "").trim());
  if (!items.length && !hasPrompt) return null;
  return (
    <section className="sec first" aria-label="Trending">
      <div className="sh">
        <h2 className="st">Trending</h2>
        <Lnk href={exploreUrl()} />
      </div>
      <div className={`shelf${hasPrompt ? " shelf--prompt" : ""}`} style={SHELF_VARS}>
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
                <Book key={s.id} card={s} w={COVER_W} />
              ))}
            </div>
            <Plank l={1} lx="30%" />
            <Caps items={items} />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

/* ---------------- Recently updated ---------------- */

function RecentlyUpdated({ latest, following }: { latest: CardDTO[]; following: CardDTO[] }) {
  const [mode, setMode] = useState<"all" | "following">("all");
  const items = mode === "following" ? following : latest;
  return (
    <section className="sec" aria-label="Recently updated">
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
        <div className="shelf" style={SHELF_VARS}>
          <ShelfRail label="Recently updated stories">
            <div className="rail-track">
              <div className="books">
                {items.map((s) => (
                  <Book key={s.id} card={s} w={COVER_W} />
                ))}
              </div>
              <Plank l={0.85} lx="35%" />
              <Caps items={items} />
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

function QuickReads({ items }: { items: CardDTO[] }) {
  if (!items.length) return null;
  return (
    <section className="sec" aria-label="Quick reads">
      <Sh title="Quick reads">
        <Lnk href={exploreUrl()} />
      </Sh>
      <div className="shelf" style={SHELF_VARS}>
        <ShelfRail label="Quick reads">
          <div className="rail-track">
            <div className="books">
              {items.map((s) => (
                <Book key={s.id} card={s} w={COVER_W} />
              ))}
            </div>
            <Plank l={0.6} lx="30%" />
            <Caps items={items} />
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

/** Spine that turns to its real cover on the first click; the second click (on the cover) opens the story. */
function ShelfSpine({ s, w, h, cw, isOpen, picked = false, rib, onOpen, onClose }: { s: H3Story; w: number; h: number; cw: number; isOpen: boolean; picked?: boolean; rib: boolean; onOpen: () => void; onClose: () => void }) {
  const title = decode(s.title);
  return (
    <div
      className={`ssi${isOpen ? " open" : ""}`}
      data-picked={picked ? "" : undefined}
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

  const trending = cloth(payload.trending);
  const trendingItems = trending.length ? trending : cloth(payload.new_this_week);

  if (!h3 || !ctx) {
    return <div className="hw-h3" />;
  }
  return (
    <H3Ctx.Provider value={ctx}>
      <div className="hw-h3" data-hw-homepage="react-h3">
        <div className="wallglow" aria-hidden="true" />
        <div className="grain" aria-hidden="true" style={{ position: "fixed" }} />
        <ThemeDots />
        <div className="page">
          <HeroH3 stories={heroStories} meta={h3.hero_meta} ritual={payload.reading_ritual} />
          <div className="W">
            <Trending items={trendingItems} prompt={payload.prompt} />
            <RecentlyUpdated latest={real(payload.latest)} following={real(payload.followed_updates)} />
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
