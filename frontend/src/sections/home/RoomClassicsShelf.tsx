import { useEffect, useId, useMemo, useState, type CSSProperties, type ReactNode } from "react";
import { hwBootUrl } from "../../lib/siteHref";
import { useRoomWall } from "./roomWallContext";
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

/** Mockup r5 cloth order (Austen, Gatsby, Alice, Dracula, …) as spine tokens. */
const CLOTH = [7, 1, 3, 4, 5, 9, 1, 0, 11];
const GOLD = "var(--hw-room-flame-4)";
const GOLD2 = "var(--hw-spine-2)";

/** Title split into up to three stamped lines, as on the mockup boards. */
function titleLines(title: string): string[] {
  const words = title.replace(/\s+/g, " ").trim().split(" ");
  const lines: string[] = [];
  let cur = "";
  for (const w of words) {
    if (cur && (cur + " " + w).length > 11) {
      lines.push(cur);
      cur = w;
    } else cur = cur ? `${cur} ${w}` : w;
  }
  if (cur) lines.push(cur);
  if (lines.length > 3) {
    const head = lines.slice(0, 2);
    head.push(`${lines.slice(2).join(" ").slice(0, 10)}…`);
    return head;
  }
  return lines;
}

type Motif = "rings" | "fan" | "check" | "gothic" | "bolt" | "candle" | "waves" | "four" | "dial" | "plain";

function normTitle(title: string): string {
  return title
    .toLowerCase()
    .normalize("NFKD")
    .replace(/[\u0300-\u036f]/g, "")
    .replace(/[^a-z0-9 ]+/g, " ")
    .replace(/^(the|a|an) /, "")
    .replace(/\s+/g, " ")
    .trim();
}

/** r5's nine books, by normalized title (leading article dropped). */
const MOTIFS: [string, Motif, number][] = [
  ["pride and prejudice", "rings", 7],
  ["great gatsby", "fan", 1],
  ["alice", "check", 3],
  ["dracula", "gothic", 4],
  ["frankenstein", "bolt", 5],
  ["jane eyre", "candle", 9],
  ["moby dick", "waves", 1],
  ["little women", "four", 0],
  ["time machine", "dial", 11],
];

/** Motif and cloth for a title; unknown titles get a neutral emblem and a cloth from the title. */
function bindingFor(title: string): { motif: Motif; cloth: number } {
  const t = normTitle(title);
  const hit = MOTIFS.find(([key]) => t === key || t.startsWith(`${key} `) || (key === "alice" && t.startsWith("alice")));
  if (hit) return { motif: hit[1], cloth: hit[2] };
  let h = 0;
  for (let i = 0; i < t.length; i += 1) h = (h * 31 + t.charCodeAt(i)) >>> 0;
  return { motif: "plain", cloth: CLOTH[h % CLOTH.length] };
}

/** One simple gold emblem per book (ported from r5.py classic_cover motifs). */
function emblem(motif: Motif): ReactNode {
  const g = GOLD;
  switch (motif) {
    case "rings":
      return (
        <g fill="none" stroke={g} strokeWidth="2">
          <circle cx="88" cy="196" r="20" />
          <circle cx="112" cy="196" r="20" />
        </g>
      );
    case "fan":
      return (
        <g stroke={g} fill="none">
          {Array.from({ length: 16 }, (_, i) => {
            const a = ((180 + i * 12) * Math.PI) / 180;
            return <path key={i} d={`M100 230 L${(100 + 70 * Math.cos(a)).toFixed(1)} ${(230 + 70 * Math.sin(a)).toFixed(1)}`} strokeWidth="1.4" />;
          })}
          <path d="M30 230 A70 70 0 0 1 170 230" strokeWidth="2" />
          <circle cx="100" cy="230" r="10" fill={g} stroke="none" />
        </g>
      );
    case "check":
      return (
        <g stroke={g} strokeWidth="0.8">
          {Array.from({ length: 16 }, (_, i) => (
            <rect key={i} x={70 + (i % 4) * 15} y={170 + Math.floor(i / 4) * 15} width="15" height="15" fill={(i + Math.floor(i / 4)) % 2 === 0 ? g : "none"} />
          ))}
        </g>
      );
    case "gothic":
      return (
        <g>
          <path d="M76 236 V196 Q76 162 100 150 Q124 162 124 196 V236Z" fill="none" stroke={g} strokeWidth="2" />
          <path d="M106 178 A12 12 0 1 1 96 166 A9 9 0 1 0 106 178Z" fill={g} />
        </g>
      );
    case "bolt":
      return <path d="M108 150 L84 200 L100 200 L90 244 L120 186 L104 186 L116 150Z" fill={g} />;
    case "candle":
      return (
        <g>
          <path d="M72 240 V194 Q72 164 100 156 Q128 164 128 194 V240" fill="none" stroke={g} strokeWidth="1.6" />
          <rect x="95" y="200" width="10" height="34" fill={g} />
          <path d="M100 178 C106 188 106 192 100 198 C94 192 94 188 100 178Z" fill={g} />
        </g>
      );
    case "waves":
      return (
        <g fill="none" stroke={g} strokeWidth="1.5">
          {Array.from({ length: 5 }, (_, i) => (
            <path key={i} d={`M40 ${190 + i * 12} q15 -10 30 0 t30 0 t30 0 t30 0`} opacity={1 - i * 0.15} />
          ))}
        </g>
      );
    case "four":
      return (
        <g fill={g}>
          {[[0, -22], [22, 0], [0, 22], [-22, 0]].map(([dx, dy]) => (
            <path key={`${dx}${dy}`} d={`M${100 + dx} ${200 + dy} m0 -12 l8 12 l-8 12 l-8 -12z`} />
          ))}
        </g>
      );
    case "dial":
      return (
        <g fill="none" stroke={g}>
          <circle cx="100" cy="200" r="34" strokeWidth="2" />
          <circle cx="100" cy="200" r="26" strokeWidth="0.8" />
          {Array.from({ length: 12 }, (_, i) => {
            const a = (i * 30 * Math.PI) / 180;
            return <line key={i} x1={(100 + 26 * Math.cos(a)).toFixed(1)} y1={(200 + 26 * Math.sin(a)).toFixed(1)} x2={(100 + 32 * Math.cos(a)).toFixed(1)} y2={(200 + 32 * Math.sin(a)).toFixed(1)} strokeWidth="1.4" />;
          })}
          <path d="M100 200 V180 M100 200 L114 208" strokeWidth="2" />
        </g>
      );
    default:
      // Neutral fleuron: a lozenge between two rules.
      return (
        <g>
          <path d="M60 200 H86 M114 200 H140" stroke={g} strokeWidth="1.4" />
          <path d="M100 186 L112 200 L100 214 L88 200Z" fill="none" stroke={g} strokeWidth="1.6" />
          <circle cx="100" cy="200" r="3.5" fill={g} />
        </g>
      );
  }
}

