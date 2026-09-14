import { useEffect, useRef, useState, type RefObject } from "react";

type SwipeNavOptions = {
  enabled?: boolean;
  threshold?: number;
  onPrev: () => void;
  onNext: () => void;
};

/**
 * Horizontal swipe / flick for index-based carousels.
 * Ignores primarily-vertical gestures so page scroll still works.
 */
export function useSwipeNav(
  ref: RefObject<HTMLElement | null>,
  { enabled = true, threshold = 42, onPrev, onNext }: SwipeNavOptions,
) {
  const onPrevRef = useRef(onPrev);
  const onNextRef = useRef(onNext);
  onPrevRef.current = onPrev;
  onNextRef.current = onNext;

  useEffect(() => {
    const el = ref.current;
    if (!el || !enabled) return;

    let startX = 0;
    let startY = 0;
    let tracking = false;
    let locked: "h" | "v" | null = null;

    const down = (e: PointerEvent) => {
      if (e.pointerType === "mouse" && e.button !== 0) return;
      const target = e.target as HTMLElement | null;
      if (target?.closest("button, a, input, textarea, select, [role='tab']")) return;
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
      if (dx <= -threshold) onNextRef.current();
      else if (dx >= threshold) onPrevRef.current();
    };

    el.addEventListener("pointerdown", down);
    el.addEventListener("pointermove", move, { passive: false });
    el.addEventListener("pointerup", end);
    el.addEventListener("pointercancel", end);

    return () => {
      el.removeEventListener("pointerdown", down);
      el.removeEventListener("pointermove", move);
      el.removeEventListener("pointerup", end);
      el.removeEventListener("pointercancel", end);
    };
  }, [ref, enabled, threshold]);
}

export function useMediaMax(px: number): boolean {
  const query = `(max-width: ${px}px)`;
  const [matches, setMatches] = useState(() =>
    typeof window !== "undefined" ? window.matchMedia(query).matches : false,
  );

  useEffect(() => {
    const mq = window.matchMedia(query);
    const sync = () => setMatches(mq.matches);
    sync();
    mq.addEventListener("change", sync);
    return () => mq.removeEventListener("change", sync);
  }, [query]);

  return matches;
}
