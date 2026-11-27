import {
  useCallback,
  useEffect,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
  type CSSProperties,
  type KeyboardEvent,
} from "react";
import { getWpCollectionsBootstrap } from "../../../islands/collections/bootstrap";
import { cardToExploreItem, storiesPreviewUrl } from "../../../lib/cardToExploreItem";
import type { CardDTO } from "../../../types/card";
import type { ExploreItem } from "../../../types/explore";
import type { CollectionsH3Payload, CollectionsH3Section } from "../../../types/collections";
import { ExploreRoomModal } from "../../explore/room/ExploreRoomModal";
import { RoomFollowButton } from "../../home/RoomFollowButton";
import { countLine, decode, isRealCover } from "../../home/h3/h3data";
import {
  Book,
  Caps,
  H3ShelfProvider,
  Lnk,
  Sh,
  Sh3,
  SHELF_COVER_W,
  SHELF_VARS,
  ShelfRail,
} from "../../../shared/h3/shelf";
import { Plank } from "../../../shared/h3/icons";
import { ThemeDots } from "../../../shared/h3/theme-dots";
import { currentTheme } from "../../../shared/h3/reader-theme";
import { overlayBlurb } from "../../home/roomFormat";
import "../../home/h3/home-h3.css";
import "../../explore/room/explore-room.css";
import "./collections-h3.css";
import { CollectionsTrending } from "./CollectionsTrending";

function collectionsStoryVisible(card: RichCard): boolean {
  const t = decode(card.title);
  if (/\[LOCAL TEST\]/i.test(t) || /\bdelete me\b/i.test(t) || /\bprobe\b/i.test(t)) {
    return false;
  }
  return true;
}

type RichCard = CardDTO & {
  chapters?: number;
  words?: number;
  cloth?: [string, string];
  stat?: number;
  stat_kind?: string;
  supporters?: number;
};

type Props = { h3: CollectionsH3Payload };

function fmt(n: number): string {
  return new Intl.NumberFormat("en-US").format(n);
}

