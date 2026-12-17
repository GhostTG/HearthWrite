import { useEffect, useState } from "react";
import { HW_BREAKPOINTS } from "../tokens/breakpoints";

/** Portrait ≤720, or short touch landscape (phone sideways, often 844×390). */
const PHONE_CHROME_MQ = `(max-width: ${HW_BREAKPOINTS.sm}px), (max-height: 500px) and (max-width: 960px) and (hover: none)`;

/** True for phone chrome. Desktop compositions stay on laptop/desktop viewports. */
export function usePhone(): boolean {
  const [matches, setMatches] = useState(() =>
    typeof window !== "undefined" ? window.matchMedia(PHONE_CHROME_MQ).matches : false,
  );

  useEffect(() => {
    const mq = window.matchMedia(PHONE_CHROME_MQ);
    const sync = () => setMatches(mq.matches);
    sync();
    mq.addEventListener("change", sync);
    return () => mq.removeEventListener("change", sync);
  }, []);

  return matches;
}
