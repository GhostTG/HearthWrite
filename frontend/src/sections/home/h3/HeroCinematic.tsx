/**
 * Cinematic S hero: featured cover + text column on the left, spine rail on the right,
 * one shared plank. Replaces HeroH3 (deleted in the same PR).
 */
import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { postRegistryAction } from "../../../lib/registryAjax";
import type { ReadingRitualDTO } from "../../../types/home";
import { Arrow, Plank } from "../../../shared/h3/icons";
import { CoverFaceSpine, Spine } from "../../../shared/h3/spine";
import {
  decode,
  isRealCover,
  randInt,
  rng,
  tidyCaps,
  type H3HeroMeta,
  type H3Story,
} from "./h3data";

type Props = {
  stories: H3Story[];
  meta: Record<string, H3HeroMeta>;
  ritual?: ReadingRitualDTO;
  loggedIn?: boolean;
  loginUrl?: string;
};

const DAYS = "MTWTFSS".split("");
const LIBRARY_STATUSES = new Set(["want_to_read", "currently_reading", "on_hold", "completed"]);

function titleStyle(t: string): CSSProperties {
  const n = t.length;
  if (n <= 18) return { fontSize: 64 };
  if (n <= 24) return { fontSize: Math.floor((64 * 18) / n) };
  return {
    fontSize: 46,
    lineHeight: 1.02,
    whiteSpace: "normal",
    display: "-webkit-box",
    WebkitLineClamp: 2,
    WebkitBoxOrient: "vertical",
    overflow: "hidden",
  };
}

function stripExcerpt(raw?: string | null): string {
  const t = decode(raw)
    .replace(/<[^>]+>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  return t;
}

function publishedLabel(ts?: number): string {
  // Classics use pre-1970 post_date → negative Unix times. Only treat missing/zero as absent.
  const n = Number(ts);
  if (!Number.isFinite(n) || n === 0) return "";
  const d = new Date(n * 1000);
  if (Number.isNaN(d.getTime())) return "";
  return `Published ${d.toLocaleString("en-US", { month: "short", year: "numeric", timeZone: "UTC" })}`;
}

function BookIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinejoin="round" aria-hidden="true">
      <path d="M12 6c-2-1.4-4.6-2-8-2v13c3.4 0 6 .6 8 2 2-1.4 4.6-2 8-2V4c-3.4 0-6 .6-8 2z" />
      <path d="M12 6v13" />
    </svg>
  );
}

function PlusIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" aria-hidden="true">
      <path d="M12 5v14M5 12h14" />
    </svg>
  );
}

function CheckIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M5 12.5l4.5 4.5L19 7" />
    </svg>
  );
}

function spineSize(id: number): { w: number; h: number } {
  const r = rng(id * 31 + 7);
  const w = [42, 44, 46, 48, 50][randInt(r, 0, 4)];
  const h = randInt(r, 300, 340);
  return { w, h };
}

/** Logged-in hero streak — always painted (empty marks OK). Guests never mount this. */
/** Mon=0 … Sun=6. When the server sends streak_days>0 but an empty week row (streak
 *  window fell outside this Mon–Sun), light the last N days ending today so the
 *  count and dots cannot contradict. */
function weekMarksForStreak(streakDays: number, raw?: number[] | null): number[] {
  const empty = [0, 0, 0, 0, 0, 0, 0];
  const n = Math.max(0, Math.round(Number(streakDays) || 0));
  if (n <= 0) return empty;
  const marks =
    Array.isArray(raw) && raw.length === 7 ? raw.map((v) => (v ? 1 : 0)) : empty.slice();
  if (marks.some((v) => v > 0)) return marks;
  const today = (new Date().getDay() + 6) % 7;
  const filled = Math.min(7, n);
  for (let i = 0; i < filled; i++) {
    marks[(today - i + 7) % 7] = 1;
  }
  return marks;
}

