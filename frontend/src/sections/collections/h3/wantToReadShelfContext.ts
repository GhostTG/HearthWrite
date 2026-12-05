import { createContext, useContext } from "react";
import type { CardDTO } from "../../../types/card";
import type { WantToReadKitValue } from "../../../shared/h3/wantToReadKit";

export type WantToReadShelfState = {
  loggedIn: boolean;
  items: CardDTO[];
  count: number;
  viewAllUrl: string;
  liveMsg: string;
  remove: (card: CardDTO) => void;
};

export type WantToReadHostValue = {
  kit: WantToReadKitValue;
  shelf: WantToReadShelfState;
};

export const WantToReadHostCtx = createContext<WantToReadHostValue | null>(null);

export function useWantToReadShelfState(): WantToReadShelfState | null {
  return useContext(WantToReadHostCtx)?.shelf ?? null;
}
