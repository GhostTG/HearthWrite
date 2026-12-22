/** Social islands DTOs — match `hw/v1/social/*` REST JSON. */

export type SocialUserCard = {
  id: number;
  name: string;
  handle?: string;
  url: string;
  avatar: string;
  role?: string;
  caps?: Partial<Record<CommunityCap, boolean>> | null;
  muted_until?: string | null;
  /** CSS effect key for display-name flair (never a trust signal). */
  username_effect?: string;
  /** Equipped badge asset key for a CSS glyph next to the name. */
  cosmetic_badge_key?: string;
  /** Image URL for pack / shop badge art. */
  cosmetic_badge_url?: string;
  /** Equipped profile cosmetic pack id. */
  cosmetic_pack?: string;
  /** Transparent frame overlay for the avatar. */
  frame_url?: string;
  /** Viewer follows this member. Set on room member cards. */
  following?: boolean;
};

export type CommunityCap =
  | "edit_settings"
  | "manage_roles"
  | "transfer_ownership"
  | "invite"
  | "moderate_posts"
  | "kick_ban"
  | "manage_prompts"
  | "manage_events";

export type CommunityPermissions = Record<CommunityCap, boolean>;

export type CommunityDTO = {
  id: number;
  slug: string;
  name: string;
  description: string;
  category_key: string;
  cover: string;
  banner?: string;
  icon: string;
  member_count: number;
  featured: boolean;
  joined: boolean;
  role: string;
  muted_until?: string | null;
  url: string;
  rules?: string[];
  /** ISO / MySQL datetime of last visible post, else community updated_at. */
  last_active_at?: string;
  /** Public visible posts in the last 7 days, for this loaded community. */
  posts_week?: number;
  /** Prompts with status open. */
  open_prompts?: number;
};

export type CommunityPromptDTO = {
  id: number;
  community_id: number;
  author_id: number;
  author?: SocialUserCard | null;
  title: string;
  body: string;
  status: "open" | "closed" | "archived" | string;
  opens_at?: string | null;
  closes_at?: string | null;
  response_count: number;
  created_at: string;
  updated_at?: string;
};

export type CommunityEventDTO = {
  id: number;
  community_id: number;
  author_id: number;
  author?: SocialUserCard | null;
  title: string;
  description: string;
  location_url: string;
  starts_at: string;
  ends_at?: string | null;
  status: "scheduled" | "cancelled" | "ended" | string;
  created_at: string;
  updated_at?: string;
};

export type CommunityCategory = {
  key: string;
  label: string;
};

export type PopularTopic = {
  id: number;
  name: string;
  slug: string;
  count: number;
  /** Community room when a community stores this genre term id. */
  url?: string;
};

export type CommunitiesBrowseStats = {
  /** Active communities. The directory itself is capped at 100. */
  communities: number;
  /** Distinct people with an active membership in an active community. */
  members: number;
  /** Open prompts in active communities. */
  open_prompts: number;
};

export type CommunityInvite = {
  id: number;
  community: {
    id: number;
    name: string;
    slug: string;
  };
  inviter: SocialUserCard;
  created_at: string;
};

export type CommunitiesHero = {
  title: string;
  subtitle: string;
  blurb: string;
};

export type CommunitiesFlags = {
  logged_in: boolean;
  can_create: boolean;
};

export type CommunitiesDiscoveryPayload = {
  hero: CommunitiesHero;
  categories: CommunityCategory[];
  featured: CommunityDTO[];
  communities: CommunityDTO[];
  my_communities: CommunityDTO[];
  pending_invites: CommunityInvite[];
  popular_topics: PopularTopic[];
  recommended: CommunityDTO[];
  stats?: CommunitiesBrowseStats;
  messages_unread?: number;
  flags: CommunitiesFlags;
};

export type FeedReasonCode =
  | "follow_user"
  | "community"
  | "topic"
  | "story_follow"
  | "recommend"
  | string;

export type PostCommunityRef = {
  id: number;
  name: string;
  slug: string;
  url: string;
};

export type PostStoryRef = {
  id: number;
  title: string;
  url: string;
  cover?: string;
  genre?: string;
};

export type PostCommentDTO = {
  id: number;
  post_id: number;
  parent_id: number;
  author: SocialUserCard;
  body: string;
  up_count: number;
  down_count: number;
  score: number;
  my_vote: -1 | 0 | 1;
  can_moderate?: boolean;
  created_at: string;
};

export type PostDTO = {
  id: number;
  author: SocialUserCard;
  body: string;
  post_type: string;
  audience: string;
  community: PostCommunityRef | null;
  story?: PostStoryRef | null;
  comment_count?: number;
  tags?: string[];
  up_count?: number;
  down_count?: number;
  score?: number;
  my_vote?: -1 | 0 | 1;
  can_moderate?: boolean;
  comments?: PostCommentDTO[];
  /** @deprecated retained for backward compatibility with the old appreciate flow. */
  appreciate_count?: number;
  /** @deprecated retained for backward compatibility with the old appreciate flow. */
  appreciated?: boolean;
  created_at: string;
  reason: string;
  reason_code: FeedReasonCode;
  url?: string;
};

export type CommunityRoomAbout = {
  description: string;
  created_at: string;
  member_count: number;
  rules?: string[];
};

export type CommunityRoomPayload = {
  community: CommunityDTO;
  tabs: string[];
  discussion: PostDTO[];
  members: SocialUserCard[];
  rules: string[];
  about: CommunityRoomAbout;
  permissions?: Partial<CommunityPermissions>;
  moderator_caps?: Partial<CommunityPermissions>;
  prompts?: CommunityPromptDTO[];
  events?: CommunityEventDTO[];
  /** Table counts. Discussion is visible posts. Events are status scheduled. */
  counts?: {
    discussion: number;
    events_scheduled: number;
  };
};

export type FeedTab = "for_you" | "following" | "communities";

export type FeedPayload = {
  items: PostDTO[];
  tab: FeedTab | string;
  page: number;
  per_page?: number;
};

export type MessageThread = {
  id: number;
  other: SocialUserCard;
  preview: string;
  last_message_at: string;
  unread: number;
};

export type DirectMessage = {
  id: number;
  sender_id: number;
  body: string;
  deleted?: boolean;
  edited?: boolean;
  edited_at?: string;
  status?: "delivered" | "read" | "";
  mine: boolean;
  created_at?: string;
  created_at_iso?: string;
  created_at_relative?: string;
};

export type MessagesPayload = {
  threads: MessageThread[];
  messages: DirectMessage[];
  conversation_id: number;
  unread: number;
};

export type NotificationCategoryKey =
  | "activity"
  | "reading"
  | "conversations"
  | "system";

export type NotificationItem = {
  id: number;
  type: string;
  story_id: number;
  chapter_id: number;
  payload: Record<string, unknown>;
  read_at: string | null;
  created_at: string;
};

export type NotificationsPayload = {
  categories: Record<NotificationCategoryKey, NotificationItem[]>;
  items: NotificationItem[];
};

export type SocialAjaxBoot = {
  ajaxUrl: string;
  nonce: string;
  userId?: number;
};

export type SocialAjaxResult<T = unknown> = {
  ok: boolean;
  data: T | null;
  message?: string;
};
