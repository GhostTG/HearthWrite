import { useMemo, useState } from "react";
import { postAjax } from "../../lib/socialAjax";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Surface } from "../../primitives/Surface";
import { Text } from "../../primitives/Text";
import type {
  CommunityCap,
  CommunityDTO,
  CommunityEventDTO,
  CommunityPermissions,
  CommunityPromptDTO,
  CommunityRoomPayload,
  SocialAjaxBoot,
  SocialUserCard,
} from "../../types/social";

type ManageSection = "settings" | "members" | "prompts" | "events";

const CAP_LABELS: Record<CommunityCap, string> = {
  edit_settings: "Edit settings",
  manage_roles: "Manage roles",
  transfer_ownership: "Transfer ownership",
  invite: "Invite members",
  moderate_posts: "Moderate posts",
  kick_ban: "Kick / ban",
  manage_prompts: "Manage prompts",
  manage_events: "Manage events",
};

const DELEGATABLE_CAPS: CommunityCap[] = [
  "edit_settings",
  "invite",
  "moderate_posts",
  "kick_ban",
  "manage_prompts",
  "manage_events",
];

const TIMEOUT_PRESETS: { minutes: number; label: string }[] = [
  { minutes: 10, label: "10m" },
  { minutes: 60, label: "1h" },
  { minutes: 1440, label: "24h" },
  { minutes: 10080, label: "7d" },
];

type CommunityManagePanelProps = {
  room: CommunityRoomPayload;
  boot: SocialAjaxBoot;
  onClose: () => void;
  onRoomPatch: (patch: Partial<CommunityRoomPayload>) => void;
  onReload: () => Promise<void>;
  showToast: (message: string, tone?: "ok" | "err") => void;
};

