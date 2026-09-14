import type { CardDTO } from "../types/card";
import type { ContinueDTO, HomePayload } from "../types/home";

export const HOME_SLOT_TARGETS = {
  featured: 5,
  continue: 4,
  latest: 9,
  followed: 6,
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
    return {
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
    };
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

  return {
    ...payload,
    hero_slides,
    featured_stories: featured,
    continue_items,
    continue: payload.continue ?? continue_items[0] ?? null,
    latest: padById(payload.latest ?? [], latest, HOME_SLOT_TARGETS.latest),
    followed_updates: padById(payload.followed_updates ?? [], followed, HOME_SLOT_TARGETS.followed),
    genres,
    reading_ritual,
    flags: {
      ...payload.flags,
      preview_fill: true,
    },
  };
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
