import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Text } from "../../primitives/Text";
import type { CommunityPermissions, SocialUserCard } from "../../types/social";
import { CAP_LABELS, DELEGATABLE_CAPS, TIMEOUT_PRESETS, canModerateMember } from "./manage-shared";
import type { CommunityManageState } from "./useCommunityManage";

type Props = {
  permissions: CommunityPermissions;
  members: SocialUserCard[];
  viewerId: number;
  actorRole: string;
  m: CommunityManageState;
};

export function ManageMembersSection({ permissions, members, viewerId, actorRole, m }: Props) {
  const { busy, inviteLogin, setInviteLogin, transferId, setTransferId, modCaps, setModCaps, invite, saveModCaps, setRole, moderateMember, transfer } = m;
  return (
    <Stack gap="md" className="hw-communities-app__manage-section">
      {permissions.invite ? (
        <Stack gap="sm">
          <Text variant="label" as="p">
            Invite by username
          </Text>
          <Cluster gap="sm">
            <input
              value={inviteLogin}
              onChange={(e) => setInviteLogin(e.target.value)}
              placeholder="Username"
            />
            <Button variant="primary" size="small" disabled={busy || !inviteLogin.trim()} onClick={() => void invite()}>
              Invite
            </Button>
          </Cluster>
        </Stack>
      ) : null}

      {permissions.manage_roles ? (
        <Stack gap="sm">
          <Text variant="label" as="p">
            Default moderator permissions
          </Text>
          <div className="hw-communities-app__cap-grid" role="group" aria-label="Default moderator permissions">
            {DELEGATABLE_CAPS.map((cap) => (
              <label key={cap} className="hw-communities-app__cap-row">
                <input
                  type="checkbox"
                  checked={!!modCaps[cap]}
                  onChange={(e) =>
                    setModCaps((prev) => ({ ...prev, [cap]: e.target.checked }))
                  }
                />
                <span className="hw-communities-app__cap-label">{CAP_LABELS[cap]}</span>
              </label>
            ))}
          </div>
          <Button variant="ghost" size="small" disabled={busy} onClick={() => void saveModCaps()}>
            Save moderator defaults
          </Button>
        </Stack>
      ) : null}

      <Stack gap="sm">
        <Text variant="label" as="p">
          Members
        </Text>
        {members.map((m) => (
          <div key={m.id} className="hw-communities-app__manage-member">
            <div>
              <strong>{m.name}</strong>
              <em>
                {m.role || "member"}
                {m.muted_until ? ` · timed out until ${m.muted_until}` : ""}
              </em>
            </div>
            <Cluster gap="sm">
              {permissions.manage_roles && canModerateMember(viewerId, actorRole, m) ? (
                m.role === "moderator" ? (
                  <Button variant="ghost" size="small" disabled={busy} onClick={() => void setRole(m, "member")}>
                    Demote
                  </Button>
                ) : (
                  <Button variant="ghost" size="small" disabled={busy} onClick={() => void setRole(m, "moderator")}>
                    Promote
                  </Button>
                )
              ) : null}
              {permissions.moderate_posts && canModerateMember(viewerId, actorRole, m) ? (
                m.muted_until ? (
                  <Button
                    variant="ghost"
                    size="small"
                    disabled={busy}
                    onClick={() => void moderateMember(m, "untimeout")}
                  >
                    Clear timeout
                  </Button>
                ) : (
                  TIMEOUT_PRESETS.map((preset) => (
                    <Button
                      key={preset.minutes}
                      variant="ghost"
                      size="small"
                      disabled={busy}
                      onClick={() => void moderateMember(m, "timeout", preset.minutes)}
                    >
                      Timeout {preset.label}
                    </Button>
                  ))
                )
              ) : null}
              {permissions.kick_ban && canModerateMember(viewerId, actorRole, m) ? (
                <>
                  <Button variant="ghost" size="small" disabled={busy} onClick={() => void moderateMember(m, "kick")}>
                    Kick
                  </Button>
                  <Button variant="ghost" size="small" disabled={busy} onClick={() => void moderateMember(m, "ban")}>
                    Ban
                  </Button>
                </>
              ) : null}
            </Cluster>
          </div>
        ))}
      </Stack>

      {permissions.transfer_ownership ? (
        <Stack gap="sm">
          <Text variant="label" as="p">
            Transfer ownership (user id)
          </Text>
          <Cluster gap="sm">
            <input
              value={transferId}
              onChange={(e) => setTransferId(e.target.value)}
              placeholder="Member user id"
            />
            <Button variant="ghost" size="small" disabled={busy || !transferId} onClick={() => void transfer()}>
              Transfer
            </Button>
          </Cluster>
        </Stack>
      ) : null}
    </Stack>
  );
}
