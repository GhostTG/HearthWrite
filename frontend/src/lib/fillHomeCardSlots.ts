import { roomUiEnabled } from "./roomUi";
import type { CardDTO } from "../types/card";
import type { ContinueDTO, HomePayload } from "../types/home";
import { applyRoomHomeSlots } from "./roomCardSlots";

export const HOME_SLOT_TARGETS = {
  featured: 5,
  continue: 4,
  latest: 9,
  followed: 6,
  trending: 8,
  /** More than the 8 visible Popular cards so the rail can scroll. */
  popular: 14,
} as const;

type DummyStory = CardDTO & {
  last_chapter: string;
  last_hours: number;
  progress: number;
  updated_label: string;
};

function dummyCover(from: string, mid: string, to: string): string {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="480" height="720" viewBox="0 0 480 720"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${from}"/><stop offset=".55" stop-color="${mid}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs><rect width="480" height="720" fill="url(#g)"/><rect x="22" y="22" width="436" height="676" rx="18" fill="none" stroke="#ead6c2" stroke-width="1.25" opacity=".28"/><circle cx="240" cy="248" r="78" fill="none" stroke="#ead6c2" stroke-width="1.2" opacity=".2"/><path d="M108 528h264" stroke="#ead6c2" stroke-width="1.1" opacity=".18"/></svg>`;
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
}

const DUMMY_STORIES: DummyStory[] = [
  {
    id: -801,
    title: "Emberlight Preview",
    url: "#",
    cover: dummyCover("#1d2a22", "#3d5a40", "#0f1612"),
    author: "Liora Venn",
    genre: "Fantasy",
    rating: 4.8,
    readers: 1280,
    views: 9400,
    excerpt:
      "When the last lantern in the ward goes out, a reluctant archivist discovers the town's weather has been borrowed on purpose.",
    genres: ["Fantasy", "Mystery"],
    tags: ["Cozy", "Slow burn"],
    recommend_percent: 92,
    last_chapter: "Chapter 12",
    last_hours: 2,
    progress: 62,
    updated_label: "2 hours ago",
    is_dummy: true,
  },
  {
    id: -802,
    title: "Rain on the Quiet Street",
    url: "#",
    cover: dummyCover("#243040", "#4a6178", "#121820"),
    author: "Mara Ellison",
    genre: "Drama",
    rating: 4.5,
    readers: 980,
    views: 7200,
    excerpt: "Neighbors trade umbrellas, secrets, and second chances during the longest storm of the year.",
    genres: ["Drama", "Contemporary"],
    tags: ["Slice of life", "Found family"],
    recommend_percent: 86,
    last_chapter: "Chapter 8",
    last_hours: 26,
    progress: 41,
    updated_label: "Yesterday",
    is_dummy: true,
  },
  {
    id: -803,
    title: "Night Market Lanterns",
    url: "#",
    cover: dummyCover("#2a2622", "#5c5348", "#141210"),
    author: "Cedric Holt",
    genre: "Mystery",
    rating: 4.7,
    readers: 1540,
    views: 11200,
    excerpt: "Every midnight market sells one memory back to you — if you can pay what it costs.",
    genres: ["Mystery", "Fantasy"],
    tags: ["Atmospheric", "Twisty"],
    recommend_percent: 89,
    last_chapter: "Chapter 19",
    last_hours: 72,
    progress: 88,
    updated_label: "3 days ago",
    is_dummy: true,
  },
  {
    id: -804,
    title: "Glass Rain",
    url: "#",
    cover: dummyCover("#1a3034", "#3d6a70", "#0e1618"),
    author: "Sable Quinn",
    genre: "Sci-Fi",
    rating: 4.4,
    readers: 1110,
    views: 8600,
    excerpt: "Orbital debris falls like weather, and a station mechanic keeps patching the sky.",
    genres: ["Sci-Fi", "Thriller"],
    tags: ["Hard sci-fi", "Tense"],
    recommend_percent: 81,
    last_chapter: "Chapter 5",
    last_hours: 96,
    progress: 23,
    updated_label: "4 days ago",
    is_dummy: true,
  },
  {
    id: -805,
    title: "Olive Window",
    url: "#",
    cover: dummyCover("#3a2428", "#7a4a52", "#1a1012"),
    author: "Emberwright",
    genre: "Romance",
    rating: 4.6,
    readers: 1670,
    views: 12100,
    excerpt: "Two rival bookshop owners share a wall, a cat, and a shelf of unsent letters.",
    genres: ["Romance", "Comedy"],
    tags: ["Enemies to lovers", "Warm"],
    recommend_percent: 90,
    last_chapter: "Chapter 14",
    last_hours: 10,
    progress: 54,
    updated_label: "8 hours ago",
    is_dummy: true,
  },
  {
    id: -806,
    title: "Harbor Smoke",
    url: "#",
    cover: dummyCover("#2c2a28", "#5a534c", "#161412"),
    author: "Nessa Calder",
    genre: "Thriller",
    rating: 4.3,
    readers: 890,
    views: 6400,
    excerpt: "A ferry timetable hides a second city, and the night clerk is the only one keeping count.",
    genres: ["Thriller", "Mystery"],
    tags: ["Noir", "Slow burn"],
    recommend_percent: 84,
    last_chapter: "Chapter 3",
    last_hours: 5,
    progress: 17,
    updated_label: "5 hours ago",
    is_dummy: true,
  },
  {
    id: -807,
    title: "Copper Choir",
    url: "#",
    cover: dummyCover("#2a221c", "#6a4a32", "#14100c"),
    author: "Ilan Voss",
    genre: "Adventure",
    rating: 4.5,
    readers: 1020,
    views: 7100,
    excerpt: "A cartographer follows a hymn that only plays when the river forgets its banks.",
    genres: ["Adventure", "Fantasy"],
    tags: ["Quest", "Lyrical"],
    recommend_percent: 87,
    last_chapter: "Chapter 6",
    last_hours: 18,
    progress: 33,
    updated_label: "18 hours ago",
    is_dummy: true,
  },
  {
    id: -808,
    title: "Soft Knives",
    url: "#",
    cover: dummyCover("#241820", "#5a3048", "#120c10"),
    author: "Rhea Solenne",
    genre: "Horror",
    rating: 4.2,
    readers: 760,
    views: 5400,
    excerpt: "The boarding house serves kindness first, and the bill always comes due after dark.",
    genres: ["Horror", "Mystery"],
    tags: ["Gothic", "Quiet"],
    recommend_percent: 79,
    last_chapter: "Chapter 2",
    last_hours: 40,
    progress: 11,
    updated_label: "2 days ago",
    is_dummy: true,
  },
  {
    id: -809,
    title: "Candlewright",
    url: "#",
    cover: dummyCover("#2a2218", "#8a5a28", "#14100c"),
    author: "Tomas Wren",
    genre: "Fantasy",
    rating: 4.5,
    readers: 1120,
    views: 8100,
    excerpt: "Every wick remembers who lit it — and who blew it out.",
    genres: ["Fantasy", "Mystery"],
    tags: ["Hearth", "Craft"],
    recommend_percent: 88,
    last_chapter: "Chapter 9",
    last_hours: 11,
    progress: 44,
    updated_label: "11 hours ago",
    is_dummy: true,
  },
  {
    id: -810,
    title: "Ash Letters",
    url: "#",
    cover: dummyCover("#1c2428", "#3a5860", "#0c1214"),
    author: "Mira Holt",
    genre: "Drama",
    rating: 4.3,
    readers: 940,
    views: 6200,
    excerpt: "Unsent mail finds its way home through the chimney draft.",
    genres: ["Drama", "Romance"],
    tags: ["Epistolary", "Warm"],
    recommend_percent: 85,
    last_chapter: "Chapter 4",
    last_hours: 22,
    progress: 28,
    updated_label: "Yesterday",
    is_dummy: true,
  },
  {
    id: -811,
    title: "Bridge of Embers",
    url: "#",
    cover: dummyCover("#281818", "#704028", "#100c08"),
    author: "Kai Dorn",
    genre: "Adventure",
    rating: 4.6,
    readers: 1540,
    views: 9800,
    excerpt: "The river freezes only for those who still owe the fire a favor.",
    genres: ["Adventure", "Fantasy"],
    tags: ["Crossing", "Quest"],
    recommend_percent: 91,
    last_chapter: "Chapter 15",
    last_hours: 6,
    progress: 57,
    updated_label: "6 hours ago",
    is_dummy: true,
  },
  {
    id: -812,
    title: "Porcelain Tide",
    url: "#",
    cover: dummyCover("#182028", "#486878", "#0c1014"),
    author: "Elena Voss",
    genre: "Sci-Fi",
    rating: 4.4,
    readers: 1280,
    views: 8700,
    excerpt: "The colony's china remembers every storm the ocean forgot.",
    genres: ["Sci-Fi", "Drama"],
    tags: ["Colony", "Quiet"],
    recommend_percent: 84,
    last_chapter: "Chapter 7",
    last_hours: 30,
    progress: 39,
    updated_label: "30 hours ago",
    is_dummy: true,
  },
  {
    id: -813,
    title: "Hearth Tax",
    url: "#",
    cover: dummyCover("#222018", "#6a5430", "#12100c"),
    author: "Jonah Pike",
    genre: "Thriller",
    rating: 4.1,
    readers: 880,
    views: 5900,
    excerpt: "Someone is collecting warmth by the ounce — and the ledger is almost full.",
    genres: ["Thriller", "Mystery"],
    tags: ["Ledger", "Night"],
    recommend_percent: 80,
    last_chapter: "Chapter 3",
    last_hours: 15,
    progress: 19,
    updated_label: "15 hours ago",
    is_dummy: true,
  },
  {
    id: -814,
    title: "Lamplight Debt",
    url: "#",
    cover: dummyCover("#1a1814", "#5c4830", "#0e0c0a"),
    author: "Sera Quinn",
    genre: "Mystery",
    rating: 4.7,
    readers: 1710,
    views: 11200,
    excerpt: "The streetlamps blink in code — and only one clerk still knows the alphabet.",
    genres: ["Mystery", "Fantasy"],
    tags: ["City", "Cipher"],
    recommend_percent: 93,
    last_chapter: "Chapter 11",
    last_hours: 4,
    progress: 61,
    updated_label: "4 hours ago",
    is_dummy: true,
  },
];

function asCard(story: DummyStory): CardDTO {
  return {
    id: story.id,
    title: story.title,
    url: story.url,
    cover: story.cover,
    author: story.author,
    genre: story.genre,
    rating: story.rating,
    readers: story.readers,
    views: story.views,
    excerpt: story.excerpt,
    genres: story.genres,
    tags: story.tags,
    recommend_percent: story.recommend_percent,
    is_dummy: true,
  };
}

function asContinue(story: DummyStory): ContinueDTO {
  return {
    id: story.id,
    title: story.title,
    cover: story.cover,
    url: story.url,
    author: story.author,
    last_chapter: story.last_chapter,
    chapter_preview: "",
    last_hours: story.last_hours,
    progress: story.progress,
    is_dummy: true,
  };
}

function asUpdate(story: DummyStory): CardDTO {
  return {
    ...asCard(story),
    last_chapter: story.last_chapter,
    chapter_url: story.url,
    updated_label: story.updated_label,
  };
}

function padById<T extends { id?: number }>(rows: T[], extras: T[], target: number): T[] {
  const out = [...rows];
  if (out.length >= target) return out.slice(0, target);
  const seen = new Set(out.map((row) => row.id).filter((id): id is number => typeof id === "number" && id !== 0));
  for (const extra of extras) {
    if (out.length >= target) break;
    if (!extra.id || seen.has(extra.id)) continue;
    seen.add(extra.id);
    out.push(extra);
  }
  return out;
}

export function previewFillEnabled(payload: HomePayload): boolean {
  if (payload.flags?.preview_fill) return true;
  if (typeof window === "undefined") return false;
  const host = window.location.hostname;
  return host === "localhost" || host === "127.0.0.1" || host.endsWith(".local");
}

export function fillHomeCardSlots(payload: HomePayload): HomePayload {
  const padHeroSlides = (slides: HomePayload["hero_slides"] | undefined) => {
    const out = [...(slides ?? [])];
    if (out.length >= HOME_SLOT_TARGETS.featured) {
      return out.slice(0, HOME_SLOT_TARGETS.featured);
    }
    const seen = new Set(
      out.map((slide) => slide.story?.id).filter((id): id is number => typeof id === "number" && id !== 0),
    );
    for (const story of DUMMY_STORIES) {
      if (out.length >= HOME_SLOT_TARGETS.featured) break;
      if (!story.id || seen.has(story.id)) continue;
      seen.add(story.id);
      out.push({
        story: asCard(story),
        label: "Preview",
        status: "Preview",
        chapter_count: 0,
        read_now_url: story.url,
      });
    }
    return out;
  };

  if (!previewFillEnabled(payload)) {
    const featured = padById(
      payload.featured_stories ?? [],
      DUMMY_STORIES.map(asCard),
      HOME_SLOT_TARGETS.featured,
    );
    return applyRoomHomeSlots({
      ...payload,
      hero_slides: padHeroSlides(payload.hero_slides),
      featured_stories: featured,
      genres: attachGenreStories(payload.genres ?? [], [
        ...featured,
        ...(payload.trending ?? []),
        ...(payload.latest ?? []),
        ...(payload.hidden_gems ?? []),
      ]),
      reading_ritual: {
        streak_days: payload.reading_ritual?.streak_days ?? 0,
        in_progress: payload.reading_ritual?.in_progress ?? 0,
        library_url: payload.reading_ritual?.library_url || "/library/",
        continue_url:
          payload.reading_ritual?.continue_url ||
          payload.continue?.url ||
          payload.continue_items?.[0]?.url ||
          payload.reading_ritual?.library_url ||
          "/library/",
        week_marks: payload.reading_ritual?.week_marks?.length === 7
          ? payload.reading_ritual.week_marks
          : undefined,
      },
    });
  }

  const cards = DUMMY_STORIES.map(asCard);
  const continueItems = DUMMY_STORIES.slice(0, 4).map(asContinue);
  const latest = DUMMY_STORIES.map(asUpdate);
  const followed = [DUMMY_STORIES[2], DUMMY_STORIES[3], DUMMY_STORIES[4], DUMMY_STORIES[5]].map(asUpdate);
  const featured = padById(payload.featured_stories ?? [], cards, HOME_SLOT_TARGETS.featured);
  const continue_items = padById(payload.continue_items ?? [], continueItems, HOME_SLOT_TARGETS.continue);
  const hero_slides = padHeroSlides(
    (payload.hero_slides?.length ?? 0) > 0
      ? payload.hero_slides
      : featured.slice(0, 5).map((story, index) => ({
          story,
          label: index === 0 ? "Featured Story" : "Trending",
          status: "Ongoing",
          chapter_count: 12,
          read_now_url: story.url,
        })),
  );

  const reading_ritual = {
    streak_days: payload.reading_ritual?.streak_days ?? 12,
    in_progress: continue_items.length,
    library_url: payload.reading_ritual?.library_url || "/library/",
    continue_url: continue_items[0]?.url || payload.reading_ritual?.library_url || "/library/",
    week_marks: payload.reading_ritual?.week_marks?.length === 7
      ? payload.reading_ritual.week_marks
      : [1, 1, 1, 1, 1, 0, 0],
  };

  const genres = attachGenreStories(payload.genres ?? [], [
    ...featured,
    ...(payload.trending ?? []),
    ...latest,
    ...(payload.hidden_gems ?? []),
    ...cards,
  ]);

  const gemSource = (payload.hidden_gems ?? []).filter((s) => s && !s.is_dummy);
  const gemFallback = [
    ...(payload.trending ?? []),
    ...(payload.popular ?? []),
    ...featured,
    ...latest,
  ].filter((s) => s && !s.is_dummy && s.id > 0);
  const hidden_gems =
    gemSource.length > 0
      ? gemSource.slice(0, 6)
      : payload.flags?.preview_fill
        ? Array.from(new Map(gemFallback.map((s) => [s.id, s])).values()).slice(0, 6)
        : [];

  return applyRoomHomeSlots({
    ...payload,
    hero_slides,
    featured_stories: featured,
    continue_items,
    continue: payload.continue ?? continue_items[0] ?? null,
    latest: padById(payload.latest ?? [], latest, roomUiEnabled() ? 14 : HOME_SLOT_TARGETS.latest),
    followed_updates: padById(payload.followed_updates ?? [], followed, HOME_SLOT_TARGETS.followed),
    trending: padById(payload.trending ?? [], cards, HOME_SLOT_TARGETS.trending),
    popular: padById(payload.popular ?? payload.trending ?? [], cards, HOME_SLOT_TARGETS.popular),
    hidden_gems,
    genres,
    popular_tags:
      (payload.popular_tags?.length ?? 0) > 0
        ? payload.popular_tags
        : [
            { name: "Slow burn", slug: "slow-burn", count: 48, url: "/explore/?tag=slow-burn" },
            { name: "Found family", slug: "found-family", count: 41, url: "/explore/?tag=found-family" },
            { name: "Enemies to lovers", slug: "enemies-to-lovers", count: 37, url: "/explore/?tag=enemies-to-lovers" },
            { name: "Cozy", slug: "cozy", count: 33, url: "/explore/?tag=cozy" },
            { name: "Magic school", slug: "magic-school", count: 29, url: "/explore/?tag=magic-school" },
            { name: "Political intrigue", slug: "political-intrigue", count: 27, url: "/explore/?tag=political-intrigue" },
            { name: "Heist", slug: "heist", count: 24, url: "/explore/?tag=heist" },
            { name: "Gothic", slug: "gothic", count: 21, url: "/explore/?tag=gothic" },
            { name: "Quest", slug: "quest", count: 19, url: "/explore/?tag=quest" },
            { name: "Noir", slug: "noir", count: 18, url: "/explore/?tag=noir" },
            { name: "Coming of age", slug: "coming-of-age", count: 17, url: "/explore/?tag=coming-of-age" },
            { name: "Atmospheric", slug: "atmospheric", count: 12, url: "/explore/?tag=atmospheric" },
          ],
    reading_ritual,
    flags: {
      ...payload.flags,
      preview_fill: true,
    },
  });
}

function attachGenreStories(
  genres: HomePayload["genres"],
  pools: CardDTO[],
): HomePayload["genres"] {
  return genres.map((genre) => {
    if (genre.story) return genre;
    const needles = [genre.bucket, genre.slug, genre.name]
      .filter(Boolean)
      .map((value) => String(value).toLowerCase().replace(/[\s-]+/g, "_"));
    const story =
      pools.find((card) => {
        const labels = [card.genre, ...(card.genres ?? [])]
          .filter(Boolean)
          .map((value) => String(value).toLowerCase().replace(/[\s-]+/g, "_"));
        return labels.some((label) => needles.some((needle) => label.includes(needle) || needle.includes(label)));
      }) ?? null;
    return { ...genre, story };
  });
}
