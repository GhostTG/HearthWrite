import { useEffect, useRef, useState, type RefObject } from "react";

type SwipeNavOptions = {
  enabled?: boolean;
  threshold?: number;
  /**
   * Elements matching this selector do not start a swipe.
   * Defaults to buttons, links, and form controls.
   */
  ignoreSelector?: string;
  /** Cancel the click that follows a recognized swipe, so a flick does not activate the control under the finger. */
  swallowClick?: boolean;
  onPrev: () => void;
  onNext: () => void;
};

/**
 * Horizontal swipe / flick for index-based carousels.
 * Ignores primarily-vertical gestures so page scroll still works.
 */
export function useSwipeNav(
  ref: RefObject<HTMLElement | null>,
  {
    enabled = true,
    threshold = 42,
    ignoreSelector = "button, a, input, textarea, select, [role='tab']",
    swallowClick = false,
    onPrev,
    onNext,
  }: SwipeNavOptions,
) {
  const onPrevRef = useRef(onPrev);
  const onNextRef = useRef(onNext);

  useEffect(() => {
    onPrevRef.current = onPrev;
    onNextRef.current = onNext;
  }, [onPrev, onNext]);

  useEffect(() => {
    const el = ref.current;
    if (!el || !enabled) return;

    let startX = 0;
    let startY = 0;
    let tracking = false;
    let locked: "h" | "v" | null = null;

    let swallowed = false;

    const down = (e: PointerEvent) => {
      if (e.pointerType === "mouse" && e.button !== 0) return;
      const target = e.target as HTMLElement | null;
      if (ignoreSelector && target?.closest(ignoreSelector)) return;
      startX = e.clientX;
      startY = e.clientY;
      tracking = true;
      locked = null;
    };

    const move = (e: PointerEvent) => {
      if (!tracking) return;
      const dx = e.clientX - startX;
      const dy = e.clientY - startY;
      if (!locked && (Math.abs(dx) > 8 || Math.abs(dy) > 8)) {
        locked = Math.abs(dx) > Math.abs(dy) ? "h" : "v";
      }
      if (locked === "h") e.preventDefault();
    };

    const end = (e: PointerEvent) => {
      if (!tracking) return;
      tracking = false;
      if (locked !== "h") return;
      const dx = e.clientX - startX;
      if (Math.abs(dx) < threshold) return;
      if (swallowClick) swallowed = true;
      if (dx <= -threshold) onNextRef.current();
      else onPrevRef.current();
    };

    const onClick = (event: MouseEvent) => {
      if (!swallowed) return;
      swallowed = false;
      event.preventDefault();
      event.stopPropagation();
    };

    el.addEventListener("pointerdown", down);
    el.addEventListener("pointermove", move, { passive: false });
    el.addEventListener("pointerup", end);
    el.addEventListener("pointercancel", end);
    if (swallowClick) el.addEventListener("click", onClick, true);

    return () => {
      el.removeEventListener("pointerdown", down);
      el.removeEventListener("pointermove", move);
      el.removeEventListener("pointerup", end);
      el.removeEventListener("pointercancel", end);
      if (swallowClick) el.removeEventListener("click", onClick, true);
    };
  }, [ref, enabled, threshold, ignoreSelector, swallowClick]);
}

export function useMediaMax(width: number | string): boolean {
  const query = typeof width === "number" ? `(max-width: ${width}px)` : width;
  const [matches, setMatches] = useState(() =>
    typeof window !== "undefined" && typeof window.matchMedia === "function"
      ? window.matchMedia(query).matches
      : false,
  );

  useEffect(() => {
    if (typeof window === "undefined" || typeof window.matchMedia !== "function") return;
    const mq = window.matchMedia(query);
    const sync = () => setMatches(mq.matches);
    sync();
    mq.addEventListener("change", sync);
    return () => mq.removeEventListener("change", sync);
  }, [query]);

  return matches;
}
