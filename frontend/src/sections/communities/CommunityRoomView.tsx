import { useState } from "react";
import { SocialPost } from "../../components/SocialPost";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { parseCommunityTime } from "../../lib/formatCommunityActivity";
import { postAjax } from "../../lib/socialAjax";
import type {
  CommunityDTO,
  CommunityEventDTO,
  CommunityPromptDTO,
  CommunityRoomPayload,
  PostCommentDTO,
  PostDTO,
  SocialUserCard,
} from "../../types/social";
import { communityHasStaffAccess } from "./CommunityManagePanel";
import "./communities-browse.css";
import "./communities-room.css";

type RoomTab = "discussion" | "prompts" | "events";
type ManageSection = "settings" | "members" | "prompts" | "events";

const TAB_LABELS: Record<RoomTab, string> = {
  discussion: "Discussion",
  prompts: "Prompts",
  events: "Events",
};

function isCoverArt(url: string) {
  return url !== "" && !/\/hw-icons\/|\.svg(?:$|\?)/i.test(url);
}

function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "?";
  const first = parts[0] ?? "";
  if (parts.length === 1) return first.slice(0, 2).toUpperCase();
  const second = parts[1] ?? "";
  return `${first.slice(0, 1)}${second.slice(0, 1)}`.toUpperCase();
}

function roleWord(role?: string | null): string {
  if (role === "owner") return "Owner";
  if (role === "moderator") return "Moderator";
  if (role === "member") return "Member";
  return "";
}

function staffBadge(role?: string | null): string {
  if (role === "owner" || role === "moderator") return roleWord(role);
  return "";
}

function closesIn(iso?: string | null): string {
  if (!iso) return "";
  const parsed = parseCommunityTime(iso);
  if (!parsed) return "";
  const ahead = -parsed.mins;
  if (ahead < 0) return "Closed";
  if (ahead < 60) return `Closes in ${Math.max(1, ahead)}m`;
  const hours = Math.round(ahead / 60);
  if (hours < 48) return `Closes in ${hours}h`;
  return `Closes in ${Math.round(hours / 24)}d`;
}

