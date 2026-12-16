import type { WpSocialBootCommon } from "../communities/bootstrap";

export type WpFeedBootstrap = WpSocialBootCommon & {
  restFeed: string;
  restCommunities?: string;
  restPosts?: string;
  postId?: number;
  displayName?: string;
};

declare global {
  interface Window {
    HearthwriteFeed?: Partial<WpFeedBootstrap>;
  }
}

export function getWpFeedBootstrap(): WpFeedBootstrap {
  const boot = window.HearthwriteFeed || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const base = restUrl.replace(/\/?$/, "/");
  return {
    restFeed: String(boot.restFeed || `${base}hw/v1/social/feed`),
    restCommunities: String(boot.restCommunities || `${base}hw/v1/social/communities`),
    restPosts: String(boot.restPosts || `${base}hw/v1/social/posts`),
    postId: boot.postId ? Number(boot.postId) : 0,
    displayName: boot.displayName ? String(boot.displayName) : "",
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: boot.restNonce ? String(boot.restNonce) : undefined,
    assetBase: boot.assetBase ? String(boot.assetBase) : undefined,
    loggedIn: boot.loggedIn ? Number(boot.loggedIn) : 0,
    userId: boot.userId ? Number(boot.userId) : 0,
    loginUrl: boot.loginUrl ? String(boot.loginUrl) : undefined,
    homeUrl: boot.homeUrl ? String(boot.homeUrl) : undefined,
    profileUrl: boot.profileUrl ? String(boot.profileUrl) : undefined,
    communitiesUrl: boot.communitiesUrl ? String(boot.communitiesUrl) : undefined,
    feedUrl: boot.feedUrl ? String(boot.feedUrl) : undefined,
    messagesUrl: boot.messagesUrl ? String(boot.messagesUrl) : undefined,
    notificationsUrl: boot.notificationsUrl ? String(boot.notificationsUrl) : undefined,
  };
}