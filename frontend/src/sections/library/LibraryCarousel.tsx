import { useCallback, useEffect, useRef, type CSSProperties, type ReactNode } from "react";
import { ArrowLeftIcon, ArrowRightIcon } from "./libraryIcons";

type LibraryCarouselProps = {
  label: string;
  children: ReactNode;
  /** Wrap the track (Currently reading → View all). */
  expanded?: boolean;
  className?: string;
  /** Visible slots. Source `--n` (progress rail 3, face rail 8). */
  slots: number;
  /** Shared plank, rendered inside the track so it spans the shelf. */
  ledge?: ReactNode;
};

function syncEdges(wrap: HTMLElement | null, scroller: HTMLElement | null) {
  if (!wrap || !scroller) return;
  const max = scroller.scrollWidth - scroller.clientWidth;
  const edges: string[] = [];
  if (max <= 2) edges.push("start", "end", "fit");
  else {
    if (scroller.scrollLeft <= 2) edges.push("start");
    if (scroller.scrollLeft >= max - 2) edges.push("end");
  }
  wrap.dataset.edge = edges.join(" ");
}

/** l1 rail: arrows outside a recessed frame, scroll-snap track, optional plank. */
export function LibraryCarousel({
  label,
  children,
  expanded = false,
  className = "",
  slots,
  ledge = null,
}: LibraryCarouselProps) {
  const wrapRef = useRef<HTMLDivElement>(null);
  const scrollRef = useRef<HTMLDivElement>(null);

  const sync = useCallback(() => syncEdges(wrapRef.current, scrollRef.current), []);

  useEffect(() => {
    const scroller = scrollRef.current;
    if (!scroller) return undefined;
    sync();
    const ro = typeof ResizeObserver === "undefined" ? null : new ResizeObserver(sync);
    ro?.observe(scroller);
    window.addEventListener("resize", sync);
    return () => {
      ro?.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, [sync, expanded, children]);

  const page = (dir: -1 | 1) => {
    const scroller = scrollRef.current;
    if (!scroller) return;
    const items = scroller.querySelectorAll(".rail-item");
    const first = items[0] as HTMLElement | undefined;
    const second = items[1] as HTMLElement | undefined;
    const step =
      first && second
        ? second.getBoundingClientRect().left - first.getBoundingClientRect().left
        : scroller.clientWidth;
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    scroller.scrollBy({ left: dir * step, behavior: reduce ? "auto" : "smooth" });
  };

  return (
    <div
      ref={wrapRef}
      className={`rail-wrap lib-rail${expanded ? " is-expanded" : ""} ${className}`.trim()}
      style={{ ["--n" as string]: String(slots) } as CSSProperties}
    >
      <button
        type="button"
        className="rail-arrow"
        aria-label={`Previous ${label}`}
        onClick={() => page(-1)}
      >
        <ArrowLeftIcon />
      </button>
      <div className="rail-frame">
        <div
          ref={scrollRef}
          className="rail-scroll"
          data-rail-scroll=""
          tabIndex={0}
          aria-label={label}
          onScroll={sync}
        >
          <div className={`rail-track${expanded ? " is-expanded" : ""}`}>
            {ledge}
            {children}
          </div>
        </div>
      </div>
      <button
        type="button"
        className="rail-arrow"
        aria-label={`Next ${label}`}
        onClick={() => page(1)}
      >
        <ArrowRightIcon />
      </button>
    </div>
  );
}
