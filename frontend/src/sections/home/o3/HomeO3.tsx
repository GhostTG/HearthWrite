/**
 * O3 homepage (round 18c mockup, approved by Tre t583u).
 * G3 wall frame + I2 margin scenes, Continue card (with a no-current-book
 * empty state), rail, and the non-personalised lists below it.
 * Flat colours only: no gradients anywhere (CSS/SVG, no raster art).
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type CSSProperties, type MouseEvent, type ReactNode } from "react";
import { GenreStageArt } from "../../../components/GenreStageArt";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import type { GenreBucket } from "../../../types/genre";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import "../../explore/room/explore-room.css";
import type {
  ContinueDTO,
  GenreTileDTO,
  HomePayload,
  MostBoostedItemDTO,
  PromptDTO,
  PromptEntryDTO,
  ReadingRitualDTO,
  RisingWriterDTO,
} from "../../../types/home";
import { GenreSymbol } from "../content-r14/genreSymbols";
import windowSvg from "./assets/window-wood.svg?raw";
import doorSvg from "./assets/prompt-door.svg?raw";
import booksSvg from "./assets/streak-books.svg?raw";
import "./home-o3.css";

type Props = { payload: HomePayload };

/* ---------------- helpers ---------------- */

function schemeTheme(): "day" | "dark" {
  const root = document.documentElement;
  const scheme = (root.getAttribute("data-hw-scheme") || root.getAttribute("data-scheme") || "").toLowerCase();
  const theme = (root.getAttribute("data-hw-theme") || root.getAttribute("data-theme") || "").toLowerCase();
  const time = (root.getAttribute("data-hw-time") || "").toLowerCase();
  if (scheme === "dark" || scheme === "night" || theme === "dark" || theme === "midnight" || theme === "cinder") return "dark";
  if (theme === "ember" && (time === "dusk" || time === "night")) return "dark";
  return "day";
}

function decode(raw?: string): string {
  if (!raw) return "";
  if (typeof document === "undefined") return raw;
  const el = document.createElement("textarea");
  el.innerHTML = raw;
  return el.value;
}

function real<T extends { id?: number; is_dummy?: boolean }>(list?: T[]): T[] {
  return (list ?? []).filter((s) => s && !s.is_dummy && Number(s.id) > 0);
}

function progressPct(raw?: number): number {
  const n = Number(raw || 0);
  if (!Number.isFinite(n) || n <= 0) return 0;
  return n > 1 ? Math.round(Math.min(100, n)) : Math.round(n * 100);
}

function unfinished(list: ContinueDTO[]): ContinueDTO[] {
  return list.filter((c) => progressPct(c.progress) < 100);
}

/** Take up to `limit` cards not already shown higher on the page. */
function take(list: CardDTO[] | undefined, used: Set<number>, limit: number, mark = true): CardDTO[] {
  const out: CardDTO[] = [];
  for (const s of real(list)) {
    if (used.has(s.id)) continue;
    out.push(s);
    if (out.length >= limit) break;
  }
  if (mark) out.forEach((s) => used.add(s.id));
  return out;
}

function compact(n: number): string {
  if (n >= 10000) return `${Math.round(n / 1000)}k`;
  if (n >= 1000) return `${(n / 1000).toFixed(1).replace(/\.0$/, "")}k`;
  return String(Math.max(0, Math.round(n)));
}

function homeUrl(path = ""): string {
  const base = (getWpBootstrap().homeUrl || "/").replace(/\/?$/, "/");
  return base + path.replace(/^\//, "");
}

function exploreUrl(): string {
  return String(getWpBootstrap().exploreUrl || homeUrl("explore/"));
}

function collectionsUrl(slug?: string): string {
  return slug ? homeUrl(`collections/${slug}/`) : homeUrl("collections/");
}

function isRealCover(url?: string): boolean {
  return Boolean(url) && !/placeholder|nocover|no-cover/i.test(String(url));
}

const SPINE_COLORS = ["#5a2e1c", "#2f4038", "#3b3a5e", "#4a3428", "#6e2a1f", "#5c4030", "#3a2f27", "#4b5843", "#7a3b1e", "#2a2f3c", "#6a4a24", "#40302a"];
function hueFor(id: number, title: string): string {
  const n = (id || 0) * 7 + Array.from(title || "").reduce((a, c) => a + c.charCodeAt(0), 0);
  return SPINE_COLORS[Math.abs(n) % SPINE_COLORS.length];
}

/* ---------------- primitives ---------------- */

function Head({ title, href, label = "See all", children }: { title: string; href?: string; label?: string; children?: ReactNode }) {
  return (
    <header className="o3-head">
      <h2>{title}</h2>
      {href ? <a className="o3-more" href={href}>{label}</a> : null}
      {children}
    </header>
  );
}

function Book({ story, className = "" }: { story: { title: string; cover?: string; author?: string; id?: number }; className?: string }) {
  const cover = story.cover && isRealCover(story.cover) ? story.cover : "";
  return (
    <span className={`o3-bo ${className}`}>
      {cover ? (
        <img src={cover} alt="" loading="lazy" decoding="async" />
      ) : (
        <span className="o3-bo-typo" style={{ ["--c" as string]: hueFor(story.id || 0, story.title) }}>
          <b>{decode(story.title)}</b>
          {story.author ? <i>{decode(story.author)}</i> : null}
        </span>
      )}
    </span>
  );
}

function Plank({ className = "" }: { className?: string }) {
  return (
    <span className={`o3-plank ${className}`} aria-hidden="true">
      <span className="tp" />
      <span className="fr" />
    </span>
  );
}

function Raw({ svg, className }: { svg: string; className: string }) {
  return <span className={className} aria-hidden="true" dangerouslySetInnerHTML={{ __html: svg }} />;
}

/* ---------------- preview (reuses ExploreRoomModal + RoomPopularRail boot) ---------------- */

type PreviewApi = {
  openPreview: (story: CardDTO, opener: HTMLButtonElement | null) => void;
};
const PreviewCtx = createContext<PreviewApi | null>(null);

function usePreview(): PreviewApi {
  return useContext(PreviewCtx) || { openPreview: () => {} };
}

function PreviewRoot({ children }: { children: ReactNode }) {
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);
  const homeBoot = useMemo(() => getWpBootstrap(), []);
  const modalBoot = useMemo(
    () => ({
      ajaxUrl: homeBoot.ajaxUrl,
      nonce: homeBoot.nonce,
      restUrl: homeBoot.restUrl,
      restNonce: homeBoot.restNonce,
      restStories: storiesPreviewUrl(homeBoot.restUrl),
    }),
    [homeBoot],
  );
  const openPreview = useCallback((story: CardDTO, opener: HTMLButtonElement | null) => {
    if (!story?.id) return;
    setPreview({ item: cardToExploreItem(story), opener });
  }, []);
  const closePreview = useCallback(() => setPreview(null), []);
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
  return (
    <PreviewCtx.Provider value={{ openPreview }}>
      {children}
      {preview ? <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={closePreview} /> : null}
    </PreviewCtx.Provider>
  );
}

