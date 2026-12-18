import { createContext, useContext, type Context } from "react";
import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import type { DeskApi } from "./deskActions";
import type { DeskState } from "./deskState";

export type DeskContextValue = DeskState & DeskApi & {
  phone: boolean;
  boot: StoryManagerBoot;
};

const DESK_CTX_KEY = Symbol.for("hw.storyManager.deskContext");

function sharedDeskContext(): Context<DeskContextValue | null> {
  const host = globalThis as Record<symbol, Context<DeskContextValue | null> | undefined>;
  if (!host[DESK_CTX_KEY]) {
    host[DESK_CTX_KEY] = createContext<DeskContextValue | null>(null);
  }
  return host[DESK_CTX_KEY]!;
}

export const DeskContext = sharedDeskContext();

export function useDesk() {
  const value = useContext(DeskContext);
  if (!value) throw new Error("Story Manager desk is missing its store.");
  return value;
}
