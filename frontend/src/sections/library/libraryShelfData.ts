import type { GenreBucket } from "../../types/genre";
import type { CardDTO } from "../../types/card";
import type { ContinueDTO } from "../../types/home";
import type { LibraryPayload, LibraryTabId } from "../../types/library";
import type { LibraryProgressMeta } from "./LibraryProgressCard";
import type { LibraryMarkId } from "./LibraryShelfMark";

export type TabDef = {
  id: LibraryTabId;
  label: string;
  empty: string;
};

export type SortId = "default" | "title_asc" | "title_desc" | "progress";

export const TAB_META: TabDef[] = [
  { id: "all", label: "All", empty: "Nothing on your shelves yet." },
  { id: "currently_reading", label: "Reading", empty: "Nothing on your reading shelf yet." },
  { id: "want_to_read", label: "Want to Read", empty: "Your want-to-read list is empty." },
  { id: "completed", label: "Finished", empty: "No finished stories yet." },
  { id: "on_hold", label: "On hold", empty: "Nothing on hold." },
  { id: "dropped", label: "Dropped", empty: "No dropped stories." },
  { id: "history", label: "History", empty: "No recent opens tracked yet." },
  { id: "lists", label: "My lists", empty: "No custom lists yet." },
];

/** Desktop shelf tabs (Currently reading is its own slab; the payload has no followed shelf). */
export const DESKTOP_TAB_IDS: LibraryTabId[] = [
  "want_to_read",
  "completed",
  "on_hold",
  "dropped",
  "history",
  "lists",
];

/** Phone pill tabs match the Library mockup (no All / On hold / Lists pills). */
export const PHONE_TAB_IDS: LibraryTabId[] = [
  "currently_reading",
  "want_to_read",
  "completed",
  "dropped",
  "history",
];

export const PHONE_BLURBS: Record<string, string> = {
  currently_reading: "Stories you're currently reading. Pick up where you left off.",
  want_to_read: "Stories saved for later. Start whenever the mood strikes.",
  completed: "Stories you've completed. Ready for a reread anytime.",
  dropped: "Stories you set aside. Return whenever you're ready.",
  history: "Recently opened stories, newest first.",
};

export const PHONE_LABELS: Record<string, string> = {
  currently_reading: "Reading",
  want_to_read: "Want to Read",
  completed: "Finished",
  dropped: "Dropped",
  history: "History",
};

export const SORT_OPTIONS: { id: SortId; label: string }[] = [
  { id: "default", label: "Shelf order" },
  { id: "title_asc", label: "Title A-Z" },
  { id: "title_desc", label: "Title Z-A" },
  { id: "progress", label: "Progress" },
];

/** Status shelves a story can be cleared from (`hw_set_reader_status` → none). */
const REMOVABLE_TABS = new Set<LibraryTabId>(["want_to_read", "completed", "on_hold", "dropped"]);

const SHELVED_IDS: LibraryTabId[] = [
  "currently_reading",
  "want_to_read",
  "completed",
  "on_hold",
  "dropped",
];

const GENRE_BUCKETS = new Set<GenreBucket>([
  "action",
  "adventure",
  "fantasy",
  "sci_fi",
  "romance",
  "mystery",
  "thriller",
  "horror",
  "drama",
  "comedy",
]);

export function isRemovableTab(tab: LibraryTabId): boolean {
  return REMOVABLE_TABS.has(tab);
}

export function shelfStories(payload: LibraryPayload, id: LibraryTabId): CardDTO[] {
  return (payload.shelves ?? []).find((row) => row.id === id)?.stories ?? [];
}

export function uniqueShelfStories(payload: LibraryPayload): CardDTO[] {
  const seen = new Set<number>();
  const out: CardDTO[] = [];
  for (const shelf of payload.shelves ?? []) {
    for (const story of shelf.stories ?? []) {
      if (!story?.id || seen.has(story.id)) continue;
      seen.add(story.id);
      out.push(story);
    }
  }
  return out;
}

export function storiesForTab(payload: LibraryPayload, tab: LibraryTabId): CardDTO[] {
  if (tab === "all") return uniqueShelfStories(payload);
  if (tab === "history") return payload.history ?? [];
  if (tab === "lists") return [];
  return shelfStories(payload, tab);
}

/** Distinct stories across the status shelves (header pill). */
export function shelvedStoryCount(payload: LibraryPayload, hidden: ReadonlySet<number>): number {
  const seen = new Set<number>();
  for (const id of SHELVED_IDS) {
    for (const story of shelfStories(payload, id)) {
      if (story?.id > 0 && !hidden.has(story.id)) seen.add(story.id);
    }
  }
  return seen.size;
}

export function continueProgressMap(items: ContinueDTO[]): Map<number, ContinueDTO> {
  const map = new Map<number, ContinueDTO>();
  for (const item of items) {
    const id = Number(item.id);
    if (id > 0 && !map.has(id)) map.set(id, item);
  }
  return map;
}

