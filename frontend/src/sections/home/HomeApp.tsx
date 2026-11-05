import { fillHomeCardSlots } from "../../lib/fillHomeCardSlots";
import type { HomePayload } from "../../types/home";
import { ContentHome } from "./content-r14/ContentHome";

type HomeAppProps = {
  payload: HomePayload;
};

/** r14d content home — replaces Evening Desk / Room wall layers. */
export function HomeApp({ payload }: HomeAppProps) {
  const view = fillHomeCardSlots(payload);
  return <ContentHome payload={view} />;
}