function asCard(story: Partial<CardDTO> & { title: string; url?: string; id?: number }): CardDTO | null {
  if (!story.id) return null;
  return {
    id: story.id,
    title: story.title,
    url: story.url || "#",
    cover: story.cover || "",
    author: story.author || "",
    genre: story.genre || "",
    rating: story.rating || 0,
    readers: story.readers || 0,
    views: story.views || 0,
    excerpt: story.excerpt || "",
    last_chapter: story.last_chapter,
    chapter_url: story.chapter_url,
    genres: story.genres,
    tags: story.tags,
    is_dummy: story.is_dummy,
  };
}

function storyStats(s: CardDTO): string {
  const bits: string[] = [];
  if (s.readers > 0) bits.push(`${compact(s.readers)} ${s.readers === 1 ? "reader" : "readers"}`);
  if (s.views > 0) bits.push(`${compact(s.views)} views`);
  if (s.last_chapter) bits.push(decode(s.last_chapter));
  return bits.join(" · ");
}

function continueAsCard(current: ContinueDTO | null, lead: CardDTO | null): CardDTO | null {
  if (current?.id) {
    return {
      id: current.id,
      title: current.title,
      url: current.url,
      cover: current.cover || "",
      author: current.author || "",
      genre: "",
      rating: 0,
      readers: 0,
      views: 0,
      excerpt: current.chapter_preview || "",
      last_chapter: current.last_chapter,
    };
  }
  return lead;
}

/** Cover-shelf hover only: lift + solid dim + synopsis, View more opens ExploreRoomModal. Not used on lists. */
function StoryPeek({
  story,
  className = "",
  href,
  children,
}: {
  story: CardDTO | (Partial<CardDTO> & { title: string; url?: string; id?: number });
  className?: string;
  href?: string;
  children: ReactNode;
}) {
  const { openPreview } = usePreview();
  const card = asCard(story);
  const link = href || card?.url || "#";
  const onOpen = (event: MouseEvent<HTMLAnchorElement>) => {
    if (!card) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
    event.preventDefault();
    openPreview(card, null);
  };
  const panel = card ? (
    <span className="o3-peek-ui">
      <span className="o3-peek-dim" aria-hidden="true" />
      <span className="o3-peek-panel">
        {/* Title already shows under the cover; the hover reveals the synopsis. */}
        {card.excerpt ? (
          <span className="o3-peek-desc">{decode(card.excerpt)}</span>
        ) : (
          <span className="o3-peek-stats">{[decode(card.genre || ""), storyStats(card)].filter(Boolean).join(" · ") || "No description yet"}</span>
        )}
        <button
          type="button"
          className="o3-peek-btn"
          onClick={(event) => {
            event.preventDefault();
            event.stopPropagation();
            openPreview(card, event.currentTarget);
          }}
        >
          View more
        </button>
      </span>
    </span>
  ) : null;
  return (
    <a className={`o3-peek ${className}`.trim()} href={link} onClick={onOpen}>
      {children}
      {panel}
    </a>
  );
}

/* ---------------- genre bucket (no Fantasy fallback for unknown) ---------------- */

const BUCKET_ALIASES: Record<string, GenreBucket> = {
  action: "action",
  adventure: "adventure",
  fantasy: "fantasy",
  "science fiction": "sci_fi",
  "sci fi": "sci_fi",
  "sci-fi": "sci_fi",
  scifi: "sci_fi",
  sci_fi: "sci_fi",
  romance: "romance",
  mystery: "mystery",
  thriller: "thriller",
  horror: "horror",
  drama: "drama",
  comedy: "comedy",
};

function safeGenreBucket(g: { name?: string; slug?: string; bucket?: string }): GenreBucket | null {
  for (const raw of [g.bucket, g.slug, g.name]) {
    const n = String(raw || "")
      .toLowerCase()
      .replace(/[_]+/g, " ")
      .replace(/\s+/g, " ")
      .trim();
    if (!n) continue;
    if (BUCKET_ALIASES[n]) return BUCKET_ALIASES[n];
    const dashed = n.replace(/-/g, " ");
    if (BUCKET_ALIASES[dashed]) return BUCKET_ALIASES[dashed];
    const compact = n.replace(/[-\s]/g, "");
    if (BUCKET_ALIASES[compact]) return BUCKET_ALIASES[compact];
  }
  return null;
}

function adsOn(): boolean {
  if (typeof window === "undefined") return false;
  return new URLSearchParams(window.location.search).get("hw_ads") === "1";
}

