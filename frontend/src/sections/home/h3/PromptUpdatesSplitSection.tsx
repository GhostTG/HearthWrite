import { useState } from "react";
import { getWpBootstrap } from "../../../islands/home/bootstrap";
import type { CardDTO } from "../../../types/card";
import type { PromptDTO } from "../../../types/home";
import { decode, tidyCaps } from "./h3data";
import { exploreUrl, homeUrl } from "./homeH3Urls";
import { readLaterAria } from "./readLater";
import { Arrow } from "../../../shared/h3/icons";
import { useWantToReadKit } from "../../../shared/h3/wantToReadKit";
import { CoverFace, Lnk } from "../../../shared/h3/shelf";

export type UpdateCard = CardDTO & { cloth?: [string, string] };

function ReadLaterButton({ card }: { card: CardDTO }) {
  const kit = useWantToReadKit();
  if (!kit?.active || card.id <= 0 || card.is_dummy) return null;
  const saved = kit.isSaved(card.id);
  const aria = readLaterAria(saved);
  return (
    <button
      type="button"
      className={saved ? "urlater is-on" : "urlater"}
      aria-pressed={aria.pressed}
      aria-label={aria.label}
      disabled={kit.isBusy(card.id)}
      onClick={(e) => {
        e.preventDefault();
        e.stopPropagation();
        kit.toggle(card);
      }}
    >
      <svg viewBox="0 0 16 16" aria-hidden="true">
        <path
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          strokeLinecap="round"
          strokeLinejoin="round"
          d={saved ? "M3.4 8.2 6.6 11.4 12.6 4.6" : "M8 3.2v9.6M3.2 8h9.6"}
        />
      </svg>
    </button>
  );
}

function PromptBand({ prompt }: { prompt?: PromptDTO }) {
  if (!prompt?.title?.trim()) return null;
  const body = decode((prompt.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  const arena = String(getWpBootstrap().arenaUrl || homeUrl("writing-arena/"));
  const viewHref = prompt.has_active ? prompt.url || arena : prompt.prompt_url || prompt.past_url || prompt.url || arena;
  const pid = Number(prompt.prompt_id) || 0;
  const writeHref = prompt.has_active || pid > 0
    ? `${arena}${arena.includes("?") ? "&" : "?"}hw_arena_view=write${pid > 0 ? `&hw_arena_prompt=${pid}` : ""}`
    : "";
  const tag = decode(prompt.theme || "");
  const entries = Math.max(0, Math.round(Number(prompt.participants) || 0));
  const timeLeft = decode((prompt.time_remaining || "").trim());
  return (
    <div className="pcol">
      <div className="pc1">
        <h2 className="cst">Weekly prompt</h2>
        {tag ? <span className="ptag">{tag}</span> : null}
      </div>
      <h3 className="ptitle">{decode(prompt.title)}</h3>
      {body && !/will appear here soon/i.test(body) ? <p className="pexcerpt">{body}</p> : null}
      {(entries > 0 || timeLeft) && (
        <div className="ppulse">
          {entries > 0 ? <span>{entries} {entries === 1 ? "entry" : "entries"}</span> : null}
          {entries > 0 && timeLeft ? <span className="dot" aria-hidden="true">·</span> : null}
          {timeLeft ? <span>{timeLeft}</span> : null}
        </div>
      )}
      {(writeHref || viewHref) && (
        <div className="pb3">
          {writeHref ? <a className="pbtn" href={writeHref}>Write to this prompt</a> : null}
          {viewHref ? <a className="plk" href={viewHref}>View prompt<Arrow /></a> : null}
        </div>
      )}
    </div>
  );
}

export function PromptUpdatesSplit({
  prompt,
  all,
  followed,
  loggedIn,
  loginUrl,
}: {
  prompt?: PromptDTO;
  all: UpdateCard[];
  followed: UpdateCard[];
  loggedIn: boolean;
  loginUrl: string;
}) {
  const [tab, setTab] = useState<"all" | "following">("all");
  const hasPrompt = Boolean(prompt?.title?.trim());
  if (!all.length && !followed.length && !hasPrompt) return null;
  const items = tab === "following" ? followed : all;
  return (
    <section className="sec cin-split" id="upd" aria-label="Latest updates and weekly prompt">
      <div className="cin-split__updates ul">
        <div className="sh csh">
          <h2 className="st cst">Latest updates</h2>
          <div className="cin-split__updates-tools cshr">
            <div className="seg clay" role="group" aria-label="Filter latest updates">
              <button type="button" className={tab === "all" ? "on" : undefined} aria-pressed={tab === "all"} onClick={() => setTab("all")}>All</button>
              <button
                type="button"
                className={tab === "following" ? "on" : undefined}
                aria-pressed={tab === "following"}
                onClick={() => {
                  if (!loggedIn) {
                    window.location.href = loginUrl || "/wp-login.php";
                    return;
                  }
                  setTab("following");
                }}
              >
                Following
              </button>
            </div>
            <Lnk href={exploreUrl()} label="See all" />
          </div>
        </div>
        <div className="ublk">
          {!items.length ? (
            <p className="u-empty">{tab === "following" ? "No updates from followed stories." : "No updates yet."}</p>
          ) : (
            <div className="ulist ugrid2">
              {items.slice(0, 6).map((s) => (
                <div className="u8" key={s.id}>
                  <a className="uth ccv th" href={s.chapter_url || s.url} aria-label={decode(s.title)}>
                    <CoverFace s={s} w={56} />
                  </a>
                  <div className="um m">
                    <a className="ut t" href={s.url}>{decode(s.title)}</a>
                    {(s.last_chapter || s.updated_label) && (
                      <div className="u-meta">
                        {s.last_chapter ? <a className="uc c" href={s.chapter_url || s.url}>{tidyCaps(decode(s.last_chapter))}</a> : null}
                        {s.updated_label ? <time className="uc udate" title={s.updated_title || undefined}>{s.updated_label}</time> : null}
                      </div>
                    )}
                  </div>
                  <ReadLaterButton card={s} />
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
      {hasPrompt ? <div className="cin-split__prompt"><PromptBand prompt={prompt} /></div> : null}
    </section>
  );
}
