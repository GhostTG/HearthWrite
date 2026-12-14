import type { CommunityPermissions } from "../../types/social";

export function communityHasStaffAccess(permissions?: Partial<CommunityPermissions> | null): boolean {
  if (!permissions) return false;
  return Object.values(permissions).some(Boolean);
}
