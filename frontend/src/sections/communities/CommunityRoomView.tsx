import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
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
    showToast,
  } = props;
  const c = room.community;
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

  const nav = [
    { key: "activity", label: "Activity", href: boot.feedUrl || "/social/", icon: "ico-activity" },
    { key: "communities", label: "Communities", href: boot.communitiesUrl || "/communities/", icon: "ico-communities" },
    { key: "messages", label: "Messages", href: boot.messagesUrl || "/messages/", icon: "ico-messages" },
    { key: "profile", label: "Profile", href: boot.profileUrl || "/profile/", icon: "ico-people" },
  ] as const;

  return (
    <div className="hw-co hw-communities-room" data-hw-section="communities.room">
      <div className="lib-top">
        <h1 className="lib-h1">{c.name}</h1>
        <div className="lib-top-r">
          {canInvite ? (
            <button type="button" className="cbtn" onClick={() => onManage("members")}>
              <i className="ico ico-plus" aria-hidden="true" />
              Invite
            </button>
          ) : null}
          {canManage ? (
            <button type="button" className="cbtn" onClick={() => onManage()}>
              Manage
            </button>
          ) : null}
          {c.joined ? (
            <button type="button" className="cbtn on" onClick={() => onRequestLeave(c)}>
              <i className="ico ico-check" aria-hidden="true" />
              Joined
            </button>
          ) : (
            <button
              type="button"
              className="cbtn pri"
              disabled={busyId === `community:${c.id}`}
              onClick={() => onJoin(c)}
            >
              <i className="ico ico-plus" aria-hidden="true" />
              {busyId === `community:${c.id}` ? "Joining…" : "Join"}
            </button>
          )}
        </div>
      </div>

      <section className="lib-slab h-rhero">
        <div className="h-rid">
          <span className={`h-cmed xl${isCoverArt(c.cover) ? " is-cover" : ""}`}>
            {isCoverArt(c.cover) || c.icon ? (
              <img src={isCoverArt(c.cover) ? c.cover : c.icon} alt="" />
            ) : (
              initials(c.name)
            )}
          </span>
          <div>
            {badges.length ? (
              <div className="m2-chips">
                {categoryLabel ? <span className="md-chip">{categoryLabel}</span> : null}
                {staff ? <span className="md-chip ember">{staff}</span> : null}
              </div>
            ) : null}
            {c.description ? <p className="h-rdesc">{c.description}</p> : null}
          </div>
        </div>
        <div className="h-hstats">
          {stats.map((stat) => (
            <div key={stat.key} className="jc-stat">
              <span className="jc-si">
                <i className={`ico ${stat.icon}`} aria-hidden="true" />
              </span>
              <div>
                <b>{stat.value.toLocaleString()}</b>
                <span>{stat.label}</span>
              </div>
            </div>
          ))}
        </div>
      </section>

      <div className="h-cols3">
        <aside className="m2-rail h-left">
          <section className="lib-slab">
            <nav className="m2f-nav" aria-label="Social">
              {nav.map((item) => (
                <a
                  key={item.key}
                  className={item.key === "communities" ? "m2f-nv on" : "m2f-nv"}
                  href={item.href}
                  aria-current={item.key === "communities" ? "page" : undefined}
                >
                  <i className={`ico ${item.icon}`} aria-hidden="true" />
                  {item.label}
                  {item.key === "messages" && messagesUnread > 0 ? (
                    <b className="h-nb">{messagesUnread > 99 ? "99+" : messagesUnread}</b>
                  ) : null}
                </a>
              ))}
            </nav>
          </section>
        </aside>

        <div className="m2f-mid">
          <div className="h-dirh">
            <div className="lib-tabs" role="tablist" aria-label="Room sections">
              {tabs.map((tab) => (
                <button
                  key={tab}
                  type="button"
                  role="tab"
                  className={roomTab === tab ? "lib-tab on" : "lib-tab"}
                  aria-selected={roomTab === tab}
                  onClick={() => onRoomTab(tab)}
                >
                  <span className="lt">{TAB_LABELS[tab]}</span>
                  <b className="ln">{tabCount[tab].toLocaleString()}</b>
                </button>
              ))}
            </div>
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
          </div>

          {roomTab === "discussion" ? (
            <RoomDiscussionTab
              community={c}
              discussion={discussion}
              composer={composer}
              onComposerChange={onComposerChange}
              composerTags={composerTags}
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

          {roomTab === "prompts" ? (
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

          {roomTab === "events" ? (
            <RoomEventsTab room={room} events={events} canManage={canManage} onManage={onManage} />
          ) : null}
        </div>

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
      </div>
    </div>
  );
}
