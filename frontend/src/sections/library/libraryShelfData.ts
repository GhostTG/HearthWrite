import type { GenreBucket } from "../../types/genre";
import type { CardDTO } from "../../types/card";
import type { ContinueDTO } from "../../types/home";
import type { LibraryPayload, LibraryShelfDTO, LibraryTabId } from "../../types/library";
import type { LibraryProgressMeta } from "./LibraryProgressCard";
import type { LibraryMarkId } from "./LibraryShelfMark";
import type { ShelfStatusId } from "./libraryActions";

export type LibraryTabExtId = LibraryTabId | "updates";

export type LibraryBookmarkDTO = {
  story_id: number;
  chapter_id: number;
  scroll_y: number;
  para_idx: number;
  saved_at: string;
  saved_ts: number;
  chapter_title: string;
  chapter_url: string;
};

export type ContinueExtDTO = ContinueDTO & {
  total_chapters?: number;
  unread_chapters?: number;
  next_unread_url?: string;
  latest_chapter_title?: string;
  latest_chapter_at?: string;
  bookmark?: LibraryBookmarkDTO | null;
};

export type LibraryUpdateItemDTO = {
  story: CardDTO;
  unread_chapters: number;
  total_chapters: number;
  progress: number;
  latest_chapter_id: number;
  latest_chapter_title: string;
  latest_chapter_at: string;
  read_url: string;
  bookmark?: LibraryBookmarkDTO | null;
};

export type LibraryPayloadExt = LibraryPayload & {
  continue_items: ContinueExtDTO[];
  updates?: LibraryUpdateItemDTO[];
  bookmarks?: Record<string, LibraryBookmarkDTO>;
};

export type TabDef = {
  id: LibraryTabExtId;
  label: string;
  empty: string;
};

export type SortId = "default" | "title_asc" | "title_desc" | "progress";

export const TAB_META: TabDef[] = [
  { id: "updates", label: "Updates", empty: "You're all caught up. Follow stories to track new chapter drops here." },
  { id: "all", label: "All", empty: "Nothing on your shelves yet." },
  { id: "currently_reading", label: "Reading", empty: "Nothing on your reading shelf yet." },
  { id: "want_to_read", label: "Want to Read", empty: "Your want-to-read list is empty." },
  { id: "completed", label: "Finished", empty: "No finished stories yet." },
  { id: "on_hold", label: "On hold", empty: "Nothing on hold." },
  { id: "dropped", label: "Dropped", empty: "No dropped stories." },
  { id: "history", label: "History", empty: "No recent opens tracked yet." },
  { id: "lists", label: "My lists", empty: "No custom lists yet." },
];

export const SHELF_STATUS_OPTIONS: { id: Exclude<ShelfStatusId, "none">; label: string }[] = [
  { id: "currently_reading", label: "Reading" },
  { id: "want_to_read", label: "Want to Read" },
  { id: "on_hold", label: "On hold" },
  { id: "completed", label: "Finished" },
  { id: "dropped", label: "Dropped" },
];

/** Desktop shelf tabs (Currently reading is its own Continue Reading spine slab). */
export const DESKTOP_TAB_IDS: LibraryTabExtId[] = [
  "updates",
  "want_to_read",
  "completed",
  "on_hold",
  "dropped",
  "history",
  "lists",
];

/** Phone pill tabs including Updates, On hold, and My lists. */
export const PHONE_TAB_IDS: LibraryTabExtId[] = [
  "updates",
  "currently_reading",
  "want_to_read",
  "on_hold",
  "completed",
  "dropped",
  "history",
  "lists",
];

export const PHONE_BLURBS: Record<string, string> = {
  updates: "Fresh chapter releases from stories you follow and read.",
  currently_reading: "Stories you're currently reading. Pick up where you left off.",
  want_to_read: "Stories saved for later. Start whenever the mood strikes.",
  on_hold: "Stories paused for now. Resume anytime.",
  completed: "Stories you've completed. Ready for a reread anytime.",
  dropped: "Stories you set aside. Return whenever you're ready.",
  history: "Recently opened stories, newest first.",
  lists: "Your curated shelves and shareable Rec Lists.",
};

export const PHONE_LABELS: Record<string, string> = {
  updates: "Updates",
  currently_reading: "Reading",
  want_to_read: "Want to Read",
  on_hold: "On hold",
  completed: "Finished",
  dropped: "Dropped",
  history: "History",
  lists: "My lists",
};

export const SORT_OPTIONS: { id: SortId; label: string }[] = [
  { id: "default", label: "Shelf order" },
  { id: "title_asc", label: "Title A-Z" },
  { id: "title_desc", label: "Title Z-A" },
  { id: "progress", label: "Progress" },
];

/** Status shelves a story can be cleared from (`hw_set_reader_status` → none). */
const REMOVABLE_TABS = new Set<LibraryTabExtId>([
  "currently_reading",
  "want_to_read",
  "completed",
  "on_hold",
  "dropped",
]);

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

export function isRemovableTab(tab: LibraryTabExtId): boolean {
  return REMOVABLE_TABS.has(tab);
}

export function isStatusShelfTab(tab: LibraryTabExtId): tab is Exclude<ShelfStatusId, "none"> {
  return REMOVABLE_TABS.has(tab);
}

export function matchesLibraryQuery(story: CardDTO, query: string): boolean {
  const q = query.trim().toLowerCase();
  if (!q) return true;
  const hay = [
    story.title || "",
    story.author || "",
    story.genre || "",
    ...(story.genres ?? []),
  ]
    .join(" ")
    .toLowerCase();
  return hay.includes(q);
}

export function shelfStoriesFromList(shelves: LibraryShelfDTO[], id: LibraryTabExtId): CardDTO[] {
  return shelves.find((row) => row.id === id)?.stories ?? [];
}

