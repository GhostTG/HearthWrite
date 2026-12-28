import { useEffect, useState } from "react";

export const HW_PHONE_MEDIA_QUERY =
  "(max-width: 767px), (max-height: 500px) and (max-width: 960px) and (hover: none)";

/** True on mobile portrait (≤767px) or short touch landscape (≤960×500, hover: none). */
export function usePhone(): boolean {
  const [matches, setMatches] = useState(() =>
    typeof window !== "undefined" && typeof window.matchMedia === "function"
      ? window.matchMedia(HW_PHONE_MEDIA_QUERY).matches
      : false,
  );
  useEffect(() => {
    if (typeof window === "undefined" || typeof window.matchMedia !== "function") return;
    const mq = window.matchMedia(HW_PHONE_MEDIA_QUERY);
    const sync = () => setMatches(mq.matches);
    sync();
    mq.addEventListener("change", sync);
    return () => mq.removeEventListener("change", sync);
  }, []);
  return matches;
}
