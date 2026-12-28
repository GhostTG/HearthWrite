/* eslint-disable react-refresh/only-export-components -- shared H3 shelf primitives for Home + Collections */
import { useEffect, useRef, useState, type ReactNode } from "react";
import { SHELF_COVER_W, SHELF_VARS } from "./shelfVars";
import { decode, isRealCover } from "../../sections/home/h3/h3data";
import { H3_CLOTH_FALLBACK, H3_CLOTH_BLEND } from "../../tokens/readerThemeSwatches";
import { HwPackIcon } from "../hw-icons/HwPackIcon";
import { genrePackIcon, scorePackMeta, statusPackMeta, type HwPackIconName } from "../hw-icons/packNames";
import { openStoryPreview, useStoryModal } from "../story-modal";
import { Arrow } from "./icons";
import { fitShelfGap } from "./shelfFit";
import { WantToReadPin } from "./wantToReadKit";
import type { CardDTO } from "../../types/card";
import type { WpHomeBootstrap } from "../../islands/home/bootstrap";

export type H3ShelfBoot = Pick<WpHomeBootstrap, "ajaxUrl" | "nonce" | "restUrl" | "restNonce">;

type ShelfCtx = {
  boot: H3ShelfBoot;
};

export function H3ShelfProvider({ value, children }: { value: ShelfCtx; children: ReactNode }) {
  void value;
  return <>{children}</>;
}

export function Sh({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="sh">
      <h2 className="st">{title}</h2>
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
    </div>
  );
}

/** Shared kit cover: real image, or cloth fallback when missing/broken (never a broken-image icon). */
export function CoverFace({
  s,
  w,
  priority = false,
}: {
  s: Coverable;
  w: number;
  priority?: boolean;
}) {
  const [broken, setBroken] = useState(false);
  if (!isRealCover(s.cover) || broken) return <ClothFace s={s} w={w} />;
  return (
    <img
      src={s.cover}
      alt=""
      width={Math.round(w)}
      height={Math.round(w * 1.5)}
      loading={priority ? "eager" : "lazy"}
      decoding="async"
      fetchPriority={priority ? "high" : undefined}
      onError={() => setBroken(true)}
    />
  );
}

export function formatCompact(n: number): string {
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
export function CapStats({ card, statKind }: { card: CardDTO; statKind?: string }) {
  const bits: { name: HwPackIconName; label: string; value: string; score?: boolean }[] = [];
  const kind = card.stat_kind || statKind || "";
  const scoreMeta = scorePackMeta(kind);
  if (scoreMeta) {
    const rawScore = Number(
      card.stat ??
        (kind === "fandom_score" ? card.fandom_score : kind === "follow_count" ? card.follow_count : 0) ??
        0,
    );
    if (rawScore > 0) {
      const formatted =
        scoreMeta.kind === "compact"
          ? formatCompact(rawScore)
          : scoreMeta.kind === "decimal"
            ? rawScore.toFixed(1)
            : String(Math.round(rawScore));
      bits.push({ name: scoreMeta.icon, label: scoreMeta.label, value: formatted, score: true });
    }
  }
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
        <span
          className={`cap-stat${b.score ? " cap-stat--score" : ""}`}
          key={b.name}
          title={b.score ? `${b.label}: ${b.value}` : b.label}
        >
          <HwPackIcon name={b.name} size={16} className="cap-stat__icon" />
          <span className="cap-stat__val">{b.value}</span>
        </span>
      ))}
    </div>
  );
}

export function EmberLayer({ dramatic = false }: { dramatic?: boolean }) {
  const count = dramatic ? 12 : 4;
  return (
    <span
      className={`hw-fx-embers__layer${dramatic ? " hw-fx-embers__layer--dramatic" : ""}`}
      aria-hidden="true"
    >
      {Array.from({ length: count }, (_, idx) => (
        <i className="hw-fx-embers__mote" key={idx} />
      ))}
    </span>
  );
}

