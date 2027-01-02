import { lazy, Suspense, useState } from "react";
import { SocialSideNav } from "../../components/SocialSideNav";
import type { TaggedStoryOption } from "../../components/StoryTagPicker";
import {
  isCommunitiesV2Enabled,
  type WpCommunitiesBootstrap,
} from "../../islands/communities/bootstrap";
import type {
  CommunityDTO,
  CommunityRoomPayload,
  PostCommentDTO,
  PostDTO,
} from "../../types/social";
import { communityHasStaffAccess } from "./communityPermissions";
import {
  initials,
  isCoverArt,
  staffBadge,
  TAB_LABELS,
  type ManageSection,
  type RoomTab,
} from "./communityRoomHelpers";
import { RoomDiscussionTab } from "./RoomDiscussionTab";
import { RoomEventsTab } from "./RoomEventsTab";
import { RoomPromptsTab } from "./RoomPromptsTab";
import { RoomRightRail } from "./RoomRightRail";
import "./communities-browse.css";
import "./communities-room.css";

const LazyRoomReadingClubsTab = lazy(() =>
  import("./RoomReadingClubsTab").then((m) => ({ default: m.RoomReadingClubsTab })),
);
const LazyRoomSprintsPanel = lazy(() =>
  import("./RoomSprintsPanel").then((m) => ({ default: m.RoomSprintsPanel })),
);

