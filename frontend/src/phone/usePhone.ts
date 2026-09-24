import { useMediaMax } from "../lib/useSwipeNav";
import { HW_BREAKPOINTS } from "../tokens/breakpoints";

/** True below the phone cut (720px). Desktop compositions stay at 721 and up. */
export function usePhone(): boolean {
  return useMediaMax(HW_BREAKPOINTS.sm);
}