function StreakRow({ ritual }: { ritual?: ReadingRitualDTO | null }) {
  const n = Math.max(0, Math.round(Number(ritual?.streak_days) || 0));
  const marks = weekMarksForStreak(n, ritual?.week_marks);
  const today = (new Date().getDay() + 6) % 7;
  return (
    <div className="cstreak" aria-label={`Reading streak: ${n} ${n === 1 ? "day" : "days"}`}>
      <span className="lab">Reading streak</span>
      <div className="erow" aria-hidden="true">
        {DAYS.map((d, i) => (
          <span key={d + i} className={`em${marks[i] ? " on" : ""}${i === today ? " today" : ""}`}>
            <i />
            {d}
          </span>
        ))}
      </div>
      <span className="n">
        <b>{n}</b>-day streak
      </span>
    </div>
  );
}

/** ≤1440 mockup locks — do not change. Above 1440, measure the rail instead. */
function legacySpineCap(viewportW: number): number | null {
  if (viewportW < 1181) return 9;
  if (viewportW < 1440) return 6;
  if (viewportW <= 1440) return 7;
  return null;
}

const HERO_SPINE_MAX = 10;
/** Mockup packs spines flush (0 gap at 1440); never stretch with space-between above 1440. */
const HERO_SPINE_GAP = 0;
const HERO_PAGER_RESERVE = 120;
const HERO_COVER_BASE = 280;
const HERO_TEXT_MIN_BASE = 584;
const HERO_CONTENT_MOCKUP = 1344;
const HERO_SCALE_MAX = 1.35;
/** Locked 1440 breathing: cover top sits 50px below hero top (500 − 420 − 30 plank). */
const HERO_TOP_PAD = 50;
const HERO_PLANK_H = 30;

/** Content-relative scale for cover + spines above 1440 (≤1440 stays 1). */
function heroFluidScale(viewportW: number): number {
  if (viewportW <= 1440) return 1;
  const content = Math.min(Math.max(0, viewportW - 96), 2464);
  return Math.min(HERO_SCALE_MAX, content / HERO_CONTENT_MOCKUP);
}

function scaledSpineSize(id: number, scale: number): { w: number; h: number } {
  const base = spineSize(id);
  if (scale <= 1) return base;
  return { w: Math.round(base.w * scale), h: Math.round(base.h * scale) };
}

/** How many flush spines fit in the rail budget (pager already excluded). */
function fitSpineCapFromRail(railInner: number, ids: number[], scale: number): number {
  const limit = Math.min(HERO_SPINE_MAX, Math.max(ids.length, 1));
  let used = 0;
  let count = 0;
  for (let i = 0; i < limit; i++) {
    const { w } = scaledSpineSize(ids[i] ?? i + 1, scale);
    const next = count === 0 ? w : used + HERO_SPINE_GAP + w;
    if (next > railInner + 0.5) break;
    used = next;
    count += 1;
  }
  return Math.max(1, count);
}

function packedSpineWidth(ids: number[], count: number, scale: number): number {
  let used = 0;
  for (let i = 0; i < count; i++) {
    const { w } = scaledSpineSize(ids[i] ?? i + 1, scale);
    used = i === 0 ? w : used + HERO_SPINE_GAP + w;
  }
  return used;
}

function initialSpineCap(): number {
  if (typeof window === "undefined") return 9;
  return legacySpineCap(window.innerWidth) ?? 7;
}

