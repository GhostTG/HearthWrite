import { useMemo, useState } from "react";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type { CommunityPermissions } from "../../types/social";
import { ManageEventsSection } from "./ManageEventsSection";
import { ManageMembersSection } from "./ManageMembersSection";
import { ManagePromptsSection } from "./ManagePromptsSection";
import { ManageSettingsSection } from "./ManageSettingsSection";
import {
  emptyPerms,
  type CommunityManagePanelProps,
  type ManageSection,
} from "./manage-shared";
import { useCommunityManage } from "./useCommunityManage";

export function CommunityManagePanel({
  room,
  boot,
  onClose,
  onRoomPatch,
  onReload,
  showToast,
  initialSection,
}: CommunityManagePanelProps) {
  const permissions = emptyPerms(room.permissions);
  const [section, setSection] = useState<ManageSection>(() => {
    if (initialSection) return initialSection;
    if (permissions.edit_settings) return "settings";
    if (permissions.manage_roles || permissions.invite || permissions.kick_ban || permissions.moderate_posts) {
      return "members";
    }
    if (permissions.manage_prompts) return "prompts";
    return "events";
  });

  const m = useCommunityManage({ room, boot, onRoomPatch, onReload, showToast });

  const sections = useMemo(() => {
    const list: { id: ManageSection; label: string; show: boolean }[] = [
      { id: "settings", label: "Settings", show: permissions.edit_settings },
      {
        id: "members",
        label: "Members",
        show:
          permissions.manage_roles ||
          permissions.invite ||
          permissions.kick_ban ||
          permissions.moderate_posts ||
          permissions.transfer_ownership,
      },
      { id: "prompts", label: "Prompts", show: permissions.manage_prompts },
      { id: "events", label: "Events", show: permissions.manage_events },
    ];
    return list.filter((s) => s.show);
  }, [permissions]);

  const members = room.members || [];
  const prompts = room.prompts || [];
  const events = room.events || [];
  const viewerId = Number(boot.userId || 0);
  const actorRole = room.community.role || "member";

  return (
    <div
      className="hw-communities-app__modal"
      role="dialog"
      aria-modal="true"
      aria-labelledby="hw-community-manage-title"
      onClick={onClose}
    >
      <div
        className="hw-communities-app__modal-panel-wrap"
        onClick={(e) => e.stopPropagation()}
      >
      <Surface
        tone="solid"
        className="hw-communities-app__modal-panel hw-communities-app__manage-panel"
      >
        <Text variant="title" as="h2" id="hw-community-manage-title">
          Manage {room.community.name}
        </Text>

        <Cluster gap="sm" className="hw-communities-app__hub-tabs">
          {sections.map((s) => (
            <button
              key={s.id}
              type="button"
              className={`hw-communities-app__chip${section === s.id ? " is-active" : ""}`}
              onClick={() => setSection(s.id)}
            >
              {s.label}
            </button>
          ))}
        </Cluster>


        {section === "settings" && permissions.edit_settings ? (
          <ManageSettingsSection room={room} m={m} />
        ) : null}

        {section === "members" ? (
          <ManageMembersSection
            permissions={permissions}
            members={members}
            viewerId={viewerId}
            actorRole={actorRole}
            m={m}
          />
        ) : null}

        {section === "prompts" && permissions.manage_prompts ? (
          <ManagePromptsSection prompts={prompts} m={m} />
        ) : null}

        {section === "events" && permissions.manage_events ? (
          <ManageEventsSection events={events} m={m} />
        ) : null}

        <Cluster gap="sm">
          <Button variant="ghost" onClick={onClose}>
            Close
          </Button>
        </Cluster>
      </Surface>
      </div>
    </div>
  );
}

export function communityHasStaffAccess(permissions?: Partial<CommunityPermissions> | null): boolean {
  if (!permissions) return false;
  return Object.values(permissions).some(Boolean);
}
