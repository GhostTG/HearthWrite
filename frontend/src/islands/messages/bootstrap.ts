import type { WpSocialBootCommon } from "../communities/bootstrap";

export type WpMessagesBootstrap = WpSocialBootCommon & {
  restMessages: string;
  conversationId: number;
  /** Profile Message deep-link (?u=) when no conversation yet. */
  withUserId?: number;
};

declare global {
  interface Window {
    HearthwriteMessages?: Partial<WpMessagesBootstrap>;
  }
}

export function getWpMessagesBootstrap(): WpMessagesBootstrap {
  const boot = window.HearthwriteMessages || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const base = restUrl.replace(/\/?$/, "/");
  const params = new URLSearchParams(window.location.search);
  const fromUrl = Number(params.get("c") || 0);
  const withUser = Number(boot.withUserId || params.get("u") || 0);
  return {
    restMessages: String(boot.restMessages || `${base}hw/v1/social/messages`),
    conversationId: Number(boot.conversationId || fromUrl || 0),
    withUserId: withUser > 0 ? withUser : 0,
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: boot.restNonce ? String(boot.restNonce) : undefined,
    assetBase: boot.assetBase ? String(boot.assetBase) : undefined,
    loggedIn: boot.loggedIn ? Number(boot.loggedIn) : 0,
    loginUrl: boot.loginUrl ? String(boot.loginUrl) : undefined,
    homeUrl: boot.homeUrl ? String(boot.homeUrl) : undefined,
    profileUrl: boot.profileUrl ? String(boot.profileUrl) : undefined,
    communitiesUrl: boot.communitiesUrl ? String(boot.communitiesUrl) : undefined,
    feedUrl: boot.feedUrl ? String(boot.feedUrl) : undefined,
    messagesUrl: boot.messagesUrl ? String(boot.messagesUrl) : undefined,
    notificationsUrl: boot.notificationsUrl ? String(boot.notificationsUrl) : undefined,
  };
}
