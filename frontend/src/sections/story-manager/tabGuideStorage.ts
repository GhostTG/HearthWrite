import type { DeskMode } from "./types";

const STORAGE_PREFIX = "hw-sm-tab-guide-v2:";

export function hasSeenTabGuide(mode: DeskMode): boolean {
  try {
    return window.localStorage.getItem(`${STORAGE_PREFIX}${mode}`) === "1";
  } catch {
    return true;
  }
}

export function markTabGuideSeen(mode: DeskMode): void {
  try {
    window.localStorage.setItem(`${STORAGE_PREFIX}${mode}`, "1");
  } catch {
    /* ignore storage failures */
  }
}
