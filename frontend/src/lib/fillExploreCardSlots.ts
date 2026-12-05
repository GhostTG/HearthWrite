import type { CardDTO } from "../types/card";
import type { ExploreItem, ExploreStoriesPayload } from "../types/explore";
import { applyRoomExploreSlots } from "./roomCardSlots";
import { exploreRoomPadRequested } from "./roomUi";

function dummyCover(from: string, mid: string, to: string): string {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="480" height="720" viewBox="0 0 480 720"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${from}"/><stop offset=".55" stop-color="${mid}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs><rect width="480" height="720" fill="url(#g)"/><rect x="22" y="22" width="436" height="676" rx="18" fill="none" stroke="#ead6c2" stroke-width="1.25" opacity=".28"/><circle cx="240" cy="248" r="78" fill="none" stroke="#ead6c2" stroke-width="1.2" opacity=".2"/><path d="M108 528h264" stroke="#ead6c2" stroke-width="1.1" opacity=".18"/></svg>`;
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
}

const DUMMY_CARDS: CardDTO[] = [
  {
    id: -901,
    title: "Emberlight Archive",
    url: "#",
    cover: dummyCover("#1d2a22", "#3d5a40", "#0f1612"),
    author: "Liora Venn",
    genre: "Fantasy",
    rating: 4.8,
    readers: 1280,
    views: 9400,
    excerpt: "When the last lantern goes out, an archivist discovers the town's weather was borrowed on purpose.",
    tags: ["Cozy", "Slow burn"],
    is_dummy: true,
  },
  {
    id: -902,
    title: "Rain on Quiet Street",
    url: "#",
    cover: dummyCover("#243040", "#4a6178", "#121820"),
    author: "Mara Ellison",
    genre: "Drama",
    rating: 4.5,
    readers: 980,
    views: 7200,
    excerpt: "Neighbors trade umbrellas, secrets, and second chances during the longest storm of the year.",
    tags: ["Slice of life", "Found family"],
    is_dummy: true,
  },
  {
    id: -903,
    title: "Night Market Lanterns",
    url: "#",
    cover: dummyCover("#2a2622", "#5c5348", "#141210"),
    author: "Cedric Holt",
    genre: "Mystery",
    rating: 4.7,
    readers: 1540,
    views: 11200,
    excerpt: "Every midnight market sells one memory back — if you can pay what it costs.",
    tags: ["Atmospheric", "Twisty"],
    is_dummy: true,
  },
  {
    id: -904,
    title: "Glass Rain",
    url: "#",
    cover: dummyCover("#1a3034", "#3d6a70", "#0e1618"),
    author: "Sable Quinn",
    genre: "Sci-Fi",
    rating: 4.4,
    readers: 1110,
    views: 8600,
    excerpt: "Orbital debris falls like weather, and a station mechanic keeps patching the sky.",
    tags: ["Hard sci-fi", "Tense"],
    is_dummy: true,
  },
  {
    id: -905,
    title: "Hearthside Duelists",
    url: "#",
    cover: dummyCover("#3a2428", "#7a4a52", "#1a1012"),
    author: "Ryn Calder",
    genre: "Adventure",
    rating: 4.6,
    readers: 1320,
    views: 10100,
    excerpt: "Two duelists share a boarding house, a ledger of grudges, and one last season to settle.",
    tags: ["Rivals", "Found family"],
    is_dummy: true,
  },
  {
    id: -906,
    title: "Copper & Cinders",
    url: "#",
    cover: dummyCover("#2c2a28", "#5a534c", "#161412"),
    author: "Nell Ashford",
    genre: "Romance",
    rating: 4.9,
    readers: 2100,
    views: 15800,
    excerpt: "A forge apprentice and a cartographer map a city that rearranges itself after every argument.",
    tags: ["Slow burn", "Wholesome"],
    is_dummy: true,
  },
  {
    id: -907,
    title: "The Soft Apocalypse",
    url: "#",
    cover: dummyCover("#2a2230", "#554868", "#141018"),
    author: "Ivy Marrow",
    genre: "Horror",
    rating: 4.3,
    readers: 870,
    views: 6400,
    excerpt: "The end of the world arrives as polite letters, warm meals, and doors that lock themselves.",
    tags: ["Quiet horror", "Psychological"],
    is_dummy: true,
  },
  {
    id: -908,
    title: "Courier of Small Fires",
    url: "#",
    cover: dummyCover("#22281d", "#4a5a3a", "#10140e"),
    author: "Theo Bramble",
    genre: "Fantasy",
    rating: 4.6,
    readers: 1190,
    views: 8800,
    excerpt: "Delivering embers between villages means never staying long enough to call anywhere home.",
    tags: ["Journey", "Bittersweet"],
    is_dummy: true,
  },
];

function toExploreItem(card: CardDTO, rank: number): ExploreItem {
  return {
    id: card.id,
    title: card.title,
    url: card.url,
    rating_weighted: card.rating,
    readers: card.readers,
    views: card.views,
    chapter_count: 0,
    follow_count: 0,
    reader_status: "none",
    is_want_to_read: 0,
    sort_context: "momentum",
    rank,
    card: {
      ...card,
      genres: card.genres?.length ? card.genres : [card.genre],
      recommend_percent: card.recommend_percent ?? 80 + (rank % 15),
    },
  };
}

function shouldPreviewFill(payload: ExploreStoriesPayload): boolean {
  if (payload.flags?.preview_fill) return true;
  if (typeof window === "undefined") return false;
  const host = window.location.hostname;
  return host === "localhost" || host === "127.0.0.1" || host.endsWith(".local");
}

/** Pad Explore results with presentation-only dummy cards on local/preview. */
export function fillExploreCardSlots(
  payload: ExploreStoriesPayload,
  target = 24,
): ExploreStoriesPayload {
  if (!shouldPreviewFill(payload) && !exploreRoomPadRequested()) {
    return applyRoomExploreSlots(payload);
  }

  const catalogTotal = payload.pagination?.total ?? 0;
  const catalogPages = payload.pagination?.total_pages ?? 1;
  const items = [...(payload.items ?? [])];
  let rank = items.length;
  let cursor = 0;
  while (items.length < target && cursor < DUMMY_CARDS.length * 4) {
    const base = DUMMY_CARDS[cursor % DUMMY_CARDS.length];
    const cycle = Math.floor(cursor / DUMMY_CARDS.length);
    rank += 1;
    items.push(
      toExploreItem(
        {
          ...base,
          id: base.id - cycle * 100,
          title: cycle > 0 ? `${base.title} (${cycle + 1})` : base.title,
        },
        rank,
      ),
    );
    cursor += 1;
  }

  const total = Math.max(payload.pagination?.total ?? 0, items.length);
  return applyRoomExploreSlots({
    ...payload,
    items,
    pagination: {
      page: payload.pagination?.page ?? 1,
      per_page: payload.pagination?.per_page ?? target,
      total,
      total_pages: Math.max(payload.pagination?.total_pages ?? 1, Math.ceil(total / (payload.pagination?.per_page || target))),
    },
    flags: {
      ...(payload.flags ?? {}),
      preview_fill: true,
      catalog_total: catalogTotal,
      catalog_pages: catalogPages,
    },
  });
}