function synopsis(text: string): string {
  const t = text.replace(/[\s\u2014\u2013-]+$/u, "");
  return /[.!?"\u201d']$/u.test(t) ? t : `${t}…`;
}

function statFacts(s: RichCard) {
  const f: { v: string; l: string }[] = [];
  if (s.readers > 0) f.push({ v: fmt(s.readers), l: s.readers === 1 ? "read" : "reads" });
  if (s.views > 0) f.push({ v: fmt(s.views), l: s.views === 1 ? "view" : "views" });
  if (s.rating > 0) f.push({ v: s.rating.toFixed(1), l: "rating" });
  if ((s.chapters ?? 0) > 0) f.push({ v: fmt(s.chapters!), l: (s.chapters ?? 0) === 1 ? "chapter" : "chapters" });
  if ((s.words ?? 0) > 0) f.push({ v: fmt(s.words!), l: "words" });
  return f;
}

function statLine(s: RichCard, kind: string): string {
  if (kind === "readers" && s.readers > 0) return countLine(s.readers, "read");
  if (kind === "views" && s.views > 0) return countLine(s.views, "view");
  return "";
}

function leaderStat(s: RichCard) {
  const kind = s.stat_kind || "";
  if (kind === "rating" && s.rating > 0) return { v: s.rating.toFixed(1), l: "rating" };
  if (kind === "recommend_percent" && (s.recommend_percent ?? 0) > 0) {
    return { v: `${fmt(Math.round(s.recommend_percent!))}%`, l: "recommend" };
  }
  if (kind === "follow_count" && (s.follow_count ?? s.stat ?? 0) > 0) {
    const n = s.follow_count ?? s.stat ?? 0;
    return { v: fmt(n), l: n === 1 ? "follower" : "followers" };
  }
  if (kind === "embers" && (s.stat ?? 0) > 0) {
    const sup = s.supporters ?? 0;
    return { v: fmt(s.stat!), l: sup > 0 ? `Embers from ${countLine(sup, "supporter")}` : "Embers" };
  }
  if (kind === "readers" && (s.readers ?? s.stat ?? 0) > 0) {
    const n = s.readers ?? s.stat ?? 0;
    return { v: fmt(n), l: n === 1 ? "read" : "reads" };
  }
  if (kind === "views" && (s.views ?? s.stat ?? 0) > 0) {
    const n = s.views ?? s.stat ?? 0;
    return { v: fmt(n), l: n === 1 ? "view" : "views" };
  }
  if (kind === "fandom_score" && (s.stat ?? 0) > 0) {
    return { v: fmt(Math.round(s.stat!)), l: "fan score" };
  }
  if (kind === "momentum" && (s.stat ?? 0) > 0) {
    return { v: fmt(Math.round(s.stat!)), l: "momentum" };
  }
  if (kind === "popularity" && (s.stat ?? 0) > 0) {
    return { v: fmt(Math.round(s.stat!)), l: "popularity" };
  }
  return null;
}

function FollowText({ card }: { card: CardDTO }) {
  const boot = getWpCollectionsBootstrap();
  const title = decode(card.title);
  return <RoomFollowButton storyId={card.id} title={title} boot={boot} className="fol" variant="text" />;
}

function RailSection({ sec }: { sec: CollectionsH3Section }) {
  const stories = ((sec.stories ?? []) as RichCard[]).filter(collectionsStoryVisible);
  if (!stories.length) return null;
  const kind = sec.stat_kind || "";
  const line = kind ? (s: RichCard) => statLine(s, kind) : undefined;
  return (
    <section className="block rail-sec" aria-label={sec.title}>
      <Sh title={sec.title}>{sec.href ? <Lnk href={sec.href} /> : null}</Sh>
      <div className="shelf" style={SHELF_VARS}>
        <ShelfRail label={sec.title}>
          <div className="rail-track">
            <div className="books">
              {stories.map((s) => (
                <Book key={s.id} card={{ ...s, cloth: undefined }} w={SHELF_COVER_W} />
              ))}
            </div>
            <Plank l={1} lx="30%" />
            <Caps items={stories} line={line} cw={SHELF_COVER_W} sg={30} />
          </div>
        </ShelfRail>
      </div>
    </section>
  );
}

function LeadersRow({ segments }: { segments: CollectionsH3Section[] }) {
  const visible = segments
    .map((seg) => {
      const s = ((seg.stories ?? []) as RichCard[]).find(collectionsStoryVisible) ?? null;
      return s ? { seg, s } : null;
    })
    .filter((row): row is { seg: CollectionsH3Section; s: RichCard } => row !== null);
  if (!visible.length) return null;
  return <LeadersRowInner segments={segments} visible={visible} />;
}

/**
 * Visible Critically Acclaimed plank (painted shelf inside the rail clip).
 * `.rail-track > .plank` is max-content-wide; getBoundingClientRect on it alone
 * returns the unclipped track and must not drive leaders width.
 */
function visibleCritPlankBounds(): { left: number; right: number; width: number; rail: HTMLElement; band: HTMLElement | null } | null {
  const crit =
    [...document.querySelectorAll<HTMLElement>(".rail-sec")].find((el) =>
      /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
    ) || document.querySelector<HTMLElement>(".rail-sec");
  const plank = crit?.querySelector<HTMLElement>(".rail-track > .plank");
  const rail = plank?.closest<HTMLElement>(".rail, .ssclip, .aclip") ?? null;
  if (!plank || !rail) return null;
  const pr = plank.getBoundingClientRect();
  const rr = rail.getBoundingClientRect();
  const left = Math.max(pr.left, rr.left);
  const right = Math.min(pr.right, rr.right);
  return {
    left,
    right,
    width: Math.max(0, right - left),
    rail,
    band: rail.closest<HTMLElement>(".shelf-band"),
  };
}

/** Match Critically Acclaimed’s visible plank edges (snavs `hidden` widen the rail). */
function LeadersRowInner({
  segments,
  visible,
}: {
  segments: CollectionsH3Section[];
  visible: { seg: CollectionsH3Section; s: RichCard }[];
}) {
  const trackRef = useRef<HTMLDivElement>(null);
  const colCount = Math.max(4, segments.length);

  useLayoutEffect(() => {
    const track = trackRef.current;
    if (!track) return;

    const sync = () => {
      const kit = visibleCritPlankBounds();
      const parent = track.parentElement;
      if (!kit || !parent || kit.width < 8) {
        track.style.width = "";
        track.style.marginLeft = "";
        track.style.marginRight = "";
        return;
      }
      const pr = parent.getBoundingClientRect();
      // Cap to parent so a bad measure can never reintroduce a horizontal strip.
      const width = Math.min(kit.width, Math.max(0, pr.width));
      track.style.width = `${width}px`;
      track.style.marginLeft = `${Math.max(0, kit.left - pr.left)}px`;
      track.style.marginRight = "auto";
    };

    sync();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(sync) : null;
    const kit = visibleCritPlankBounds();
    if (kit?.rail) ro?.observe(kit.rail);
    if (kit?.band) ro?.observe(kit.band);
    ro?.observe(track);
    window.addEventListener("resize", sync);
    const mo =
      typeof MutationObserver === "function"
        ? new MutationObserver(sync)
        : null;
    kit?.band?.querySelectorAll(".snav").forEach((el) => mo?.observe(el, { attributes: true, attributeFilter: ["hidden"] }));
    return () => {
      ro?.disconnect();
      mo?.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, []);

  return (
    <section className="block leaders" aria-label={segments.map((s) => s.title).join(", ")}>
      <div className="leaders-track" ref={trackRef}>
        <div className="lgrid" style={{ ["--segs" as string]: colCount }}>
          {visible.map(({ seg, s }) => {
            const stat = leaderStat(s);
            const kitCard = { ...s, cloth: undefined };
            return (
              <div className="lseg n1" role="group" aria-label={seg.title} key={seg.id}>
                <Sh3 title={seg.title}>{seg.href ? <Lnk href={seg.href} /> : null}</Sh3>
                <div className="lstage">
                  <div className="lwrap">
                    <div className="books">
                      <Book card={kitCard} w={112} />
                    </div>
                    <div className="lcopy">
                      <div className="lrow">
                        {stat ? (
                          <div className="lv">
                            <b>{stat.v}</b>
                            <span>{stat.l}</span>
                          </div>
                        ) : null}
                        <div className="t">
                          <a href={s.url}>{decode(s.title)}</a>
                        </div>
                        {s.author ? <div className="a">{decode(s.author)}</div> : null}
                        <FollowText card={s} />
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
        <Plank l={1} lx="30%" />
      </div>
    </section>
  );
}

/** Prefer snapshot active genre when it has enough stories for a full rail; else richest genre. */
function pickSpotlightGenreSlug(
  genres: { slug: string; stories?: RichCard[] }[],
  preferred?: string,
  minStories = 6,
): string {
  const count = (g: { stories?: RichCard[] }) => g.stories?.length ?? 0;
  const preferredHit = genres.find((g) => g.slug === preferred && count(g) >= minStories);
  if (preferredHit) return preferredHit.slug;
  const ranked = [...genres].sort((a, b) => count(b) - count(a));
  return ranked[0]?.slug || preferred || genres[0]?.slug || "";
}

function GenreSpotlightH3({ payload }: { payload: CollectionsH3Payload }) {
  const spot = payload.genre_spotlight;
  const genres = useMemo(() => {
    return (spot?.genres || [])
      .map((g) => ({
        ...g,
        stories: ((g.stories || []) as RichCard[]).filter(collectionsStoryVisible),
      }))
      .filter((g) => (g.stories?.length ?? 0) > 0);
  }, [spot]);
  const [active, setActive] = useState(() => pickSpotlightGenreSlug(genres, spot?.active_genre || ""));
  const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});
  const listRef = useRef<HTMLDivElement>(null);
  const shelfRef = useRef<HTMLDivElement>(null);

  const featuredByGenre = useMemo(() => {
    const used = new Set<number>();
    const map = new Map<string, RichCard>();
    for (const g of genres) {
      const pool = (g.stories as RichCard[]).filter((s) => !used.has(s.id));
      const pick = pool.find((s) => isRealCover(s.cover)) || pool[0];
      if (pick) {
        used.add(pick.id);
        map.set(g.slug, pick);
      }
    }
    return map;
  }, [genres]);

  // Never crop covers: --spot-vis = floor(avail / (kit+gap)); rail width locks to that many whole covers.
  useLayoutEffect(() => {
    const shelf = shelfRef.current;
    if (!shelf) return;
    const band = shelf.querySelector<HTMLElement>(".shelf-band");
    if (!band) return;

    const fit = () => {
      const cs = getComputedStyle(shelf);
      const kit = parseFloat(cs.getPropertyValue("--kit")) || 110;
      const sg = parseFloat(cs.getPropertyValue("--sg")) || 18;
      const pin = parseFloat(cs.getPropertyValue("--pin")) || 28;
      // Overlay snavs (position:absolute) do not consume band width — only in-flow ones do.
      const snavs = [...band.querySelectorAll<HTMLElement>(":scope > .snav")].filter((el) => {
        if (el.hidden || getComputedStyle(el).display === "none") return false;
        return getComputedStyle(el).position !== "absolute";
      });
      const snavW = snavs.reduce((sum, el) => sum + el.getBoundingClientRect().width, 0);
      const bandGap = parseFloat(getComputedStyle(band).columnGap || getComputedStyle(band).gap) || 10;
      // Each visible snav sits beside the rail with one flex gap.
      const gaps = bandGap * snavs.length;
      const avail = Math.max(0, band.clientWidth - snavW - gaps);
      // Viewport is left-pin + N*(kit+sg) - sg (no trailing pin — avoids peek when pin > sg).
      const n = Math.max(1, Math.floor((avail - pin + sg) / (kit + sg)));
      shelf.style.setProperty("--spot-vis", String(n));
      const rail = band.querySelector<HTMLElement>(":scope > .rail");
      if (rail && rail.scrollLeft > 0) {
        // Keep scroll on a cover edge after resize so we never rest mid-cover.
        const books = [...rail.querySelectorAll<HTMLElement>(".rail-track .books > .bk")];
        if (books.length) {
          const pad = parseFloat(getComputedStyle(rail).scrollPaddingLeft) || pin;
          let best = books[0];
          let bestD = Infinity;
          for (const bk of books) {
            const d = Math.abs(bk.offsetLeft - pad - rail.scrollLeft);
            if (d < bestD) {
              bestD = d;
              best = bk;
            }
          }
          rail.scrollLeft = Math.max(0, best.offsetLeft - pad);
        }
      }
    };

    fit();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(fit) : null;
    ro?.observe(band);
    window.addEventListener("resize", fit);
    return () => {
      ro?.disconnect();
      window.removeEventListener("resize", fit);
    };
  }, [active, genres.length]);

  if (!spot?.genres?.length || !genres.length) return null;

  const onTabKey = (event: KeyboardEvent<HTMLButtonElement>, _slug: string, index: number) => {
    const vertical = false;
    let next: number | null = null;
    if (event.key === "Home") next = 0;
    else if (event.key === "End") next = genres.length - 1;
    else if (event.key === "ArrowRight" || (!vertical && event.key === "ArrowDown")) next = Math.min(genres.length - 1, index + 1);
    else if (event.key === "ArrowLeft" || (!vertical && event.key === "ArrowUp")) next = Math.max(0, index - 1);
    if (next === null) return;
    event.preventDefault();
    const g = genres[next];
    setActive(g.slug);
    tabRefs.current[g.slug]?.focus();
    const list = listRef.current;
    if (list && list.scrollWidth > list.clientWidth + 2) {
      const btn = tabRefs.current[g.slug];
      if (btn) list.scrollTo({ left: btn.offsetLeft - 24, behavior: "smooth" });
    }
  };

  const panel = genres.find((g) => g.slug === active) || genres[0];
  const feat = featuredByGenre.get(panel.slug);
  if (!feat) return null;
  const railStories = (panel.stories as RichCard[]).filter((s) => s.id !== feat.id);
  const facts = statFacts(feat);
  const title = decode(feat.title);

  return (
    <section className="block spot7 spot8 spot8a" aria-label="Genre spotlight">
      <Sh title="Genre spotlight">{payload.genres_url ? <Lnk href={payload.genres_url} label="All genres" /> : null}</Sh>
      <div className="gtabs gserif" role="tablist" aria-label="Genres" ref={listRef}>
        {genres.map((g, i) => (
          <button
            key={g.slug}
            type="button"
            role="tab"
            id={`gt-${g.slug}`}
            aria-controls={`gp-${g.slug}`}
            aria-selected={active === g.slug}
            tabIndex={active === g.slug ? 0 : -1}
            className={active === g.slug ? "on" : undefined}
            ref={(el) => {
              tabRefs.current[g.slug] = el;
            }}
            onClick={() => setActive(g.slug)}
            onKeyDown={(e) => onTabKey(e, g.slug, i)}
          >
            {g.label}
          </button>
        ))}
      </div>
      <div className="gpanels">
        <div className="gpanel" id={`gp-${panel.slug}`} role="tabpanel" aria-labelledby={`gt-${panel.slug}`}>
          <div className="gfeat">
            <div className="gstage">
              <div className="books">
                <Book card={{ ...feat, cloth: undefined }} w={172} lead overlay={false} />
              </div>
              <div className="gcopy-wrap">
                <div className="gcopy">
                  <div className="gtop">
                    <h3 className="gt">
                      <a href={feat.url}>{title}</a>
                    </h3>
                    {feat.author ? <div className="who">{decode(feat.author)}</div> : null}
                  </div>
                  <div className="gmore">
                    {feat.excerpt ? <p className="syn">{synopsis(overlayBlurb(feat.excerpt))}</p> : null}
                    {facts.length ? (
                      <div className="strk">
                        {facts.map((f) => (
                          <span className="n" key={f.l}>
                            <b>{f.v}</b>
                            {f.l}
                          </span>
                        ))}
                      </div>
                    ) : null}
                    <div className="gact">
                      <FollowText card={feat} />
                      {panel.browse_url ? <Lnk href={panel.browse_url} label={`See all ${panel.label}`} /> : null}
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <Plank l={1} lx="30%" />
          </div>
          {railStories.length ? (
            <div
              className="gshelf"
              ref={shelfRef}
              style={{ ["--n" as string]: Math.max(1, railStories.length) }}
            >
              <div
                className="shelf"
                style={
                  {
                    ...SHELF_VARS,
                    ["--cw" as string]: "var(--kit, 110px)",
                    ["--sg" as string]: "18px",
                    ["--pin" as string]: "28px",
                  } as CSSProperties
                }
              >
                <ShelfRail label={`${panel.label} stories`} className="rail">
                  <div className="rail-track">
                    <div className="books">
                      {railStories.map((s) => (
                        <Book key={s.id} card={{ ...s, cloth: undefined }} w={110} />
                      ))}
                    </div>
                    <Plank l={1} lx="30%" />
                    <Caps items={railStories} />
                  </div>
                </ShelfRail>
              </div>
            </div>
          ) : null}
        </div>
      </div>
    </section>
  );
}

export function CollectionsH3({ h3 }: Props) {
  const boot = getWpCollectionsBootstrap();
  const [preview, setPreview] = useState<{ item: ExploreItem; opener: HTMLButtonElement | null } | null>(null);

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

  const openPreview = useCallback((card: CardDTO, opener: HTMLButtonElement | null) => {
    if (!card?.id) return;
    setPreview({ item: cardToExploreItem(card), opener });
  }, []);

  const shelfBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce }),
    [boot],
  );
  const modalBoot = useMemo(
    () => ({ ajaxUrl: boot.ajaxUrl, nonce: boot.nonce, restUrl: boot.restUrl, restNonce: boot.restNonce, restStories: storiesPreviewUrl(boot.restUrl) }),
    [boot],
  );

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
    <H3ShelfProvider value={{ openPreview, boot: shelfBoot }}>
      <div className="hw-h3" data-hw-collections="h3-9c" data-layout="v9c">
        <div className="wallglow" aria-hidden="true" />
        <div className="grain" aria-hidden="true" style={{ position: "fixed" }} />
        <ThemeDots />
        <div className="page">
          <div className="W">
            <CollectionsTrending items={h3.trending as RichCard[]} href={h3.trending_href || ""} />
            {(h3.sections || []).map((sec) => {
              if (sec.type === "leaders" && sec.segments) {
                return <LeadersRow key="leaders" segments={sec.segments} />;
              }
              if (sec.type === "rail") {
                return <RailSection key={sec.id} sec={sec} />;
              }
              return null;
            })}
            <GenreSpotlightH3 payload={h3} />
          </div>
        </div>
      </div>
      {preview ? <ExploreRoomModal item={preview.item} opener={preview.opener} boot={modalBoot} onClose={() => setPreview(null)} /> : null}
    </H3ShelfProvider>
  );
}