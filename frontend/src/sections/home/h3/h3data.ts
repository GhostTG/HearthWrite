/**
 * H3 home: payload types and pure helpers (spine sizing, short titles, seeded layout).
 * Mirrors PHP hw_home_h3_extend_payload() and the mockup generator (cspine.py / r10.py).
 */
import type { CardDTO } from "../../../types/card";

export type H3Spine = { img: string; flat: string; dom: string; panel: string; tc: "gilt" | "ink"; busy: number };

export type H3Story = {
  id: number;
  title: string;
  author: string;
  author_id: number;
  url: string;
  cover: string;
  genre: string;
  genres: { slug: string; name: string }[];
  excerpt: string;
  readers: number;
  views: number;
  views_7d: number;
  words: number;
  published_ts: number;
  slug: string;
  spine: H3Spine | null;
  cloth: [string, string];
};

export type H3HeroMeta = {
  opened: boolean;
  chapter: string;
  pct: number;
  left: string;
  read_url: string;
  /** Published chapter count for the details strip (0 = hide Length). */
  chapter_count?: number;
  /** Reader library status (`want_to_read` | `currently_reading` | … | `none`). */
  status?: string;
};

export type H3Genre = { slug: string; name: string; views: number; stories: number; url: string; top: number; flats: number[] };

export type H3AuthorSet = { author_id: number; name: string; url: string; stories: number; reads: number; ids: number[] };

export type H3Payload = {
  stories: Record<string, H3Story>;
  order: number[];
  hero: number[];
  hero_meta: Record<string, H3HeroMeta>;
  opened: number[];
  genres: { window: "7d" | "all"; items: H3Genre[] };
  authors: H3AuthorSet[];
  follow: Record<string, { followable: boolean; following: boolean }>;
  logged_in: boolean;
  login_url: string;
  genres_url: string;
  boost_help_url: string;
  footer: { label: string; url: string }[];
};

export function decode(raw?: string | null): string {
  const s = String(raw ?? "");
  if (!s.includes("&") || typeof document === "undefined") return s;
  const el = document.createElement("textarea");
  el.innerHTML = s;
  return el.value;
}

export function esc(s: string | number): string {
  return String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c] as string);
}

export function real<T extends { id?: number; is_dummy?: boolean }>(list?: T[] | null): T[] {
  return (list ?? []).filter((s) => s && !s.is_dummy && Number(s.id) > 0);
}

export function isRealCover(url?: string | null): boolean {
  const u = (url || "").trim().toLowerCase();
  if (!u) return false;
  // Keep in sync with roomFormat.isRealCover + Room procedural shelf SVGs.
  const needles = [
    "placeholder",
    "nocover",
    "no-cover",
    "generic-book",
    "via.placeholder.com",
    "placehold.co",
    "placekitten.com",
    "picsum.photos",
    "hw-room-covers",
    "hw_room_cover",
  ];
  return !needles.some((n) => u.includes(n));
}

