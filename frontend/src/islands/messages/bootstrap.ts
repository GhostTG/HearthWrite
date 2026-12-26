import type { WpSocialBootCommon } from "../communities/bootstrap";

export type WpMessagesBootstrap = WpSocialBootCommon & {
  restMessages: string;
  conversationId: number;
  withUserId?: number;
};

declare global {
  interface Window { HearthwriteMessages?: Partial<WpMessagesBootstrap>; }
}

const opt = (v: unknown) => (v ? String(v) : undefined);

export function getWpMessagesBootstrap(): WpMessagesBootstrap {
  const b = window.HearthwriteMessages || {};
  const c = window.HearthwriteCore || {};
  const restUrl = String(b.restUrl || "/wp-json/");
  const p = new URLSearchParams(window.location.search);
  const withUser = Number(b.withUserId || p.get("u") || 0);
  return {
    restMessages: String(b.restMessages || `${restUrl.replace(/\/?$/, "/")}hw/v1/social/messages`),
    conversationId: Number(b.conversationId || p.get("c") || 0),
    withUserId: withUser > 0 ? withUser : 0,
    restUrl,
    ajaxUrl: String(b.ajaxUrl || c.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(b.nonce || c.nonce || ""),
    restNonce: opt(b.restNonce),
    assetBase: opt(b.assetBase),
    loggedIn: b.loggedIn ? Number(b.loggedIn) : 0,
    loginUrl: opt(b.loginUrl),
    homeUrl: opt(b.homeUrl),
    profileUrl: opt(b.profileUrl),
    communitiesUrl: opt(b.communitiesUrl),
    feedUrl: opt(b.feedUrl),
    messagesUrl: opt(b.messagesUrl),
    notificationsUrl: opt(b.notificationsUrl),
  };
}
