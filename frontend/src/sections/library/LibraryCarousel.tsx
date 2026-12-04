import { useCallback, useEffect, useRef, type ReactNode } from "react";
import { ArrowLeftIcon, ArrowRightIcon } from "./libraryIcons";

type LibraryCarouselProps = {
  label: string;
  children: ReactNode;
  /** Wrap into rows instead of scrolling (Currently reading → View all). */
  expanded?: boolean;
  className?: string;
  trackClassName?: string;
  /** Rendered as the track element's tag; lists use `ul`. */
  as?: "div" | "ul";
};

/** Edge state lives on the wrapper as a data attribute so scrolling never re-renders React. */
function syncEdges(wrap: HTMLElement | null, track: HTMLElement | null) {
  if (!wrap || !track) return;
  const max = track.scrollWidth - track.clientWidth;
  const edges: string[] = [];
  if (max <= 2) edges.push("start", "end", "fit");
  else {
    if (track.scrollLeft <= 2) edges.push("start");
    if (track.scrollLeft >= max - 2) edges.push("end");
  }
  wrap.dataset.edge = edges.join(" ");
}

/** Horizontal clay carousel: circular arrows left/right of a scroll-snap track. */
export function LibraryCarousel({
  label,
  children,
  expanded = false,
  className = "",
  trackClassName = "",
  as = "div",
}: LibraryCarouselProps) {
  const wrapRef = useRef<HTMLDivElement>(null);
  const trackRef = useRef<HTMLDivElement & HTMLUListElement>(null);

  const sync = useCallback(() => syncEdges(wrapRef.current, trackRef.current), []);

  useEffect(() => {
    const track = trackRef.current;
    if (!track) return undefined;
    sync();
    const ro = typeof ResizeObserver === "undefined" ? null : new ResizeObserver(sync);
    ro?.observe(track);
    window.addEventListener("resize", sync);
    return () => {
      ro?.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, [sync, expanded, children]);

  const page = (dir: -1 | 1) => {
    const track = trackRef.current;
    if (!track) return;
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    track.scrollBy({ left: dir * track.clientWidth * 0.85, behavior: reduce ? "auto" : "smooth" });
  };

  const Track = as;
  return (
    <div
      ref={wrapRef}
      className={`hw-library-app__carousel${expanded ? " is-expanded" : ""} ${className}`.trim()}
    >
      <button
        type="button"
        className="hw-library-app__arrow hw-library-app__arrow--prev cbtn"
        aria-label={`Scroll ${label} left`}
        onClick={() => page(-1)}
      >
        <ArrowLeftIcon />
      </button>
      <Track
        ref={trackRef}
        className={`hw-library-app__track ${trackClassName}`.trim()}
        aria-label={label}
        onScroll={sync}
      >
        {children}
      </Track>
      <button
        type="button"
        className="hw-library-app__arrow hw-library-app__arrow--next cbtn"
        aria-label={`Scroll ${label} right`}
        onClick={() => page(1)}
      >
        <ArrowRightIcon />
      </button>
    </div>
  );
}