function AdRail({ side }: { side: "l" | "r" }) {
  return (
    <aside className={`o3-ad o3-ad-${side}`} aria-label="Advertisement">
      <div className="o3-ad-slot">
        <span className="o3-ad-mark">AD</span>
        <span className="o3-ad-size">IAB 160×600</span>
        <span className="o3-ad-note">Placeholder · mockup only</span>
      </div>
    </aside>
  );
}


/** Cover shelf: as many 136px covers as fit on one row, sitting on a plank. */
function CoverShelf({ stories, className = "" }: { stories: CardDTO[]; className?: string }) {
  return (
    <div className={`o3-shelf ${className}`}>
      <div className="o3-covers">
        {stories.map((s) => (
          <StoryPeek key={s.id} className="o3-cv" story={s} href={s.url}>
            <Book story={s} />
            <span className="o3-cap">
              <b>{decode(s.title)}</b>
              <i>{decode(s.author)}</i>
            </span>
          </StoryPeek>
        ))}
      </div>
      <Plank className="o3-shelf-plank" />
    </div>
  );
}

/* ---------------- Continue card ---------------- */

type SpineSlot = { w: number; h: number; x: number; lean: number; labelTop: number; label: [string, string] };
const UP_NEXT_SLOTS: SpineSlot[] = [
  { w: 40, h: 254, x: 230, lean: -3, labelTop: 34, label: ["rgba(36,22,14,.84)", "#e7cc8e"] },
  { w: 36, h: 242, x: 273, lean: 0, labelTop: 26, label: ["rgba(110,44,28,.88)", "#ecd398"] },
  { w: 44, h: 268, x: 312, lean: 0, labelTop: 62, label: ["rgba(214,198,168,.86)", "#2a2440"] },
];

function chapterNo(label?: string): string {
  const m = String(label || "").match(/(\d+)/);
  return m ? m[1] : "";
}

function Spine({
  item,
  slot,
  tag,
}: {
  item: { id?: number; title: string; cover?: string; url: string };
  slot: SpineSlot;
  tag?: string;
}) {
  const bh = Math.round(slot.h * 1.5);
  const art = item.cover && isRealCover(item.cover)
    ? ({
        backgroundImage: `url("${item.cover}")`,
        backgroundSize: `auto ${bh}px`,
        backgroundPosition: `${-Math.round(bh * 0.2)}px ${-Math.round((bh - slot.h) * 0.4)}px`,
      } as CSSProperties)
    : undefined;
  return (
    <a
      className="o3-sp"
      href={item.url}
      title={decode(item.title)}
      style={{
        ["--c" as string]: hueFor(item.id || 0, item.title),
        left: slot.x,
        top: 320 - slot.h,
        width: slot.w,
        height: slot.h,
        transform: slot.lean ? `rotate(${slot.lean}deg)` : undefined,
      }}
    >
      {art ? <i className="art" style={art} /> : null}
      <i className="tp"><b /></i>
      <i className="hb t" />
      <span className="lb" style={{ background: slot.label[0], color: slot.label[1], top: slot.labelTop }}>
        <span>{decode(item.title)}</span>
      </span>
      {tag ? (
        <span className="cn" style={{ color: slot.label[1], background: slot.label[0] }}>
          <small>CH</small>
          {tag}
        </span>
      ) : null}
      <i className="hb b" />
      <i className="cy" />
    </a>
  );
}

function ContinueCard({
  current,
  upNext,
  lead,
  leadOpening,
  spines,
}: {
  current: ContinueDTO | null;
  upNext: ContinueDTO[];
  lead: CardDTO | null;
  leadOpening: string;
  spines: CardDTO[];
}) {
  const empty = !current;
  if (empty && !lead) return null;
  const pct = current ? progressPct(current.progress) : 0;
  const title = decode(current ? current.title : lead?.title);
  const href = current ? current.url : lead?.chapter_url || lead?.url || "#";
  const storyHref = current ? current.url : lead?.url || "#";
  const excerpt = decode(current ? current.chapter_preview : leadOpening || lead?.excerpt || "");
  const spineItems = empty
    ? spines.slice(0, 3).map((s) => ({ item: s, tag: "" }))
    : upNext.slice(0, 3).map((c) => ({ item: { id: c.id, title: c.title, cover: c.cover, url: c.url }, tag: chapterNo(c.last_chapter) }));

  return (
    <section className={`o3-cc${empty ? " is-empty" : ""}`} aria-label={empty ? "Featured story" : "Continue reading"}>
      <StoryPeek className="o3-cc-hero" story={continueAsCard(current, lead) || { title, url: storyHref }} href={storyHref}>
        <Book story={{ id: current?.id || lead?.id, title, cover: current ? current.cover : lead?.cover, author: current ? current.author : lead?.author }} />
      </StoryPeek>
      {spineItems.map(({ item, tag }, i) => (
        <Spine key={item.id || i} item={item} slot={UP_NEXT_SLOTS[i]} tag={tag} />
      ))}
      {!empty && spineItems.length ? <span className="o3-ulab">Up next</span> : null}
      <Plank className="o3-cc-plank" />
      <div className="o3-ct">
        {!empty ? <h2>Continue reading</h2> : null}
        <h1><a href={storyHref}>{title}</a></h1>
        <div className="m">
          {decode(current ? current.author : lead?.author)}
          {current && current.last_chapter ? <> · {decode(current.last_chapter)}</> : null}
          {current && pct > 0 ? <> · <span className="pc">{pct}%</span></> : null}
        </div>
        {excerpt ? <p className="ex">{excerpt}</p> : null}
        <a className="o3-btn" href={href}>{empty ? "Start reading" : "Continue reading"}</a>
      </div>
      <Raw svg={windowSvg} className="o3-win" />
      {!empty ? (
        <span className="o3-edge" aria-hidden="true"><i style={{ width: `${Math.max(2, pct)}%` }} /></span>
      ) : null}
    </section>
  );
}