export function progressForStory(
  story: CardDTO,
  tab: LibraryTabId,
  continueById: Map<number, ContinueDTO>,
): LibraryProgressMeta {
  const cont = continueById.get(story.id);
  if (tab === "completed") {
    return {
      progress: 100,
      chapterLabel: story.last_chapter?.trim() || cont?.last_chapter?.trim() || "Finished",
    };
  }
  if (tab === "want_to_read") {
    if (cont && cont.progress > 0) {
      return {
        progress: cont.progress,
        chapterLabel: cont.last_chapter?.trim() || story.last_chapter?.trim() || "Saved for later",
      };
    }
    return {
      progress: 0,
      chapterLabel: "Not started yet",
    };
  }
  if (cont) {
    return {
      progress: cont.progress,
      chapterLabel: cont.last_chapter?.trim() || story.last_chapter?.trim() || "In progress",
    };
  }
  if (story.last_chapter?.trim()) {
    return { progress: 0, chapterLabel: story.last_chapter.trim() };
  }
  if (tab === "dropped") {
    return { progress: 0, chapterLabel: "Set aside" };
  }
  if (tab === "history") {
    return { progress: 0, chapterLabel: "Recently opened" };
  }
  return { progress: 0, chapterLabel: "In progress" };
}

export function sortStories(
  stories: CardDTO[],
  sort: SortId,
  progressOf: (story: CardDTO) => LibraryProgressMeta,
): CardDTO[] {
  if (sort === "default") return stories;
  const copy = [...stories];
  if (sort === "title_asc") {
    copy.sort((a, b) => a.title.localeCompare(b.title));
  } else if (sort === "title_desc") {
    copy.sort((a, b) => b.title.localeCompare(a.title));
  } else if (sort === "progress") {
    copy.sort((a, b) => progressOf(b).progress - progressOf(a).progress);
  }
  return copy;
}

export function isMarkId(id: LibraryTabId): id is LibraryMarkId {
  return (
    id === "currently_reading" ||
    id === "want_to_read" ||
    id === "completed" ||
    id === "dropped" ||
    id === "history"
  );
}

const TAB_IDS = new Set(TAB_META.map((t) => t.id));

/** Deep link from Collections View all: `?shelf=want_to_read`. */
export function tabFromQuery(phone: boolean): LibraryTabId {
  const fallback: LibraryTabId = phone ? "currently_reading" : "want_to_read";
  if (typeof window === "undefined") return fallback;
  try {
    const shelf = new URLSearchParams(window.location.search).get("shelf");
    if (shelf && TAB_IDS.has(shelf as LibraryTabId)) {
      const id = shelf as LibraryTabId;
      if (phone) return id === "all" ? fallback : id;
      return DESKTOP_TAB_IDS.includes(id) ? id : fallback;
    }
  } catch {
    /* ignore */
  }
  return fallback;
}

export type ReadingEntry = {
  story: CardDTO;
  /** True when the story only exists in continue data (no stats to show). */
  statsless: boolean;
  progress: number;
  chapterLabel: string;
  href: string;
};

/**
 * Currently-reading cards: the reading shelf first (progress joined from continue data),
 * then any continue-only stories so recent progress is never dropped.
 */
export function buildReadingEntries(
  payload: LibraryPayload,
  continueById: Map<number, ContinueDTO>,
): ReadingEntry[] {
  const out: ReadingEntry[] = [];
  const seen = new Set<number>();
  for (const story of shelfStories(payload, "currently_reading")) {
    if (!story?.id || story.is_dummy || seen.has(story.id)) continue;
    seen.add(story.id);
    const meta = progressForStory(story, "currently_reading", continueById);
    out.push({
      story,
      statsless: false,
      progress: meta.progress,
      chapterLabel: meta.chapterLabel,
      href: story.chapter_url || story.url || "#",
    });
  }
  for (const item of payload.continue_items ?? []) {
    const id = Number(item.id);
    if (!id || item.is_dummy || seen.has(id)) continue;
    seen.add(id);
    out.push({
      story: {
        id,
        title: item.title,
        url: item.url,
        cover: item.cover,
        author: item.author,
        genre: "",
        rating: 0,
        readers: 0,
        views: 0,
        excerpt: "",
        last_chapter: item.last_chapter,
      },
      statsless: true,
      progress: item.progress,
      chapterLabel: item.last_chapter?.trim() || "In progress",
      href: item.url || "#",
    });
  }
  return out;
}

/** "Chapter 12: Title" → "Ch. 12 of 34"; anything else is shown as written. */
export function formatChapterProgress(label: string, total?: number): string {
  const text = label.trim();
  const match = /^(?:ch(?:apter)?\.?\s*)(\d+)/i.exec(text);
  if (!match) return text;
  const count = Math.max(0, Math.round(Number(total) || 0));
  return count >= Number(match[1]) ? `Ch. ${match[1]} of ${count}` : `Ch. ${match[1]}`;
}

/** Known genre bucket for a card genre label, or null (no icon rather than a wrong one). */
export function genreBucketFromLabel(label: string): GenreBucket | null {
  const key = label.trim().toLowerCase().replace(/[\s-]+/g, "_");
  const bucket = key === "science_fiction" || key === "scifi" ? "sci_fi" : key;
  return GENRE_BUCKETS.has(bucket as GenreBucket) ? (bucket as GenreBucket) : null;
}
