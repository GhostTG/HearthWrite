import type { CardDTO } from "../types/card";
import type {
  CollectionsPayload,
  CollectionsPeriod,
  CollectionsPeriodBoard,
  CollectionsShelfDTO,
  GenreSpotlightDTO,
  GenreSpotlightGenreDTO,
  RankedCardDTO,
} from "../types/collections";

export const COLLECTIONS_SLOT_TARGETS = {
  wantToRead: 20,
  popular: 20,
  shelf: 20,
  genreStories: 20,
} as const;

function dummyCover(from: string, mid: string, to: string, mark: string): string {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="480" height="720" viewBox="0 0 480 720"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${from}"/><stop offset=".55" stop-color="${mid}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs><rect width="480" height="720" fill="url(#g)"/><rect x="22" y="22" width="436" height="676" rx="18" fill="none" stroke="#ead6c2" stroke-width="1.25" opacity=".28"/><text x="240" y="380" fill="#ead6c2" font-size="34" text-anchor="middle" font-family="Georgia,serif" opacity=".35">${mark}</text></svg>`;
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
}

const PALETTES: Array<[string, string, string]> = [
  ["#1d2a22", "#3d5a40", "#0f1612"],
  ["#243040", "#4a6178", "#121820"],
  ["#2a2622", "#5c5348", "#141210"],
  ["#1a3034", "#3d6a70", "#0e1618"],
  ["#3a2428", "#7a4a52", "#1a1012"],
  ["#2c2a28", "#5a534c", "#161412"],
  ["#2a1f34", "#5a4570", "#140f1a"],
  ["#1f2e28", "#456a58", "#101814"],
  ["#342820", "#6a5240", "#181410"],
  ["#202834", "#4a5a70", "#101418"],
  ["#302020", "#6a4040", "#181010"],
  ["#223028", "#4a6858", "#101814"],
];

const WANT_TITLES = [
  "Lantern Ward",
  "Quiet Street Rain",
  "Night Market Embers",
  "Second Cup Stories",
  "Shelf of Soft Maps",
  "Ink Before Dawn",
  "Harbor Smoke Letters",
  "Olive Window Pact",
  "Glass Rain Station",
  "Borrowed Quill League",
  "Maple Desk Mysteries",
  "Warm Glass Letters",
  "Tainted Rose",
  "The Siren",
  "Hushed",
  "I Tagged Her in My Heart",
  "Dating You / Hating You",
  "Approximately Yours",
  "Ember Ledger",
  "Candlewick Correspondence",
];

const POPULAR_TITLES = [
  "Best of the Hearth",
  "Copper Bell Serial",
  "Window Seat Wars",
  "Ash and Apricot",
  "The Reading Room Pact",
  "Fogbound Chapters",
  "Ember Exchange",
  "Paper Boat Harbor",
  "Midnight Shelf",
  "Storm Lamp League",
  "Hearthside Duel",
  "Last Page Promise",
  "Tea Steam Treaty",
  "Velvet Page Accord",
  "Candlewick Almanac",
  "Soft Atlas Wars",
  "Rain-Slicked Quills",
  "Hearthbound Archive",
  "Oak Door Serial",
  "Amber Page Courier",
  "Firelight Index",
];

const SHELF_DEFS: Array<{ id: string; title: string; kicker: string; href: string }> = [
  {
    id: "trending",
    title: "Trending",
    kicker: "Heating up",
    href: "/collections/trending/",
  },
  {
    id: "bingeable",
    title: "Bingeable",
    kicker: "Deep sessions",
    href: "/collections/bingeable/",
  },
  {
    id: "most_recommended",
    title: "Most Recommended",
    kicker: "Reader picks",
    href: "",
  },
  {
    id: "critically_acclaimed",
    title: "Critically Acclaimed",
    kicker: "Ratings strength",
    href: "/collections/critically-acclaimed/",
  },
  {
    id: "hidden_gems",
    title: "Hidden Gems",
    kicker: "Quiet quality",
    href: "/collections/hidden-gems/",
  },
  {
    id: "new_noteworthy",
    title: "New & Noteworthy",
    kicker: "Fresh momentum",
    href: "/collections/new-noteworthy/",
  },
  {
    id: "consistency",
    title: "Consistently Updated",
    kicker: "Steady cadence",
    href: "/collections/consistently-updated/",
  },
];

const GENRE_SPOTLIGHT_DEFS: Array<{ slug: string; label: string; blurb: string }> = [
  {
    slug: "fantasy",
    label: "Fantasy",
    blurb: "Arcane worlds, mythic stakes, and ember-bright quests.",
  },
  {
    slug: "sci_fi",
    label: "Science Fiction",
    blurb: "Future tech, strange skies, and stories that bend physics.",
  },
  {
    slug: "romance",
    label: "Romance",
    blurb: "Heart-first journeys—tension, tenderness, and slow-burn heat.",
  },
  {
    slug: "mystery",
    label: "Mystery",
    blurb: "Clues in the margins, secrets in plain sight, twists you earn.",
  },
  {
    slug: "thriller",
    label: "Thriller",
    blurb: "Clock-ticking stakes, moral gray zones, and relentless momentum.",
  },
  {
    slug: "horror",
    label: "Horror",
    blurb: "Dread, atmosphere, and the kind of quiet that screams.",
  },
  {
    slug: "adventure",
    label: "Adventure",
    blurb: "Wide maps, bold crews, and chapters that feel like expeditions.",
  },
  {
    slug: "action",
    label: "Action",
    blurb: "Impact, velocity, and set-pieces that hit like forge hammers.",
  },
  {
    slug: "drama",
    label: "Drama",
    blurb: "Human stakes, messy choices, and emotional truth under pressure.",
  },
  {
    slug: "comedy",
    label: "Comedy",
    blurb: "Wit, warmth, and chaos—laugh lines sharpened like blades.",
  },
];

const AUTHORS = [
  "Liora Venn",
  "Mara Ellison",
  "Cedric Holt",
  "Sable Quinn",
  "Nessa Calder",
  "Emberwright",
  "Jonah Reed",
  "Ava March",
];

const GENRES = ["Fantasy", "Mystery", "Romance", "Drama", "Sci-Fi", "Thriller", "Adventure", "Literary"];

function makeCard(id: number, title: string, index: number, extras: Partial<CardDTO> = {}): CardDTO {
  const [from, mid, to] = PALETTES[index % PALETTES.length];
  const genre = GENRES[index % GENRES.length];
  return {
    id,
    title,
    url: "#",
    cover: dummyCover(from, mid, to, String((index % 12) + 1)),
    author: AUTHORS[index % AUTHORS.length],
    genre,
    rating: Math.max(3.8, 4.9 - (index % 8) * 0.08),
    readers: 900 + index * 120,
    views: 6000 + index * 410,
    excerpt:
      "A hearth-lit serial about found family, weather, and unfinished chapters waiting beside the fire.",
    genres: [genre, GENRES[(index + 2) % GENRES.length]],
    tags: ["Slow burn", "Found family"],
    recommend_percent: 82 + (index % 12),
    is_dummy: true,
    ...extras,
  };
}

function padById<T extends { id?: number }>(rows: T[], extras: T[], target: number): T[] {
  const out = [...rows];
  if (out.length >= target) return out.slice(0, target);
  const seen = new Set(
    out.map((row) => row.id).filter((id): id is number => typeof id === "number" && id !== 0),
  );
  for (const extra of extras) {
    if (out.length >= target) break;
    if (!extra.id || seen.has(extra.id)) continue;
    seen.add(extra.id);
    out.push(extra);
  }
  return out;
}

function makeBoard(seed: number, titleShift: number): CollectionsPeriodBoard {
  const best = makeCard(-(9000 + seed), POPULAR_TITLES[titleShift % POPULAR_TITLES.length], seed, {
    excerpt:
      "When the last lantern in the ward goes out, a reluctant archivist discovers the town's weather has been borrowed on purpose.",
    rating: 4.9,
    recommend_percent: 94,
  });
  const popular: RankedCardDTO[] = POPULAR_TITLES.slice(1, 1 + COLLECTIONS_SLOT_TARGETS.popular).map(
    (title, i) => ({
      ...makeCard(-(9100 + seed * 20 + i), title, i + 1 + seed),
      rank: i + 2,
    }),
  );
  return { best_story: best, popular };
}

function fillShelves(shelves: CollectionsShelfDTO[] | undefined): CollectionsShelfDTO[] {
  const byId = new Map((shelves ?? []).map((s) => [s.id, s]));
  const knownIds = new Set(SHELF_DEFS.map((def) => def.id));
  const filled = SHELF_DEFS.map((def, shelfIndex) => {
    const existing = byId.get(def.id);
    const dummies = Array.from({ length: COLLECTIONS_SLOT_TARGETS.shelf }, (_, i) =>
      makeCard(-(2000 + shelfIndex * 40 + i), `${def.title} ${i + 1}`, shelfIndex + i),
    );
    return {
      id: def.id,
      title: existing?.title || def.title,
      kicker: existing?.kicker || def.kicker,
      href: existing?.href || def.href,
      stories: padById(existing?.stories ?? [], dummies, COLLECTIONS_SLOT_TARGETS.shelf),
    };
  });
  const extra = (shelves ?? []).filter((shelf) => !knownIds.has(shelf.id));
  return [...filled, ...extra];
}

function fillGenreSpotlight(spotlight: GenreSpotlightDTO | undefined): GenreSpotlightDTO {
  const bySlug = new Map((spotlight?.genres ?? []).map((g) => [g.slug, g]));
  const genres: GenreSpotlightGenreDTO[] = GENRE_SPOTLIGHT_DEFS.map((def, genreIndex) => {
    const existing = bySlug.get(def.slug);
    const dummies = Array.from({ length: COLLECTIONS_SLOT_TARGETS.genreStories }, (_, i) =>
      makeCard(-(3000 + genreIndex * 50 + i), `${def.label} Tale ${i + 1}`, genreIndex + i, {
        genre: def.label,
        tags: [def.label, "Spotlight", "Ember"],
      }),
    );
    return {
      slug: def.slug,
      bucket: def.slug as GenreSpotlightGenreDTO["bucket"],
      label: existing?.label || def.label,
      blurb: existing?.blurb || def.blurb,
      browse_url: existing?.browse_url || `/explore/?genre=${def.slug === "sci_fi" ? "science-fiction" : def.slug}`,
      stories: padById(existing?.stories ?? [], dummies, COLLECTIONS_SLOT_TARGETS.genreStories),
      stats: existing?.stats ?? {
        readers: 1400 + genreIndex * 180,
        growth_7d: 55 + genreIndex * 7,
        avg_rating: Number((4.1 + (genreIndex % 5) * 0.12).toFixed(2)),
        chapters_7d: 18 + genreIndex * 3,
      },
    };
  });

  const active =
    spotlight?.active_genre && genres.some((g) => g.slug === spotlight.active_genre)
      ? spotlight.active_genre
      : genres[2]?.slug || genres[0]?.slug || "romance";

  return { active_genre: active, genres };
}

export function collectionsPreviewFillEnabled(payload: CollectionsPayload): boolean {
  if (payload.flags?.preview_fill) return true;
  if (typeof window === "undefined") return false;
  const host = window.location.hostname;
  return host === "localhost" || host === "127.0.0.1" || host.endsWith(".local");
}

function fillBoard(
  board: CollectionsPeriodBoard | undefined,
  seed: number,
  titleShift: number,
): CollectionsPeriodBoard {
  const base = board ?? { best_story: null, popular: [] };
  const dummy = makeBoard(seed, titleShift);
  const popular = padById(base.popular ?? [], dummy.popular, COLLECTIONS_SLOT_TARGETS.popular).map(
    (row, i) => ({
      ...row,
      rank: i + 2,
    }),
  );
  return {
    best_story: base.best_story ?? dummy.best_story,
    popular,
  };
}

export function fillCollectionsCardSlots(payload: CollectionsPayload): CollectionsPayload {
  if (!collectionsPreviewFillEnabled(payload)) return payload;

  const wantDummies = WANT_TITLES.map((title, i) => makeCard(-(1100 + i), title, i));
  const want_to_read = padById(payload.want_to_read ?? [], wantDummies, COLLECTIONS_SLOT_TARGETS.wantToRead);

  const weekly = fillBoard(
    payload.period_boards?.weekly ?? {
      best_story: payload.best_story ?? null,
      popular: payload.popular ?? [],
    },
    1,
    0,
  );
  const daily = fillBoard(payload.period_boards?.daily, 2, 3);
  const allTime = fillBoard(payload.period_boards?.all_time, 3, 6);

  const period_boards: Record<CollectionsPeriod, CollectionsPeriodBoard> = {
    daily,
    weekly,
    all_time: allTime,
  };

  return {
    ...payload,
    want_to_read,
    best_story: weekly.best_story,
    popular: weekly.popular,
    period_boards,
    shelves: fillShelves(payload.shelves),
    genre_spotlight: fillGenreSpotlight(payload.genre_spotlight),
    flags: {
      ...payload.flags,
      preview_fill: true,
    },
  };
}
