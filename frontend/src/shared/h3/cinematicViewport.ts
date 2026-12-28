import { useEffect, type RefObject } from "react";
import { applyCinematicZoom, bindCinematicViewport, computeCinematicZoom } from "./cinematicViewportDom";

export { applyCinematicZoom, bindCinematicViewport, computeCinematicZoom };

export function useCinematicViewport(ref: RefObject<HTMLElement | null>): void {
  useEffect(() => {
    const update = () => applyCinematicZoom(ref.current);
    update();
    window.addEventListener("resize", update, { passive: true });
    return () => window.removeEventListener("resize", update);
  }, [ref]);
}