type CommunityRoomViewProps = {
  boot: WpCommunitiesBootstrap;
  room: CommunityRoomPayload;
  roomTab: RoomTab;
  onRoomTab: (t: RoomTab) => void;
  threadSort: "hot" | "new";
  onThreadSort: (v: "hot" | "new") => void;
  composer: string;
  onComposerChange: (v: string) => void;
  composerTags: string[];
  composerStory: TaggedStoryOption | null;
  onComposerStoryChange: (s: TaggedStoryOption | null) => void;
  tagDraft: string;
  onTagDraftChange: (v: string) => void;
  onAddTag: (tag: string) => void;
  onRemoveTag: (tag: string) => void;
  onSubmitPost: () => void;
  onJoin: (c: CommunityDTO) => void;
  onRequestLeave: (c: CommunityDTO) => void;
  onManage: (section?: ManageSection) => void;
  onVote: (p: PostDTO, vote: 1 | -1) => void;
  onVoteComment: (p: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => void;
  onReply: (p: PostDTO, body: string, parentId?: number) => void;
  onDelete: (p: PostDTO, mode: "delete" | "archive") => void;
  onDeleteComment: (p: PostDTO, comment: PostCommentDTO) => void;
  currentUserId: number;
  onOpenPost: (p: PostDTO) => void;
  promptRespondId: number | null;
  promptRespondBody: string;
  onPromptRespondId: (id: number | null) => void;
  onPromptRespondBody: (v: string) => void;
  onSubmitPromptResponse: () => void;
  busyId: string | null;
  loggedIn: boolean;
  loginUrl?: string;
  categoryLabel: string;
  messagesUnread: number;
  myCommunities?: CommunityDTO[];
  onOpenCommunity?: (c: CommunityDTO) => void;
  showToast: (message: string, tone?: "ok" | "err") => void;
};

export function CommunityRoomView(props: CommunityRoomViewProps) {
  const {
    boot,
    room,
    roomTab,
    onRoomTab,
    threadSort,
    onThreadSort,
    composer,
    onComposerChange,
    composerTags,
    composerStory,
    onComposerStoryChange,
    tagDraft,
    onTagDraftChange,
    onAddTag,
    onRemoveTag,
    onSubmitPost,
    onJoin,
    onRequestLeave,
    onManage,
    onVote,
    onVoteComment,
    onReply,
    onDelete,
    onDeleteComment,
    currentUserId,
    onOpenPost,
    promptRespondId,
    promptRespondBody,
    onPromptRespondId,
    onPromptRespondBody,
    onSubmitPromptResponse,
    busyId,
    loggedIn,
    loginUrl,
    categoryLabel,
    messagesUnread,
    myCommunities = [],
    onOpenCommunity,
    showToast,
  } = props;
  const c = room.community;
  const showV2 = isCommunitiesV2Enabled(boot);
  const [clubsActiveForId, setClubsActiveForId] = useState<number | null>(null);
  const clubsTabActive = showV2 && clubsActiveForId === c.id;
  const handleRoomTab = (tab: RoomTab) => {
    setClubsActiveForId(null);
    onRoomTab(tab);
  };
  const tabs = (["discussion", "prompts", "events"] as RoomTab[]).filter((tab) =>
    (room.tabs || ["discussion", "prompts", "events"]).includes(tab),
  );
  const rules = room.rules || room.about?.rules || c.rules || [];
  const canManage = communityHasStaffAccess(room.permissions);
  const canInvite = !!room.permissions?.invite;
  const prompts = room.prompts || [];
  const openPrompts = prompts.filter((prompt) => prompt.status === "open");
  const events = room.events || [];
  const scheduled = events.filter((event) => event.status === "scheduled");
  const canRespond = loggedIn && c.joined;
  const isTimedOut = !!c.muted_until;
  const discussionCount = room.counts?.discussion ?? room.discussion.length;
  const promptCount = typeof c.open_prompts === "number" ? c.open_prompts : openPrompts.length;
  const eventCount = room.counts?.events_scheduled ?? scheduled.length;
  const tabCount: Record<RoomTab, number> = {
    discussion: discussionCount,
    prompts: promptCount,
    events: eventCount,
  };
  const staff = staffBadge(c.role);
  const badges = [categoryLabel, staff].filter(Boolean);
  const stats: { key: string; icon: string; value: number; label: string }[] = [
    {
      key: "members",
      icon: "ico-people",
      value: c.member_count,
      label: c.member_count === 1 ? "Member" : "Members",
    },
  ];
  if (typeof c.posts_week === "number") {
    stats.push({
      key: "week",
      icon: "ico-communities",
      value: c.posts_week,
      label: "Posts this week",
    });
  }
  if (typeof c.open_prompts === "number") {
    stats.push({
      key: "prompts",
      icon: "ico-prompts",
      value: c.open_prompts,
      label: c.open_prompts === 1 ? "Open prompt" : "Open prompts",
    });
  }
  const discussion = [...room.discussion].sort((a, b) => {
    if (threadSort === "hot") return (b.score || 0) - (a.score || 0);
    return Date.parse(b.created_at || "") - Date.parse(a.created_at || "");
  });
  const me = room.members.find((member) => member.id === currentUserId);
  const myMark = me ? initials(me.name) : "";

  return (
    <div className="hw-co hw-communities-room hw-communities-room--reddit" data-hw-section="communities.room">
      <div className="h-room-shell">
        <SocialSideNav
          boot={boot}
          active="communities"
          myCommunities={myCommunities}
          activeCommunitySlug={c.slug}
          messagesUnread={messagesUnread}
          onOpenCommunity={onOpenCommunity}
        />

        <div className="h-room-workspace">
          <section className="lib-slab h-rhero h-rhero--banner h-rhero--reddit">
            <div className="h-rhero-banner" aria-hidden="true">
              {c.banner ? (
                <img className="h-rhero-banner__img" src={c.banner} alt="" />
              ) : (
                <svg className="h-rhero-banner__svg" viewBox="0 0 900 160" preserveAspectRatio="xMidYMid slice">
                  <g fill="none" stroke="currentColor" strokeWidth="0.9">
                    <circle cx="140" cy="80" r="95" opacity="0.4" />
                    <circle cx="140" cy="80" r="64" strokeDasharray="4 6" opacity="0.45" />
                    <circle cx="760" cy="70" r="115" opacity="0.32" />
                    <path d="M0 128 Q300 42 620 112 T900 58" opacity="0.4" />
                  </g>
                </svg>
              )}
            </div>
            <div className="h-rhero-foot">
              <div className="h-rid">
                <span className={`h-cmed xl${isCoverArt(c.cover) ? " is-cover" : ""}`}>
                  {isCoverArt(c.cover) || c.icon ? (
                    <img src={isCoverArt(c.cover) ? c.cover : c.icon} alt="" />
                  ) : (
                    initials(c.name)
                  )}
                </span>
                <div className="h-rid-copy">
                  <div className="h-rid-title-row">
                    <h1 className="h-rtitle">{c.name}</h1>
                    {badges.length ? (
                      <div className="m2-chips">
                        {categoryLabel ? <span className="md-chip">{categoryLabel}</span> : null}
                        {staff ? <span className="md-chip ember">{staff}</span> : null}
                      </div>
                    ) : null}
                  </div>
                  {c.description ? <p className="h-rdesc">{c.description}</p> : null}
                  <div className="h-rinline-stats">
                    {stats.map((stat) => (
                      <span key={stat.key} className="h-rinline-stat">
                        <b>{stat.value.toLocaleString()}</b> {stat.label}
                      </span>
                    ))}
                  </div>
                </div>
              </div>
              <div className="h-rhero-actions">
                {canInvite ? (
                  <button type="button" className="cbtn sm" onClick={() => onManage("members")}>
                    <i className="ico ico-plus" aria-hidden="true" />
                    Invite
                  </button>
                ) : null}
                {canManage ? (
                  <button type="button" className="cbtn sm" onClick={() => onManage()}>
                    Manage
                  </button>
                ) : null}
                {c.joined ? (
                  <button type="button" className="cbtn sm on" onClick={() => onRequestLeave(c)}>
                    <i className="ico ico-check" aria-hidden="true" />
                    Joined
                  </button>
                ) : (
                  <button
                    type="button"
                    className="cbtn pri sm"
                    disabled={busyId === `community:${c.id}`}
                    onClick={() => onJoin(c)}
                  >
                    <i className="ico ico-plus" aria-hidden="true" />
                    {busyId === `community:${c.id}` ? "Joining…" : "Join"}
                  </button>
                )}
              </div>
            </div>
          </section>

          <div className="h-room-body">
            <div className="m2f-mid h-room-stream">
              <div className="h-room-stream-head">
                <div className="h-room-stream-tabs" role="tablist" aria-label="Room sections">
                  {tabs.map((tab) => {
                    const active = !clubsTabActive && roomTab === tab;
                    return (
                      <button
                        key={tab}
                        type="button"
                        role="tab"
                        className={active ? "h-room-stream-tab is-active" : "h-room-stream-tab"}
                        aria-selected={active}
                        onClick={() => handleRoomTab(tab)}
                      >
                        <span>{TAB_LABELS[tab]}</span>
                        <b>{tabCount[tab].toLocaleString()}</b>
                      </button>
                    );
                  })}
                  {showV2 ? (
                    <button
                      key="clubs"
                      type="button"
                      role="tab"
                      className={clubsTabActive ? "h-room-stream-tab is-active" : "h-room-stream-tab"}
                      aria-selected={clubsTabActive}
                      onClick={() => setClubsActiveForId(c.id)}
                    >
                      <span>Reading Clubs</span>
                    </button>
                  ) : null}
                </div>
                {!clubsTabActive ? (
                  <div className="lib-seg" role="group" aria-label="Sort threads">
                    {(["hot", "new"] as const).map((value) => (
                      <button
                        key={value}
                        type="button"
                        className={threadSort === value ? "on" : undefined}
                        aria-pressed={threadSort === value}
                        onClick={() => onThreadSort(value)}
                      >
                        {value === "hot" ? "Hot" : "New"}
                      </button>
                    ))}
                  </div>
                ) : null}
              </div>

              <div className="h-room-stream-content">
          {clubsTabActive ? (
            <Suspense fallback={null}>
              <LazyRoomReadingClubsTab
                boot={boot}
                community={c}
                canManageEvents={!!room.permissions?.manage_events}
                showToast={showToast}
              />
            </Suspense>
          ) : null}

          {!clubsTabActive && roomTab === "discussion" ? (
            <RoomDiscussionTab
              restUrl={boot.restUrl}
              community={c}
              discussion={discussion}
              composer={composer}
              onComposerChange={onComposerChange}
              composerTags={composerTags}
              composerStory={composerStory}
              onComposerStoryChange={onComposerStoryChange}
              tagDraft={tagDraft}
              onTagDraftChange={onTagDraftChange}
              onAddTag={onAddTag}
              onRemoveTag={onRemoveTag}
              onSubmitPost={onSubmitPost}
              myMark={myMark}
              isTimedOut={isTimedOut}
              loggedIn={loggedIn}
              loginUrl={loginUrl}
              currentUserId={currentUserId}
              busyId={busyId}
              onVote={onVote}
              onVoteComment={onVoteComment}
              onReply={onReply}
              onDelete={onDelete}
              onDeleteComment={onDeleteComment}
              onOpenPost={onOpenPost}
            />
          ) : null}

          {!clubsTabActive && roomTab === "prompts" ? (
            <RoomPromptsTab
              room={room}
              prompts={prompts}
              canManage={canManage}
              canRespond={canRespond}
              onManage={onManage}
              promptRespondId={promptRespondId}
              promptRespondBody={promptRespondBody}
              onPromptRespondId={onPromptRespondId}
              onPromptRespondBody={onPromptRespondBody}
              onSubmitPromptResponse={onSubmitPromptResponse}
              busyId={busyId}
            />
          ) : null}

              {!clubsTabActive && roomTab === "events" ? (
                <RoomEventsTab room={room} events={events} canManage={canManage} onManage={onManage} />
              ) : null}
              </div>
            </div>

            {showV2 ? (
              <div className="h-room-rail-stack">
                <Suspense fallback={null}>
                  <LazyRoomSprintsPanel
                    boot={boot}
                    community={c}
                    loggedIn={loggedIn}
                    loginUrl={loginUrl}
                    currentUserId={currentUserId}
                    showToast={showToast}
                  />
                </Suspense>
                <RoomRightRail
                  boot={boot}
                  room={room}
                  community={c}
                  tabs={tabs}
                  rules={rules}
                  openPrompts={openPrompts}
                  scheduled={scheduled}
                  promptCount={promptCount}
                  eventCount={eventCount}
                  currentUserId={currentUserId}
                  loggedIn={loggedIn}
                  loginUrl={loginUrl}
                  busyId={busyId}
                  onRoomTab={handleRoomTab}
                  onPromptRespondId={onPromptRespondId}
                  showToast={showToast}
                />
              </div>
            ) : (
              <RoomRightRail
                boot={boot}
                room={room}
                community={c}
                tabs={tabs}
                rules={rules}
                openPrompts={openPrompts}
                scheduled={scheduled}
                promptCount={promptCount}
                eventCount={eventCount}
                currentUserId={currentUserId}
                loggedIn={loggedIn}
                loginUrl={loginUrl}
                busyId={busyId}
                onRoomTab={onRoomTab}
                onPromptRespondId={onPromptRespondId}
                showToast={showToast}
              />
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
