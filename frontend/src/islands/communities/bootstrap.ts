export type WpSocialBootCommon = {
  restUrl: string;
  ajaxUrl: string;
  nonce: string;
  restNonce?: string;
  assetBase?: string;
  loggedIn?: number;
  userId?: number;
  loginUrl?: string;
  homeUrl?: string;
  profileUrl?: string;
  communitiesUrl?: string;
  feedUrl?: string;
  messagesUrl?: string;
  notificationsUrl?: string;
};

export type WpCommunitiesBootstrap = WpSocialBootCommon & {
  restCommunities: string;
  restPosts?: string;
  communitySlug: string;
  postId?: number;
};

declare global {
  interface Window {
    HearthwriteCommunities?: Partial<WpCommunitiesBootstrap>;
    HearthwriteCore?: { ajaxUrl?: string; nonce?: string };
  }
}

export function getWpCommunitiesBootstrap(): WpCommunitiesBootstrap {
  const boot = window.HearthwriteCommunities || {};
  const core = window.HearthwriteCore || {};
  const restUrl = String(boot.restUrl || "/wp-json/");
  const base = restUrl.replace(/\/?$/, "/");
  return {
    restCommunities: String(
      boot.restCommunities || `${base}hw/v1/social/communities`,
    ),
    communitySlug: String(boot.communitySlug || ""),
    postId: boot.postId ? Number(boot.postId) : 0,
    restPosts: String(boot.restPosts || `${base}hw/v1/social/posts`),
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