/* ---------------- rail ---------------- */

const DAYS = ["M", "T", "W", "T", "F", "S", "S"];

function Streak({ ritual }: { ritual?: ReadingRitualDTO }) {
  const days = Math.max(0, Number(ritual?.streak_days || 0));
  const marks = ritual?.week_marks?.length === 7 ? ritual.week_marks.map((v) => (v ? 1 : 0)) : DAYS.map((_, i) => (i < Math.min(7, days) ? 1 : 0));
  const today = (new Date().getDay() + 6) % 7;
  return (
    <section className="o3-sk" aria-label="Reading streak">
      <h2 className="o3-st">Reading streak</h2>
      <div className="o3-sk-row">
        <div className="cnt"><b>{days}</b>{days === 1 ? "night" : "nights"}</div>
        <div className="coals" aria-hidden="true">
          {DAYS.map((d, i) => (
            <span key={i} className={`c${marks[i] ? " on" : ""}${i === today ? " today" : ""}`}><i /><em>{d}</em></span>
          ))}
        </div>
      </div>
      <Raw svg={booksSvg} className="o3-sk-books" />
    </section>
  );
}

function PromptCard({ prompt }: { prompt: PromptDTO }) {
  const title = decode(prompt.title?.trim() || "Weekly Prompt");
  const quote = decode(prompt.excerpt?.trim() || "");
  const url = prompt.url || String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  return (
    <section className="o3-pm" aria-label="Weekly prompt">
      <Raw svg={doorSvg} className="o3-door" />
      <h2>Weekly prompt</h2>
      <h3>{title}</h3>
      {quote && !/will appear here soon/i.test(quote) ? <p>“{quote.replace(/^[“"]|[”"]$/g, "")}”</p> : null}
      <a href={url}>Submit to the arena →</a>
    </section>
  );
}

function LatestUpdates({ latest, following }: { latest: CardDTO[]; following: CardDTO[] }) {
  const [mode, setMode] = useState<"all" | "following">("all");
  const rows = real(mode === "following" ? following : latest).slice(0, 5);
  if (!real(latest).length && !real(following).length) return null;
  return (
    <section className="o3-lu" aria-label="Latest updates">
      <Head title="Latest updates" href={exploreUrl()} />
      <div className="o3-tabs" role="tablist">
        {(["all", "following"] as const).map((m) => (
          <button key={m} type="button" role="tab" aria-selected={mode === m} className={mode === m ? "on" : undefined} onClick={() => setMode(m)}>
            {m === "all" ? "All" : "Following"}
          </button>
        ))}
      </div>
      {rows.length ? (
        rows.map((s) => (
          <a key={s.id} className="o3-pr" href={s.chapter_url || s.url}>
            <Book story={s} className="t" />
            <span>
              <b>{decode(s.title)}</b>
              <i>{[decode(s.last_chapter || ""), s.updated_label || ""].filter(Boolean).join(" · ")}</i>
            </span>
          </a>
        ))
      ) : (
        <p className="o3-none">Nothing from writers you follow yet.</p>
      )}
    </section>
  );
}

/* ---------------- Most boosted ---------------- */

function MostBoosted({ items }: { items: MostBoostedItemDTO[] }) {
  // Rank by boost total, highest first (server sorts too; this keeps the ranks honest).
  const rows = items
    .filter((r) => r?.story?.id)
    .map((r, i) => ({ r, i }))
    .sort((a, b) => (Number(b.r.embers) || 0) - (Number(a.r.embers) || 0) || a.i - b.i)
    .map(({ r }) => r)
    .slice(0, 7);
  if (!rows.length) return null;
  const [lead, ...rest] = rows;
  const max = Math.max(1, ...rows.map((r) => Number(r.embers) || 0));
  return (
    <section className="o3-mb" aria-label="Most boosted">
      <Head title="Most boosted" href={collectionsUrl()} />
      <div className={`o3-mb-in${rest.length ? "" : " is-solo"}`}>
        <div className="o3-mbl">
          <div className="o3-mbl-top">
            <a className="o3-mb-cover" href={lead.story.url} aria-label={decode(lead.story.title)}><Book story={lead.story} className="lg" /></a>
            <div className="o3-mbt">
              <span className="rk">1</span>
              <h3><a href={lead.story.url}>{decode(lead.story.title)}</a></h3>
              <div className="m">{decode(lead.story.author)}</div>
              <div className="bt"><b>{compact(lead.embers)}</b><i>boosts</i></div>
              <div className="o3-bar"><i style={{ width: "100%" }} /></div>
            </div>
          </div>
          {lead.story.excerpt ? <p className="syn">{decode(lead.story.excerpt)}</p> : null}
          <div className="acts">
            <a className="o3-btn3" href={lead.story.url}>Boost a story</a>
            <a className="o3-tl" href={homeUrl("guidebook/")}>How boosting works</a>
          </div>
        </div>
        {rest.length ? (
        <ol className="o3-mbr-list">
          {rest.map((r, i) => (
            <li key={r.story.id}>
              <a className="o3-mbr" href={r.story.url}>
                <span className="rk">{i + 2}</span>
                <Book story={r.story} className="t" />
                <span className="mx"><b>{decode(r.story.title)}</b><span className="o3-bar"><i style={{ width: `${Math.round(((Number(r.embers) || 0) / max) * 100)}%` }} /></span></span>
                <span className="ct2">{compact(r.embers)}</span>
              </a>
            </li>
          ))}
        </ol>
        ) : null}
      </div>
    </section>
  );
}

/* ---------------- Genres K3 ---------------- */

