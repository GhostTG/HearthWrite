import type { StoryManagerPayload } from "../../sections/story-manager/types";
import type { AtlasEntitlements } from "../../sections/story-manager/views/atlas/atlasPacks";

export type StoryManagerShell = "embedded" | "focus";

export type StoryManagerBoot = {
  ajaxUrl: string;
  nonce: string;
  storyManagerNonce: string;
  storyNonce: string;
  storyId: number;
  shell: StoryManagerShell;
  focusEnabled: boolean;
  focusUrl: string;
  manageUrl: string;
  atlasEntitlements?: AtlasEntitlements | null;
  initialPayload?: StoryManagerPayload | null;
};

declare global {
  interface Window {
    HearthwriteStoryManager?: Partial<StoryManagerBoot> & { shell?: string };
  }
}

function normalizeShell(value: unknown): StoryManagerShell {
  const shell = String(value || "").toLowerCase();
  // Legacy "modal" boot values map to focus (Expand/modal UI removed).
  if (shell === "focus" || shell === "modal") return "focus";
  return "embedded";
}

export function getStoryManagerBoot(rootEl?: HTMLElement | null): StoryManagerBoot {
  const boot = window.HearthwriteStoryManager || {};
  const attrShell = rootEl?.getAttribute("data-shell");
  const attrStoryId = rootEl?.getAttribute("data-story-id");
  const payload = boot.initialPayload && typeof boot.initialPayload === "object" && boot.initialPayload.story
    ? boot.initialPayload
    : null;
  return {
    ajaxUrl: String(boot.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || ""),
    storyManagerNonce: String(boot.storyManagerNonce || ""),
    storyNonce: String(boot.storyNonce || ""),
    storyId: Number(boot.storyId || attrStoryId || 0),
    shell: normalizeShell(boot.shell || attrShell || "embedded"),
    focusEnabled: boot.focusEnabled !== false,
    focusUrl: String(boot.focusUrl || ""),
    manageUrl: String(boot.manageUrl || ""),
    atlasEntitlements: boot.atlasEntitlements ?? null,
    initialPayload: payload,
  };
}
