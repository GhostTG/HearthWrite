import { useCallback, useState } from "react";
import type { TaggedStoryOption } from "../../components/StoryTagPicker";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { postAjax } from "../../lib/socialAjax";
import type {
  CommunityDTO,
  CommunityPromptDTO,
  CommunityRoomPayload,
  PostDTO,
} from "../../types/social";
import { syncCommunityUrl } from "./communitiesUrl";

type UseCommunityMutationsArgs = {
  boot: WpCommunitiesBootstrap;
  roomSlug: string;
  room: CommunityRoomPayload | null;
  setRoomSlug: (slug: string) => void;
  patchRoom: (patch: Partial<CommunityRoomPayload>) => void;
  reloadDiscovery: () => Promise<unknown>;
  reloadRoom: (slug: string) => Promise<unknown>;
  setBusyId: (id: string | null) => void;
  showToast: (message: string, kind?: "ok" | "err") => void;
};

export function useCommunityMutations({
  boot,
  roomSlug,
  room,
  setRoomSlug,
  patchRoom,
  reloadDiscovery,
  reloadRoom,
  setBusyId,
  showToast,
}: UseCommunityMutationsArgs) {
  const [createOpen, setCreateOpen] = useState(false);
  const [createName, setCreateName] = useState("");
  const [createDesc, setCreateDesc] = useState("");
  const [createCategory, setCreateCategory] = useState("writing");
  const [createRules, setCreateRules] = useState("");
  const [createCover, setCreateCover] = useState<File | null>(null);
  const [createIcon, setCreateIcon] = useState<File | null>(null);
  const [creating, setCreating] = useState(false);
  const [composer, setComposer] = useState("");
  const [composerTags, setComposerTags] = useState<string[]>([]);
  const [composerStory, setComposerStory] = useState<TaggedStoryOption | null>(null);
  const [tagDraft, setTagDraft] = useState("");
  const [promptRespondId, setPromptRespondId] = useState<number | null>(null);
  const [promptRespondBody, setPromptRespondBody] = useState("");

  const resetComposer = useCallback(() => {
    setComposer("");
    setComposerTags([]);
    setComposerStory(null);
    setTagDraft("");
  }, []);

  const joinOrLeave = useCallback(
    async (community: CommunityDTO, leave = false) => {
      if (!boot.loggedIn) {
        if (boot.loginUrl) window.location.href = boot.loginUrl;
        return;
      }
      setBusyId(`community:${community.id}`);
      const result = await postAjax<{ joined?: boolean; community?: CommunityDTO }>(
        "hw_social_community_join",
        { community_id: community.id, leave: leave ? 1 : undefined },
        boot,
      );
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not update membership.", "err");
        return;
      }
      showToast(leave ? "Left community." : "Joined community.");
      if (roomSlug) await reloadRoom(roomSlug);
      else await reloadDiscovery();
    },
    [boot, reloadDiscovery, reloadRoom, roomSlug, setBusyId, showToast],
  );

  const respondInvite = useCallback(
    async (inviteId: number, accept: boolean) => {
      setBusyId(`invite:${inviteId}`);
      const result = await postAjax(
        "hw_social_community_invite_respond",
        { invite_id: inviteId, accept: accept ? 1 : 0 },
        boot,
      );
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not respond to invite.", "err");
        return;
      }
      showToast(accept ? "Invite accepted." : "Invite declined.");
      await reloadDiscovery();
    },
    [boot, reloadDiscovery, setBusyId, showToast],
  );

  const createCommunity = useCallback(async () => {
    if (createName.trim().length < 3) {
      showToast("Name must be at least 3 characters.", "err");
      return;
    }
    setCreating(true);
    const rules = createRules
      .split("\n")
      .map((line) => line.trim())
      .filter(Boolean);
    const result = await postAjax<{ community?: CommunityDTO }>(
      "hw_social_community_create",
      {
        name: createName.trim(),
        description: createDesc.trim(),
        category_key: createCategory,
        rules: rules.length ? rules.join("\n") : undefined,
        cover: createCover || undefined,
        icon: createIcon || undefined,
      },
      boot,
    );
    setCreating(false);
    if (!result.ok) {
      showToast(result.message || "Could not create community.", "err");
      return;
    }
    setCreateOpen(false);
    setCreateName("");
    setCreateDesc("");
    setCreateRules("");
    setCreateCover(null);
    setCreateIcon(null);
    showToast("Community created.");
    const created = result.data?.community;
    if (created?.slug) {
      setRoomSlug(created.slug);
      syncCommunityUrl(created.slug, "discussion", "replace");
      await reloadDiscovery();
      await reloadRoom(created.slug);
      return;
    }
    await reloadDiscovery();
  }, [
    boot,
    createCategory,
    createCover,
    createDesc,
    createIcon,
    createName,
    createRules,
    reloadDiscovery,
    reloadRoom,
    setRoomSlug,
    showToast,
  ]);

  const submitPost = useCallback(async () => {
    if (!room || !composer.trim()) return;
    const tags = [...composerTags];
    const result = await postAjax<{ post?: PostDTO }>(
      "hw_social_post_create",
      {
        body: composer.trim(),
        community_id: room.community.id,
        story_id: composerStory ? composerStory.id : undefined,
        audience: "community",
        post_type: "discussion",
        tags: tags.length ? tags.join(",") : undefined,
      },
      boot,
    );
    if (!result.ok) {
      showToast(result.message || "Could not post.", "err");
      return;
    }
    resetComposer();
    showToast("Posted.");
    await reloadRoom(room.community.slug);
  }, [boot, composer, composerStory, composerTags, reloadRoom, resetComposer, room, showToast]);

  const respondToPrompt = useCallback(async () => {
    if (!room || !promptRespondId || !promptRespondBody.trim()) return;
    setBusyId(`prompt:${promptRespondId}`);
    const result = await postAjax<{
      post?: PostDTO;
      prompts?: CommunityPromptDTO[];
    }>(
      "hw_social_community_prompt_respond",
      {
        community_id: room.community.id,
        prompt_id: promptRespondId,
        body: promptRespondBody.trim(),
      },
      boot,
    );
    setBusyId(null);
    if (!result.ok) {
      showToast(result.message || "Could not submit response.", "err");
      return;
    }
    setPromptRespondBody("");
    setPromptRespondId(null);
    showToast("Response posted.");
    if (result.data?.prompts) patchRoom({ prompts: result.data.prompts });
    await reloadRoom(room.community.slug);
  }, [boot, patchRoom, promptRespondBody, promptRespondId, reloadRoom, room, setBusyId, showToast]);

  return {
    createOpen,
    setCreateOpen,
    createName,
    setCreateName,
    createDesc,
    setCreateDesc,
    createCategory,
    setCreateCategory,
    createRules,
    setCreateRules,
    createCover,
    setCreateCover,
    createIcon,
    setCreateIcon,
    creating,
    composer,
    setComposer,
    composerTags,
    setComposerTags,
    composerStory,
    setComposerStory,
    tagDraft,
    setTagDraft,
    promptRespondId,
    setPromptRespondId,
    promptRespondBody,
    setPromptRespondBody,
    resetComposer,
    joinOrLeave,
    respondInvite,
    createCommunity,
    submitPost,
    respondToPrompt,
  };
}
