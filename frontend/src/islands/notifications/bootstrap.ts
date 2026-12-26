import type { WpSocialBootCommon } from "../communities/bootstrap";

export type WpNotificationsBootstrap = WpSocialBootCommon & {
  restNotifications: string;
  unreadCount?: number;
  prefs?: Record<string, boolean>;
};

declare global {
  interface Window {
    HearthwriteNotifications?: Partial<WpNotificationsBootstrap>;
  }
}

const opt = (v: unknown) => (v ? String(v) : undefined);

export function getWpNotificationsBootstrap(): WpNotificationsBootstrap {
  const b = window.HearthwriteNotifications || {};
  const c = window.HearthwriteCore || {};
  const restUrl = String(b.restUrl || "/wp-json/");
  return {
    restNotifications: String(b.restNotifications || `${restUrl.replace(/\/?$/, "/")}hw/v1/social/notifications`),
    restUrl,
    ajaxUrl: String(b.ajaxUrl || c.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(b.nonce || c.nonce || ""),
    restNonce: opt(b.restNonce),
    assetBase: opt(b.assetBase),
    loggedIn: b.loggedIn ? Number(b.loggedIn) : 0,
    loginUrl: opt(b.loginUrl),
    homeUrl: opt(b.homeUrl),
    notificationsUrl: opt(b.notificationsUrl),
    unreadCount: Number.isFinite(Number(b.unreadCount)) ? Math.max(0, Number(b.unreadCount)) : 0,
    prefs: b.prefs && typeof b.prefs === "object" ? b.prefs : {},
  };
}
