/* eslint-disable react-refresh/only-export-components -- shared H3 shelf primitives for Home + Collections */
import { createContext, useContext, useEffect, useRef, useState, type CSSProperties, type ReactNode } from "react";
import { RoomFollowButton } from "../../sections/home/RoomFollowButton";
import { overlayBlurb } from "../../sections/home/roomFormat";
import { decode, isRealCover } from "../../sections/home/h3/h3data";
import { H3_CLOTH_FALLBACK, H3_CLOTH_BLEND } from "../../tokens/readerThemeSwatches";
import { HwPackIcon } from "../hw-icons/HwPackIcon";
import {
  genrePackIcon,
  hwPackBadgeMinPx,
  hwPackBadgeWidthForHeight,
  HW_PACK_BADGE_NUM_H,
  HW_PACK_BADGE_OTHER_H,
  type HwPackIconName,
} from "../hw-icons/packNames";
import { Arrow } from "./icons";
import { fitShelfGap } from "./shelfFit";
import { WantToReadPin } from "./wantToReadKit";
import type { CardDTO } from "../../types/card";
import type { WpHomeBootstrap } from "../../islands/home/bootstrap";

export type H3ShelfBoot = Pick<WpHomeBootstrap, "ajaxUrl" | "nonce" | "restUrl" | "restNonce">;

type ShelfCtx = {
  openPreview: (card: CardDTO, opener: HTMLButtonElement | null) => void;
  boot: H3ShelfBoot;
};

const ShelfCtx = createContext<ShelfCtx | null>(null);

export function H3ShelfProvider({ value, children }: { value: ShelfCtx; children: ReactNode }) {
  return <ShelfCtx.Provider value={value}>{children}</ShelfCtx.Provider>;
}

function useShelfCtx(): ShelfCtx {
  const c = useContext(ShelfCtx);
  if (!c) throw new Error("H3ShelfProvider missing");
  return c;
}

export function Sh({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="sh">
      <h2 className="st">{title}</h2>
      {children}
    </div>
  );
}

export function Sh3({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="sh">
      <h3 className="st">{title}</h3>
      {children}
    </div>
  );
}

export function Lnk({ href, label = "See all" }: { href: string; label?: string }) {
  if (!href) return null;
  return (
    <a className="lnk" href={href}>
      {label}
      <Arrow />
    </a>
  );
}

type Coverable = { title: string; cover?: string; author?: string; cloth?: [string, string] };

function ClothFace({ s, w }: { s: Coverable; w: number }) {
  const [bg, fg] = s.cloth || [...H3_CLOTH_FALLBACK];
  return (
    <div
      className={`ccov${w < 70 ? " tiny" : ""}`}
      style={{
        fontSize: `${Math.max(8, w * 0.125).toFixed(1)}px`,
        background: `radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,${H3_CLOTH_BLEND} 8%),${bg})`,
        color: fg,
      }}
    >
      <b>{decode(s.title)}</b>
      {s.author ? <em>{decode(s.author)}</em> : null}
    </div>
  );
}

function CoverFace({ s, w }: { s: Coverable; w: number }) {
  const [broken, setBroken] = useState(false);
  if (!isRealCover(s.cover) || broken) return <ClothFace s={s} w={w} />;
  return (
    <img
      src={s.cover}
      alt=""
      loading="lazy"
      decoding="async"
      onError={() => setBroken(true)}
    />
  );
}

