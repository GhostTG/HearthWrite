import { useCallback, useState } from "react";
import { createPortal } from "react-dom";
import { useToast } from "../../components/useToast";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { Stage } from "../../primitives/Stage";
import type { CommunityDTO } from "../../types/social";
import { CreateCommunityModal, LeaveCommunityModal } from "./CommunityModals";
import { CommunityManagePanel } from "./CommunityManagePanel";
import { CommunityRoomView } from "./CommunityRoomView";
import { DiscoveryView } from "./DiscoveryView";
import { syncCommunityUrl } from "./communitiesUrl";
import { useCommunityMutations } from "./useCommunityMutations";
import { useCommunityNavigation } from "./useCommunityNavigation";
import { useCommunityPostActions } from "./useCommunityPostActions";
import { PostFocusView } from "../social/PostFocusView";
import "./communities-app.css";

type CommunitiesAppProps = {
  boot: WpCommunitiesBootstrap;
};

export function CommunitiesApp({ boot }: CommunitiesAppProps) {
  const [busyId, setBusyId] = useState<string | null>(null);
  const [leaveTarget, setLeaveTarget] = useState<CommunityDTO | null>(null);
  const [manageOpen, setManageOpen] = useState(false);
  const [manageStart, setManageStart] = useState<
    "settings" | "members" | "prompts" | "events" | undefined
  >(undefined);
  const { showToast, ToastSlot } = useToast();

  const nav = useCommunityNavigation(boot);
  const mut = useCommunityMutations({
    boot,
    roomSlug: nav.roomSlug,
    room: nav.room,
    setRoomSlug: nav.setRoomSlug,
    patchRoom: nav.patchRoom,
    reloadDiscovery: nav.reloadDiscovery,
    reloadRoom: nav.reloadRoom,
    setBusyId,
    showToast,
  });

  const { votePost, voteComment, replyToPost, deletePost, deleteComment } = useCommunityPostActions({
    boot,
    postId: nav.postId,
    roomSlug: nav.roomSlug,
    showToast,
    setBusyId,
    setPostId: nav.setPostId,
    setFocusPost: nav.setFocusPost,
    setRoom: nav.setRoom,
  });

  const closeCommunity = useCallback(() => {
    nav.setRoomSlug("");
    nav.setRoom(null);
    nav.setPostId(0);
    nav.setFocusPost(null);
    mut.resetComposer();
    syncCommunityUrl("", undefined, "push", 0);
  }, [mut, nav]);

  const browseHall = nav.postId <= 0 && nav.roomSlug === "";

  return (
    <div
      className={`hw-communities-app hw-stage--ad-aware${browseHall ? " hw-communities-app--browse" : nav.roomSlug ? " hw-communities-app--room" : ""}`}
      data-hw-communities="react"
    >
      <Stage density="wide" adAware pad={false} className="hw-communities-app__stage">
        {nav.error ? <p className="hw-communities-app__status">{nav.error}</p> : null}
        {nav.loading && !nav.room && !nav.discovery && nav.postId <= 0 ? (
          <p className="hw-communities-app__status">Loading…</p>
        ) : null}
        {nav.roomSlug && nav.loading && !nav.room && nav.postId <= 0 ? (
          <p className="hw-communities-app__status">Loading…</p>
        ) : null}

        {nav.postId > 0 ? (
          <PostFocusView
            boot={boot}
            post={nav.focusPost}
            loading={nav.focusLoading}
            error={nav.focusError}
            navActive="communities"
            myCommunities={nav.discovery?.my_communities || []}
            backLabel={nav.room ? `Back to ${nav.room.community.name}` : "All communities"}
            onBack={() => {
              nav.setPostId(0);
              nav.setFocusPost(null);
              if (nav.roomSlug) syncCommunityUrl(nav.roomSlug, "discussion", "push", 0);
              else closeCommunity();
            }}
            onOpenCommunity={nav.openCommunity}
            currentUserId={Number(boot.userId || 0)}
            loggedIn={!!boot.loggedIn}
            busyId={busyId?.startsWith("post:") ? Number(busyId.slice(5)) : null}
            onVote={votePost}
            onVoteComment={voteComment}
            onReply={replyToPost}
            onDelete={deletePost}
            onDeleteComment={deleteComment}
          />
        ) : !nav.loading && nav.roomSlug && nav.room ? (
          <CommunityRoomView
            boot={boot}
            room={nav.room}
            roomTab={nav.roomTab}
            onRoomTab={(t) => {
              nav.setRoomTab(t);
              syncCommunityUrl(nav.room!.community.slug, t, "replace");
            }}
            threadSort={nav.threadSort}
            onThreadSort={nav.setThreadSort}
            composer={mut.composer}
            onComposerChange={mut.setComposer}
            composerTags={mut.composerTags}
            composerStory={mut.composerStory}
            onComposerStoryChange={mut.setComposerStory}
            tagDraft={mut.tagDraft}
            onTagDraftChange={mut.setTagDraft}
            onAddTag={(tag) => {
              const next = tag.trim().replace(/^#/, "");
              if (!next) return;
              mut.setComposerTags((prev) => (prev.includes(next) ? prev : [...prev, next].slice(0, 8)));
              mut.setTagDraft("");
            }}
            onRemoveTag={(tag) => mut.setComposerTags((prev) => prev.filter((t) => t !== tag))}
            onSubmitPost={mut.submitPost}
            onJoin={(c) => void mut.joinOrLeave(c, false)}
            onRequestLeave={(c) => setLeaveTarget(c)}
            onManage={(section) => {
              setManageStart(section);
              setManageOpen(true);
            }}
            onVote={votePost}
            onVoteComment={voteComment}
            onReply={replyToPost}
            onDelete={deletePost}
            onDeleteComment={deleteComment}
            currentUserId={Number(boot.userId || 0)}
            onOpenPost={(p) => {
              nav.setPostId(p.id);
              syncCommunityUrl(nav.room!.community.slug, "discussion", "push", p.id);
            }}
            promptRespondId={mut.promptRespondId}
            promptRespondBody={mut.promptRespondBody}
            onPromptRespondId={mut.setPromptRespondId}
            onPromptRespondBody={mut.setPromptRespondBody}
            onSubmitPromptResponse={() => void mut.respondToPrompt()}
            busyId={busyId}
            loggedIn={!!boot.loggedIn}
            loginUrl={boot.loginUrl}
            categoryLabel={
              nav.discovery?.categories.find((cat) => cat.key === nav.room!.community.category_key)?.label || ""
            }
            messagesUnread={nav.discovery?.messages_unread ?? 0}
            myCommunities={nav.discovery?.my_communities || []}
            onOpenCommunity={nav.openCommunity}
            showToast={showToast}
          />
        ) : null}

        {!nav.postId && !nav.roomSlug && nav.discovery ? (
          <DiscoveryView
            boot={boot}
            discovery={nav.discovery}
            hubTab={nav.hubTab}
            category={nav.category}
            communities={nav.filteredCommunities}
            search={nav.search}
            sortBy={nav.sortBy}
            onHubTab={nav.selectHubTab}
            onCategory={nav.setCategory}
            onSearch={nav.setSearch}
            onSortBy={nav.setSortBy}
            onJoin={(c) => void mut.joinOrLeave(c, false)}
            onOpen={nav.openCommunity}
            onInviteRespond={mut.respondInvite}
            onOpenCreate={() => mut.setCreateOpen(true)}
            busyId={busyId}
            canCreate={!!nav.discovery.flags?.can_create}
          />
        ) : null}
      </Stage>

      {mut.createOpen ? (
        <CreateCommunityModal
          categories={nav.discovery?.categories || []}
          name={mut.createName}
          onName={mut.setCreateName}
          desc={mut.createDesc}
          onDesc={mut.setCreateDesc}
          category={mut.createCategory}
          onCategory={mut.setCreateCategory}
          rules={mut.createRules}
          onRules={mut.setCreateRules}
          cover={mut.createCover}
          onCover={mut.setCreateCover}
          icon={mut.createIcon}
          onIcon={mut.setCreateIcon}
          creating={mut.creating}
          onSubmit={() => void mut.createCommunity()}
          onClose={() => mut.setCreateOpen(false)}
        />
      ) : null}

      {leaveTarget ? (
        <LeaveCommunityModal
          target={leaveTarget}
          busyId={busyId}
          onCancel={() => setLeaveTarget(null)}
          onConfirm={(target) => {
            setLeaveTarget(null);
            void mut.joinOrLeave(target, true);
          }}
        />
      ) : null}

      {manageOpen && nav.room
        ? createPortal(
            <CommunityManagePanel
              room={nav.room}
              boot={boot}
              onClose={() => setManageOpen(false)}
              onRoomPatch={nav.patchRoom}
              onReload={async () => {
                await nav.reloadRoom(nav.room!.community.slug);
              }}
              showToast={showToast}
              initialSection={manageStart}
            />,
            document.body,
          )
        : null}

      <ToastSlot />
    </div>
  );
}
