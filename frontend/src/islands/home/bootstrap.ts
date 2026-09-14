export type WpHomeBootstrap = {
  restHome: string;
  restSpine?: string;
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  assetBase?: string;
  heroGrain?: string;
  homeUrl?: string;
  exploreUrl?: string;
  studioUrl?: string;
  arenaUrl?: string;
  communitiesUrl?: string;
  restNonce?: string;
};
declare global {
  interface Window {
    HearthwriteHome?: Partial<WpHomeBootstrap>;
    HearthwriteCore?: { ajaxUrl?: string; nonce?: string };
  }
}
export function getWpBootstrap(): WpHomeBootstrap {
  const home = window.HearthwriteHome || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(home.restUrl || "/wp-json/");
  const restHome = String(home.restHome || `${restUrl.replace(/\/?$/, "/")}hw/v1/home`);
  const restSpine = String(home.restSpine || `${restHome.replace(/\/?$/, "")}/spine`);
  return {
    restHome,
    restSpine,
    restUrl,
    ajaxUrl: String(home.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(home.nonce || core.nonce || ""),
    assetBase: home.assetBase ? String(home.assetBase) : undefined,
    heroGrain: home.heroGrain ? String(home.heroGrain) : undefined,
    homeUrl: home.homeUrl ? String(home.homeUrl) : undefined,
    exploreUrl: home.exploreUrl ? String(home.exploreUrl) : undefined,
    studioUrl: home.studioUrl ? String(home.studioUrl) : undefined,
    arenaUrl: home.arenaUrl ? String(home.arenaUrl) : undefined,
    communitiesUrl: home.communitiesUrl ? String(home.communitiesUrl) : undefined,
    restNonce: home.restNonce ? String(home.restNonce) : undefined,
  };
}
