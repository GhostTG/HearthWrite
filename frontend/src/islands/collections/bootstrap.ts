export type WpCollectionsBootstrap = {
  restCollections: string;
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  restNonce?: string;
  assetBase?: string;
  exploreUrl?: string;
  libraryUrl?: string;
  popularUrl?: string;
  homeUrl?: string;
  loginUrl?: string;
  registerUrl?: string;
  loggedIn?: boolean;
};

declare global {
  interface Window {
    HearthwriteCollections?: Partial<WpCollectionsBootstrap>;
    HearthwriteCore?: { ajaxUrl?: string; nonce?: string };
  }
}

export function getWpCollectionsBootstrap(): WpCollectionsBootstrap {
  const boot = window.HearthwriteCollections || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const restCollections = String(
    boot.restCollections || `${restUrl.replace(/\/?$/, "/")}hw/v1/collections`,
  );
  const loggedRaw = boot.loggedIn as boolean | number | string | undefined;
  const loggedIn =
    loggedRaw === true ||
    loggedRaw === 1 ||
    loggedRaw === "1" ||
    loggedRaw === "true";
  return {
    restCollections,
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: boot.restNonce ? String(boot.restNonce) : undefined,
    assetBase: boot.assetBase ? String(boot.assetBase) : undefined,
    exploreUrl: boot.exploreUrl ? String(boot.exploreUrl) : undefined,
    libraryUrl: boot.libraryUrl ? String(boot.libraryUrl) : undefined,
    popularUrl: boot.popularUrl ? String(boot.popularUrl) : undefined,
    homeUrl: boot.homeUrl ? String(boot.homeUrl) : undefined,
    loginUrl: boot.loginUrl ? String(boot.loginUrl) : undefined,
    registerUrl: boot.registerUrl ? String(boot.registerUrl) : undefined,
    loggedIn,
  };
}
