export type WpExploreBootstrap = {
  restStories: string;
  restFilters: string;
  restSuggest?: string;
  restRecipes?: string;
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  restNonce?: string;
  assetBase?: string;
  loggedIn?: number;
  isPremium?: number;
  premiumUrl?: string;
  defaultSort?: string;
  homeUrl?: string;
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
    restSuggest: String(boot.restSuggest || `${base}hw/v1/explore/suggest`),
    restRecipes: String(boot.restRecipes || `${base}hw/v1/explore/recipes`),
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: boot.restNonce ? String(boot.restNonce) : undefined,
    assetBase: boot.assetBase ? String(boot.assetBase) : undefined,
    loggedIn: boot.loggedIn ? Number(boot.loggedIn) : 0,
    isPremium: boot.isPremium ? Number(boot.isPremium) : 0,
    premiumUrl: boot.premiumUrl ? String(boot.premiumUrl) : "/premium/",
    defaultSort: boot.defaultSort ? String(boot.defaultSort) : "momentum",
    homeUrl: boot.homeUrl ? String(boot.homeUrl) : undefined,
  };
}