/** Fixed K3 treemap slots for up to nine genres, as fractions of the inner box. */
function k3Layout(innerW: number, innerH: number) {
  const A = innerW * (160 / 454);
  const R = innerW - A;
  const r1 = 128, r2 = 128;
  const r3 = innerH - r1 - r2;
  const c3 = R / 3;
  const leadH = innerH * (250 / 397);
  return [
    [0, 0, A, leadH],
    [0, leadH, A, innerH - leadH],
    [A, 0, R * (156 / 294), r1],
    [A + R * (156 / 294), 0, R * (138 / 294), r1],
    [A, r1, R / 2, r2],
    [A, r1 + r2, c3, r3],
    [A + R / 2, r1, R / 2, r2],
    [A + c3, r1 + r2, c3, r3],
    [A + 2 * c3, r1 + r2, c3, r3],
  ];
}

function tint(rank: number, dark: boolean): string {
  const light = ["#a8451c", "#9a3f1a", "#8a3816"];
  const darks = ["#6e3218", "#5c2a16", "#4e2414"];
  const arr = dark ? darks : light;
  return arr[rank < 2 ? 0 : rank < 5 ? 1 : 2];
}

/** Short names for narrow heatmap tiles. */
const K3_SHORT: Record<string, string> = { "science fiction": "Sci-Fi", "historical fiction": "Historical", "slice of life": "Slice of Life" };

let k3Ctx: CanvasRenderingContext2D | null | undefined;
/** Text width in px (canvas measureText; falls back to a per-char estimate). */
function k3Measure(text: string, font: string, perChar: number): number {
  if (k3Ctx === undefined) {
    k3Ctx = typeof document !== "undefined" ? document.createElement("canvas").getContext("2d") : null;
  }
  if (!k3Ctx) return text.length * perChar;
  k3Ctx.font = font;
  return Math.ceil(k3Ctx.measureText(text).width);
}

/** Compact label for a heatmap tile: name, one counts line, and only the tags that fit whole. */
function k3Label(g: GenreTileDTO & { views: number }, big: boolean, w: number, h: number) {
  const narrow = !big && w < 120;
  // Big tile in the narrow desktop rail column (<200px) uses the small-tile label metrics.
  const slim = big && w < 200;
  // Label inset + horizontal padding, matching .o3-kl / .o3-kt.big .o3-kl / .o3-kt.is-narrow .o3-kl.
  const inner = Math.max(40, w - (big && !slim ? 20 + 22 : narrow ? 12 + 12 : 16 + 18) - 2);
  const fam = '"IBM Plex Sans", "Helvetica Neue", Arial, sans-serif';
  const nameFont = `600 ${big ? 20 : 14}px ${fam}`;
  const metaFont = `${big && !slim ? 13 : 12}px ${fam}`;
  const metaCh = big && !slim ? 6.6 : 6.1;
  const short = K3_SHORT[String(g.name).toLowerCase()];
  const nameRoom = inner - (big ? 24 : 0);
  const name = short && k3Measure(String(g.name), nameFont, big ? 12 : 8.4) > nameRoom ? short : String(g.name);
  const stories = `${g.count} ${g.count === 1 ? "story" : "stories"}`;
  const full = `${compact(g.views)} views · ${stories}`;
  const counts = k3Measure(full, metaFont, metaCh) <= inner ? full : `${compact(g.views)} views`;
  const max = big ? 3 : w >= 140 && h >= 120 ? 1 : 0;
  const picked: string[] = [];
  for (const tg of g.tags || []) {
    if (picked.length >= max) break;
    const next = [...picked, String(tg)].join(" · ");
    if (k3Measure(next, metaFont, metaCh) > inner) continue;
    picked.push(String(tg));
  }
  return { name, counts, tags: picked.join(" · "), narrow, slim };
}

function GenresK3({ genres, wide, dark }: { genres: GenreTileDTO[]; wide: boolean; dark: boolean }) {
  const [w, setW] = useState(486);
  const ref = useRef<HTMLDivElement | null>(null);
  useEffect(() => {
    const el = ref.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    const ro = new ResizeObserver(() => setW(el.clientWidth));
    ro.observe(el);
    setW(el.clientWidth);
    return () => ro.disconnect();
  }, []);
  const list = genres
    .filter((g) => g && g.name && Number(g.count) > 0)
    .map((g) => ({ ...g, views: Number(g.views || 0) }))
    .sort((a, b) => b.views - a.views || b.count - a.count)
    .slice(0, 9);
  if (!list.length) return null;
  const H = 429;
  const p = 16;
  const gap = 4;
  const slots = k3Layout(Math.max(200, w - 2 * p), H - 2 * p);
  const missingArt = list.filter((g) => !safeGenreBucket(g)).map((g) => g.name);
  return (
    <section className={`o3-gn${wide ? " is-wide" : ""}`} aria-label="What’s burning right now?" data-genres-without-art={missingArt.join(",") || undefined}>
      <Head title="What’s burning right now?" href={exploreUrl()} />
      <div className="o3-k3" ref={ref} style={{ height: H }}>
        {list.map((g, i) => {
          const [x, y, tw, th] = slots[i];
          const big = i === 0;
          // Phone (<=720px) lays tiles out as a 2-col CSS grid (big tile spans both), not the treemap.
          const phoneGrid = typeof window !== "undefined" && window.matchMedia("(max-width: 720px)").matches;
          const fw = phoneGrid ? (big ? w - 24 : (w - 30) / 2) : tw - gap;
          const fh = phoneGrid ? (big ? 172 : 116) : th - gap;
          const label = k3Label(g, big, fw, fh);
          const bucket = safeGenreBucket(g);
          return (
            <a
              key={g.slug}
              className={`o3-kt${big ? " big" : ""}${label.narrow ? " is-narrow" : ""}${label.slim ? " is-slim" : ""}${bucket ? "" : " is-plain"}`}
              href={g.url || exploreUrl()}
              data-genre={g.name}
              data-genre-art={bucket || "none"}
              aria-label={`${g.name}: ${g.views} views, ${g.count} ${g.count === 1 ? "story" : "stories"}`}
              style={{ left: x + p + gap / 2, top: y + p + gap / 2, width: tw - gap, height: th - gap, ["--bg" as string]: tint(i, dark) }}
            >
              {bucket ? (
                <span className="o3-kt-art" aria-hidden="true">
                  <GenreStageArt bucket={bucket} frame={{ w: fw, h: fh }} />
                </span>
              ) : null}
              <span className="o3-kt-tint" aria-hidden="true" />
              <span className="o3-kl" aria-hidden="true">
                <span className="o3-kl-h">
                  <b className="o3-kl-n">{label.name}</b>
                  {big ? <GenreSymbol genre={g.name} className="gsym" /> : null}
                </span>
                <span className="o3-kl-c">{label.counts}</span>
                {label.tags ? <span className="o3-kl-t">{label.tags}</span> : null}
              </span>
            </a>
          );
        })}
      </div>
    </section>
  );
}