export function Book({
  card,
  w,
  cls = "",
  lead = false,
  overlay = false,
  rank,
  dramaticEmbers = false,
  boosted = false,
  wtrPin = true,
  priority = false,
}: {
  card: CardDTO & { cloth?: [string, string] };
  w: number;
  cls?: string;
  lead?: boolean;
  overlay?: boolean;
  rank?: number;
  dramaticEmbers?: boolean;
  boosted?: boolean;
  wtrPin?: boolean;
  priority?: boolean;
}) {
  void overlay;
  const title = decode(card.title);
  const modal = useStoryModal();
  const isPodium = Boolean(dramaticEmbers || (rank && rank > 0 && rank <= 3));
  const isBoosted = Boolean(
    boosted || card.boosted || card.stat_kind === "boost" || (card.supporters ?? 0) > 0,
  );
  const fxClasses = `${isPodium ? " hw-fx-embers" : ""}${dramaticEmbers ? " hw-fx-embers--dramatic" : ""}${isBoosted ? " hw-fx-sparkles" : ""}`;
  const showCoverBadges = w >= 96;
  const statusMeta = showCoverBadges ? statusPackMeta(card.status) : null;
  const primaryGenreLabel = decode(card.genre || card.genres?.[0] || "");
  const genreIcon = showCoverBadges ? genrePackIcon(primaryGenreLabel) : null;
  const showUpdated = Boolean(showCoverBadges && card.updated_7d);
  return (
    <div className={`bk${lead ? " lead" : ""}${rank ? " trk" : ""}${fxClasses} ${cls}`.trim()}>
      {isPodium ? <EmberLayer dramatic={dramaticEmbers} /> : null}
      {isBoosted ? (
        <span className="hw-fx-sparkles__layer" aria-hidden="true">
          <i className="hw-fx-sparkles__glint" />
          <i className="hw-fx-sparkles__glint" />
          <i className="hw-fx-sparkles__glint" />
          <i className="hw-fx-sparkles__glint" />
        </span>
      ) : null}
      <div className="cov">
        <a
          className="cvl"
          href={card.url || "#"}
          aria-label={title}
          onClick={(e) => {
            if (!openStoryPreview(modal, card, e.currentTarget)) return;
            e.preventDefault();
          }}
        >
          <CoverFace s={card} w={w} priority={priority} />
        </a>
        {rank && rank > 0 ? <span className={`rk${rank <= 3 ? " top" : ""}`}>{rank}</span> : null}
        {showUpdated ? (
          <span
            className={`hw-cov-upd${rank && rank > 0 ? " hw-cov-upd--ranked" : ""}`}
            title={card.updated_title || "Updated in the last 7 days"}
          >
            <HwPackIcon name="status-updated-7d" size={13} className="hw-cov-upd__ico" />
            <span>Updated 7d</span>
          </span>
        ) : null}
        {statusMeta || genreIcon ? (
          <span className="hw-cov-tiles">
            {statusMeta ? (
              <span className="hw-cov-tile" title={statusMeta.label}>
                <HwPackIcon name={statusMeta.icon} size={15} />
              </span>
            ) : null}
            {genreIcon ? (
              <span className="hw-cov-tile" title={primaryGenreLabel || "Genre"}>
                <HwPackIcon name={genreIcon} size={15} />
              </span>
            ) : null}
          </span>
        ) : null}
        {wtrPin ? <WantToReadPin card={card} /> : null}
      </div>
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
  statKind,
  className = "cap",
  link = true,
  titlePlain,
  children,
}: {
  card: CardDTO;
  stats?: boolean;
  statKind?: string;
  className?: string;
  link?: boolean;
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
      {stats ? <CapStats card={card} statKind={statKind} /> : null}
      {children}
    </div>
  );
}

