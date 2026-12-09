import { createContext, useContext } from "react";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import type { DeskApi } from "./deskActions";
import type { DeskState } from "./deskState";

export type DeskContextValue = DeskState & DeskApi & {
  phone: boolean;
  boot: StoryManagerBoot;
};

export const DeskContext = createContext<DeskContextValue | null>(null);

export function useDesk() {
  const value = useContext(DeskContext);
  if (!value) throw new Error("Story Manager desk is missing its store.");
  return value;
}
