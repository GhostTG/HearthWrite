import type { CardDTO } from "../types/card";
import type { ExploreItem } from "../types/explore";

/** Build a minimal ExploreItem so Room shelves can open ExploreRoomModal. */
export function cardToExploreItem(card: CardDTO, extras: Partial<ExploreItem> = {}): ExploreItem {
  return {
    id: card.id,
    title: card.title,
    url: card.url,
    rating_weighted: card.rating || 0,
    readers: card.readers || 0,
    views: card.views || 0,
    chapter_count: 0,
    follow_count: 0,
    reader_status: "",
    is_want_to_read: 0,
    sort_context: "",
    rank: 0,
    card,
    status_label: extras.status_label || "",
    status_slug: extras.status_slug || "",
    word_count: extras.word_count,
    rating_count: extras.rating_count,
    ...extras,
  };
}

export function storiesPreviewUrl(restUrl?: string): string {
  const base = String(restUrl || "/wp-json/").replace(/\/?$/, "/");
  return `${base}hw/v1/explore/stories`;
}
