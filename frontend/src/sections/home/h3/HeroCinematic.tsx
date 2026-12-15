/**
 * Cinematic Home Hero (Locked Mockup 44 / 41 soft-modern):
 * Two matched-height sculpted cards — Left soft-ambient Story Card (cover, title, translucent
 * tonal pills, synopsis, whisper-thin inline progress, pill CTAs) + Right recessed Sunken Clay
 * Alcove (top-left pill pager, standing book spines, right-flush rainy-night arched window &
 * stoneware incense censer resting on a pronounced 3D brass-rimmed shelf).
 */
import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import type { ReadingRitualDTO } from "../../../types/home";
import { Arrow, FollowGlyph, FollowingGlyph } from "../../../shared/h3/icons";
import { OpenBookIcon as BookIcon } from "../../../shared/h3/discoveryIcons";
import { CoverFace } from "../../../shared/h3/shelf";
import { Spine } from "../../../shared/h3/spine";
import { useWantToReadKit } from "../../../shared/h3/wantToReadKit";
import { HeroWindowAlcove } from "./HeroWindowAlcove";
import {
  decode,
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
};

const DAYS = "MTWTFSS".split("");
const LIBRARY_STATUSES = new Set(["want_to_read", "currently_reading", "on_hold", "completed"]);

function titleStyle(t: string): CSSProperties {
  const n = t.length;
  if (n <= 22) return {};
  if (n <= 36) return { fontSize: 42 };
  return { fontSize: 36, lineHeight: 1.02 };
}

function stripExcerpt(raw?: string | null): string {
  const t = decode(raw)
    .replace(/<[^>]+>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  return t;
}

function publishedLabel(ts?: number): string {
  const n = Number(ts);
  if (!Number.isFinite(n) || n === 0) return "";
  const d = new Date(n * 1000);
  return Number.isNaN(d.getTime()) ? "" : d.toLocaleString("en-US", { month: "short", year: "numeric", timeZone: "UTC" });
}

function LibIcon({ on }: { on: boolean }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={on ? "M5 12.5l4.5 4.5L19 7" : "M12 5v14M5 12h14"} />
    </svg>
  );
}

function spineSize(id: number): { w: number; h: number } {
  const r = rng(id * 31 + 7);
  return { w: [46, 48, 48, 50, 50][randInt(r, 0, 4)], h: randInt(r, 248, 290) };
}

