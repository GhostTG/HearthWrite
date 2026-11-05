import { useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import type { CardDTO } from "../../../types/card";
import type { ContinueDTO, GenreTileDTO, HomePayload, PopularTagDTO, PromptDTO } from "../../../types/home";
import { GenreSymbol } from "./genreSymbols";
import hearthSvg from "./hearth.svg?raw";
import "./content-home.css";

export type SpotlightItem = {
  cat: string;
  figure: string;
  story: CardDTO & { chapters?: number; chapter_count?: number; synopsis?: string };
};

export type BoostedItem = {
  story: CardDTO;
  embers: number;
  supporters: number;
};

export type ContentHomePayload = HomePayload & {
  spotlight?: SpotlightItem[];
  most_boosted?: BoostedItem[];
};

type Props = { payload: ContentHomePayload };

function schemeTheme(): "day" | "dark" {
  const root = document.documentElement;
  const scheme = (root.getAttribute("data-hw-scheme") || root.getAttribute("data-scheme") || "").toLowerCase();
  const theme = (root.getAttribute("data-hw-theme") || root.getAttribute("data-theme") || "").toLowerCase();
  const time = (root.getAttribute("data-hw-time") || "").toLowerCase();
  if (scheme === "dark" || theme === "dark" || theme === "midnight" || theme === "cinder" || theme === "ember" && (time === "dusk" || time === "night") || scheme === "night") {
    return "dark";
  }
  // Ember day still uses day tokens with warmer canvas — keep day unless explicitly dark
  if (theme === "ember" && (time === "dusk" || time === "night" || scheme === "dark")) return "dark";
  return "day";
}

function exploreUrl(genre?: string): string {
  const boot = getWpBootstrap();
  const base = String((boot as { exploreUrl?: string }).exploreUrl || "/explore/");
  if (!genre) return base;
  const slug = String(genre).toLowerCase().replace(/\s+/g, "-");
  try {
    const u = new URL(base, window.location.origin);
    u.searchParams.set("genre", slug);
    return u.pathname + u.search;
  } catch {
    return base.replace(/\/?$/, "/") + "?genre=" + encodeURIComponent(slug);
  }
}

function collectionsUrl(slug?: string): string {
  const base = (getWpBootstrap().homeUrl || "/").replace(/\/?$/, "/");
  return slug ? `${base}collections/${slug}/` : `${base}collections/`;
}

function uniqueCards(lists: Array<CardDTO[] | undefined>, limit = 12): CardDTO[] {
  const seen = new Set<number>();
  const out: CardDTO[] = [];
  for (const list of lists) {
    for (const s of list ?? []) {
      if (!s || s.is_dummy || !s.id || s.id <= 0 || seen.has(s.id)) continue;
      seen.add(s.id);
      out.push(s);
      if (out.length >= limit) return out;
    }
  }
  return out;
}
function decodeEntities(raw: string): string {
  if (!raw) return "";
  if (typeof document !== "undefined") {
    const el = document.createElement("textarea");
    el.innerHTML = raw;
    return el.value;
  }
  return raw
    .replace(/&hellip;/gi, "\u2026")
    .replace(/&amp;/gi, "&")
    .replace(/&lt;/gi, "<")
    .replace(/&gt;/gi, ">")
    .replace(/&quot;/gi, '"')
    .replace(/&#8217;/g, "\u2019")
    .replace(/&#(\d+);/g, (_, n) => String.fromCharCode(Number(n)))
    .replace(/&#39;|&apos;/gi, "'")
    .replace(/&#(\d+);/g, (_, n) => String.fromCharCode(Number(n)))
    .replace(/&#x([0-9a-f]+);/gi, (_, h) => String.fromCharCode(parseInt(h, 16)));
}

function cardId(s?: CardDTO | null): number {
  return s && s.id ? Number(s.id) : 0;
}

function withoutIds(list: CardDTO[] | undefined, banned: Set<number>, limit: number): CardDTO[] {
  const out: CardDTO[] = [];
  const seen = new Set<number>();
  for (const s of list || []) {
    const id = cardId(s);
    if (!id || s.is_dummy || banned.has(id) || seen.has(id)) continue;
    seen.add(id);
    out.push(s);
    if (out.length >= limit) break;
  }
  return out;
}


function SectionHead({ title, href }: { title: string; href?: string }) {
  return (
    <header className="sh">
      <h2>{title}</h2>
      <span className="rule" />
      {href ? <a className="more" href={href}>All</a> : null}
    </header>
  );
}

function Cover({ story, w, h, className = "cv" }: { story: CardDTO; w: number; h?: number; className?: string }) {
  const height = h ?? Math.round(w * 1.5);
  const style = { "--w": `${w}px` } as CSSProperties;
  const blank = !story.cover || /placeholder|via\.placeholder/i.test(story.cover);
  if (blank) {
    return (
      <div className={`${className} typo`} style={{ ...style, ["--d" as string]: "#5a3a5e" }}>
        <span className="tb" /><span className="tt">{story.title}</span><span className="ta">{story.author}</span><span className="tb b2" />
      </div>
    );
  }
  return <img className={className} src={story.cover} alt={story.title} width={w} height={height} style={style} loading="eager" decoding="async" fetchPriority="low" />;
}

function ShelfBoard() {
  return (
    <div className="board"><div className="ledge" /><div className="ledge-sh" /><div className="brks">
      {[1,2,3].map((k) => (
        <svg key={k} aria-hidden="true" className={`brk k${k}`} height="16" viewBox="0 0 16 18" width="14">
          <rect fill="currentColor" height="3" width="16" x="0" y="0" />
          <rect fill="currentColor" height="15" width="5" x="5.5" y="3" />
        </svg>
      ))}
    </div></div>
  );
}

function CoverShelf({ title, href, stories, width = 128 }: { title: string; href: string; stories: CardDTO[]; width?: number }) {
  if (!stories.length) return null;
  return (
    <section className="full">
      <SectionHead title={title} href={href} />
      <div className="sh10 quiet" style={{ ["--n" as string]: stories.length, ["--bw" as string]: `${width}px` }}>
        <div className="unit">
          <div className="books">
            {stories.map((s) => (
              <a key={s.id} className="bk5" href={s.url} style={{ ["--w" as string]: `${width}px` }}>
                <Cover story={s} w={width} />
              </a>
            ))}
          </div>
          <ShelfBoard />
        </div>
        <div className="caps">
          {stories.map((s) => (
            <a key={`c-${s.id}`} className="cap" href={s.url} style={{ width }}>
              <b>{s.title}</b><i>{s.author}</i>
            </a>
          ))}
        </div>
      </div>
    </section>
  );
}
function EmberGlyph() {
  return (
    <svg aria-hidden="true" className="emb-g" height="16" viewBox="0 0 16 18" width="14">
      <path d="M8 1.2c.4 2.2-1.2 3.4-1.2 5.2 0 1.4.9 2.4 2.1 2.4 1.5 0 2.6-1.4 2.6-3.1C11.5 3.2 9.8 1.8 8 1.2z" fill="currentColor" />
      <path d="M5.2 9.4c-.2 1.8 1.1 3.2 2.8 3.2 2.1 0 3.6-1.8 3.6-3.8 0-.6-.1-1.2-.3-1.7-.2 1.6-1.4 2.7-2.8 2.7-1.2 0-2.1-.7-2.4-1.7-.4.4-.8 1-.9 1.3z" fill="currentColor" opacity=".55" />
      <ellipse cx="8" cy="15.2" fill="currentColor" opacity=".22" rx="4.2" ry="1.4" />
    </svg>
  );
}

function Hero({ prompt }: { prompt: PromptDTO }) {
  const placeholder = /will appear here soon/i;
  const candidates = [prompt.title, prompt.excerpt].map((s) => (s || "").trim()).filter(Boolean);
  let title = "";
  if (prompt.has_active) {
    title = candidates.find((s) => !placeholder.test(s)) || candidates[0] || "";
  } else {
    title = candidates.find((s) => !placeholder.test(s)) || "";
  }
  if (!title) title = "Weekly Prompt";
  title = decodeEntities(title);
  return (
    <section className="room2 h1 r5">
      <div className="hz">
        <div className="hearth hb" aria-hidden="true" dangerouslySetInnerHTML={{ __html: hearthSvg }} />
      </div>
      <div className="pr">
        <p className="pt">{title}</p>
        <div className="pf">
          <a className="pw cta-walnut" href={prompt.url || "/writing-arena/"}>Write to the prompt</a>
        </div>
      </div>
    </section>
  );
}

function EditorsPicks({ featured, continueItems }: { featured: CardDTO[]; continueItems: ContinueDTO[] }) {
  const lead = featured[0];
  const side = featured.slice(1, 3);
  const continues = continueItems.filter((c) => c && !c.is_dummy).slice(0, 3);
  if (!lead) return null;
  return (
    <section className="frontwrap">
      <SectionHead title="Editors’ picks" href={exploreUrl()} />
      <div className="front">
        <article className="f1">
          <a href={lead.url}><Cover story={lead} w={220} h={330} /></a>
          <div>
            <h2 className="h1"><a href={lead.url}>{lead.title}</a></h2>
            <p className="by">{lead.author}{lead.readers ? ` · ${lead.readers.toLocaleString()} readers` : ""}</p>
            {lead.excerpt ? <p className="ex">{decodeEntities(lead.excerpt || "")}</p> : null}
            <div className="fact">
              <a className="btn" href={lead.chapter_url || lead.url}>Start reading</a>
              {lead.genre ? <span className="sl" style={{ ["--d" as string]: "#5a3a5e" }}>{lead.genre}</span> : null}
            </div>
          </div>
        </article>
        <div className="col2">
          {side.map((s) => (
            <article key={s.id} className="f2">
              <a href={s.url}><Cover story={s} w={112} h={168} /></a>
              <div>
                <h3><a href={s.url}>{s.title}</a></h3>
                <p className="by">{s.author}</p>
                {s.excerpt ? <p className="ex2">{s.excerpt}</p> : null}
                {s.genre ? <span className="sl" style={{ ["--d" as string]: "#6e2420" }}>{s.genre}</span> : null}
              </div>
            </article>
          ))}
        </div>
        <div className="col3 crcol">
          <h3 className="colh">Continue reading</h3>
          {continues.length ? continues.map((c, i) => (
            <a key={c.id || c.title} className={i === 0 ? "cr5 first" : "cr5"} href={c.url}>
              <img className="cv" alt={c.title} src={c.cover || ""} width={i === 0 ? 58 : 40} height={i === 0 ? 87 : 60} style={{ ["--w" as string]: `${i === 0 ? 58 : 40}px` }} />
              <span className="crt">
                <b>{c.title}</b><i>{c.author}</i>
                <span className="crm5">{c.last_chapter || "Continue"}</span>
                <span className="pl" style={{ ["--p" as string]: `${Math.min(1, Math.max(0, Number(c.progress || 0) / (Number(c.progress || 0) > 1 ? 100 : 1)))}` }} />
              </span>
            </a>
          )) : <p className="by">Pick up a story to see it here.</p>}
        </div>
      </div>
    </section>
  );
}

function Rail({ genres, tags }: { genres: GenreTileDTO[]; tags: PopularTagDTO[] }) {
  const [active, setActive] = useState(0);
  const list = genres.slice(0, 10);
  return (
    <aside className="rail">
      <SectionHead title="Genres" href={exploreUrl()} />
      <nav className="gtabs" aria-label="Genres">
        {list.map((g, i) => (
          <a
            key={g.slug}
            href={g.url || exploreUrl(g.slug || g.bucket || g.name)}
            className={i === active ? "on" : undefined}
            aria-current={i === active ? "page" : undefined}
            onMouseEnter={() => setActive(i)}
            onFocus={() => setActive(i)}
          >
            <GenreSymbol genre={g.name} className="gsym" />
            <span>{g.name}</span>
            {g.count ? <b>{g.count}</b> : null}
          </a>
        ))}
      </nav>
      <SectionHead title="Popular tags" href={exploreUrl()} />
      <div className="tags">{tags.slice(0, 18).map((tg) => <a key={tg.slug} className="tg" href={tg.url}><span>{tg.name}</span>{tg.count ? <b>{tg.count}</b> : null}</a>)}</div>
    </aside>
  );
}

function chapterCount(story: SpotlightItem["story"]): number {
  return Number(story.chapters || story.chapter_count || 0) || 0;
}

function Spotlight({ items }: { items: SpotlightItem[] }) {
  const stories = items.filter((it) => it?.story?.id).slice(0, 5);
  const [active, setActive] = useState(0);
  const paused = useRef(false);
  const n = stories.length;
  const safe = n ? ((active % n) + n) % n : 0;
  const cur = n ? stories[safe] : null;

  useEffect(() => {
    if (n < 2) return;
    if (typeof window !== "undefined" && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const id = window.setInterval(() => {
      if (paused.current) return;
      setActive((a) => (a + 1) % n);
    }, 5500);
    return () => window.clearInterval(id);
  }, [n]);

  if (!n || !cur) return null;

  const go = (idx: number) => setActive(((idx % n) + n) % n);
  const syn = decodeEntities(cur.story.synopsis || cur.story.excerpt || "");
  const chapters = chapterCount(cur.story);

  return (
    <section
      className="spotlight"
      data-active={safe}
      onMouseEnter={() => { paused.current = true; }}
      onMouseLeave={() => { paused.current = false; }}
      onFocusCapture={() => { paused.current = true; }}
      onBlurCapture={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget as Node | null)) paused.current = false;
      }}
    >
      <SectionHead title="Spotlight" href={collectionsUrl()} />
      <div className="sp-in">
        <div className="sp-left">
          <div className="sp-stack" data-active={safe}>
            {stories.map((st, i) => {
              const slot = (i - safe + n) % n;
              const cls = slot === 0 ? "sp-card is-front" : `sp-card is-back is-d${Math.min(slot, 4)}`;
              return (
                <button
                  key={st.story.id}
                  type="button"
                  className={cls}
                  style={{ ["--slot" as string]: slot }}
                  aria-pressed={slot === 0}
                  aria-label={`${st.cat}: ${st.story.title}`}
                  onClick={() => go(i)}
                >
                  <span className="sp-frame">
                    <Cover story={st.story} w={250} className="sp-cover" />
                    <span className="sp-shade" aria-hidden="true" />
                  </span>
                </button>
              );
            })}
          </div>
        </div>
        <div className="sp-right">
          <div key={cur.story.id} className="sp-detail is-reveal">
            <p className="sp-cat"><span className="sp-cat-name">{cur.cat}</span>{cur.figure ? <span className="sp-fig">{cur.figure}</span> : null}</p>
            <h3 className="sp-title">{cur.story.title}</h3>
            <p className="sp-by">{cur.story.author}</p>
            {syn ? <p className="sp-syn">{syn}</p> : null}
            <div className="sp-meta">
              <GenreSymbol genre={cur.story.genre || "Drama"} className="gsym sp-gsym" />
              <span>{cur.story.genre || "Story"}</span>
              <span className="dot" aria-hidden="true" />
              <span>{chapters ? `${chapters} chapters` : "Serial"}</span>
            </div>
            <div className="sp-cta">
              <a className="btn" href={cur.story.chapter_url || cur.story.url}>Start reading</a>
              <a className="sp-sec" href={cur.story.url}>Add to shelf</a>
            </div>
          </div>
          <div className="sp-pager" role="tablist" aria-label="Spotlight stories">
            <button type="button" className="sp-nav" aria-label="Previous" onClick={() => go(safe - 1)}>
              <svg className="sp-chev" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="square" strokeLinejoin="miter" d="M10.5 3.5L5.5 8l5 4.5" /></svg>
            </button>
            <div className="sp-segs">
              {stories.map((s, i) => (
                <button key={s.story.id} type="button" className={i === safe ? "sp-seg on" : "sp-seg"} aria-label={s.cat} aria-current={i === safe} onClick={() => go(i)} />
              ))}
            </div>
            <button type="button" className="sp-nav" aria-label="Next" onClick={() => go(safe + 1)}>
              <svg className="sp-chev" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="square" strokeLinejoin="miter" d="M5.5 3.5L10.5 8l-5 4.5" /></svg>
            </button>
          </div>
        </div>
      </div>
    </section>
  );
}

function MostBoosted({ items }: { items: BoostedItem[] }) {
  const rows = items.filter((it) => it?.story?.id);
  if (!rows.length) return null;
  const max = Math.max(...rows.map((r) => Number(r.embers) || 0), 1);
  return (
    <section className="half half-l">
      <SectionHead title="Most Boosted" href={collectionsUrl()} />
      <div className="mb-list">
        {rows.map((row, i) => {
          const embers = Math.max(0, Math.round(Number(row.embers) || 0));
          const pct = Math.round((embers / max) * 100) + "%";
          const coverW = i === 0 ? 96 : 44;
          return (
            <a key={row.story.id} className={i === 0 ? "mb1" : "mb-row"} href={row.story.url}>
              <Cover story={row.story} w={coverW} h={Math.round(coverW * 1.5)} />
              <span className="mb-amt">
                <span className="mb-fig"><EmberGlyph /><b>{embers.toLocaleString()}</b></span>
                <span className="mb-bar" style={{ ["--p" as string]: pct }}><i /></span>
                <span className="mb-sup">{row.supporters > 0 ? `${row.supporters.toLocaleString()} supporter${row.supporters === 1 ? "" : "s"}` : "Community pool"}</span>
              </span>
              <span className="mb-t"><b>{row.story.title}</b><i>{row.story.author}</i></span>
            </a>
          );
        })}
      </div>
    </section>
  );
}

function LatestUpdates({ latest, following }: { latest: CardDTO[]; following: CardDTO[] }) {
  const [mode, setMode] = useState<"all" | "following">("all");
  const source = mode === "following" ? following : latest;
  const rows = source.filter((s) => s && !s.is_dummy).slice(0, 5);
  return (
    <section className="half half-r">
      <header className="sh sh-with-switch">
        <h2>Latest updates</h2>
        <span className="rule" />
        <div className="seg" role="tablist" aria-label="Latest updates scope">
          <button type="button" role="tab" className={mode === "all" ? "on" : undefined} aria-selected={mode === "all"} onClick={() => setMode("all")}>All</button>
          <button type="button" role="tab" className={mode === "following" ? "on" : undefined} aria-selected={mode === "following"} onClick={() => setMode("following")}>Following</button>
        </div>
      </header>
      {rows.length ? (
        <ol className="u12list">
          {rows.map((s) => {
            const chapter = (s.last_chapter || "").trim() || "Update";
            const chapterTitle = decodeEntities((s as CardDTO & { chapter_title?: string }).chapter_title || "");
            return (
              <li key={s.id}>
                <a className="u12" href={s.chapter_url || s.url}>
                  <Cover story={s} w={44} h={66} />
                  <span className="u12-t"><b>{decodeEntities(s.title || "")}</b><i>{decodeEntities(s.author || "")}</i></span>
                  <span className="u12-c"><em>{chapter}</em>{chapterTitle}</span>
                  <span className="u12-m">{s.updated_label || ""}</span>
                </a>
              </li>
            );
          })}
        </ol>
      ) : (
        <p className="lu-empty">{mode === "following" ? "Nothing from followed authors yet." : "No updates yet."}</p>
      )}
    </section>
  );
}

function Classics({ restHome, restNonce }: { restHome: string; restNonce?: string }) {
  const [stories, setStories] = useState<CardDTO[]>([]);
  useEffect(() => {
    const url = `${restHome.replace(/\/?$/, "")}/classics`;
    const headers: Record<string, string> = {};
    if (restNonce) headers["X-WP-Nonce"] = restNonce;
    let cancelled = false;
    fetch(url, { credentials: "same-origin", headers })
      .then((r) => r.json())
      .then((data) => {
        if (cancelled) return;
        const items = Array.isArray(data?.items) ? data.items : Array.isArray(data) ? data : [];
        setStories(items.filter((s: CardDTO) => s && s.id > 0).slice(0, 12).map((s: CardDTO) => ({
          ...s,
          title: decodeEntities(String(s.title || "")),
          author: decodeEntities(String(s.author || "")),
        })));
      })
      .catch(() => undefined);
    return () => { cancelled = true; };
  }, [restHome, restNonce]);
  return <CoverShelf title="Classic stories" href={collectionsUrl("classics")} stories={stories.slice(0, 12)} width={128} />;
}

const SPINE_COLORS = ["#61321c","#293c35","#5a3a5e","#333333","#ab6c3e","#9b4a1f","#896c38","#555e4a","#b53f34","#384d2b","#a27a48","#b59134","#a96d40","#234d6b","#4f1620","#627688","#2f6470","#3f5b3a","#3c4339","#4e4831","#464525","#822726","#3d615e","#174251","#3d415f","#1a2f4b","#a17d49","#816a53","#696a52","#4b5634","#5d5f49","#56532c","#686542","#66733d","#8e765b","#303237","#b47b35","#b0753a","#6e532c"];

function spineColor(id: number, title: string): string {
  const n = (id || 0) + Array.from(title).reduce((a, c) => a + c.charCodeAt(0), 0);
  return SPINE_COLORS[Math.abs(n) % SPINE_COLORS.length];
}

type SpineItem = { id: number; title: string; url: string };

function StoryShelf({ restSpine, restNonce }: { restSpine: string; restNonce?: string }) {
  const [items, setItems] = useState<SpineItem[]>([]);
  useEffect(() => {
    const headers: Record<string, string> = {};
    if (restNonce) headers["X-WP-Nonce"] = restNonce;
    let cancelled = false;
    fetch(restSpine, { credentials: "same-origin", headers })
      .then((r) => r.json())
      .then((data) => {
        if (cancelled) return;
        const raw = Array.isArray(data?.items) ? data.items : [];
        setItems(
          raw.slice(0, 44).map((it: Record<string, unknown>) => ({
            id: Number(it.id || it.story_id || 0),
            title: String(it.title || ""),
            url: String(it.url || "#"),
          })).filter((s: SpineItem) => s.id > 0 && s.title),
        );
      })
      .catch(() => undefined);
    return () => { cancelled = true; };
  }, [restSpine, restNonce]);
  if (!items.length) return null;
  return (
    <section className="full">
      <SectionHead title="Story shelf" href={exploreUrl()} />
      <div className="sh10 wide quiet">
        <div className="unit">
          <div className="books spines">
            {items.map((s, i) => {
              const h = 160 + ((s.id * 17 + i * 13) % 55);
              const w = 22 + ((s.id * 7 + i * 3) % 20);
              return (
                <a
                  key={s.id}
                  className="sp"
                  href={s.url}
                  title={s.title}
                  style={{ ["--c" as string]: spineColor(s.id, s.title), height: h, width: w }}
                >
                  <span>{s.title}</span>
                </a>
              );
            })}
          </div>
          <ShelfBoard />
        </div>
      </div>
    </section>
  );
}

function GenresBottom({ genres, pool }: { genres: GenreTileDTO[]; pool: CardDTO[] }) {
  const [active, setActive] = useState(0);
  const list = genres.slice(0, 10);
  if (!list.length) return null;
  const cur = list[Math.min(active, list.length - 1)];
  const matched = pool.filter((s) => {
    if (!s || s.is_dummy) return false;
    const names = [s.genre, ...((s as CardDTO & { genres?: string[] }).genres || [])].filter(Boolean).map((x) => String(x).toLowerCase());
    return names.includes(cur.name.toLowerCase()) || names.includes((cur.bucket || cur.slug || "").toLowerCase());
  });
  const covers = uniqueCards([[cur.story].filter(Boolean) as CardDTO[], matched], 6);
  const latest = matched.filter((s) => s.last_chapter || s.updated_label).slice(0, 6);
  const listItems = (latest.length ? latest : matched).slice(0, 6);
  return (
    <section className="full genres8 g2">
      <SectionHead title="Genres" href={exploreUrl()} />
      <div className="gtab2">
        <nav aria-label="Genre list">
          {list.map((g, i) => (
            <a
              key={g.slug}
              href={g.url || exploreUrl()}
              className={i === active ? "on" : undefined}
              onClick={(e) => { e.preventDefault(); setActive(i); }}
            >
              <GenreSymbol genre={g.name} />
              <span>{g.name}{g.count ? <b>{g.count}</b> : null}</span>
            </a>
          ))}
        </nav>
        <div key={cur.slug || cur.name} className="gpane is-reveal">
          <div className="gp-l">
            <GenreSymbol genre={cur.name} className="gsym gp-gsym" />
            <h3><a href={cur.url || exploreUrl()}>{cur.name}</a></h3>
          </div>
          <div className="gp-row">
            {covers.map((feat) => (
              <a key={feat.id} className="bk" href={feat.url}>
                <Cover story={feat} w={124} h={186} />
                <span className="bt">{feat.title}</span>
                <span className="ba">{feat.author}</span>
              </a>
            ))}
          </div>
          <ol className="gp-new" aria-label="Latest in genre">
              {listItems.map((s) => (
                <li key={s.id}>
                  <a href={s.chapter_url || s.url}>{s.title}</a>
                  <span>{s.last_chapter || s.updated_label || ""}</span>
                </li>
              ))}
            </ol>
        </div>
      </div>
    </section>
  );
}

function Footer({ cta }: { cta: HomePayload["cta"] }) {
  return (
    <footer className="foot">
      <span>{cta.footer_title || "HearthWrite"}</span>
      <a href="/guidebook/">Guidebook</a>
    </footer>
  );
}

function buildSpotlightFallback(view: ContentHomePayload): SpotlightItem[] {
  if (view.spotlight?.length) return view.spotlight;
  const pool = uniqueCards([view.trending, view.hidden_gems, view.popular, view.featured_stories, view.latest], 10);
  const cats = ["Momentum", "Hidden Gem", "Bingeable", "Critically Acclaimed", "Consistency"] as const;
  return cats.map((cat, i) => (pool[i] ? { cat, figure: "", story: pool[i] } : null)).filter(Boolean) as SpotlightItem[];
}

export function ContentHome({ payload }: Props) {
  const boot = getWpBootstrap();
  const [theme, setTheme] = useState<"day" | "dark">(schemeTheme);
  useEffect(() => {
    const sync = () => setTheme(schemeTheme());
    sync();
    const obs = new MutationObserver(sync);
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ["data-hw-scheme", "data-hw-theme", "data-theme", "data-scheme", "data-hw-time"] });
    return () => obs.disconnect();
  }, []);

  const boosted = payload.most_boosted?.length ? payload.most_boosted : [];
  const boostedIds = new Set(boosted.map((b) => cardId(b.story)).filter(Boolean));

  const featured = useMemo(
    () => uniqueCards([payload.featured_stories, payload.trending, payload.popular], 5),
    [payload],
  );
  const featuredIds = useMemo(() => new Set(featured.map(cardId).filter(Boolean)), [featured]);
  const editorsLeadId = cardId(featured[0]);

  const popular = useMemo(() => {
    const banned = new Set(featuredIds);
    return withoutIds(uniqueCards([payload.popular, payload.trending], 32), banned, 12);
  }, [payload, featuredIds]);

  const gems = useMemo(() => {
    // Prefer true gems; exclude editors picks. Backfill from Popular/trending so the shelf fills.
    const banned = new Set<number>([...featuredIds]);
    let list = withoutIds(uniqueCards([payload.hidden_gems, payload.trending, payload.latest], 32), banned, 12);
    if (list.length < 9) {
      const need = 9 - list.length;
      const used = new Set<number>([...banned, ...list.map((s) => s.id)]);
      const extra = withoutIds(uniqueCards([payload.popular, payload.trending, payload.latest], 40), used, need);
      list = [...list, ...extra];
    }
    return list.slice(0, 12);
  }, [payload, featuredIds]);

  const spotlight = useMemo(() => {
    const raw = buildSpotlightFallback(payload);
    const banned = new Set<number>([editorsLeadId, ...boostedIds].filter(Boolean));
    const used = new Set<number>();
    const out: SpotlightItem[] = [];
    for (const it of raw) {
      const id = cardId(it.story);
      if (!id || banned.has(id) || used.has(id)) continue;
      used.add(id);
      out.push(it);
    }
    if (out.length < 5) {
      const pool = uniqueCards(
        [payload.trending, payload.hidden_gems, payload.popular, payload.featured_stories, payload.latest],
        40,
      );
      const cats = ["Momentum", "Hidden Gem", "Bingeable", "Critically Acclaimed", "Consistency"] as const;
      for (const s of pool) {
        if (out.length >= 5) break;
        const id = cardId(s);
        if (!id || banned.has(id) || used.has(id)) continue;
        used.add(id);
        out.push({ cat: cats[out.length] || "Momentum", figure: "", story: s });
      }
    }
    return out;
  }, [payload, editorsLeadId, boostedIds]);

  const spineUrl = String(boot.restSpine || (String(boot.restHome || "").replace(/\/?$/, "") + "/spine"));

  return (
    <div className="hw-r14 cta-a" data-theme={theme} data-hw-homepage="react-r14">
      <div className="wrap">
        <Hero prompt={payload.prompt} />
        <EditorsPicks featured={featured} continueItems={payload.continue_items ?? []} />
        <div className="a-grid r3 r7 r8">
          <Rail genres={payload.genres ?? []} tags={payload.popular_tags ?? []} />
          <div className="maincol">
            <CoverShelf title="Popular stories" href={collectionsUrl("popular")} stories={popular.slice(0, 12)} />
            <CoverShelf title="Hidden gems" href={collectionsUrl("hidden-gems")} stories={gems.slice(0, 12)} />
          </div>
        </div>
        <Spotlight items={spotlight} />
        <div className="b-split">
          <MostBoosted items={boosted} />
          <LatestUpdates latest={payload.latest ?? []} following={payload.followed_updates ?? []} />
        </div>
        <Classics restHome={String(boot.restHome || "")} restNonce={boot.restNonce} />
        <StoryShelf restSpine={spineUrl} restNonce={boot.restNonce} />
        <GenresBottom genres={payload.genres ?? []} pool={uniqueCards([payload.popular, payload.trending, payload.hidden_gems, payload.featured_stories, payload.latest], 80)} />
        <Footer cta={payload.cta} />
      </div>
    </div>
  );
}

export default ContentHome;