/* ---------------- Popular top 5 ---------------- */

function PopularTop5({ stories }: { stories: CardDTO[] }) {
  if (!stories.length) return null;
  return (
    <section className="o3-pop" aria-label="Popular stories">
      <Head title="Popular stories" href={collectionsUrl()} label="Collections" />
      <ol>
        {stories.slice(0, 5).map((s, i) => (
          <li key={s.id}>
            <a className="o3-pr" href={s.url}>
              <span className="n">{i + 1}</span>
              <Book story={s} className="t" />
              <span>
                <b>{decode(s.title)}</b>
                <i>{[decode(s.author), s.genre].filter(Boolean).join(" · ")}</i>
              </span>
            </a>
          </li>
        ))}
      </ol>
    </section>
  );
}

/* ---------------- Weekly Prompt entries (N2) ---------------- */

const AVC: Array<[string, string]> = [["#e9d6c6", "#7a3b1e"], ["#dfe2d3", "#4b5843"], ["#e8dcc8", "#5c4030"], ["#e3d6d0", "#6e2a1f"]];

function Avatar({ initials, i, size }: { initials: string; i: number; size: number }) {
  const [bg, fg] = AVC[i % AVC.length];
  return (
    <span className="o3-av" style={{ width: size, height: size, background: bg, color: fg, fontSize: Math.round(size * 0.36) }} aria-hidden="true">
      {initials}
    </span>
  );
}

function entryMeta(e: PromptEntryDTO): string {
  const bits: string[] = [];
  bits.push(`${compact(e.votes)} ${e.votes === 1 ? "vote" : "votes"}`);
  if (e.words > 0) bits.push(`${compact(e.words)} words`);
  return bits.join(" · ");
}

function PromptEntries({ entries, arenaUrl }: { entries: PromptEntryDTO[]; arenaUrl: string }) {
  if (!entries.length) return null;
  const [lead, ...rest] = entries.slice(0, 9);
  const colA = rest.slice(0, 4);
  const colB = rest.slice(4, 8);
  const Row = ({ e, rank }: { e: PromptEntryDTO; rank: number }) => (
    <a className="o3-prw" href={e.url}>
      <span className="rkn">{rank}</span>
      <span className="t1"><b>{decode(e.title)}</b> <i>· {decode(e.author)}</i></span>
      <span className="c1">{compact(e.votes)} {e.votes === 1 ? "vote" : "votes"}</span>
      <span className="o1">{decode(e.opening)}</span>
    </a>
  );
  return (
    <section className="o3-pe" aria-label="Weekly Prompt entries">
      <Head title="Weekly Prompt entries" href={arenaUrl} />
      <div className="o3-pe-grid">
        <div className="o3-pe-main">
          <a className="o3-pl" href={lead.url}>
            <span className="rkx">1</span>
            <span className="et">{decode(lead.title)}</span>
            <span className="wn"><Avatar initials={lead.initials} i={0} size={32} />{decode(lead.author)}</span>
            <span className="ol">{decode(lead.opening)}</span>
            <span className="cnt">{entryMeta(lead)}</span>
          </a>
          {colA.length ? <div className="o3-pe-col">{colA.map((e, i) => <Row key={e.id} e={e} rank={i + 2} />)}</div> : null}
        </div>
        {colB.length ? <div className="o3-pe-col o3-pe-rail">{colB.map((e, i) => <Row key={e.id} e={e} rank={i + 6} />)}</div> : null}
      </div>
    </section>
  );
}

/* ---------------- Rising writers (M1) ---------------- */

function RisingWriters({ writers }: { writers: RisingWriterDTO[] }) {
  const list = writers.filter((w) => w && w.id && w.story).slice(0, 4);
  if (!list.length) return null;
  return (
    <section className="o3-rw" aria-label="Rising writers">
      <Head title="Rising writers" href={exploreUrl()} />
      <div className="o3-rw-row">
        {list.map((w, i) => (
          <div key={w.id} className="o3-wc">
            <a className="o3-wc-who" href={w.url}>
              <Avatar initials={w.initials} i={i + 1} size={56} />
              <span className="tx">
                <b className="nm">{decode(w.name)}</b>
                <span className="fo">
                  {w.followers > 0 ? `${compact(w.followers)} ${w.followers === 1 ? "follower" : "followers"}` : `${compact(w.readers)} ${w.readers === 1 ? "reader" : "readers"}`}
                </span>
                {w.gain_7d > 0 ? (
                  <span className="gr">
                    <svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><polygon points="5,1 9,8 1,8" fill="currentColor" /></svg>
                    +{compact(w.gain_7d)} this week
                  </span>
                ) : null}
              </span>
            </a>
            <a className="o3-wc-th" href={w.story.url} aria-label={decode(w.story.title)}>
              <Book story={w.story} className="th" />
            </a>
          </div>
        ))}
      </div>
    </section>
  );
}