function emptyPerms(partial?: Partial<CommunityPermissions>): CommunityPermissions {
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
function canModerateMember(
  viewerId: number,
  actorRole: string,
  target: SocialUserCard,
): boolean {
  if (!viewerId || !target.id || target.id === viewerId) return false;
  return roleRank(actorRole) > roleRank(target.role);
}

export function CommunityManagePanel({
  room,
  boot,
  onClose,
  onRoomPatch,
  onReload,
  showToast,
}: CommunityManagePanelProps) {
  const permissions = emptyPerms(room.permissions);
  const [section, setSection] = useState<ManageSection>(() => {
    if (permissions.edit_settings) return "settings";
    if (permissions.manage_roles || permissions.invite || permissions.kick_ban || permissions.moderate_posts) {
      return "members";
    }
    if (permissions.manage_prompts) return "prompts";
    return "events";
  });
  const [busy, setBusy] = useState(false);

  const [name, setName] = useState(room.community.name);
  const [description, setDescription] = useState(room.community.description);
  const [rulesText, setRulesText] = useState((room.rules || []).join("\n"));
  const [coverFile, setCoverFile] = useState<File | null>(null);
  const [iconFile, setIconFile] = useState<File | null>(null);
  const [modCaps, setModCaps] = useState(() => emptyPerms(room.moderator_caps));
  const [inviteLogin, setInviteLogin] = useState("");
  const [transferId, setTransferId] = useState("");

  const [promptTitle, setPromptTitle] = useState("");
  const [promptBody, setPromptBody] = useState("");
  const [eventTitle, setEventTitle] = useState("");
  const [eventDesc, setEventDesc] = useState("");
  const [eventStarts, setEventStarts] = useState("");
  const [eventEnds, setEventEnds] = useState("");
  const [eventUrl, setEventUrl] = useState("");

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

  const saveSettings = async () => {
    setBusy(true);
    const result = await postAjax<{ community?: CommunityDTO }>(
      "hw_social_community_update",
      {
        community_id: room.community.id,
        name: name.trim(),
        description: description.trim(),
        rules: rulesText,
        cover: coverFile || undefined,
        icon: iconFile || undefined,
      },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not save settings.", "err");
      return;
    }
    showToast("Settings saved.");
    setCoverFile(null);
    setIconFile(null);
    await onReload();
  };

  const saveModCaps = async () => {
    setBusy(true);
    const result = await postAjax<{ moderator_caps?: CommunityPermissions }>(
      "hw_social_community_set_caps",
      {
        community_id: room.community.id,
        moderator_caps: JSON.stringify(modCaps),
      },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not save permissions.", "err");
      return;
    }
    showToast("Moderator permissions updated.");
    onRoomPatch({ moderator_caps: result.data?.moderator_caps || modCaps });
  };

  const setRole = async (user: SocialUserCard, role: "member" | "moderator") => {
    setBusy(true);
    const result = await postAjax("hw_social_community_set_role", {
      community_id: room.community.id,
      user_id: user.id,
      role,
    }, boot);
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not update role.", "err");
      return;
    }
    showToast(role === "moderator" ? "Promoted to moderator." : "Demoted to member.");
    await onReload();
  };

  const moderateMember = async (
    user: SocialUserCard,
    mode: "kick" | "ban" | "timeout" | "untimeout",
    durationMinutes = 0,
  ) => {
    setBusy(true);
    const result = await postAjax<{ ok?: boolean; room?: CommunityRoomPayload }>(
      "hw_social_community_moderate_member",
      {
        community_id: room.community.id,
        user_id: user.id,
        mode,
        duration_minutes: durationMinutes || undefined,
      },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not update member.", "err");
      return;
    }
    if (mode === "ban") showToast("Member banned.");
    else if (mode === "kick") showToast("Member removed.");
    else if (mode === "timeout") showToast("Member timed out.");
    else showToast("Timeout cleared.");
    if (result.data?.room) {
      onRoomPatch(result.data.room);
    } else {
      await onReload();
    }
  };

  const invite = async () => {
    if (!inviteLogin.trim()) return;
    setBusy(true);
    const result = await postAjax("hw_social_community_invite", {
      community_id: room.community.id,
      invitee_login: inviteLogin.trim(),
    }, boot);
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not send invite.", "err");
      return;
    }
    setInviteLogin("");
    showToast("Invite sent.");
  };

  const transfer = async () => {
    const newOwnerId = Number(transferId);
    if (!newOwnerId) return;
    setBusy(true);
    const result = await postAjax<{ room?: CommunityRoomPayload }>(
      "hw_social_community_transfer",
      { community_id: room.community.id, new_owner_id: newOwnerId },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not transfer ownership.", "err");
      return;
    }
    showToast("Ownership transferred.");
    await onReload();
  };

  const savePrompt = async () => {
    if (promptTitle.trim().length < 3 || !promptBody.trim()) {
      showToast("Prompt needs a title and body.", "err");
      return;
    }
    setBusy(true);
    const result = await postAjax<{ prompts?: CommunityPromptDTO[] }>(
      "hw_social_community_prompt_save",
      {
        community_id: room.community.id,
        title: promptTitle.trim(),
        body: promptBody.trim(),
        status: "open",
      },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not create prompt.", "err");
      return;
    }
    setPromptTitle("");
    setPromptBody("");
    showToast("Prompt created.");
    onRoomPatch({ prompts: result.data?.prompts || [] });
  };

  const setPromptStatus = async (prompt: CommunityPromptDTO, status: string) => {
    setBusy(true);
    const result = await postAjax<{ prompts?: CommunityPromptDTO[] }>(
      "hw_social_community_prompt_set_status",
      { community_id: room.community.id, prompt_id: prompt.id, status },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not update prompt.", "err");
      return;
    }
    onRoomPatch({ prompts: result.data?.prompts || [] });
  };

  const saveEvent = async () => {
    if (eventTitle.trim().length < 3 || !eventStarts.trim()) {
      showToast("Event needs a title and start time.", "err");
      return;
    }
    setBusy(true);
    const result = await postAjax<{ events?: CommunityEventDTO[] }>(
      "hw_social_community_event_save",
      {
        community_id: room.community.id,
        title: eventTitle.trim(),
        description: eventDesc.trim(),
        location_url: eventUrl.trim(),
        starts_at: eventStarts.trim().replace("T", " "),
        ends_at: eventEnds.trim() ? eventEnds.trim().replace("T", " ") : undefined,
        status: "scheduled",
      },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not create event.", "err");
      return;
    }
    setEventTitle("");
    setEventDesc("");
    setEventStarts("");
    setEventEnds("");
    setEventUrl("");
    showToast("Event created.");
    onRoomPatch({ events: result.data?.events || [] });
  };

  const setEventStatus = async (event: CommunityEventDTO, status: string) => {
    setBusy(true);
    const result = await postAjax<{ events?: CommunityEventDTO[] }>(
      "hw_social_community_event_set_status",
      { community_id: room.community.id, event_id: event.id, status },
      boot,
    );
    setBusy(false);
    if (!result.ok) {
      showToast(result.message || "Could not update event.", "err");
      return;
    }
    onRoomPatch({ events: result.data?.events || [] });
  };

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
          <Stack gap="sm" className="hw-communities-app__manage-section">
            <label>
              Name
              <input value={name} onChange={(e) => setName(e.target.value)} />
            </label>
            <label>
              Description
              <textarea value={description} onChange={(e) => setDescription(e.target.value)} rows={3} />
            </label>
            <label>
              Rules (one per line)
              <textarea value={rulesText} onChange={(e) => setRulesText(e.target.value)} rows={4} />
            </label>
            <label className="hw-communities-app__field">
              Banner
              {(coverFile || room.community.cover) ? (
                <img
                  src={coverFile ? URL.createObjectURL(coverFile) : room.community.cover}
                  alt=""
                  className="hw-communities-app__media-preview"
                />
              ) : null}
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                disabled={busy}
                onChange={(e) => setCoverFile(e.target.files?.[0] ?? null)}
              />
              <small className="hw-communities-app__field-hint">JPG, PNG, WebP, or GIF · 4MB max.</small>
            </label>
            <label className="hw-communities-app__field">
              Icon
              {(iconFile || room.community.icon) ? (
                <img
                  src={iconFile ? URL.createObjectURL(iconFile) : room.community.icon}
                  alt=""
                  className="hw-communities-app__media-preview hw-communities-app__media-preview--icon"
                />
              ) : null}
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                disabled={busy}
                onChange={(e) => setIconFile(e.target.files?.[0] ?? null)}
              />
              <small className="hw-communities-app__field-hint">Square works best.</small>
            </label>
            <Button variant="primary" disabled={busy} onClick={() => void saveSettings()}>
              Save settings
            </Button>
          </Stack>
        ) : null}

        {section === "members" ? (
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
        ) : null}

        {section === "prompts" && permissions.manage_prompts ? (
          <Stack gap="md" className="hw-communities-app__manage-section">
            <Stack gap="sm">
              <input
                value={promptTitle}
                onChange={(e) => setPromptTitle(e.target.value)}
                placeholder="Prompt title"
              />
              <textarea
                value={promptBody}
                onChange={(e) => setPromptBody(e.target.value)}
                rows={3}
                placeholder="Prompt details"
              />
              <Button variant="primary" size="small" disabled={busy} onClick={() => void savePrompt()}>
                Create prompt
              </Button>
            </Stack>
            {prompts.length === 0 ? (
              <Text variant="meta" as="p">
                No prompts yet.
              </Text>
            ) : (
              prompts.map((p) => (
                <div key={p.id} className="hw-communities-app__manage-item">
                  <div>
                    <strong>{p.title}</strong>
                    <em>{p.status}</em>
                    <p>{p.body}</p>
                  </div>
                  <Cluster gap="sm">
                    {p.status === "open" ? (
                      <Button variant="ghost" size="small" disabled={busy} onClick={() => void setPromptStatus(p, "closed")}>
                        Close
                      </Button>
                    ) : (
                      <Button variant="ghost" size="small" disabled={busy} onClick={() => void setPromptStatus(p, "open")}>
                        Reopen
                      </Button>
                    )}
                    <Button variant="ghost" size="small" disabled={busy} onClick={() => void setPromptStatus(p, "archived")}>
                      Archive
                    </Button>
                  </Cluster>
                </div>
              ))
            )}
          </Stack>
        ) : null}

        {section === "events" && permissions.manage_events ? (
          <Stack gap="md" className="hw-communities-app__manage-section">
            <Stack gap="sm">
              <input
                value={eventTitle}
                onChange={(e) => setEventTitle(e.target.value)}
                placeholder="Event title"
              />
              <textarea
                value={eventDesc}
                onChange={(e) => setEventDesc(e.target.value)}
                rows={2}
                placeholder="Description"
              />
              <label>
                Starts
                <input type="datetime-local" value={eventStarts} onChange={(e) => setEventStarts(e.target.value)} />
              </label>
              <label>
                Ends (optional)
                <input type="datetime-local" value={eventEnds} onChange={(e) => setEventEnds(e.target.value)} />
              </label>
              <input
                value={eventUrl}
                onChange={(e) => setEventUrl(e.target.value)}
                placeholder="Location or link (optional)"
              />
              <Button variant="primary" size="small" disabled={busy} onClick={() => void saveEvent()}>
                Create event
              </Button>
            </Stack>
            {events.length === 0 ? (
              <Text variant="meta" as="p">
                No events yet.
              </Text>
            ) : (
              events.map((ev) => (
                <div key={ev.id} className="hw-communities-app__manage-item">
                  <div>
                    <strong>{ev.title}</strong>
                    <em>{ev.status}</em>
                    <p>{ev.starts_at}{ev.ends_at ? ` → ${ev.ends_at}` : ""}</p>
                    {ev.description ? <p>{ev.description}</p> : null}
                  </div>
                  <Cluster gap="sm">
                    {ev.status === "scheduled" ? (
                      <>
                        <Button variant="ghost" size="small" disabled={busy} onClick={() => void setEventStatus(ev, "ended")}>
                          Mark ended
                        </Button>
                        <Button variant="ghost" size="small" disabled={busy} onClick={() => void setEventStatus(ev, "cancelled")}>
                          Cancel
                        </Button>
                      </>
                    ) : (
                      <Button variant="ghost" size="small" disabled={busy} onClick={() => void setEventStatus(ev, "scheduled")}>
                        Restore
                      </Button>
                    )}
                  </Cluster>
                </div>
              ))
            )}
          </Stack>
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
