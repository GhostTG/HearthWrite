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
  const opt = (value: unknown) => (value ? String(value) : undefined);
  return {
    restCommunities: String(boot.restCommunities || `${base}hw/v1/social/communities`),
    communitySlug: String(boot.communitySlug || ""),
    postId: boot.postId ? Number(boot.postId) : 0,
    restPosts: String(boot.restPosts || `${base}hw/v1/social/posts`),
    restUrl,
    ajaxUrl: String(boot.ajaxUrl || core.ajaxUrl || "/wp-admin/admin-ajax.php"),
    nonce: String(boot.nonce || core.nonce || ""),
    restNonce: opt(boot.restNonce),
    loggedIn: boot.loggedIn ? Number(boot.loggedIn) : 0,
    userId: boot.userId ? Number(boot.userId) : 0,
    loginUrl: opt(boot.loginUrl),
    profileUrl: opt(boot.profileUrl),
    communitiesUrl: opt(boot.communitiesUrl),
    feedUrl: opt(boot.feedUrl),
    messagesUrl: opt(boot.messagesUrl),
  };
}
