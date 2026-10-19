import { useEffect, useId, useMemo, useState } from "react";
import { StoryBook } from "../../components/StoryBook";
import { hwBootUrl } from "../../lib/siteHref";
import { usePhone } from "../../phone";
import type { CardDTO } from "../../types/card";

type ClassicCard = CardDTO & { year?: number };

type RoomClassicsShelfProps = {
  restHome: string;
  restNonce?: string;
};

function surname(author: string): string {
  const parts = author.trim().split(/\s+/).filter(Boolean);
  return parts.length ? parts[parts.length - 1] : author;
}

function withTheme(url: string): string {
  const join = url.includes("?") ? "&" : "?";
  return `${url}${join}theme=classics`;
}

/**
 * Old-library bookcase of stories hw_story_is_classic() already marked.
 * Hidden when the classics route returns nothing.
 */
export function RoomClassicsShelf({ restHome, restNonce }: RoomClassicsShelfProps) {
  const titleId = useId();
  const uid = useId().replace(/:/g, "");
  const phone = usePhone();
  const [items, setItems] = useState<ClassicCard[]>([]);
  const [ready, setReady] = useState(false);
  const [genre, setGenre] = useState("all");
  const browse = withTheme(hwBootUrl("exploreUrl", "/explore/"));

  useEffect(() => {
    let cancel = false;
    const headers: Record<string, string> = { Accept: "application/json" };
    if (restNonce) headers["X-WP-Nonce"] = restNonce;
    const url = `${restHome.replace(/\/?$/, "")}/classics`;
    void fetch(url, { credentials: "include", headers })
      .then(async (res) => {
        if (!res.ok) throw new Error(String(res.status));
        return (await res.json()) as { items?: ClassicCard[] };
      })
      .then((data) => {
        if (cancel) return;
        const next = Array.isArray(data.items) ? data.items : [];
        setItems(next.filter((item) => item && item.id > 0 && !item.is_dummy));
        setReady(true);
      })
      .catch(() => {
        if (!cancel) setReady(true);
      });
    return () => {
      cancel = true;
    };
  }, [restHome, restNonce]);

  const genres = useMemo(() => {
    const map = new Map<string, string>();
    for (const story of items) {
      const label = (story.genre || "").trim();
      if (!label) continue;
      const key = label.toLowerCase();
      if (!map.has(key)) map.set(key, label);
    }
    return [...map.values()].sort((a, b) => a.localeCompare(b)).slice(0, 3);
  }, [items]);

  const shown = useMemo(() => {
    const next = genre === "all"
      ? items
      : items.filter((story) => (story.genre || "").trim().toLowerCase() === genre);
    // The case holds one row: 9 on desktop (as in the mockup), 5 on phones.
    return next.slice(0, phone ? 5 : 9);
  }, [items, genre, phone]);

  if (!ready || items.length === 0) return null;

  const brass = `hwClassicBrass${uid}`;

  return (
    <section className="hw-room-classics" data-hw-section="home.classics" aria-labelledby={titleId}>
      <header className="hw-room-classics__head">
        <div>
          <p className="hw-room-kicker">From the archive</p>
          <h2 id={titleId} className="hw-room-title">
            Classic stories
          </h2>
          <p className="hw-room-sub">Public-domain novels, newly set for the hearth</p>
        </div>
        <div className="hw-room-classics__tools">
          {genres.length ? (
            <div className="hw-room-classics__chips" role="group" aria-label="Filter classics by genre">
              <button
                type="button"
                className={`hw-room-chip${genre === "all" ? " is-on" : ""}`}
                aria-pressed={genre === "all"}
                onClick={() => setGenre("all")}
              >
                All
              </button>
              {genres.map((label) => {
                const key = label.toLowerCase();
                return (
                  <button
                    key={key}
                    type="button"
                    className={`hw-room-chip${genre === key ? " is-on" : ""}`}
                    aria-pressed={genre === key}
                    onClick={() => setGenre(key)}
                  >
                    {label}
                  </button>
                );
              })}
            </div>
          ) : null}
          <a className="hw-room-viewall" href={browse}>
            Browse classics
          </a>
        </div>
      </header>

      {shown.length === 0 ? (
        <p className="hw-room-empty">No classics in this genre yet.</p>
      ) : (
        <div className="hw-room-classics__case">
          <span className="hw-room-classics__block hw-room-classics__block--tl" aria-hidden="true" />
          <span className="hw-room-classics__block hw-room-classics__block--tr" aria-hidden="true" />
          <span className="hw-room-classics__plinth-block hw-room-classics__plinth-block--l" aria-hidden="true" />
          <span className="hw-room-classics__plinth-block hw-room-classics__plinth-block--r" aria-hidden="true" />
          <div className="hw-room-classics__crown" aria-hidden="true">
            <span className="hw-room-classics__c1"><span className="hw-room-woodgrain" /></span>
            <span className="hw-room-classics__c2" />
            <span className="hw-room-classics__c3"><span className="hw-room-woodgrain" /></span>
            <span className="hw-room-classics__plaque"><span>The Classics</span></span>
          </div>
          <span className="hw-room-classics__stile hw-room-classics__stile--l" aria-hidden="true" />
          <span className="hw-room-classics__stile hw-room-classics__stile--r" aria-hidden="true" />
          <svg className="hw-room-classics__light" viewBox="0 0 900 80" aria-hidden="true">
            <defs>
              <linearGradient id={brass} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stopColor="var(--hw-room-lamp-mid)" />
                <stop offset="0.5" stopColor="var(--hw-room-wood)" />
                <stop offset="1" stopColor="var(--hw-room-desk-body)" />
              </linearGradient>
            </defs>
            <path d="M240 0 V14 Q240 22 252 24 H300" stroke="var(--hw-room-wood)" strokeWidth="4" fill="none" />
            <path d="M660 0 V14 Q660 22 648 24 H600" stroke="var(--hw-room-wood)" strokeWidth="4" fill="none" />
            <rect x="150" y="20" width="600" height="13" rx="6.5" fill={`url(#${brass})`} />
            <rect x="156" y="31" width="588" height="3" rx="1.5" fill="var(--hw-room-lamp-hi)" />
          </svg>
          <div className="hw-room-classics__bay">
            <span className="hw-room-woodgrain hw-room-woodgrain--v" aria-hidden="true" />
            <span className="hw-room-classics__wash" aria-hidden="true" />
            <div className="hw-room-classics__books" role="list">
              {shown.map((story) => (
                <div key={story.id} className="hw-room-classics__book" role="listitem">
                  <StoryBook
                    className="hw-room-face"
                    title={story.title}
                    url={story.url}
                    cover={story.cover}
                    ctaLabel="Read"
                  />
                </div>
              ))}
            </div>
          </div>
          <div className="hw-room-classics__shelf" aria-hidden="true">
            <span className="hw-room-woodgrain" />
          </div>
          <div className="hw-room-classics__plinth">
            <span className="hw-room-woodgrain" aria-hidden="true" />
            {shown.map((story) => (
              <p key={story.id} className="hw-room-classics__tag">
                <b>{surname(story.author || "Classic")}</b>
                {story.year ? <span>{story.year}</span> : null}
              </p>
            ))}
          </div>
          <span className="hw-room-classics__base" aria-hidden="true" />
        </div>
      )}
    </section>
  );
}
