import type { CardDTO } from "../types/card";
import type { ExploreStoriesPayload } from "../types/explore";
import type { ContinueDTO, HomePayload } from "../types/home";
import { roomUiEnabled } from "./roomUi";

/** Empty geometric slot. Keeps the id so lists stay keyed. Drops catalog copy. */
export function asRoomVesselCard(card: CardDTO): CardDTO {
  return {
    id: card.id,
    title: "",
    url: "",
    cover: "",
    author: "",
    genre: "",
    rating: 0,
    readers: 0,
    views: 0,
    excerpt: "",
    tags: [],
    genres: [],
    recommend_percent: 0,
    is_dummy: true,
  };
}

function isCardShaped(value: object): value is CardDTO {
  return "is_dummy" in value && "title" in value && "cover" in value && !("card" in value);
}

/**
 * Room path for filled slots. Flag off returns the same item.
 * Explore rows carry the dummy on `card`; story rows carry it on the item.
 */
export function roomVesselizeItem<T>(item: T): T {
  if (!roomUiEnabled() || item == null || typeof item !== "object") return item;
  const record = item as { is_dummy?: boolean; card?: CardDTO; title?: string };
  if (record.card && typeof record.card === "object" && record.card.is_dummy) {
    return {
      ...record,
      title: "",
      card: asRoomVesselCard(record.card),
    } as T;
  }
  if (isCardShaped(item) && item.is_dummy) {
    return asRoomVesselCard(item) as T;
  }
  return item;
}

function blankContinue(row: ContinueDTO): ContinueDTO {
  if (!row.is_dummy) return row;
  return {
    ...row,
    title: "",
    cover: "",
    url: "",
    author: "",
    last_chapter: "",
    chapter_preview: "",
    progress: 0,
  };
}

/** Room path for the homepage filler. Flag off returns the same payload. */
export function applyRoomHomeSlots(payload: HomePayload): HomePayload {
  if (!roomUiEnabled()) return payload;
  const cards = (rows?: CardDTO[]) =>
    (rows ?? []).map((row) => (row?.is_dummy ? asRoomVesselCard(row) : row));
  return {
    ...payload,
    hero_slides: (payload.hero_slides ?? []).map((slide) =>
      slide.story?.is_dummy ? { ...slide, story: asRoomVesselCard(slide.story) } : slide,
    ),
    featured_stories: cards(payload.featured_stories),
    continue: payload.continue ? blankContinue(payload.continue) : payload.continue,
    continue_items: (payload.continue_items ?? []).map(blankContinue),
    latest: cards(payload.latest),
    followed_updates: cards(payload.followed_updates),
    trending: cards(payload.trending),
    popular: payload.popular ? cards(payload.popular) : payload.popular,
    hidden_gems: cards(payload.hidden_gems),
    genres: (payload.genres ?? []).map((genre) =>
      genre.story?.is_dummy ? { ...genre, story: asRoomVesselCard(genre.story) } : genre,
    ),
  };
}

/** Room path for Explore filler rows. Flag off returns the same payload. */
export function applyRoomExploreSlots(payload: ExploreStoriesPayload): ExploreStoriesPayload {
  if (!roomUiEnabled()) return payload;
  return {
    ...payload,
    items: (payload.items ?? []).map((item) => roomVesselizeItem(item)),
  };
}
