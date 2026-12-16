import type {
  CommunityCap,
  CommunityPermissions,
  CommunityRoomPayload,
  SocialAjaxBoot,
  SocialUserCard,
} from "../../types/social";

export type ManageSection = "settings" | "members" | "prompts" | "events";

export const CAP_LABELS: Record<CommunityCap, string> = {
  edit_settings: "Edit settings",
  manage_roles: "Manage roles",
  transfer_ownership: "Transfer ownership",
  invite: "Invite members",
  moderate_posts: "Moderate posts",
  kick_ban: "Kick / ban",
  manage_prompts: "Manage prompts",
  manage_events: "Manage events",
};

export const DELEGATABLE_CAPS: CommunityCap[] = [
  "edit_settings",
  "invite",
  "moderate_posts",
  "kick_ban",
  "manage_prompts",
  "manage_events",
];

export const TIMEOUT_PRESETS: { minutes: number; label: string }[] = [
  { minutes: 10, label: "10m" },
  { minutes: 60, label: "1h" },
  { minutes: 1440, label: "24h" },
  { minutes: 10080, label: "7d" },
];

export type ManageToast = (message: string, tone?: "ok" | "err") => void;

export type CommunityManagePanelProps = {
  room: CommunityRoomPayload;
  boot: SocialAjaxBoot;
  onClose: () => void;
  onRoomPatch: (patch: Partial<CommunityRoomPayload>) => void;
  onReload: () => Promise<void>;
  showToast: ManageToast;
  initialSection?: ManageSection;
};

export function emptyPerms(partial?: Partial<CommunityPermissions>): CommunityPermissions {
  const base: CommunityPermissions = {
    edit_settings: false,
    manage_roles: false,
    transfer_ownership: false,
    invite: false,
    moderate_posts: false,
    kick_ban: false,
    manage_prompts: false,
    manage_events: false,
  };
  return { ...base, ...(partial || {}) };
}

function roleRank(role?: string | null): number {
  switch ((role || "").toLowerCase()) {
    case "owner":
      return 3;
    case "moderator":
      return 2;
    case "member":
      return 1;
    default:
      return 0;
  }
}

/** Actor may manage target only when target is strictly lower rank (never self). */
export function canModerateMember(
  viewerId: number,
  actorRole: string,
  target: SocialUserCard,
): boolean {
  if (!viewerId || !target.id || target.id === viewerId) return false;
  return roleRank(actorRole) > roleRank(target.role);
}
