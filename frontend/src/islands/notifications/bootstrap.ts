import type { WpSocialBootCommon } from "../communities/bootstrap";

export type WpNotificationsBootstrap = WpSocialBootCommon & {
  restNotifications: string;
  unreadCount?: number;
};

declare global {
  interface Window {
    HearthwriteNotifications?: Partial<WpNotificationsBootstrap>;
  }
}

export function getWpNotificationsBootstrap(): WpNotificationsBootstrap {
  const boot = window.HearthwriteNotifications || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const base = restUrl.replace(/\/?$/, "/");
  return {
    restNotifications: String(
      boot.restNotifications || `${base}hw/v1/social/notifications`,
    ),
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
    notificationsUrl: boot.notificationsUrl
      ? String(boot.notificationsUrl)
      : undefined,
    unreadCount: Number.isFinite(Number(boot.unreadCount))
      ? Math.max(0, Number(boot.unreadCount))
      : 0,
  };
}