/**
 * Gold-stamped cloth board (r5 classic_cover). A real cover is tipped in as a
 * framed plate on the board, so every book still reads as a bound volume.
 */
function ClothBoard({ k, title, author, cover, uid }: { k: number; title: string; author: string; cover?: string; uid: string }) {
  const { motif, cloth } = bindingFor(title);
  const lines = titleLines(title);
  const longest = Math.max(...lines.map((l) => l.length));
  const fs = longest <= 9 ? 22 : longest <= 12 ? 18 : 15.5;
  const grain = `hwClGrain${uid}${k}`;
  const vig = `hwClVig${uid}${k}`;
  const clip = `hwClPlate${uid}${k}`;
  return (
    <svg className="hw-room-cbook__svg" viewBox="0 0 200 300" preserveAspectRatio="none" aria-hidden="true" focusable="false">
      <defs>
        <filter id={grain}>
          <feTurbulence type="fractalNoise" baseFrequency=".9 .5" numOctaves="2" seed={k + 3} />
          <feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 .55 0" />
        </filter>
        <radialGradient id={vig} cx=".5" cy=".4" r=".8">
          <stop offset="0" stopColor="var(--hw-room-lamp-hi)" stopOpacity=".10" />
          <stop offset="1" stopColor="var(--hw-room-near)" stopOpacity=".45" />
        </radialGradient>
        <clipPath id={clip}>
          <rect x="30" y="34" width="140" height="212" rx="1" />
        </clipPath>
      </defs>
      <rect width="200" height="300" fill={`var(--hw-spine-${cloth})`} />
      <rect width="200" height="300" filter={`url(#${grain})`} opacity=".6" />
      <rect width="200" height="300" fill={`url(#${vig})`} />
      <rect x="10" y="10" width="180" height="280" fill="none" stroke={GOLD2} strokeWidth="1.6" />
      <rect x="15" y="15" width="170" height="270" fill="none" stroke={GOLD2} strokeWidth=".6" />
      <path d="M100 22 l5 5 l-5 5 l-5 -5z M100 268 l5 5 l-5 5 l-5 -5z" fill={GOLD} />
      {cover ? (
        <g>
          <image href={cover} x="30" y="34" width="140" height="212" preserveAspectRatio="xMidYMid slice" clipPath={`url(#${clip})`} />
          <rect x="30" y="34" width="140" height="212" fill={`url(#${vig})`} opacity=".55" />
          <rect x="27" y="31" width="146" height="218" fill="none" stroke={GOLD} strokeWidth="1.6" />
          <rect x="30" y="34" width="140" height="212" fill="none" stroke="var(--hw-room-near)" strokeOpacity=".5" strokeWidth="1" />
        </g>
      ) : (
        <g>
          {lines.map((l, i) => (
            <text key={i} x="100" y={(70 + i * fs * 1.12).toFixed(1)} textAnchor="middle" className="hw-room-cbook__title" style={{ fontSize: `${fs}px` }} fill={GOLD}>
              {l}
            </text>
          ))}
          {emblem(motif)}
        </g>
      )}
      <text x="100" y="262" textAnchor="middle" className="hw-room-cbook__author" fill={GOLD} opacity=".9">
        {author.toUpperCase().slice(0, 26)}
      </text>
    </svg>
  );
}

