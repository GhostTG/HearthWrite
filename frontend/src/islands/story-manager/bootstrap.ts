export type StoryManagerBoot = {
  ajaxUrl: string;
  nonce: string;
  storyManagerNonce: string;
  storyNonce: string;
  storyId: number;
};

declare global {
  interface Window {
    HearthwriteStoryManager?: Partial<StoryManagerBoot>;
  }
}

export function getStoryManagerBoot(): StoryManagerBoot {
  const boot = window.HearthwriteStoryManager || {};
  return {
    ajaxUrl: String(boot.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || ""),
    storyManagerNonce: String(boot.storyManagerNonce || ""),
    storyNonce: String(boot.storyNonce || ""),
    storyId: Number(boot.storyId || 0),
  };
}
