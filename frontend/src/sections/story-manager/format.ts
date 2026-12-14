import type { ChapterRow, EntityRow, NoteRow, StoryDetails, StoryLink, StoryProgress, StoryTree } from "./types";

export function flattenChapters(tree: StoryTree): ChapterRow[] {
  const rows: ChapterRow[] = [];
  for (const volume of tree.volumes || []) {
    for (const arc of volume.arcs || []) rows.push(...(arc.chapters || []));
    rows.push(...(volume.volume_only || []));
  }
  rows.push(...(tree.ungrouped || []));
  return rows;
}

/** Sheet notes hang off their chapter with this link role. */
export const CHAPTER_NOTE_ROLE = "chapter_note";

export function noteChapterId(links: StoryLink[], noteId: number): number {
  for (const link of links) {
    if (link.from_kind === "chapter" && link.to_kind === "note" && link.to_id === noteId) return link.from_id;
    if (link.from_kind === "note" && link.to_kind === "chapter" && link.from_id === noteId) return link.to_id;
  }
  return 0;
}

export function chapterNoteIds(links: StoryLink[], chapterId: number): Set<number> {
  const ids = new Set<number>();
  for (const link of links) {
    if (link.from_kind === "chapter" && link.from_id === chapterId && link.to_kind === "note") ids.add(link.to_id);
    if (link.to_kind === "chapter" && link.to_id === chapterId && link.from_kind === "note") ids.add(link.from_id);
  }
  return ids;
}

/** Notes may be body-only; label them by their first words. */
export function noteTitle(note: { title?: string; body?: string }) {
  const title = (note.title || "").trim();
  if (title) return title;
  const text = (note.body || "").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
  if (!text) return "Untitled note";
  return text.length > 48 ? `${text.slice(0, 47).trimEnd()}…` : text;
}

export function chapterStatusLabel(status: string) {
  if (status === "publish") return "Published";
  if (status === "future") return "Scheduled";
  if (status === "private") return "Unpublished";
  return "Draft";
}

export function scheduleLabel(iso: string) {
  if (!iso) return "";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "";
  // Full readable stamp — never rely on CSS ellipsis for the date itself.
  return date.toLocaleString(undefined, {
    month: "short",
    day: "numeric",
    year: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });
}

/** Published → release date; future → slated date; else Unscheduled. */
export function chapterReleaseLabel(row: { status: string; scheduled?: string; released_at?: string }) {
  if (row.status === "publish") {
    const when = row.released_at || row.scheduled || "";
    return when ? `Released ${scheduleLabel(when)}` : "Published";
  }
  if (row.scheduled) return `Slated ${scheduleLabel(row.scheduled)}`;
  return "Unscheduled";
}

export function publicationLabel(status: string) {
  if (status === "publish") return "Published";
  if (status === "private") return "Private";
  if (status === "future") return "Scheduled";
  if (status === "draft") return "Draft";
  return status ? status.charAt(0).toUpperCase() + status.slice(1) : "Draft";
}

export function storyStatusLabel(status: string) {
  if (status === "ongoing") return "Ongoing";
  if (status === "completed") return "Completed";
  if (status === "hiatus") return "Hiatus";
  return "";
}

export function kindLabel(kind: string) {
  const labels: Record<string, string> = {
    chapter: "Chapter",
    character: "Character",
    location: "Location",
    plot_thread: "Plot thread",
    outline_stage: "Outline",
    outline_item: "Outline",
    world_entry: "World",
    timeline_event: "Timeline",
    map: "Map",
    map_marker: "Pin",
    note: "Note",
    entity: "Record",
  };
  return labels[kind] || "Record";
}

export function relativeTime(stamp: string) {
  if (!stamp) return "";
  const normalized = stamp.includes("T") ? stamp : `${stamp.replace(" ", "T")}Z`;
  const then = Date.parse(normalized);
  if (Number.isNaN(then)) return stamp;
  const minutes = Math.round((Date.now() - then) / 60000);
  if (minutes < 1) return "Just now";
  if (minutes < 60) return `${minutes} minute${minutes === 1 ? "" : "s"} ago`;
  const hours = Math.round(minutes / 60);
  if (hours < 24) return `${hours} hour${hours === 1 ? "" : "s"} ago`;
  const days = Math.round(hours / 24);
  if (days === 1) return "Yesterday";
  if (days < 14) return `${days} days ago`;
  return new Date(then).toLocaleDateString(undefined, { month: "short", day: "numeric" });
}

export function formatWords(count: number) {
  return new Intl.NumberFormat().format(count);
}

/** Matches PHP str_word_count: a word starts with a letter and may hold ' or - inside it. */
export function countWords(html: string) {
  const text = (html || "")
    .replace(/<[^>]+>/g, " ")
    .replace(/&nbsp;/gi, " ")
    .replace(/&#\d+;/g, " ")
    .replace(/&[a-z]+;/gi, " ");
  return text.match(/[A-Za-z]+(?:['’-][A-Za-z]+)*/g)?.length ?? 0;
}

export type NamedRef = { kind: string; id: number; title: string; role?: string };

/** The link row that joins these two ends, in either direction. */
export function linkBetween(links: StoryLink[], aKind: string, aId: number, bKind: string, bId: number): StoryLink | undefined {
  return links.find((link) => (
    (link.from_kind === aKind && link.from_id === aId && link.to_kind === bKind && link.to_id === bId)
    || (link.to_kind === aKind && link.to_id === aId && link.from_kind === bKind && link.from_id === bId)
  ));
}

export function linkedTo(
  links: StoryLink[],
  kind: string,
  id: number,
  chapters: ChapterRow[],
  entities: EntityRow[],
  notes: NoteRow[],
): NamedRef[] {
  const out: NamedRef[] = [];
  for (const link of links) {
    let otherKind: string;
    let otherId: number;
    if (link.from_kind === kind && link.from_id === id) {
      otherKind = link.to_kind;
      otherId = link.to_id;
    } else if (link.to_kind === kind && link.to_id === id) {
      otherKind = link.from_kind;
      otherId = link.from_id;
    } else {
      continue;
    }
    if (otherKind === "entity") {
      const entity = entities.find((row) => row.id === otherId);
      if (entity) out.push({ kind: entity.entity_type, id: entity.id, title: entity.name, role: link.link_role });
    } else if (otherKind === "chapter") {
      const chapter = chapters.find((row) => row.id === otherId);
      if (chapter) out.push({ kind: "chapter", id: chapter.id, title: chapter.title || "Untitled chapter", role: link.link_role });
    } else if (otherKind === "note") {
      const note = notes.find((row) => row.id === otherId);
      if (note) out.push({ kind: "note", id: note.id, title: noteTitle(note), role: link.link_role });
    }
  }
  return out;
}

export function emptyDetails(): StoryDetails {
  return {
    title: "",
    synopsis: "",
    cover_url: "",
    cover_id: 0,
    publication: "draft",
    story_status: "",
    content_rating: "",
    content_warnings: [],
    genres: [],
    tags: [],
    genre_options: [],
    tag_options: [],
    warning_presets: [],
    story_status_options: [],
    rating_options: [],
  };
}

export function emptyProgress(): StoryProgress {
  return { published: 0, draft: 0, scheduled: 0, unpublished: 0, planned: 0, words: 0, total_chapters: 0 };
}
