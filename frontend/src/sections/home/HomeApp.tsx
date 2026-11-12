import { fillHomeCardSlots } from "../../lib/fillHomeCardSlots";
import type { HomePayload } from "../../types/home";
import { HomeO3 } from "./o3/HomeO3";

type HomeAppProps = {
  payload: HomePayload;
};

/** O3 home (round 18c, t583u) — replaces the r14d ContentHome layout. */
export function HomeApp({ payload }: HomeAppProps) {
  const view = fillHomeCardSlots(payload);
  return <HomeO3 payload={view} />;
}
