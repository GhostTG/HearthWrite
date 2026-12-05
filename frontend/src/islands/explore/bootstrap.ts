export type WpExploreBootstrap = {
  restStories: string;
  restFilters: string;
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  restNonce?: string;
  assetBase?: string;
  loggedIn?: number;
  defaultSort?: string;
  homeUrl?: string;
  /** Room only: the reader's content settings (ratings hidden for them + where to change it). */
  content?: { blocked: string[]; settingsUrl: string };
};

declare global {
  interface Window {
    HearthwriteExplore?: Partial<WpExploreBootstrap> & {
      storiesEndpoint?: string;
      filtersEndpoint?: string;
    };
    HearthwriteCore?: { ajaxUrl?: string; nonce?: string };
  }
}

export function getWpExploreBootstrap(): WpExploreBootstrap {
  const boot = window.HearthwriteExplore || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const base = restUrl.replace(/\/?$/, "/");
  return {
    restStories: String(
      boot.restStories || boot.storiesEndpoint || `${base}hw/v1/explore/stories`,
    ),
    restFilters: String(
      boot.restFilters || boot.filtersEndpoint || `${base}hw/v1/explore/filters`,
    ),
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: boot.restNonce ? String(boot.restNonce) : undefined,
    assetBase: boot.assetBase ? String(boot.assetBase) : undefined,
    loggedIn: boot.loggedIn ? Number(boot.loggedIn) : 0,
    defaultSort: boot.defaultSort ? String(boot.defaultSort) : "momentum",
    homeUrl: boot.homeUrl ? String(boot.homeUrl) : undefined,
    content: boot.content
      ? {
          blocked: Array.isArray(boot.content.blocked) ? boot.content.blocked.map(String) : [],
          settingsUrl: String(boot.content.settingsUrl || ""),
        }
      : undefined,
  };
}
