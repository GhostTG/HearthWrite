import type { HomePayload } from "../../types/home";
import { HomeH3 } from "./h3/HomeH3";

type HomeAppProps = {
  payload: HomePayload;
};

/**
 * H3 home (approved by Tre 2026-11-18) — replaces the O3 layout.
 * No slot padding: every card and number on Home comes from real data.
 */
export function HomeApp({ payload }: HomeAppProps) {
  return <HomeH3 payload={payload} />;
}
