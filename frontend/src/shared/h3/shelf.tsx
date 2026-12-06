/* eslint-disable react-refresh/only-export-components -- shared H3 shelf primitives for Home + Collections */
import { createContext, useEffect, useRef, useState, type CSSProperties, type ReactNode } from "react";
import { decode, isRealCover } from "../../sections/home/h3/h3data";
import { H3_CLOTH_FALLBACK, H3_CLOTH_BLEND } from "../../tokens/readerThemeSwatches";
import { HwPackIcon } from "../hw-icons/HwPackIcon";
import { type HwPackIconName } from "../hw-icons/packNames";
import { openStoryPreview, useStoryModal } from "../story-modal";
import { Arrow } from "./icons";
import { fitShelfGap } from "./shelfFit";
import { WantToReadPin } from "./wantToReadKit";
import type { CardDTO } from "../../types/card";
import type { WpHomeBootstrap } from "../../islands/home/bootstrap";

export type H3ShelfBoot = Pick<WpHomeBootstrap, "ajaxUrl" | "nonce" | "restUrl" | "restNonce">;

/** Boot reserved for shelf Follow pills elsewhere — small-card click opens M1c when provider is mounted. */
type ShelfCtx = {
  boot: H3ShelfBoot;
};

const ShelfCtx = createContext<ShelfCtx | null>(null);

export function H3ShelfProvider({ value, children }: { value: ShelfCtx; children: ReactNode }) {
  return <ShelfCtx.Provider value={value}>{children}</ShelfCtx.Provider>;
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

/** Shared kit cover: real image, or cloth fallback when missing/broken (never a broken-image icon). */
export function CoverFace({ s, w }: { s: Coverable; w: number }) {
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
 * Votes (only when real votes > 0; vote glyph, never rating),
 * Rating (only when real data > 0), then always Views + Chapters (incl. 0).
 */
export function CapStats({ card }: { card: CardDTO }) {
  const bits: { name: HwPackIconName; label: string; value: string }[] = [];
  const votes = Math.max(0, Math.round(Number(card.votes) || 0));
  if (votes > 0) bits.push({ name: "stat-votes", label: "Votes", value: formatCompact(votes) });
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
  overlay = false,
  img = false,
  h,
  rank,
  wtrPin = true,
}: {
  card: CardDTO & { cloth?: [string, string] };
  w: number;
  cls?: string;
  lead?: boolean;
  /**
   * Deprecated: Hearth scrim hover-reveal was removed; M1c opens on click.
   * Kept for call-site compatibility (ignored).
   */
  overlay?: boolean;
  img?: boolean;
  h?: number;
  /** Trending rank tab (1-based). Omit on fallback / unranked rails. */
  rank?: number;
  /**
   * Mount shared-kit Want to Read +/check (top-right). Requires WantToReadKitProvider.
   * Unsaved + appears on hover; saved check stays visible.
   */
  wtrPin?: boolean;
}) {
  void overlay;
  const title = decode(card.title);
  const showWtr = Boolean(wtrPin);
  const modal = useStoryModal();
  const inner = (
    <>
      <a
        className="cvl"
        href={card.url || "#"}
        aria-label={title}
        onClick={(e) => {
          if (!openStoryPreview(modal, card, e.currentTarget)) return;
          e.preventDefault();
        }}
      >
        <CoverFace s={card} w={w} />
      </a>
      {rank && rank > 0 ? <span className={`rk${rank <= 3 ? " top" : ""}`}>{rank}</span> : null}
      {showWtr ? <WantToReadPin card={card} /> : null}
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

/**
 * Under-cover caption: title (one-line ellipsis) + CapStats only.
 * No author/byline — keep bylines on lead/hero detail blocks and list rows.
 */
export function Cap({
  card,
  stats = true,
  className = "cap",
  link = true,
  titlePlain,
  children,
}: {
  card: CardDTO;
  stats?: boolean;
  className?: string;
  /** When false, render title as text (Explore grid). Default: linked title. */
  link?: boolean;
  /** Optional pre-decoded title (Explore plain()). */
  titlePlain?: string;
  children?: ReactNode;
}) {
  const title = titlePlain ?? decode(card.title);
  const modal = useStoryModal();
  return (
    <div className={className}>
      <div className="t" title={title}>
        {link && card.url ? (
          <a
            href={card.url}
            title={title}
            onClick={(e) => {
              if (!openStoryPreview(modal, card, e.currentTarget)) return;
              e.preventDefault();
            }}
          >
            {title}
          </a>
        ) : (
          title
        )}
      </div>
      {stats ? <CapStats card={card} /> : null}
      {children}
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
        <Cap key={s.id} card={s} stats={stats}>
          {line && s.stat != null && s.stat > 0 ? <div className="s">{line(s)}</div> : null}
        </Cap>
      ))}
    </div>
  );
}

export function ShelfRail({
  label,
  className = "rail",
  children,
  aside = null,
  ledge = null,
}: {
  label: string;
  className?: string;
  children: ReactNode;
  aside?: ReactNode;
  /** In-flow shelf board after the scroll well (W1c story shelf). */
  ledge?: ReactNode;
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
        return node.classList.contains("bk") || node.classList.contains("bk-col") || node.classList.contains("gg") || node.classList.contains("aset") || node.classList.contains("ssi");
      });
    };

    const syncButtons = () => {
      // Visible plank width = scrollport content box (exclude pad so sticky plank
      // lines up with .W / face-out rails when a rail still has horizontal pad).
      const rsPad = getComputedStyle(rail);
      const padX =
        (parseFloat(rsPad.paddingLeft) || 0) + (parseFloat(rsPad.paddingRight) || 0);
      rail.style.setProperty(
        "--h3-rail-visible",
        `${Math.max(0, Math.round(rail.clientWidth - padX))}px`,
      );

      // Whole covers only: distribute leftover width into --sg so page 0 ends on a cover edge.
      const host = rail.querySelector<HTMLElement>(":scope .books, :scope .ggrow, :scope .ssrow, :scope .arow");
      const list = cards();
      if (host && list.length) {
        const hs = getComputedStyle(host);
        const rs = getComputedStyle(rail);
        const pinRaw = parseFloat(rs.getPropertyValue("--pin"));
        const pinVar = Number.isFinite(pinRaw) ? pinRaw : 48;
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
      // Clear any selection before the 6px drag threshold (CSS user-select alone can lag a frame).
      window.getSelection()?.removeAllRanges();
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

  const scroll = (
    <div ref={railRef} className={className} tabIndex={0} aria-label={label}>
      {children}
    </div>
  );
  return (
    <div className="shelf-band">
      <button ref={prevRef} type="button" className="snav snav--prev" aria-label={`Previous ${label}`} disabled>
        <Arrow />
      </button>
      {ledge ? <div className="rail-frame">{scroll}{ledge}</div> : scroll}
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