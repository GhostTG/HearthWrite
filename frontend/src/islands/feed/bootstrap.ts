import type { WpSocialBootCommon } from "../communities/bootstrap";

export type WpFeedBootstrap = WpSocialBootCommon & {
  restFeed: string;
  restCommunities?: string;
  restPosts?: string;
  postId?: number;
  displayName?: string;
};

declare global {
  interface Window { HearthwriteFeed?: Partial<WpFeedBootstrap>; }
}

const opt = (v: unknown) => (v ? String(v) : undefined);

export function getWpFeedBootstrap(): WpFeedBootstrap {
  const b = window.HearthwriteFeed || {};
  const c = window.HearthwriteCore || {};
  const restUrl = String(b.restUrl || "/wp-json/");
  const base = `${restUrl.replace(/\/?$/, "/")}hw/v1/social/`;
  return {
    restFeed: String(b.restFeed || `${base}feed`),
    restCommunities: String(b.restCommunities || `${base}communities`),
    restPosts: String(b.restPosts || `${base}posts`),
    postId: b.postId ? Number(b.postId) : 0,
    displayName: b.displayName ? String(b.displayName) : "",
    restUrl,
    ajaxUrl: String(b.ajaxUrl || c.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(b.nonce || c.nonce || ""),
    restNonce: opt(b.restNonce),
    assetBase: opt(b.assetBase),
    loggedIn: b.loggedIn ? Number(b.loggedIn) : 0,
    userId: b.userId ? Number(b.userId) : 0,
    loginUrl: opt(b.loginUrl),
    homeUrl: opt(b.homeUrl),
    profileUrl: opt(b.profileUrl),
    communitiesUrl: opt(b.communitiesUrl),
    feedUrl: opt(b.feedUrl),
    messagesUrl: opt(b.messagesUrl),
    notificationsUrl: opt(b.notificationsUrl),
  };
}
