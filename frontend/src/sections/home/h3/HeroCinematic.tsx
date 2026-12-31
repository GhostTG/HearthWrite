/**
 * Cinematic Home Hero (Locked Mockup 44 / 41 soft-modern):
 * Two matched-height sculpted cards — Left soft-ambient Story Card (cover, title, translucent
 * tonal pills, synopsis, whisper-thin inline progress, pill CTAs) + Right recessed Sunken Clay
 * Alcove (top-left pill pager, standing book spines, right-flush rainy-night arched window &
 * stoneware incense censer resting on a pronounced 3D brass-rimmed shelf).
 */
import { useCallback, useEffect, useMemo, useRef, useState, type CSSProperties, type TouchEvent } from "react";
import { fireAdClickBeacon, useAdViewabilityBeacon } from "../../../components/PromoCard";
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
  type H3HeroMeta,
  type H3Story,
} from "./h3data";

type Props = {
  stories: H3Story[];
  meta: Record<string, H3HeroMeta>;
  ritual?: ReadingRitualDTO;
  loggedIn?: boolean;
  restUrl?: string;
};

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

const HERO_SPINE_SLOT = 53;

export function HeroCinematic({ stories, meta, restUrl }: Props) {
  const [index, setIndex] = useState(0);
  const [spineCap, setSpineCap] = useState(7);
  const rootRef = useRef<HTMLElement | null>(null);
  const touchStartX = useRef<number | null>(null);
  const kit = useWantToReadKit();
  const [reduce, setReduce] = useState(() => {
    if (typeof document !== "undefined") {
      const m = document.documentElement.getAttribute("data-hw-motion");
      if (m === "on") return false;
      if (m === "reduced") return true;
    }
    return typeof window !== "undefined" ? window.matchMedia("(prefers-reduced-motion: reduce)").matches : false;
  });

  useEffect(() => {
    if (typeof document === "undefined") return;
    const sync = () => {
      const m = document.documentElement.getAttribute("data-hw-motion");
      if (m === "on") setReduce(false);
      else if (m === "reduced") setReduce(true);
      else setReduce(window.matchMedia("(prefers-reduced-motion: reduce)").matches);
    };
    const obs = new MutationObserver(sync);
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ["data-hw-motion"] });
    return () => obs.disconnect();
  }, []);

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
  const isSponsored = Boolean(story && (story.sponsored || (story.campaign_id && story.campaign_id > 0) || story.imp_token));
  const title = story ? decode(story.title) : "";
  const excerpt = story ? stripExcerpt(story.hook || story.excerpt) : "";
  const genre = story?.genres?.slice(0, 1).map((g) => g.name).filter(Boolean).join(", ") || story?.genre || "";
  const chapters = Math.max(0, Math.round(Number(m?.chapter_count || story?.chapters) || 0));
  const published = story ? publishedLabel(story.published_ts) : "";
  const ratingVal = Number(story?.rating || 0);
  const ratingLabel = ratingVal > 0 ? ratingVal.toFixed(1) : "";
  const readUrl = (isSponsored && story?.read_now_url) || m?.read_url || story?.url || "#";
  const inLibrary = Boolean(story && (LIBRARY_STATUSES.has(m?.status ?? "none") || kit?.isSaved(story.id)));
  const saving = Boolean(story && kit?.isBusy(story.id));

  // Viewable impression + click beacons via shared PromoCard contract for sponsored hero slides.
  const activeImpToken = isSponsored ? String(story?.imp_token || "") : "";
  const activeClickToken = isSponsored ? String(story?.click_token || "") : "";
  const adBeaconRef = useAdViewabilityBeacon(activeImpToken || undefined, { surface: "home", restUrl });
  const setHeroRef = useCallback(
    (node: HTMLElement | null) => {
      rootRef.current = node;
      adBeaconRef(node);
    },
    [adBeaconRef],
  );
  const onSponsoredClick = useCallback(() => {
    if (!activeClickToken) return;
    fireAdClickBeacon(activeClickToken, { surface: "home", restUrl });
  }, [activeClickToken, restUrl]);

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

  const onTouchStart = (e: TouchEvent<HTMLDivElement>) => {
    touchStartX.current = e.touches[0]?.clientX ?? null;
  };
  const onTouchEnd = (e: TouchEvent<HTMLDivElement>) => {
    if (touchStartX.current === null || n <= 1) return;
    const endX = e.changedTouches[0]?.clientX ?? touchStartX.current;
    const dx = endX - touchStartX.current;
    touchStartX.current = null;
    if (Math.abs(dx) >= 42) {
      step(dx < 0 ? 1 : -1);
    }
  };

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

  return (
    <section
      ref={setHeroRef}
      className={`hero cin h3x o5 o6 v7${reduce ? " reduce" : ""}`}
      aria-label="Featured stories"
      aria-roledescription="carousel"
      tabIndex={0}
    >
      {/* Left Card: Soft Ambient Story Spotlight (Locked Mockup 44 / 39) */}
      <div className="reading" onTouchStart={onTouchStart} onTouchEnd={onTouchEnd}>
        <div className="fcv chcv" key={`cov-${story.id}`} aria-hidden={false}>
          <div className="cov">
            <CoverFace s={story} w={214} priority />
            {opened ? <span className="drib" /> : null}
          </div>
        </div>

        <div className="fcol" key={`col-${story.id}`}>
          <div className="ftop">
            <h1 className="chtl" style={titleStyle(title)}>
              {title}
            </h1>

            {isSponsored || story.has_atlas || genre || chapters > 0 || published || ratingLabel ? (
              <div className="hpills">
                {isSponsored ? <span className="hpill hpill--sponsored">{decode(story.sponsor_label || "Sponsored")}</span> : null}
                {genre ? <span className="hpill">{genre}</span> : null}
                {chapters > 0 ? (
                  <span className="hpill">
                    {chapters} {chapters === 1 ? "chapter" : "chapters"}
                  </span>
                ) : null}
                {published ? <span className="hpill">{published}</span> : null}
                {ratingLabel ? <span className="hpill gold">★ {ratingLabel}</span> : null}
                {story.has_atlas ? <span className="hpill hpill--atlas">Interactive Atlas</span> : null}
              </div>
            ) : null}

            {excerpt ? <p className="hdesc">{excerpt}</p> : null}
          </div>

          <div className="fbot">
            <div className="cacts">
              <a className="cbtn pri" href={readUrl} onClick={onSponsoredClick}>
                <BookIcon />
                {opened ? "Continue reading" : "Start reading"}
              </a>
              {opened ? (
                <a className="cbtn" href={story.url} onClick={onSponsoredClick}>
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
            {n > 1 ? (
              <div className="hero-phone-dots" role="tablist" aria-label="Featured stories">
                {Array.from({ length: n }).map((_, i) => (
                  <button
                    key={i}
                    type="button"
                    role="tab"
                    aria-selected={i === cur}
                    aria-label={`Story ${i + 1} of ${n}`}
                    className={`hero-phone-dot${i === cur ? " is-on" : ""}`}
                    onClick={() => go(i)}
                  />
                ))}
              </div>
            ) : null}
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