export function shelfStories(payload: LibraryPayload, id: LibraryTabExtId): CardDTO[] {
  return shelfStoriesFromList(payload.shelves ?? [], id);
}

export function uniqueShelfStories(shelves: LibraryShelfDTO[]): CardDTO[] {
  const seen = new Set<number>();
  const out: CardDTO[] = [];
  for (const shelf of shelves) {
    for (const story of shelf.stories ?? []) {
      if (!story?.id || seen.has(story.id)) continue;
      seen.add(story.id);
      out.push(story);
    }
  }
  return out;
}

export function storiesForTab(
  payload: LibraryPayloadExt,
  shelves: LibraryShelfDTO[],
  tab: LibraryTabExtId,
): CardDTO[] {
  if (tab === "all") return uniqueShelfStories(shelves);
  if (tab === "history") return payload.history ?? [];
  if (tab === "updates") return (payload.updates ?? []).map((u) => u.story);
  if (tab === "lists") return [];
  return shelfStoriesFromList(shelves, tab);
}

/** Distinct stories across the status shelves (header pill). */
export function shelvedStoryCount(shelves: LibraryShelfDTO[], hidden: ReadonlySet<number>): number {
  const seen = new Set<number>();
  for (const id of SHELVED_IDS) {
    for (const story of shelfStoriesFromList(shelves, id)) {
      if (story?.id > 0 && !hidden.has(story.id)) seen.add(story.id);
    }
  }
  return seen.size;
}

export function continueProgressMap(items: ContinueExtDTO[]): Map<number, ContinueExtDTO> {
  const map = new Map<number, ContinueExtDTO>();
  for (const item of items) {
    const id = Number(item.id);
    if (id > 0 && !map.has(id)) map.set(id, item);
  }
  return map;
}

export function progressForStory(
  story: CardDTO,
  tab: LibraryTabExtId,
  continueById: Map<number, ContinueExtDTO>,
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
  if (tab === "on_hold") {
    return { progress: 0, chapterLabel: "On hold" };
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

export function isMarkId(id: LibraryTabExtId): id is LibraryMarkId {
  return (
    id === "currently_reading" ||
    id === "want_to_read" ||
    id === "completed" ||
    id === "dropped" ||
    id === "history"
  );
}

const TAB_IDS = new Set(TAB_META.map((t) => t.id));

/** Deep link from Collections View all: `?shelf=want_to_read` or `?shelf=updates`. */
export function tabFromQuery(phone: boolean, hasUpdates = false): LibraryTabExtId {
  const fallback: LibraryTabExtId = phone
    ? "currently_reading"
    : hasUpdates
      ? "updates"
      : "want_to_read";
  if (typeof window === "undefined") return fallback;
  try {
    const shelf = new URLSearchParams(window.location.search).get("shelf");
    if (shelf && TAB_IDS.has(shelf as LibraryTabExtId)) {
      const id = shelf as LibraryTabExtId;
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
  unreadChapters: number;
  nextUnreadUrl?: string;
  bookmark?: LibraryBookmarkDTO | null;
};

/**
 * Currently-reading cards: the reading shelf first (progress joined from continue data),
 * then any continue-only stories so recent progress is never dropped.
 */
export function buildReadingEntries(
  payload: LibraryPayloadExt,
  shelves: LibraryShelfDTO[],
  continueById: Map<number, ContinueExtDTO>,
): ReadingEntry[] {
  const bookmarks = payload.bookmarks ?? {};
  const out: ReadingEntry[] = [];
  const seen = new Set<number>();
  for (const story of shelfStoriesFromList(shelves, "currently_reading")) {
    if (!story?.id || story.is_dummy || seen.has(story.id)) continue;
    seen.add(story.id);
    const cont = continueById.get(story.id);
    const meta = progressForStory(story, "currently_reading", continueById);
    const bm = cont?.bookmark ?? bookmarks[String(story.id)] ?? null;
    out.push({
      story,
      statsless: false,
      progress: meta.progress,
      chapterLabel: meta.chapterLabel,
      href: cont?.url || story.chapter_url || story.url || "#",
      unreadChapters: Math.max(0, Number(cont?.unread_chapters ?? 0)),
      nextUnreadUrl: cont?.next_unread_url || undefined,
      bookmark: bm,
    });
  }
  for (const item of payload.continue_items ?? []) {
    const id = Number(item.id);
    if (!id || item.is_dummy || seen.has(id)) continue;
    seen.add(id);
    const bm = item.bookmark ?? bookmarks[String(id)] ?? null;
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
        chapters: item.total_chapters,
      },
      statsless: true,
      progress: item.progress,
      chapterLabel: item.last_chapter?.trim() || "In progress",
      href: item.url || "#",
      unreadChapters: Math.max(0, Number(item.unread_chapters ?? 0)),
      nextUnreadUrl: item.next_unread_url || undefined,
      bookmark: bm,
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

export function formatRelativeDate(raw: string): string {
  if (!raw) return "";
  const iso = raw.includes("T") ? raw : raw.replace(" ", "T") + (raw.endsWith("Z") ? "" : "Z");
  const ts = Date.parse(iso);
  if (!Number.isFinite(ts)) return "";
  const diffMin = Math.max(1, Math.floor((Date.now() - ts) / 60_000));
  if (diffMin < 60) return `${diffMin}m ago`;
  const diffHr = Math.floor(diffMin / 60);
  if (diffHr < 24) return `${diffHr}h ago`;
  const diffDays = Math.floor(diffHr / 24);
  if (diffDays < 30) return `${diffDays}d ago`;
  return new Date(ts).toLocaleDateString(undefined, { month: "short", day: "numeric" });
}
