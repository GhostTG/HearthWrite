import type { WpFeedBootstrap } from "../../islands/feed/bootstrap";
import { FollowPill } from "../../shared/h3/follow-pill";
import type { HomePayload, RisingWriterDTO } from "../../types/home";
import type { CommunityDTO, CommunityPromptDTO } from "../../types/social";
import { initials } from "./feedUtils";

type FeedRightRailProps = {
  boot: WpFeedBootstrap;
  writers: RisingWriterDTO[];
  weeklyPrompt: HomePayload["prompt"] | null;
  communityPrompts: Array<{ prompt: CommunityPromptDTO; community: CommunityDTO }>;
  promptCount: number;
  arenaHref: string;
};

export function FeedRightRail({
  boot,
  writers,
  weeklyPrompt,
  communityPrompts,
  promptCount,
  arenaHref,
}: FeedRightRailProps) {
  return (
    <aside className="m2-rail m2f-right">
      {writers.length > 0 ? (
        <section className="lib-slab">
          <header className="csh">
            <h2 className="cst">Suggested writers</h2>
            <div className="cshr" />
          </header>
          <div className="md-well m2f-sg">
            {writers.map((writer) => (
              <div className="m2f-s" key={writer.id}>
                <span className="md-ini sm" aria-hidden="true">{writer.initials || initials(writer.name)}</span>
                <div>
                  <b>{writer.name}</b>
                  <span>{[writer.story?.genre, `${writer.followers.toLocaleString()} followers`].filter(Boolean).join(" · ")}</span>
                </div>
                <FollowPill
                  uid={writer.id}
                  name={writer.name}
                  followable
                  following={false}
                  loggedIn={!!boot.loggedIn}
                  loginUrl={boot.loginUrl || "/login/"}
                  boot={boot}
                />
              </div>
            ))}
          </div>
        </section>
      ) : null}
      <section className="lib-slab">
        <header className="csh">
          <h2 className="cst">Prompts</h2>
          <div className="cshr">
            <span className="clay-pill lib-count" aria-label={`${promptCount} open`}>{promptCount}</span>
            <a className="clay-pill section-link" href={arenaHref}>
              All
              <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" /></svg>
            </a>
          </div>
        </header>
        <div className="md-well m2f-prs">
          {weeklyPrompt?.has_active ? (
            <article className="m2f-pr off">
              <div>
                <span className="m2f-prsrc off">Official</span>
                <h3>{weeklyPrompt.title}</h3>
                {weeklyPrompt.time_remaining ? (
                  <div className="md-meta"><span>{weeklyPrompt.time_remaining}</span></div>
                ) : null}
              </div>
              <a className="cbtn pri sm" href={weeklyPrompt.url}>Write</a>
            </article>
          ) : null}
          {communityPrompts.map(({ prompt, community }) => (
            <article className="m2f-pr" key={`${community.id}-${prompt.id}`}>
              <div>
                <span className="m2f-prsrc">{community.name}</span>
                <h3>{prompt.title}</h3>
                <div className="md-meta"><span>{prompt.closes_at ? `Closes ${prompt.closes_at}` : "Open"}</span></div>
              </div>
              <a className="cbtn sm" href={community.url}>Write</a>
            </article>
          ))}
          {promptCount === 0 ? <p className="hw-feed-app__status">No open prompts.</p> : null}
        </div>
      </section>
    </aside>
  );
}