function formatCompact(n: number): string {
  const v = Math.max(0, Math.round(n));
  if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(v >= 10_000_000 ? 0 : 1).replace(/\.0$/, "")}M`;
  if (v >= 1_000) return `${(v / 1_000).toFixed(v >= 10_000 ? 0 : 1).replace(/\.0$/, "")}k`;
  return String(v);
}

/**
 * Caption stats under covers — same row on every shelf:
 * Rating (only when real data > 0), then always Views + Chapters (incl. 0).
 */
export function CapStats({ card }: { card: CardDTO }) {
  const bits: { name: HwPackIconName; label: string; value: string }[] = [];
  const rating = Number(card.rating) || 0;
  if (rating > 0) bits.push({ name: "stat-rating", label: "Rating", value: rating.toFixed(1) });
  const views = Math.max(0, Math.round(Number(card.views) || 0));
  bits.push({ name: "stat-readers", label: "Views", value: formatCompact(views) });
  const chapters = Math.max(0, Math.round(Number(card.chapters) || 0));
  bits.push({ name: "stat-chapters", label: "Chapters", value: String(chapters) });
  return (
    <div className="cap-stats" aria-label="Story stats">
      {bits.map((b) => (
        <span className="cap-stat" key={b.name} title={b.label}>
          <HwPackIcon name={b.name} size={16} className="cap-stat__icon" />
          <span className="cap-stat__val">{b.value}</span>
        </span>
      ))}
    </div>
  );
}

export function Book({
  card,
  w,
  cls = "",
  lead = false,
  overlay = true,
  img = false,
  h,
  rank,
  wtrPin = false,
}: {
  card: CardDTO & { cloth?: [string, string] };
  w: number;
  cls?: string;
  lead?: boolean;
  /** When false, skip the hover/focus detail reveal (Collections #1 + spotlight feature). */
  overlay?: boolean;
  img?: boolean;
  h?: number;
  /** Trending rank tab (1-based). Omit on fallback / unranked rails. */
  rank?: number;
  /**
   * Mount shared-kit Want to Read +/check (top-right). Requires WantToReadKitProvider.
   * Follow stays the overlay `.fo` bookmark — never stacked here.
   */
  wtrPin?: boolean;
}) {
  const { openPreview, boot } = useShelfCtx();
  const title = decode(card.title);
  const blurb = overlay ? overlayBlurb(card.excerpt) : "";
  const genre = overlay ? card.genre || card.genres?.[0] || "" : "";
  const genreIcon = overlay ? genrePackIcon(card.genres?.[0] || card.genre) : null;
  const badges = overlay
    ? (card.badges || []).filter((b): b is HwPackIconName => typeof b === "string" && b.startsWith("badge-"))
    : [];
  type MarkItem = { key: string; name: HwPackIconName; numbered: boolean; title?: string };
  const markItems: MarkItem[] = [];
  if (genreIcon) markItems.push({ key: `genre:${genreIcon}`, name: genreIcon, numbered: false, title: genre || undefined });
  for (const b of badges) {
    const numbered = b.startsWith("badge-streak-") || b.startsWith("badge-chapter-");
    markItems.push({
      key: b,
      name: b,
      numbered,
      title: numbered ? b.replace(/^badge-/, "") : undefined,
    });
  }
  const markGap = 6;
  const chipW = 28;
  const marksPad = 22;
  const marksAvail = Math.max(0, w - marksPad);
  const markWidth = (it: MarkItem) => {
    const h = it.numbered ? HW_PACK_BADGE_NUM_H : HW_PACK_BADGE_OTHER_H;
    return hwPackBadgeWidthForHeight(it.name, h);
  };
  let shownMarks = markItems;
  let hiddenMarks = 0;
  if (markItems.length > 0) {
    const rowW = (items: MarkItem[], withChip: boolean) => {
      let sum = 0;
      for (let i = 0; i < items.length; i++) {
        sum += markWidth(items[i]) + (i > 0 ? markGap : 0);
      }
      if (withChip) sum += (items.length > 0 ? markGap : 0) + chipW;
      return sum;
    };
    if (rowW(markItems, false) > marksAvail) {
      let n = markItems.length - 1;
      while (n > 0 && rowW(markItems.slice(0, n), true) > marksAvail) n -= 1;
      if (n < 1) n = 1;
      shownMarks = markItems.slice(0, n);
      hiddenMarks = markItems.length - n;
    }
  }
  const inner = (
    <>
      <a className="cvl" href={card.url} aria-label={title}>
        <CoverFace s={card} w={w} />
      </a>
      {rank && rank > 0 ? <span className={`rk${rank <= 3 ? " top" : ""}`}>{rank}</span> : null}
      {wtrPin ? <WantToReadPin card={card} /> : null}
      {overlay ? (
        <div className="ov">
          <div className="ovi">
            {shownMarks.length > 0 ? (
              <div className="ov-marks">
                {shownMarks.map((it) => (
                  <HwPackIcon
                    key={it.key}
                    name={it.name}
                    size={hwPackBadgeMinPx(it.name)}
                    width="auto"
                    className={it.numbered ? "hw-pack-icon--num" : "hw-pack-icon--badge"}
                    title={it.title}
                  />
                ))}
                {hiddenMarks > 0 ? (
                  <span className="ov-marks-more" aria-label={`${hiddenMarks} more badges`}>
                    +{hiddenMarks}
                  </span>
                ) : null}
              </div>
            ) : null}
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
      ) : null}
    </>
  );
  if (img) {
    return (
      <div className={`bk ${cls}`.trim()}>
        <div className="cimg" style={{ width: w, height: h }}>
          {inner}
        </div>
      </div>
    );
  }
  return (
    <div className={`bk${lead ? " lead" : ""}${rank ? " trk" : ""} ${cls}`.trim()}>
      <div className="cov">{inner}</div>
    </div>
  );
}

export function Caps({
  items,
  line,
  cw,
  sg,
  stats = false,
}: {
  items: (CardDTO & { stat?: number; stat_kind?: string })[];
  line?: (s: CardDTO & { stat?: number }) => string;
  cw?: number;
  sg?: number;
  /** Show Rating / Views / Chapters under each title (cinematic home). */
  stats?: boolean;
}) {
  return (
    <div
      className="caps"
      style={{ ...(cw ? { ["--cw" as string]: `${cw}px` } : {}), ...(sg ? { ["--sg" as string]: `${sg}px` } : {}) }}
    >
      {items.map((s) => (
        <div className="cap" key={s.id}>
          <div className="t">
            <a href={s.url} title={decode(s.title)}>
              {decode(s.title)}
            </a>
          </div>
          {s.author ? <div className="a">{decode(s.author)}</div> : null}
          {stats ? <CapStats card={s} /> : null}
          {line && s.stat != null && s.stat > 0 ? <div className="s">{line(s)}</div> : null}
        </div>
      ))}
    </div>
  );
}

export function ShelfRail({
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
      // Visible plank width = rail viewport (sticky plank ends match content edges).
      rail.style.setProperty("--h3-rail-visible", `${Math.max(0, Math.round(rail.clientWidth))}px`);

      // Whole covers only: distribute leftover width into --sg so page 0 ends on a cover edge.
      const host = rail.querySelector<HTMLElement>(":scope .books, :scope .ggrow, :scope .ssrow, :scope .arow");
      const list = cards();
      if (host && list.length) {
        const hs = getComputedStyle(host);
        const rs = getComputedStyle(rail);
        const pinVar = parseFloat(rs.getPropertyValue("--pin")) || 48;
        const padL = parseFloat(hs.paddingLeft) || parseFloat(rs.paddingLeft) || pinVar;
        const padR = parseFloat(hs.paddingRight) || parseFloat(rs.paddingRight) || pinVar;
        const coverW =
          parseFloat(getComputedStyle(list[0]).width) ||
          list[0].offsetWidth ||
          SHELF_COVER_W;
        // Gap must be >= padR so the next cover starts at/after the viewport edge
        // (otherwise pin-sg peeks a sliver of cover n+1).
        const minGap = Math.max(
          parseFloat(rs.getPropertyValue("--sg-min")) || 24,
          padR,
          padL
        );
        const { gap } = fitShelfGap({
          trackWidth: rail.clientWidth,
          coverW,
          padL,
          padR,
          minGap,
        });
        const gapPx = `${Math.round(gap * 100) / 100}px`;
        rail.style.setProperty("--sg", gapPx);
        host.style.setProperty("--sg", gapPx);
        // Caps sit beside books in the track — keep the same gap.
        const caps = rail.querySelector<HTMLElement>(":scope .caps");
        if (caps) caps.style.setProperty("--sg", gapPx);
      }

      const max = Math.max(0, rail.scrollWidth - rail.clientWidth);
      prev.disabled = rail.scrollLeft <= 2;
      next.disabled = rail.scrollLeft >= max - 2;
      prev.hidden = next.hidden = max <= 2;
    };

    const maxScroll = () => Math.max(0, rail.scrollWidth - rail.clientWidth);

    const pad = () => parseFloat(getComputedStyle(rail).scrollPaddingLeft) || 0;
    const edge = (c: HTMLElement) => c.offsetLeft - pad();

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
        const prevCard = list[Math.max(0, cur - 1)];
        const want = prevCard.offsetLeft + prevCard.offsetWidth - view;
        let k = list.findIndex((c) => edge(c) >= want - 2);
        if (k < 0 || k >= cur) k = Math.max(0, cur - 1);
        goTo(edge(list[k]));
      }
    };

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
      const max = Math.max(0, rail.scrollWidth - rail.clientWidth);
      rail.scrollLeft = Math.max(0, Math.min(max, startScroll - dx));
    };
    const onUp = () => {
      window.removeEventListener("pointermove", onMove);
      window.removeEventListener("pointerup", onUp);
      window.removeEventListener("pointercancel", onUp);
      if (!down) return;
      down = false;
      if (!dragged) return;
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
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(syncButtons) : null;
    ro?.observe(rail);
    if (rail.firstElementChild) ro?.observe(rail.firstElementChild);
    // Books mount async; rail size may not change — re-fit when children appear.
    const mo = typeof MutationObserver === "function" ? new MutationObserver(syncButtons) : null;
    mo?.observe(rail, { childList: true, subtree: true });
    prev.addEventListener("click", onPrev);
    next.addEventListener("click", onNext);
    rail.addEventListener("pointerdown", onDown);
    rail.addEventListener("click", onClickCapture, true);
    rail.addEventListener("dragstart", onDragStart);
    rail.addEventListener("keydown", onKey);
    rail.addEventListener("scroll", onScroll, { passive: true });
    return () => {
      ro?.disconnect();
      mo?.disconnect();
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

export const SHELF_COVER_W = 144;
export const SHELF_VARS = {
  ["--cw" as string]: `${SHELF_COVER_W}px`,
  ["--sg" as string]: "30px",
  ["--sg-min" as string]: "24px",
  /*
   * Side pad must stay <= the carousel gap. fitShelfGap floors --sg at pad so
   * cover n+1 never peeks; a 48px pin forced ~48–70px gaps (Trending looked sparse).
   * 30px matches --sg and still clears most of the 36px overlay snav.
   */
  ["--pin" as string]: "30px",
} as CSSProperties;