/* ---------------- Story shelf ---------------- */

type SpineRow = { id: number; title: string; url: string; genre?: string; published_ts?: number; readers?: number; cover?: string };
const SHELF_LABELS: Array<[string, string]> = [
  ["rgba(36,22,14,.84)", "#e7cc8e"],
  ["rgba(110,44,28,.88)", "#ecd398"],
  ["rgba(214,198,168,.86)", "#2a2440"],
  ["rgba(36,22,14,.84)", "#e7cc8e"],
  ["rgba(47,64,56,.9)", "#ecd398"],
];

function seeded(n: number): number {
  const x = Math.sin(n * 9301 + 49297) * 233280;
  return x - Math.floor(x);
}

function StoryShelf({ restSpine, restNonce }: { restSpine: string; restNonce?: string }) {
  const [items, setItems] = useState<SpineRow[]>([]);
  const [sort, setSort] = useState<"date" | "readers" | "genre">("date");
  useEffect(() => {
    const headers: Record<string, string> = {};
    if (restNonce) headers["X-WP-Nonce"] = restNonce;
    let cancelled = false;
    fetch(restSpine, { credentials: "same-origin", headers })
      .then((r) => r.json())
      .then((data) => {
        if (cancelled) return;
        const raw: Array<Record<string, unknown>> = Array.isArray(data?.items) ? data.items : [];
        setItems(
          raw
            .map((it) => ({
              id: Number(it.id || 0),
              title: decode(String(it.title || "")),
              url: String(it.url || "#"),
              genre: String(it.genre || ""),
              published_ts: Number(it.published_ts || 0),
              readers: Number(it.readers || 0),
              cover: String(it.cover || ""),
            }))
            .filter((s) => s.id > 0 && s.title && !/probe/i.test(s.title)),
        );
      })
      .catch(() => undefined);
    return () => { cancelled = true; };
  }, [restSpine, restNonce]);
  const sorted = useMemo(() => {
    const list = [...items];
    if (sort === "date") list.sort((a, b) => (b.published_ts || 0) - (a.published_ts || 0));
    if (sort === "readers") list.sort((a, b) => (b.readers || 0) - (a.readers || 0));
    if (sort === "genre") list.sort((a, b) => (a.genre || "").localeCompare(b.genre || "") || a.title.localeCompare(b.title));
    return list.slice(0, 40);
  }, [items, sort]);
  if (!items.length) return null;
  return (
    <section className="o3-ss" aria-label="Story shelf">
      <Head title="Story shelf" href={exploreUrl()} />
      <div className="o3-tabs" role="tablist">
        {([["date", "Date published"], ["readers", "Most readers"], ["genre", "Genre"]] as const).map(([k, label]) => (
          <button key={k} type="button" role="tab" aria-selected={sort === k} className={sort === k ? "on" : undefined} onClick={() => setSort(k)}>{label}</button>
        ))}
      </div>
      <div className="o3-ss-unit">
        <div className="o3-ss-books">
          {sorted.map((s, i) => {
            const r = seeded(s.id);
            const w = 54 + Math.round(r * 4) * 2;
            const h = 258 + Math.round(seeded(s.id + 7) * 42);
            const [lb, li] = SHELF_LABELS[i % SHELF_LABELS.length];
            const bh = Math.round(h * 1.5);
            const art = s.cover
              ? ({
                  backgroundImage: `url("${s.cover}")`,
                  backgroundSize: `auto ${bh}px`,
                  backgroundPosition: `${-Math.round(bh * (194 / 300) * (i % 2 ? 0.04 : 0.45))}px ${-Math.round((bh - h) * 0.7)}px`,
                } as CSSProperties)
              : undefined;
            return (
              <a
                key={s.id}
                className="o3-sp ss"
                href={s.url}
                title={s.title}
                style={{ ["--c" as string]: hueFor(s.id, s.title), width: w, height: h }}
              >
                {art ? <i className="art" style={art} /> : null}
                <i className="tp"><b /></i>
                <i className="hb t" />
                <span className="lb" style={{ background: lb, color: li }}><span>{s.title}</span></span>
                <i className="hb b" />
                <i className="cy" />
              </a>
            );
          })}
        </div>
        <Plank className="o3-ss-plank" />
      </div>
    </section>
  );
}

/* ---------------- footer ---------------- */

function Flame() {
  return (
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#b15737" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M12 2.5c.6 3.2 4.8 5.4 4.8 10.4A4.8 4.8 0 0 1 12 17.7a4.8 4.8 0 0 1-4.8-4.8c0-2.6 1.4-3.9 2.3-5.3.3 1.6 1 2.4 1.9 2.8.1-3.1.1-5.4.6-7.9z" />
      <path d="M8.5 21.3h7" />
    </svg>
  );
}

function Wainscot() {
  const year = new Date().getFullYear();
  return (
    <footer className="o3-foot">
      <span className="o3-dado" aria-hidden="true" />
      <div className="o3-foot-panels">
        <span className="o3-pnl side" aria-hidden="true" />
        <div className="o3-pnl mid">
          <a className="o3-flogo" href={homeUrl()}><Flame /><b>Hearthwrite</b></a>
          <nav aria-label="Footer">
            <a href={homeUrl("guidebook/")}>Guidebook</a>
            <a href={homeUrl("terms-of-service/")}>Terms of Service</a>
            <a href={homeUrl("privacy-policy/")}>Privacy Policy</a>
            <a href="mailto:support@hearthwrite.com">support@hearthwrite.com</a>
          </nav>
          <small>© {year} HearthWrite</small>
        </div>
        <span className="o3-pnl side" aria-hidden="true" />
      </div>
      <span className="o3-base" aria-hidden="true" />
    </footer>
  );
}

/* ---------------- page ---------------- */

