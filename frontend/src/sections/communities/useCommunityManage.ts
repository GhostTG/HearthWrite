import { useState } from "react";
import { postAjax } from "../../lib/socialAjax";
import type {
  CommunityDTO,
  CommunityEventDTO,
  CommunityPermissions,
  CommunityPromptDTO,
  CommunityRoomPayload,
  SocialUserCard,
} from "../../types/social";
import { emptyPerms, type CommunityManagePanelProps } from "./manage-shared";

type Args = Pick<
  CommunityManagePanelProps,
  "room" | "boot" | "onRoomPatch" | "onReload" | "showToast"
>;

export function useCommunityManage({ room, boot, onRoomPatch, onReload, showToast }: Args) {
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

  return {
    busy,
    name, setName,
    description, setDescription,
    rulesText, setRulesText,
    coverFile, setCoverFile,
    iconFile, setIconFile,
    modCaps, setModCaps,
    inviteLogin, setInviteLogin,
    transferId, setTransferId,
    promptTitle, setPromptTitle,
    promptBody, setPromptBody,
    eventTitle, setEventTitle,
    eventDesc, setEventDesc,
    eventStarts, setEventStarts,
    eventEnds, setEventEnds,
    eventUrl, setEventUrl,
    saveSettings, saveModCaps, setRole, moderateMember, invite, transfer,
    savePrompt, setPromptStatus, saveEvent, setEventStatus,
  };
}

export type CommunityManageState = ReturnType<typeof useCommunityManage>;