/**
 * Old-library bookcase of stories hw_story_is_classic() already marked.
 * Ported from mockup r5 (crown, plaque, rosette blocks, reeded posts, picture
 * light, shelf, plinth with paper labels). Hidden when the route returns nothing.
 */
export function RoomClassicsShelf({ restHome, restNonce }: RoomClassicsShelfProps) {
  const titleId = useId();
  const uid = useId().replace(/:/g, "");
  const phone = usePhone();
  const wall = useRoomWall();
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
        <div className={`hw-room-classics__case${wall ? " hw-room-classics__case--wall" : ""}`} style={{ "--hw-cl-n": String(phone ? 5 : 9) } as CSSProperties}>
          {wall ? (
            /* Wall: the shelf is a level of the library wall, not a case; only the plaque stays. */
            <span className="hw-room-classics__plaque hw-room-classics__plaque--wall" aria-hidden="true">
              <i className="hw-room-classics__pin hw-room-classics__pin--l" />
              <span>The Classics</span>
              <i className="hw-room-classics__pin hw-room-classics__pin--r" />
            </span>
          ) : (
            <>
              <div className="hw-room-classics__crown" aria-hidden="true">
                <span className="hw-room-classics__c1" />
                <span className="hw-room-classics__c2" />
                <span className="hw-room-classics__c3" />
                <span className="hw-room-classics__plaque">
                  <i className="hw-room-classics__pin hw-room-classics__pin--l" />
                  <span>The Classics</span>
                  <i className="hw-room-classics__pin hw-room-classics__pin--r" />
                </span>
              </div>
              <span className="hw-room-classics__stile hw-room-classics__stile--l" aria-hidden="true" />
              <span className="hw-room-classics__stile hw-room-classics__stile--r" aria-hidden="true" />
              <span className="hw-room-classics__block hw-room-classics__block--tl" aria-hidden="true" />
              <span className="hw-room-classics__block hw-room-classics__block--tr" aria-hidden="true" />
              <span className="hw-room-classics__plinth-block hw-room-classics__plinth-block--l" aria-hidden="true" />
              <span className="hw-room-classics__plinth-block hw-room-classics__plinth-block--r" aria-hidden="true" />
              <span className="hw-room-classics__base" aria-hidden="true" />
            </>
          )}
          {wall ? null : (
            <svg className="hw-room-classics__light" viewBox="0 0 900 40" preserveAspectRatio="xMidYMin meet" aria-hidden="true">
              <defs>
                <linearGradient id={brass} x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0" stopColor="var(--hw-spine-2)" />
                  <stop offset="0.5" stopColor="var(--hw-spine-6)" />
                  <stop offset="1" stopColor="var(--hw-room-desk-top)" />
                </linearGradient>
              </defs>
              <path d="M240 0 V14 Q240 22 252 24 H300 M660 0 V14 Q660 22 648 24 H600" stroke="var(--hw-spine-6)" strokeWidth="4" fill="none" />
              <rect x="150" y="20" width="600" height="13" rx="6.5" fill={`url(#${brass})`} />
              <rect x="156" y="31" width="588" height="3" rx="1.5" fill="var(--hw-room-lamp-hi)" />
              <rect x="156" y="22" width="588" height="1.2" fill="var(--hw-room-lamp-hi)" opacity=".35" />
            </svg>
          )}
          <div className="hw-room-classics__bay">
            <span className="hw-room-classics__wash" aria-hidden="true" />
            <div className="hw-room-classics__books" role="list">
              {shown.map((story, k) => (
                <div key={story.id} className="hw-room-classics__book" role="listitem">
                  <a className="hw-room-cbook" href={story.url} aria-label={`Read ${story.title}${story.author ? ` by ${story.author}` : ""}`}>
                    <span className="hw-room-cbook__in">
                      <span className="hw-room-cbook__pg" aria-hidden="true" />
                      <span className="hw-room-cbook__cv">
                        <ClothBoard k={k} title={story.title} author={story.author || ""} cover={story.cover || undefined} uid={uid} />
                      </span>
                      <span className="hw-room-cbook__sp" aria-hidden="true" />
                      <span className="hw-room-cbook__tp" aria-hidden="true" />
                      <span className="hw-room-cbook__ev" aria-hidden="true" />
                    </span>
                  </a>
                </div>
              ))}
            </div>
          </div>
          <div className="hw-room-classics__shelf" aria-hidden="true" />
          <div className="hw-room-classics__plinth">
            {shown.map((story) => (
              <p key={story.id} className="hw-room-classics__tag">
                <b>{surname(story.author || "Classic")}</b>
                {story.year ? <span>{story.year}</span> : null}
              </p>
            ))}
          </div>
        </div>
      )}
    </section>
  );
}