export function HomeO3({ payload }: Props) {
  const boot = getWpBootstrap();
  const [theme, setTheme] = useState<"day" | "dark">(schemeTheme);
  useEffect(() => {
    const sync = () => setTheme(schemeTheme());
    sync();
    const obs = new MutationObserver(sync);
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ["data-hw-scheme", "data-hw-theme", "data-theme", "data-scheme", "data-hw-time"] });
    return () => obs.disconnect();
  }, []);

  /* QA: ?hw_home_state=empty previews the no-current-book state. */
  const forceEmpty = typeof window !== "undefined" && new URLSearchParams(window.location.search).get("hw_home_state") === "empty";

  const view = useMemo(() => {
    const used = new Set<number>();
    const continueReal = unfinished(real(payload.continue_items));
    const hasBook = !forceEmpty && Boolean(payload.has_current_book) && continueReal.length > 0;
    const current = hasBook ? continueReal[0] : null;
    const upNext = hasBook ? continueReal.slice(1, 4) : [];
    if (current?.id) used.add(current.id);
    upNext.forEach((c) => c.id && used.add(c.id));

    const featuredAll = real(payload.featured_stories);
    const popularAll = real(payload.popular?.length ? payload.popular : payload.trending);
    let lead: CardDTO | null = null;
    let leadSpines: CardDTO[] = [];
    if (!hasBook) {
      lead = featuredAll[0] || popularAll[0] || null;
      if (lead) used.add(lead.id);
      leadSpines = take(popularAll, used, 3, false);
    }
    const newThisWeek = take(payload.new_this_week, used, 6);
    const boosted = (payload.most_boosted ?? []).filter((r) => r?.story?.id && !r.story.is_dummy);
    if (boosted.length > 0 && boosted.length < 3) {
      const seen = new Set(boosted.map((r) => r.story.id));
      const pool = [...popularAll].sort((a, b) => (Number(b.readers || 0) - Number(a.readers || 0)) || (Number(b.views || 0) - Number(a.views || 0)));
      for (const story of pool) {
        if (boosted.length >= 7) break;
        if (!story.id || seen.has(story.id) || used.has(story.id)) continue;
        seen.add(story.id);
        // Top-up rows have no boosts yet: show their real total (0), never readers/views as "boosts".
        boosted.push({ story, embers: 0, supporters: 0 });
      }
    }
    boosted.slice(0, 7).forEach((r) => used.add(r.story.id));
    // Featured shelf: editors' picks first; top up from Popular so the plank is never half empty.
    const featured = take([...featuredAll, ...popularAll], used, 6);
    const popular5 = real(popularAll).slice(0, 5);
    const quick = take(payload.quick_reads, used, 9);
    return { hasBook, current, upNext, lead, leadSpines, newThisWeek, boosted, featured, popular5, quick };
  }, [payload, forceEmpty]);

  const spineUrl = String(boot.restSpine || `${String(boot.restHome || "").replace(/\/?$/, "")}/spine`);
  const arenaUrl = String(boot.arenaUrl || homeUrl("writing-arena/"));
  const entries = payload.prompt_entries?.items ?? [];
  const showAds = adsOn();

  useEffect(() => {
    const cls = "hw-o3-ads";
    if (showAds) document.body.classList.add(cls);
    return () => document.body.classList.remove(cls);
  }, [showAds]);

  return (
    <PreviewRoot>
    <div className="hw-o3" data-theme={theme} data-hw-homepage="react-o3" data-home-state={view.hasBook ? "reading" : "empty"} data-ads={showAds ? "1" : undefined}>
      <span className="o3-prail" aria-hidden="true" />
      {showAds ? <AdRail side="l" /> : null}
      <div className="o3-wrap">
        <div className="o3-grid o3-top">
          <div className="o3-main">
            <ContinueCard current={view.current} upNext={view.upNext} lead={view.lead} leadOpening={payload.featured_opening || ""} spines={view.leadSpines} />
            {view.newThisWeek.length ? (
              <section aria-label="New this week">
                <Head title="New this week" href={exploreUrl()} />
                <CoverShelf stories={view.newThisWeek} />
              </section>
            ) : null}
          </div>
          <aside className="o3-rail">
            <Streak ritual={payload.reading_ritual} />
            <PromptCard prompt={payload.prompt} />
            <LatestUpdates latest={real(payload.latest)} following={real(payload.followed_updates)} />
          </aside>
        </div>

        <div className={`o3-grid${view.boosted.length ? "" : " o3-solo"}`}>
          {view.boosted.length ? <div className="o3-main"><MostBoosted items={view.boosted} /></div> : null}
          <div className={view.boosted.length ? "o3-rail" : "o3-full"}>
            <GenresK3 genres={payload.genres ?? []} wide={!view.boosted.length} dark={theme === "dark"} />
          </div>
        </div>

        {view.featured.length || view.popular5.length ? (
          <div className="o3-grid">
            <div className="o3-main">
              {view.featured.length ? (
                <section aria-label="Featured stories">
                  <Head title="Featured stories" href={collectionsUrl()} />
                  <CoverShelf stories={view.featured} />
                </section>
              ) : null}
            </div>
            <div className="o3-rail"><PopularTop5 stories={view.popular5} /></div>
          </div>
        ) : null}

        <PromptEntries entries={entries} arenaUrl={arenaUrl} />

        {view.quick.length ? (
          <section className="o3-full" aria-label="Quick reads">
            <Head title="Quick reads" href={exploreUrl()} />
            <CoverShelf stories={view.quick} className="wide" />
          </section>
        ) : null}

        <RisingWriters writers={payload.rising_writers ?? []} />
        <StoryShelf restSpine={spineUrl} restNonce={boot.restNonce} />
      </div>
      {showAds ? <AdRail side="r" /> : null}
      <Wainscot />
    </div>
    </PreviewRoot>
  );
}

export default HomeO3;
