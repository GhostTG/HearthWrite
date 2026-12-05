import type { ReactElement } from "react";
import type { ContinueDTO, PromptDTO, ReadingRitualDTO } from "../../../types/home";

export type HomeRoomHeroProps = {
  prompt: PromptDTO;
  ritual?: ReadingRitualDTO | null;
  continueItems: ContinueDTO[];
  continueOne?: ContinueDTO | null;
};

type HeroComponent = (props: HomeRoomHeroProps) => ReactElement | null;

let hero: HeroComponent | null = null;

export function bindHomeRoomHero(component: HeroComponent): void {
  hero = component;
}

export function homeRoomHeroBound(): boolean {
  return hero != null;
}

export function getHomeRoomHero(): HeroComponent | null {
  return hero;
}
