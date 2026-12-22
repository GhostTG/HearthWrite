import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";
import { postManager } from "./api";
import type { DeskMode } from "./types";

const GLOBAL_STORAGE_KEY = "hw-sm-guide-seen-v1";
const LEGACY_PREFIX = "hw-sm-tab-guide-v2:";
const LEGACY_MODES: DeskMode[] = ["overview", "write", "outline", "timeline", "map", "pieces"];

function readLocalSeen(): boolean {
  try {
    if (window.localStorage.getItem(GLOBAL_STORAGE_KEY) === "1") return true;
    for (const mode of LEGACY_MODES) {
      if (window.localStorage.getItem(`${LEGACY_PREFIX}${mode}`) === "1") {
        window.localStorage.setItem(GLOBAL_STORAGE_KEY, "1");
        return true;
      }
    }
    return false;
  } catch {
    return true;
  }
}

function writeLocalSeen(): void {
  try {
    window.localStorage.setItem(GLOBAL_STORAGE_KEY, "1");
  } catch {
    /* ignore storage failures */
  }
}

export function hasSeenStoryGuide(serverSeen?: boolean): boolean {
  if (serverSeen) {
    writeLocalSeen();
    return true;
  }
  return readLocalSeen();
}

export function markStoryGuideSeen(boot?: StoryManagerBoot): void {
  writeLocalSeen();
  if (boot && boot.ajaxUrl && boot.storyManagerNonce) {
    void postManager(boot, "hw_story_manager_guide_seen", {}).catch(() => {
      /* local flag already persisted */
    });
  }
}

export function hasSeenTabGuide(_mode: DeskMode, serverSeen?: boolean): boolean {
  return hasSeenStoryGuide(serverSeen);
}

export function markTabGuideSeen(_mode: DeskMode, boot?: StoryManagerBoot): void {
  markStoryGuideSeen(boot);
}