function eventWhen(iso: string): { day: string; month: string; when: string } | null {
  if (!iso) return null;
  const date = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return null;
  return {
    day: String(date.getDate()),
    month: date.toLocaleString(undefined, { month: "short" }),
    when: date.toLocaleString(undefined, { weekday: "short", hour: "numeric", minute: "2-digit" }),
  };
}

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
  const [follows, setFollows] = useState<Record<number, boolean>>({});

  const nav = [
    { key: "activity", label: "Activity", href: boot.feedUrl || "/social/", icon: "ico-activity" },
    { key: "communities", label: "Communities", href: boot.communitiesUrl || "/communities/", icon: "ico-communities" },
    { key: "messages", label: "Messages", href: boot.messagesUrl || "/messages/", icon: "ico-messages" },
    { key: "profile", label: "Profile", href: boot.profileUrl || "/profile/", icon: "ico-people" },
  ] as const;

  const toggleFollow = (member: SocialUserCard) => {
    if (!loggedIn) return;
    void postAjax<{ following?: boolean }>("hw_social_follow_toggle", { user_id: member.id }, boot).then((result) => {
      if (!result.ok || typeof result.data?.following !== "boolean") {
        showToast(result.message || "Could not update follow.", "err");
        return;
      }
      const on = result.data.following;
      setFollows((prev) => ({ ...prev, [member.id]: on }));
      showToast(on ? `Following ${member.name}.` : `Unfollowed ${member.name}.`);
    });
  };

  const writePrompt = (prompt: CommunityPromptDTO) => {
    onRoomTab("prompts");
    onPromptRespondId(prompt.id);
  };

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
            <>
              {loggedIn && c.joined ? (
                isTimedOut ? (
                  <p className="h-note">You are timed out in this community until {c.muted_until}.</p>
                ) : (
                  <div className="md-well m2f-comp">
                    {myMark ? (
                      <span className="md-ini" aria-hidden="true">
                        {myMark}
                      </span>
                    ) : (
                      <span className="md-ini" aria-hidden="true" />
                    )}
                    <div>
                      <label className="hw-communities-app__sr-only" htmlFor="hw-community-composer">
                        Start a thread
                      </label>
                      <textarea
                        id="hw-community-composer"
                        className="e-in"
                        value={composer}
                        onChange={(e) => onComposerChange(e.target.value)}
                        rows={2}
                        placeholder="Start a thread…"
                      />
                      <div className="m2-chips">
                        {composerTags.map((tag) => (
                          <button
                            key={tag}
                            type="button"
                            className="md-chip"
                            aria-label={`Remove tag ${tag}`}
                            onClick={() => onRemoveTag(tag)}
                          >
                            #{tag}
                          </button>
                        ))}
                        <input
                          className="md-chip h-tagin"
                          value={tagDraft}
                          onChange={(e) => onTagDraftChange(e.target.value)}
                          onKeyDown={(e) => {
                            if (e.key === "Enter" || e.key === ",") {
                              e.preventDefault();
                              onAddTag(tagDraft);
                            }
                          }}
                          placeholder="Add a tag"
                          aria-label="Add a tag"
                        />
                      </div>
                    </div>
                    <button type="button" className="cbtn pri" onClick={onSubmitPost} disabled={!composer.trim()}>
                      Post
                    </button>
                  </div>
                )
              ) : !loggedIn ? (
                <p className="h-note">
                  <a href={loginUrl || "/wp-login.php"}>Log in</a> to join the discussion.
                </p>
              ) : (
                <p className="h-note">Join this community to post.</p>
              )}

              {discussion.length === 0 ? (
                <p className="h-note">No posts yet. Start the conversation.</p>
              ) : (
                discussion.map((post) => (
                  <SocialPost
                    key={post.id}
                    post={post}
                    showReason={false}
                    className="lib-slab m2f-post h-thread"
                    onVote={loggedIn ? onVote : undefined}
                    onVoteComment={loggedIn ? onVoteComment : undefined}
                    onReply={loggedIn && !isTimedOut ? onReply : undefined}
                    onDelete={onDelete}
                    onDeleteComment={onDeleteComment}
                    currentUserId={currentUserId}
                    onOpenPost={onOpenPost}
                    voting={busyId === `post:${post.id}`}
                    commenting={busyId === `post:${post.id}`}
                  />
                ))
              )}
            </>
          ) : null}

          {roomTab === "prompts" ? (
            <>
              {canManage && room.permissions?.manage_prompts ? (
                <button type="button" className="cbtn" onClick={() => onManage("prompts")}>
                  Create prompt
                </button>
              ) : null}
              {prompts.length === 0 ? <p className="h-note">No prompts yet.</p> : null}
              {prompts.map((prompt) => (
                <article key={prompt.id} className="lib-slab h-card">
                  <h3>{prompt.title}</h3>
                  <p className="m2f-prsrc">
                    {prompt.status}
                    {prompt.response_count > 0
                      ? ` · ${prompt.response_count} response${prompt.response_count === 1 ? "" : "s"}`
                      : ""}
                  </p>
                  <p>{prompt.body}</p>
                  {prompt.status === "open" && canRespond ? (
                    promptRespondId === prompt.id ? (
                      <>
                        <textarea
                          className="e-in"
                          value={promptRespondBody}
                          onChange={(e) => onPromptRespondBody(e.target.value)}
                          rows={3}
                          placeholder="Your response…"
                        />
                        <div className="lib-top-r">
                          <button
                            type="button"
                            className="cbtn pri sm"
                            disabled={!promptRespondBody.trim() || busyId === `prompt:${prompt.id}`}
                            onClick={onSubmitPromptResponse}
                          >
                            Submit response
                          </button>
                          <button
                            type="button"
                            className="cbtn sm"
                            onClick={() => {
                              onPromptRespondId(null);
                              onPromptRespondBody("");
                            }}
                          >
                            Cancel
                          </button>
                        </div>
                      </>
                    ) : (
                      <button type="button" className="cbtn sm" onClick={() => onPromptRespondId(prompt.id)}>
                        Respond
                      </button>
                    )
                  ) : null}
                </article>
              ))}
            </>
          ) : null}

          {roomTab === "events" ? (
            <>
              {canManage && room.permissions?.manage_events ? (
                <button type="button" className="cbtn" onClick={() => onManage("events")}>
                  Create event
                </button>
              ) : null}
              {events.length === 0 ? <p className="h-note">No events yet.</p> : null}
              {events.map((event: CommunityEventDTO) => {
                const when = eventWhen(event.starts_at);
                return (
                  <article key={event.id} className="lib-slab h-card">
                    <h3>{event.title}</h3>
                    <p className="m2f-prsrc">
                      {event.status}
                      {when ? ` · ${when.when}` : event.starts_at ? ` · ${event.starts_at}` : ""}
                      {event.ends_at ? ` → ${event.ends_at}` : ""}
                    </p>
                    {event.description ? <p>{event.description}</p> : null}
                    {event.location_url ? (
                      <a href={event.location_url} target="_blank" rel="noreferrer">
                        Event link
                      </a>
                    ) : null}
                  </article>
                );
              })}
            </>
          ) : null}
        </div>

        <aside className="m2-rail h-right">
          <section className="lib-slab">
            <header className="csh">
              <h2 className="cst">Prompts</h2>
              <div className="cshr">
                <span className="clay-pill lib-count">{promptCount.toLocaleString()}</span>
                {tabs.includes("prompts") ? (
                  <button type="button" className="clay-pill section-link" onClick={() => onRoomTab("prompts")}>
                    All
                  </button>
                ) : null}
              </div>
            </header>
            <div className="md-well m2f-prs">
              {openPrompts.length === 0 ? <p className="h-note">No open prompts.</p> : null}
              {openPrompts.map((prompt) => {
                const due = closesIn(prompt.closes_at);
                return (
                  <div key={prompt.id} className="m2f-pr">
                    <div>
                      {prompt.author?.name ? <span className="m2f-prsrc">Set by {prompt.author.name}</span> : null}
                      <h3>{prompt.title}</h3>
                      <div className="md-meta">
                        {due ? <span>{due}</span> : null}
                        <span>
                          {prompt.response_count.toLocaleString()} response{prompt.response_count === 1 ? "" : "s"}
                        </span>
                      </div>
                    </div>
                    {prompt.status === "open" ? (
                      <button type="button" className="cbtn sm" onClick={() => writePrompt(prompt)}>
                        <i className="ico ico-prompts" aria-hidden="true" />
                        Write
                      </button>
                    ) : null}
                  </div>
                );
              })}
            </div>
          </section>

          <section className="lib-slab">
            <header className="csh">
              <h2 className="cst">Events</h2>
              <div className="cshr">
                <span className="clay-pill lib-count">{eventCount.toLocaleString()}</span>
              </div>
            </header>
            <div className="md-well h-evs">
              {scheduled.length === 0 ? <p className="h-note">No scheduled events.</p> : null}
              {scheduled.map((event) => {
                const when = eventWhen(event.starts_at);
                return (
                  <div key={event.id} className="h-ev">
                    {when ? (
                      <span className="h-evd">
                        <b>{when.day}</b>
                        <span>{when.month}</span>
                      </span>
                    ) : null}
                    <div>
                      <b>{event.title}</b>
                      {when ? (
                        <div className="md-meta">
                          <span>{when.when}</span>
                        </div>
                      ) : null}
                    </div>
                  </div>
                );
              })}
            </div>
          </section>

          <section className="lib-slab">
            <header className="csh">
              <h2 className="cst">Members</h2>
              <div className="cshr">
                <span className="clay-pill lib-count">{c.member_count.toLocaleString()}</span>
              </div>
            </header>
            <div className="md-well m2f-sg">
              {room.members.length === 0 ? <p className="h-note">No members yet.</p> : null}
              {room.members.map((member) => {
                const you = member.id === currentUserId;
                const role = roleWord(member.role);
                const subtitle = [role, you ? "you" : ""].filter(Boolean).join(" · ");
                const following = follows[member.id] ?? !!member.following;
                return (
                  <div key={member.id} className="m2f-s">
                    {member.avatar ? (
                      <img className="md-ini sm" src={member.avatar} alt="" />
                    ) : (
                      <span className="md-ini sm" aria-hidden="true">
                        {initials(member.name)}
                      </span>
                    )}
                    <div>
                      <b>
                        <a href={member.url || "#"}>{member.name}</a>
                      </b>
                      {subtitle ? <span>{subtitle}</span> : null}
                    </div>
                    {you ? null : loggedIn ? (
                      <button
                        type="button"
                        className={following ? "cbtn sm on" : "cbtn sm"}
                        aria-pressed={following}
                        disabled={busyId === `follow:${member.id}`}
                        onClick={() => toggleFollow(member)}
                      >
                        {following ? "Following" : "Follow"}
                      </button>
                    ) : (
                      <a className="cbtn sm" href={loginUrl || "/wp-login.php"}>
                        Follow
                      </a>
                    )}
                  </div>
                );
              })}
            </div>
          </section>

          <section className="lib-slab">
            <header className="csh">
              <h2 className="cst">Rules</h2>
              <div className="cshr">
                <span className="clay-pill lib-count">{rules.length.toLocaleString()}</span>
              </div>
            </header>
            {rules.length === 0 ? (
              <p className="h-note">No rules yet.</p>
            ) : (
              <ol className="md-well h-rules">
                {rules.map((rule, index) => (
                  <li key={`${index}-${rule}`}>
                    <span>{index + 1}</span>
                    {rule}
                  </li>
                ))}
              </ol>
            )}
          </section>
        </aside>
      </div>
    </div>
  );
}
