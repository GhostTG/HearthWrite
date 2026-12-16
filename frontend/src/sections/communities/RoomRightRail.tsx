import { useState } from "react";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { postAjax } from "../../lib/socialAjax";
import type {
  CommunityDTO,
  CommunityEventDTO,
  CommunityPromptDTO,
  CommunityRoomPayload,
  SocialUserCard,
} from "../../types/social";
import { closesIn, eventWhen, initials, roleWord, type RoomTab } from "./communityRoomHelpers";

type Props = {
  boot: WpCommunitiesBootstrap;
  room: CommunityRoomPayload;
  community: CommunityDTO;
  tabs: RoomTab[];
  rules: string[];
  openPrompts: CommunityPromptDTO[];
  scheduled: CommunityEventDTO[];
  promptCount: number;
  eventCount: number;
  currentUserId: number;
  loggedIn: boolean;
  loginUrl?: string;
  busyId: string | null;
  onRoomTab: (t: RoomTab) => void;
  onPromptRespondId: (id: number | null) => void;
  showToast: (message: string, tone?: "ok" | "err") => void;
};

export function RoomRightRail(props: Props) {
  const {
    boot,
    room,
    community: c,
    tabs,
    rules,
    openPrompts,
    scheduled,
    promptCount,
    eventCount,
    currentUserId,
    loggedIn,
    loginUrl,
    busyId,
    onRoomTab,
    onPromptRespondId,
    showToast,
  } = props;
  const [follows, setFollows] = useState<Record<number, boolean>>({});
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
  );
}