export function HeroCinematic({ stories, meta, ritual, loggedIn = false, loginUrl = "" }: Props) {
  const [index, setIndex] = useState(0);
  const baseStatus = useMemo(() => {
    const out: Record<string, string> = {};
    for (const s of stories) {
      const k = String(s.id);
      out[k] = meta[k]?.status || "none";
    }
    return out;
  }, [stories, meta]);
  const [statusOverride, setStatusOverride] = useState<Record<string, string>>({});
  const statusMap = useMemo(() => ({ ...baseStatus, ...statusOverride }), [baseStatus, statusOverride]);
  const [saving, setSaving] = useState(false);
  const [spineCap, setSpineCap] = useState(initialSpineCap);
  const [spineScale, setSpineScale] = useState(1);
  const [descLines, setDescLines] = useState(3);
  const [descMaxPx, setDescMaxPx] = useState<number | undefined>(undefined);
  const rootRef = useRef<HTMLElement | null>(null);
  const hdescRef = useRef<HTMLParagraphElement | null>(null);
  const reduce = useMemo(
    () => (typeof window !== "undefined" ? window.matchMedia("(prefers-reduced-motion: reduce)").matches : false),
    [],
  );

  // ≤1440: locked mockup caps. >1440: scale cover/spines, pack flush, give leftover to text.
  useEffect(() => {
    const root = rootRef.current;
    if (!root) return;

    const apply = () => {
      const vw = window.innerWidth;
      const locked = legacySpineCap(vw);
      const scale = heroFluidScale(vw);
      let next: number;
      if (locked != null) {
        next = locked;
        root.style.removeProperty("--hw-hero-cover-w");
        root.style.removeProperty("--hw-hero-s5-w");
        root.style.removeProperty("--hw-hero-h");
        root.style.removeProperty("--hw-hero-plank-top");
        root.style.removeProperty("--hw-hero-col-h");
      } else {
        const edge = 48;
        const content = Math.min(Math.max(0, vw - edge * 2), 2464);
        const coverW = Math.round(Math.min(400, HERO_COVER_BASE * scale));
        const coverH = Math.round((coverW * 3) / 2);
        const heroH = HERO_TOP_PAD + coverH + HERO_PLANK_H;
        const textMin = Math.round(HERO_TEXT_MIN_BASE * Math.min(scale, 1.2));
        const ids = stories.map((s) => s.id);
        // Budget for packed spines after cover + min text + gutters (pager reserved separately).
        const spineBudget = Math.max(
          0,
          content - coverW - 24 - textMin - 28 - HERO_PAGER_RESERVE,
        );
        next = spineBudget > 0 ? fitSpineCapFromRail(spineBudget, ids, scale) : 7;
        const nCap = Math.min(ids.length, next);
        const spinesW = packedSpineWidth(ids, nCap, scale);
        const s5w = Math.max(HERO_PAGER_RESERVE + 10, spinesW + HERO_PAGER_RESERVE + 10);
        root.style.setProperty("--hw-hero-cover-w", `${coverW}px`);
        root.style.setProperty("--hw-hero-s5-w", `${s5w}px`);
        root.style.setProperty("--hw-hero-h", `${heroH}px`);
        root.style.setProperty("--hw-hero-plank-top", `${HERO_TOP_PAD + coverH}px`);
        root.style.setProperty("--hw-hero-col-h", `${coverH}px`);
      }
      setSpineScale((prev) => (prev === scale ? prev : scale));
      setSpineCap((prev) => (prev === next ? prev : next));
      setIndex((i) => {
        const nCap = Math.min(stories.length, next);
        return nCap ? ((i % nCap) + nCap) % nCap : 0;
      });
    };

    apply();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(apply) : null;
    ro?.observe(root);
    window.addEventListener("resize", apply);
    return () => {
      ro?.disconnect();
      window.removeEventListener("resize", apply);
    };
  }, [stories]);

  // Rotation, spines and counter all run over the same capped spine set (Tre: "1 / 9" spines, not whole-set
  // "1 / 10"), so the index can never pass the total shown (bug 2026-11-30: pager read 10 / 7).
  const n = Math.min(stories.length, spineCap);
  const cur = n ? ((index % n) + n) % n : 0;
  const story = stories[cur];
  const m = story ? meta[String(story.id)] : undefined;
  const opened = Boolean(m?.opened);
  const title = story ? decode(story.title) : "";
  const excerpt = story && !opened ? stripExcerpt(story.excerpt) : "";
  const genre = story?.genres?.slice(0, 2).map((g) => g.name).filter(Boolean).join(", ") || story?.genre || "";
  const chapters = Math.max(0, Math.round(Number(m?.chapter_count) || 0));
  const published = story ? publishedLabel(story.published_ts) : "";
  const readUrl = m?.read_url || story?.url || "#";
  const status = story ? statusMap[String(story.id)] || "none" : "none";
  const inLibrary = LIBRARY_STATUSES.has(status);
  const boot = useMemo(() => getWpBootstrap(), []);

  // Fill leftover ftop height with whole lines only; fbot (streak + CTAs) stays flexed none.
  useEffect(() => {
    if (opened || !excerpt) {
      setDescLines(3);
      setDescMaxPx(undefined);
      return;
    }
    const el = hdescRef.current;
    const ftop = el?.parentElement;
    if (!el || !ftop) return;
    const measure = () => {
      const cs = getComputedStyle(el);
      const lhRaw = parseFloat(cs.lineHeight);
      const fs = parseFloat(cs.fontSize) || 18;
      const lh = Number.isFinite(lhRaw) && lhRaw > 0 ? lhRaw : fs * 1.6;
      // .ftop is flex:1 above .fbot — its clientHeight is the true leftover column.
      // hdesc uses flex:0 0 auto + fixed height, so this does not feedback-shrink.
      let headed = 0;
      for (const child of Array.from(ftop.children)) {
        if (child === el) continue;
        headed += (child as HTMLElement).getBoundingClientRect().height;
      }
      const marginTop = parseFloat(cs.marginTop) || 0;
      const available = ftop.clientHeight - headed - marginTop;
      if (available <= 0) return;
      const lines = Math.max(2, Math.floor(available / lh));
      setDescLines((prev) => (prev === lines ? prev : lines));
      setDescMaxPx((prev) => {
        const next = Math.round(lines * lh);
        return prev === next ? prev : next;
      });
    };
    const schedule = () => requestAnimationFrame(measure);
    schedule();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(schedule) : null;
    ro?.observe(ftop);
    window.addEventListener("resize", schedule);
    return () => {
      ro?.disconnect();
      window.removeEventListener("resize", schedule);
    };
  }, [opened, excerpt, cur, spineScale, loggedIn, title]);

  // Featured is also the active Up-next spine (locked mockup).
  const spineStories = useMemo(() => {
    if (n <= 1) return [] as { s: H3Story; i: number; w: number; h: number }[];
    return stories.slice(0, n).map((s, i) => ({ s, i, ...scaledSpineSize(s.id, spineScale) }));
  }, [stories, n, spineScale]);

  const counterLabel = `${cur + 1} / ${n}`;

  const go = useCallback(
    (next: number) => {
      if (!n) return;
      setIndex(((next % n) + n) % n);
    },
    [n],
  );

  const step = useCallback((d: number) => go(cur + d), [cur, go]);

  useEffect(() => {
    const el = rootRef.current;
    if (!el) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "ArrowLeft") {
        e.preventDefault();
        step(-1);
      } else if (e.key === "ArrowRight") {
        e.preventDefault();
        step(1);
      }
    };
    el.addEventListener("keydown", onKey);
    return () => el.removeEventListener("keydown", onKey);
  }, [step]);

  const addToLibrary = useCallback(async () => {
    if (!story) return;
    if (!loggedIn) {
      if (loginUrl) window.location.href = loginUrl;
      return;
    }
    if (saving || inLibrary) return;
    setSaving(true);
    const { ok } = await postRegistryAction("hw_set_reader_status", { story_id: story.id, status: "want_to_read" }, boot);
    if (ok) setStatusOverride((prev) => ({ ...prev, [String(story.id)]: "want_to_read" }));
    setSaving(false);
  }, [story, loggedIn, loginUrl, saving, inLibrary, boot]);

  if (!story) return null;

  const pct = Math.max(0, Math.min(100, Math.round(m?.pct || 0)));

  return (
    <section
      ref={rootRef}
      className={`hero cin${reduce ? " reduce" : ""}`}
      aria-label="Featured stories"
      aria-roledescription="carousel"
      tabIndex={0}
    >
      <div className="cin-stage">
        <div className="fcv" aria-hidden={false}>
          <div className="cov">
            {isRealCover(story.cover) ? (
              <img src={story.cover} alt="" decoding="async" />
            ) : (
              <CoverFaceSpine s={story} w={280} />
            )}
            {opened ? <span className="drib" /> : null}
          </div>
        </div>

        <div className="fcol">
          <div className="ftop">
            <h1 className="chtl" style={titleStyle(title)}>
              {title}
            </h1>
            {story.author ? <div className="chau">{decode(story.author)}</div> : null}

            {!opened && excerpt ? (
              <p
                ref={hdescRef}
                className="hdesc"
                style={
                  {
                    ["--h3-hdesc-lines" as string]: String(descLines),
                    ...(descMaxPx
                      ? { height: descMaxPx, flex: "0 0 auto", maxHeight: descMaxPx }
                      : null),
                  } as CSSProperties
                }
              >
                {excerpt}
              </p>
            ) : null}

            {opened ? (
              <>
                {m?.chapter ? <div className="chap">{tidyCaps(decode(m.chapter))}</div> : null}
                {m && (m.pct > 0 || m.left) ? (
                  <div className="cprog">
                    {m.pct > 0 ? (
                      <div className="bar" aria-hidden="true">
                        <i style={{ width: `${pct}%` }} />
                      </div>
                    ) : null}
                    {m.pct > 0 ? <b>{pct}%</b> : null}
                    {m.left ? <span>{m.left}</span> : null}
                  </div>
                ) : null}
              </>
            ) : null}
          </div>

          <div className="fbot">
            {!opened ? (
              <div className="facts">
                {genre ? (
                  <div>
                    <span className="k">Genre</span>
                    <span className="v">{genre}</span>
                  </div>
                ) : null}
                {chapters > 0 ? (
                  <div>
                    <span className="k">Length</span>
                    <span className="v">
                      {chapters} {chapters === 1 ? "chapter" : "chapters"}
                    </span>
                  </div>
                ) : null}
                {published ? (
                  <div>
                    <span className="k">Published</span>
                    <span className="v">{published.replace(/^Published\s+/i, "")}</span>
                  </div>
                ) : null}
              </div>
            ) : null}
            {/* Streak is reader-scoped, not story-scoped — always show when logged in. */}
            {loggedIn ? <StreakRow ritual={ritual} /> : null}

            <div className="cacts">
              <a className="cbtn pri" href={readUrl}>
                <BookIcon />
                {opened ? "Continue reading" : "Start reading"}
              </a>
              {opened ? (
                <a className="cbtn" href={story.url}>
                  View story page
                </a>
              ) : (
                <button
                  type="button"
                  className="cbtn"
                  aria-pressed={inLibrary}
                  disabled={saving}
                  onClick={() => void addToLibrary()}
                >
                  {inLibrary ? <CheckIcon /> : <PlusIcon />}
                  {inLibrary ? "In Library" : "Add to Library"}
                </button>
              )}
            </div>
          </div>
        </div>

        {n > 1 ? (
          <div className="s5">
            <div className="u7">
              <div className="row7" role="list">
                {spineStories.map(({ s, i, w, h }) => {
                  const active = i === cur;
                  const rib = Boolean(meta[String(s.id)]?.opened);
                  const label = `${decode(s.title)}${s.author ? ` by ${decode(s.author)}` : ""}`;
                  return (
                    <button
                      key={s.id}
                      type="button"
                      className={`s7${active ? " on" : ""}`}
                      role="listitem"
                      aria-label={label}
                      aria-pressed={active}
                      onClick={() => go(i)}
                    >
                      <Spine s={s} w={w} h={h} rib={rib} />
                    </button>
                  );
                })}
              </div>
              <div className="hero-pager" aria-label="Featured stories">
                <button type="button" className="ib" aria-label="Previous story" onClick={() => step(-1)}>
                  <span className="chev flip">
                    <Arrow />
                  </span>
                </button>
                <span className="pn" aria-live="polite">
                  {counterLabel}
                </span>
                <button type="button" className="ib" aria-label="Next story" onClick={() => step(1)}>
                  <span className="chev">
                    <Arrow />
                  </span>
                </button>
              </div>
            </div>
          </div>
        ) : null}

        <div className="xfront">
          <Plank l={1} lx="30%" />
        </div>
      </div>
    </section>
  );
}