export function ShelfRail({
  label,
  className = "rail",
  children,
  aside = null,
  ledge = null,
  decor = null,
}: {
  label: string;
  className?: string;
  children: ReactNode;
  aside?: ReactNode;
  /** In-flow shelf board after the scroll well (W1c story shelf). */
  ledge?: ReactNode;
  /** Optional zero-layout-shift decorative scene overlay (e.g., homepage room theme corners). */
  decor?: ReactNode;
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

    const updateArrows = () => {
      const max = Math.max(0, rail.scrollWidth - rail.clientWidth);
      prev.disabled = rail.scrollLeft <= 2;
      next.disabled = rail.scrollLeft >= max - 2;
      prev.hidden = next.hidden = max <= 2;
    };

    const measureGap = () => {
      // Read phase: gather all layout & computed style values before any writes.
      const rs = getComputedStyle(rail);
      const railClientW = rail.clientWidth;
      const padL_rail = parseFloat(rs.paddingLeft) || 0;
      const padR_rail = parseFloat(rs.paddingRight) || 0;
      const visiblePx = `${Math.max(0, Math.round(railClientW - padL_rail - padR_rail))}px`;

      const host = rail.querySelector<HTMLElement>(":scope .books, :scope .ggrow, :scope .ssrow, :scope .arow");
      const list = cards();
      let gapPx: string | null = null;
      let caps: HTMLElement | null = null;

      if (host && list.length) {
        const hs = getComputedStyle(host);
        const pinRaw = parseFloat(rs.getPropertyValue("--pin"));
        const pinVar = Number.isFinite(pinRaw) ? pinRaw : 48;
        const padL = parseFloat(hs.paddingLeft) || padL_rail || pinVar;
        const padR = parseFloat(hs.paddingRight) || padR_rail || pinVar;
        const coverW =
          parseFloat(getComputedStyle(list[0]).width) ||
          list[0].offsetWidth ||
          SHELF_COVER_W;
        // Gap must be >= padR so the next cover starts at/after the viewport edge
        // (otherwise pin-sg peeks a sliver of cover n+1).
        const minGap = Math.max(
          parseFloat(rs.getPropertyValue("--sg-min")) || 24,
          padR,
          padL,
        );
        const { gap } = fitShelfGap({
          trackWidth: railClientW,
          coverW,
          padL,
          padR,
          minGap,
        });
        gapPx = `${Math.round(gap * 100) / 100}px`;
        caps = rail.querySelector<HTMLElement>(":scope .caps");
      }

      // Write phase: apply CSS custom properties once without interleaving reads.
      rail.style.setProperty("--h3-rail-visible", visiblePx);
      if (host && gapPx !== null) {
        rail.style.setProperty("--sg", gapPx);
        host.style.setProperty("--sg", gapPx);
        if (caps) caps.style.setProperty("--sg", gapPx);
      }

      updateArrows();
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
        updateArrows();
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
    let scrollRaf = 0;
    const onScroll = () => {
      if (scrollRaf) return;
      scrollRaf = window.requestAnimationFrame(() => {
        scrollRaf = 0;
        updateArrows();
      });
    };
    const onPrev = () => step(-1);
    const onNext = () => step(1);

    measureGap();
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(measureGap) : null;
    ro?.observe(rail);
    if (rail.firstElementChild) ro?.observe(rail.firstElementChild);
    // Books mount async; rail size may not change — re-fit when children appear.
    let lastChildCount = cards().length;
    const mo = typeof MutationObserver === "function"
      ? new MutationObserver(() => {
          const count = cards().length;
          if (count !== lastChildCount) {
            lastChildCount = count;
            measureGap();
          }
        })
      : null;
    mo?.observe(rail, { childList: true, subtree: true });
    prev.addEventListener("click", onPrev);
    next.addEventListener("click", onNext);
    rail.addEventListener("pointerdown", onDown);
    rail.addEventListener("click", onClickCapture, true);
    rail.addEventListener("dragstart", onDragStart);
    rail.addEventListener("keydown", onKey);
    rail.addEventListener("scroll", onScroll, { passive: true });
    return () => {
      if (scrollRaf) window.cancelAnimationFrame(scrollRaf);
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
      {ledge ? <div className="rail-frame">{scroll}{decor}{ledge}</div> : <>{scroll}{decor}</>}
      {aside ? <div className="shelf-aside">{aside}</div> : null}
      <button ref={nextRef} type="button" className="snav snav--next" aria-label={`Next ${label}`} disabled>
        <Arrow />
      </button>
    </div>
  );
}

export { SHELF_COVER_W, SHELF_VARS };