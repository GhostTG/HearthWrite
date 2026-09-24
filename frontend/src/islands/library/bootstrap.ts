export type WpLibraryBootstrap = {
  restLibrary: string;
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  restNonce?: string;
  assetBase?: string;
  exploreUrl?: string;
  homeUrl?: string;
};

declare global {
  interface Window {
    HearthwriteLibrary?: Partial<WpLibraryBootstrap>;
    HearthwriteCore?: { ajaxUrl?: string; nonce?: string };
  }
}

export function getWpLibraryBootstrap(): WpLibraryBootstrap {
  const boot = window.HearthwriteLibrary || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const restLibrary = String(
    boot.restLibrary || `${restUrl.replace(/\/?$/, "/")}hw/v1/library`,
  );
  return {
    restLibrary,
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: boot.restNonce ? String(boot.restNonce) : undefined,
    assetBase: boot.assetBase ? String(boot.assetBase) : undefined,
    exploreUrl: boot.exploreUrl ? String(boot.exploreUrl) : undefined,
    homeUrl: boot.homeUrl ? String(boot.homeUrl) : undefined,
  };
}
