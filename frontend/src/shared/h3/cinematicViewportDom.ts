/**
 * Pure-DOM viewport-proportional cinematic zoom shared by Home, Collections,
 * Library, and Weekly Prompt (no React dependency).
 */
export function computeCinematicZoom(vw: number, vh: number): number | null {
  if (vw >= 1560) {
    const byWidth = (vw - 112) / 1600;
    const byHeight = Math.max(0.95, (vh - 64) / 985);
    return Math.max(0.95, Math.min(1.55, Math.min(byWidth, byHeight)));
  }
  if (vw > 1180 && vh < 960) {
    return Math.max(0.9, Math.min(1, (vh - 64) / 915));
  }
  return null;
}

export function applyCinematicZoom(el: HTMLElement | null): void {
  if (!el || typeof window === "undefined") return;
  const z = computeCinematicZoom(window.innerWidth, window.innerHeight);
  if (z !== null) {
    el.style.setProperty("--cin-zoom", z.toFixed(4));
  } else {
    el.style.removeProperty("--cin-zoom");
  }
}

export function bindCinematicViewport(selector: string): () => void {
  if (typeof window === "undefined" || typeof document === "undefined") {
    return () => {};
  }
  const update = () => {
    const el = document.querySelector<HTMLElement>(selector);
    applyCinematicZoom(el);
  };
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", update, { once: true });
  } else {
    update();
  }
  window.addEventListener("resize", update, { passive: true });
  return () => {
    window.removeEventListener("resize", update);
  };
}
