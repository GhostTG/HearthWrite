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

function StreakRow({ ritual }: { ritual?: ReadingRitualDTO }) {
  if (!ritual) return null;
  const marks = Array.isArray(ritual.week_marks) && ritual.week_marks.length === 7 ? ritual.week_marks : [0, 0, 0, 0, 0, 0, 0];
  const today = (new Date().getDay() + 6) % 7;
  const n = Math.max(0, Math.round(Number(ritual.streak_days) || 0));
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

function initialSpineCap(): number {
  if (typeof window === "undefined") return 9;
  const w = window.innerWidth;
  if (w > 1180 && w < 1440) return 7;
  return 9;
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
  const rootRef = useRef<HTMLElement | null>(null);
  const reduce = useMemo(
    () => (typeof window !== "undefined" ? window.matchMedia("(prefers-reduced-motion: reduce)").matches : false),
    [],
  );

  useEffect(() => {
    const fit = () => {
      const w = window.innerWidth;
      // Leave room for the bottom-right pager (~120px) beside the spine row.
      setSpineCap(w > 1180 && w < 1440 ? 6 : w >= 1440 ? 7 : 9);
    };
    fit();
    window.addEventListener("resize", fit);
    return () => window.removeEventListener("resize", fit);
  }, []);

  const n = stories.length;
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

  // Featured is also the active Up-next spine (locked mockup). Cap visible spines; keep active in view.
  const spineStories = useMemo(() => {
    if (n <= 1) return [] as { s: H3Story; i: number; w: number; h: number }[];
    const order = stories.map((s, i) => ({ s, i, ...spineSize(s.id) }));
    if (order.length <= spineCap) return order;
    const half = Math.floor(spineCap / 2);
    let start = cur - half;
    if (start < 0) start = 0;
    if (start + spineCap > order.length) start = Math.max(0, order.length - spineCap);
    return order.slice(start, start + spineCap);
  }, [stories, n, spineCap, cur]);

  // Counter is over the spine set (Tre: "1 / 9" spines, not whole-set "1 / 10" for a 9-spine mockup).
  const counterLabel = `${cur + 1} / ${Math.min(n, spineCap)}`;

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

            {!opened && excerpt ? <p className="hdesc">{excerpt}</p> : null}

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
            {opened ? (
              <StreakRow ritual={ritual} />
            ) : (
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
            )}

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
