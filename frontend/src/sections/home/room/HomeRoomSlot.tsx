import { createElement } from "react";
import { getHomeRoomHero, type HomeRoomHeroProps } from "./homeRoomRegistry";

/** Renders the preloaded scene hero. Flag-off never imports the scene module. */
export function HomeRoomSlot(props: HomeRoomHeroProps) {
  const hero = getHomeRoomHero();
  if (!hero) return null;
  return createElement(hero, props);
}