/** Deterministic PRNG (mulberry32) so layouts are stable between renders and visits. */
export function rng(seed: number): () => number {
  let a = seed >>> 0 || 1;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

export function randInt(r: () => number, lo: number, hi: number): number {
  return lo + Math.floor(r() * (hi - lo + 1));
}

export function hashStr(s: string): number {
  let h = 2166136261;
  for (let i = 0; i < s.length; i += 1) {
    h ^= s.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return h >>> 0;
}

/** SHORT table from cspine.py (+ "Doctor Moreau" from r10.py). */
const SHORT: Record<string, string> = {
  "The Thirty-Nine Steps": "The 39 Steps",
  "The Strange Case of Dr Jekyll and Mr Hyde": "Jekyll and Hyde",
  "Strange Case of Dr Jekyll and Mr Hyde": "Jekyll and Hyde",
  "The Strange Case of Dr. Jekyll and Mr. Hyde": "Jekyll and Hyde",
  "Alice's Adventures in Wonderland": "Alice in Wonderland",
  "Alice’s Adventures in Wonderland": "Alice in Wonderland",
  "Around the World in Eighty Days": "Eighty Days",
  "The Count of Monte Cristo": "Monte Cristo",
  "The Picture of Dorian Gray": "Dorian Gray",
  "The Adventures of Tom Sawyer": "Tom Sawyer",
  "Through the Looking-Glass": "Looking-Glass",
  "The Island of Doctor Moreau": "Doctor Moreau",
};

export function shortTitle(t: string): string {
  return SHORT[t] || t;
}

export type SpineSpec = {
  cls: string;
  style: Record<string, string>;
  fs: number;
  title: string;
  coverless: boolean;
  fg?: string;
};

/** cspine() / anyspine() sizing rules. */
export function spineSpec(s: H3Story, w: number, h: number): SpineSpec {
  const full = decode(s.title);
  if (s.spine) {
    const busy = s.spine.busy > 34;
    const avail = h * (busy ? 0.6 : 0.74);
    let t = full;
    if (t.length * 0.78 * Math.min(w * 0.4, 15) > avail && SHORT[t]) t = SHORT[t];
    const fs = Math.max(8.5, Math.min(w * 0.4, 15, avail / (t.length * 0.78)));
    return {
      cls: `cs ${s.spine.tc}${busy ? " pnl" : ""}`,
      style: {
        "--img": `url("${s.spine.img}")`,
        "--pc": s.spine.panel,
        "--dom": s.spine.dom,
        width: `${w}px`,
        height: `${h}px`,
      },
      fs,
      title: t,
      coverless: false,
    };
  }
  const [bg, fg] = s.cloth;
  const t = shortTitle(full);
  const fs = Math.max(8.5, Math.min(w * 0.38, 14, (h * 0.72) / (t.length * 0.78)));
  return {
    cls: "cs gilt csx",
    style: { "--dom": bg, "--fg": fg, width: `${w}px`, height: `${h}px` },
    fs,
    title: t,
    coverless: true,
    fg,
  };
}

/** Same spine as an HTML string (the hero carousel swaps markup like the mockup's h3.js). */
export function spineHtml(s: H3Story, w: number, h: number, rib: boolean): string {
  const sp = spineSpec(s, w, h);
  const style = Object.entries(sp.style)
    .map(([k, v]) => `${k}:${v}`)
    .join(";");
  const bands = sp.coverless
    ? '<i class="bd" style="top:14px"></i><i class="bd" style="top:19px"></i><i class="bd" style="bottom:16px"></i>'
    : '<i class="lab"></i>';
  return `<div class="${sp.cls}" style="${esc(style)}"><i class="face"></i>${bands}<b style="font-size:${sp.fs.toFixed(1)}px">${esc(sp.title)}</b>${rib ? '<span class="rib"></span>' : ""}</div>`;
}

/** Most boosted flat colours (nb.py FLATC). */
export const FLATC: [string, string][] = [
  ["#24384f", "#efd9a8"],
  ["#3d4b52", "#e9dfc8"],
  ["#5a1c18", "#f0cf98"],
  ["#4a5636", "#efe4c4"],
  ["#7d2419", "#f3d39a"],
];

/** Genre pedestal cloth: #3b2a22 (cool) → #9a4624 (warm) by sqrt(views/max). */
export function heat(v: number, max: number): string {
  const t = max > 0 ? Math.sqrt(Math.max(0, v) / max) : 0;
  const a = [0x9a, 0x46, 0x24];
  const b = [0x3b, 0x2a, 0x22];
  return `#${b.map((x, i) => Math.round(x + (a[i] - x) * t).toString(16).padStart(2, "0")).join("")}`;
}

export function stackH(v: number, max: number): number {
  return Math.round(50 + 112 * Math.sqrt(max > 0 ? Math.max(0, v) / max : 0));
}

export function countLine(n: number, one: string, many = `${one}s`): string {
  const v = Math.max(0, Math.round(Number(n) || 0));
  return `${v.toLocaleString("en-US")} ${v === 1 ? one : many}`;
}

export function cardFromStory(s: H3Story): CardDTO {
  return {
    id: s.id,
    title: s.title,
    url: s.url,
    cover: s.cover,
    author: s.author,
    genre: s.genre,
    rating: 0,
    readers: s.readers,
    views: s.views,
    excerpt: s.excerpt,
    genres: s.genres.map((g) => g.name),
  };
}

/** How many fixed-width items fit in `avail` px (no clipping mid-book). */
export function fitCount(avail: number, itemW: number, gap: number, total: number, reserved = 0): number {
  if (!(avail > 0)) return total;
  let n = total;
  while (n > 1 && reserved + n * itemW + (n - 1) * gap > avail) n -= 1;
  return n;
}

const SMALL = new Set(["a", "an", "and", "as", "at", "but", "by", "for", "in", "of", "on", "or", "the", "to", "with"]);
/** Shouting chapter names from imported texts ("XXII. — THE MAN ALONE.") read in title case; roman numerals stay. */
export function tidyCaps(s: string): string {
  const letters = s.replace(/[^A-Za-z]/g, "");
  if (letters.length < 4 || letters !== letters.toUpperCase()) {
    // Mixed strings: only fix all-caps runs after a dash ("Parade Song — ELEPHANTS OF THE GUN TEAMS").
    return s.replace(/([—–-]\s*)([A-Z][A-Z'’ ,.!?]{3,})$/u, (_m, d: string, run: string) => d + tidyCaps(run));
  }
  return s.replace(/[A-Za-z'’]+/g, (w: string, at: number) => {
    const before = s.slice(0, at).trimEnd();
    const first = before === "" || /[—–\-:.]$/.test(before);
    if (/^[IVXLCDM]+$/.test(w) && w.length <= 6 && w !== "I") return w;
    const l = w.toLowerCase();
    return !first && SMALL.has(l) ? l : l.charAt(0).toUpperCase() + l.slice(1);
  });
}