function weekMarksForStreak(streakDays: number, raw?: number[] | null): number[] {
  const empty = [0, 0, 0, 0, 0, 0, 0];
  const n = Math.max(0, Math.round(Number(streakDays) || 0));
  if (n <= 0) return empty;
  const marks = Array.isArray(raw) && raw.length === 7 ? raw.map((v) => (v ? 1 : 0)) : empty.slice();
  if (marks.some((v) => v > 0)) return marks;
  const today = (new Date().getDay() + 6) % 7;
  for (let i = 0; i < Math.min(7, n); i++) marks[(today - i + 7) % 7] = 1;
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

const HERO_SPINE_SLOT = 53;

export function HeroCinematic({ stories, meta, ritual, loggedIn = false }: Props) {
  const [index, setIndex] = useState(0);
  const [spineCap, setSpineCap] = useState(7);
  const rootRef = useRef<HTMLElement | null>(null);
  const kit = useWantToReadKit();
  const reduce = useMemo(
    () => (typeof window !== "undefined" ? window.matchMedia("(prefers-reduced-motion: reduce)").matches : false),
    [],
  );

  useEffect(() => {
    const root = rootRef.current;
    if (!root) return;
    const apply = () => {
      const inner = Math.max(0, root.querySelector<HTMLElement>(".row7")?.clientWidth || 0);
      const limit = Math.min(10, stories.length);
      const next = Math.max(1, inner > 0 ? Math.min(limit, Math.floor((inner + 5) / HERO_SPINE_SLOT)) : Math.min(7, limit));
      setSpineCap((prev) => (prev === next ? prev : next));
      setIndex((i) => {
        const nCap = Math.min(stories.length, next);
        return nCap ? ((i % nCap) + nCap) % nCap : 0;
      });
    };
    apply();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(apply) : null;
    ro?.observe(root.querySelector(".row7") || root);
    window.addEventListener("resize", apply);
    return () => {
      ro?.disconnect();
      window.removeEventListener("resize", apply);
    };
  }, [stories]);

  const n = Math.min(stories.length, spineCap);
  const cur = n ? ((index % n) + n) % n : 0;
  const story = stories[cur];
  const m = story ? meta[String(story.id)] : undefined;
  const opened = Boolean(m?.opened);
  const title = story ? decode(story.title) : "";
  const excerpt = story ? stripExcerpt(story.excerpt) : "";
  const genre = story?.genres?.slice(0, 1).map((g) => g.name).filter(Boolean).join(", ") || story?.genre || "";
  const chapters = Math.max(0, Math.round(Number(m?.chapter_count || story?.chapters) || 0));
  const published = story ? publishedLabel(story.published_ts) : "";
  const ratingVal = Number(story?.rating || 0);
  const ratingLabel = ratingVal > 0 ? ratingVal.toFixed(1) : "";
  const readUrl = m?.read_url || story?.url || "#";
  const inLibrary = Boolean(story && (LIBRARY_STATUSES.has(m?.status ?? "none") || kit?.isSaved(story.id)));
  const saving = Boolean(story && kit?.isBusy(story.id));

  const spineStories = useMemo(() => {
    if (n <= 1) return [] as { s: H3Story; i: number; w: number; h: number }[];
    return stories.slice(0, n).map((s, i) => ({ s, i, ...spineSize(s.id) }));
  }, [stories, n]);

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

  const toggleLibrary = () => {
    if (!story || saving || !kit) return;
    kit.toggle({ ...story, rating: story.rating ?? 0, chapters: story.chapters ?? 0, genres: undefined });
  };

  if (!story) return null;

  const pct = Math.max(0, Math.min(100, Math.round(m?.pct || 0)));

  return (
    <section
      ref={rootRef}
      className={`hero cin h3x o5 o6 v7${reduce ? " reduce" : ""}`}
      aria-label="Featured stories"
      aria-roledescription="carousel"
      tabIndex={0}
    >
      {/* Left Card: Soft Ambient Story Spotlight (Locked Mockup 44 / 39) */}
      <div className="reading">
        <div className="fcv chcv" key={`cov-${story.id}`} aria-hidden={false}>
          <div className="cov">
            <CoverFace s={story} w={214} />
            {opened ? <span className="drib" /> : null}
          </div>
        </div>

        <div className="fcol" key={`col-${story.id}`}>
          <div className="ftop">
            <h1 className="chtl" style={titleStyle(title)}>
              {title}
            </h1>
            {story.author ? <div className="chau">{decode(story.author)}</div> : null}

            {genre || chapters > 0 || published || ratingLabel ? (
              <div className="hpills">
                {genre ? <span className="hpill">{genre}</span> : null}
                {chapters > 0 ? (
                  <span className="hpill">
                    {chapters} {chapters === 1 ? "chapter" : "chapters"}
                  </span>
                ) : null}
                {published ? <span className="hpill">{published}</span> : null}
                {ratingLabel ? <span className="hpill gold">★ {ratingLabel}</span> : null}
              </div>
            ) : null}

            {excerpt ? <p className="hdesc">{excerpt}</p> : null}
          </div>

          <div className="fbot">
            {opened && (m?.chapter || pct > 0 || m?.left) ? (
              <div className="cprog-block">
                <div className="cprog-head">
                  {m?.chapter ? <span className="chap">{tidyCaps(decode(m.chapter))}</span> : <span className="chap" />}
                  {pct > 0 || m?.left ? (
                    <span className="cprog-meta">
                      {pct > 0 ? <b>{pct}%</b> : null}
                      {pct > 0 && m?.left ? " · " : null}
                      {m?.left ? <span>{m.left}</span> : null}
                    </span>
                  ) : null}
                </div>
                {pct > 0 ? (
                  <div className="bar" aria-hidden="true">
                    <i style={{ width: `${pct}%` }} />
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
                  onClick={() => void toggleLibrary()}
                >
                  <LibIcon on={inLibrary} />
                  {inLibrary ? "In Library" : "Library"}
                </button>
              )}
              <button
                type="button"
                className={`cbtn ico${inLibrary ? " on" : ""}`}
                aria-label={inLibrary ? `In Library: ${title}` : `Save ${title} to Library`}
                aria-pressed={inLibrary}
                disabled={saving}
                onClick={() => void toggleLibrary()}
              >
                {inLibrary ? <FollowingGlyph /> : <FollowGlyph />}
              </button>
            </div>
          </div>
        </div>
      </div>

      {/* Right Card: Recessed Spine & Window Alcove on Pronounced 3D Shelf */}
      {n > 1 ? (
        <div className="s5">
          <div className="u7">
            <div className="hero-pager home-pager pg" role="group" aria-label="Featured stories">
              <span className="pn" aria-live="polite">
                {counterLabel}
              </span>
              <button type="button" className="ib" aria-label="Previous story" onClick={() => step(-1)}>
                <span className="chev flip">
                  <Arrow />
                </span>
              </button>
              <button type="button" className="ib" aria-label="Next story" onClick={() => step(1)}>
                <span className="chev">
                  <Arrow />
                </span>
              </button>
            </div>

            <div className="alcove-stage">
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
              <HeroWindowAlcove />
            </div>

            <div className="alcove-shelf" aria-hidden="true">
              <div className="deck" />
              <div className="fascia" />
              <div className="drop" />
            </div>
          </div>
        </div>
      ) : null}
    </section>
  );
}
