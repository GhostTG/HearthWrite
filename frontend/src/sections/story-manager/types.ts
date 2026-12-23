export type LinkName = { kind: string; id: number; name: string };

export type ChapterMetaExtras = {
  pre_note?: string;
  post_note?: string;
  poll_question?: string;
  poll_options?: string;
};

export type ChapterRow = {
  id: number;
  title: string;
  status: string;
  chapter_number?: number;
  summary?: string;
  purpose?: string;
  pre_note?: string;
  post_note?: string;
  poll_question?: string;
  poll_options?: string;
  word_count?: number;
  modified_gmt?: string;
  volume_id?: number;
  arc_id?: number;
  view_url?: string;
  scheduled?: string;
  /** ISO / parseable date when a published chapter went live. */
  released_at?: string;
  links?: LinkName[];
  excerpt?: string;
  created?: string;
};

export type ArcNode = {
  id: number;
  volume_id: number;
  title: string;
  description: string;
  number?: number;
  chapters: ChapterRow[];
};

export type VolumeNode = {
  id: number;
  title: string;
  description: string;
  number?: number;
  arcs: ArcNode[];
  volume_only: ChapterRow[];
};

export type StoryTree = {
  volumes: VolumeNode[];
  ungrouped: ChapterRow[];
};

export type EntityType =
  | "character"
  | "location"
  | "plot_thread"
  | "outline_stage"
  | "outline_item"
  | "world_entry"
  | "timeline_event"
  | "map"
  | "map_marker"
  | "piece_folder"
  | string;

export type EntityRow = {
  id: number;
  story_id: number;
  entity_type: EntityType;
  parent_id: number;
  name: string;
  summary: string;
  body: string;
  media_id: number;
  media_url?: string;
  status: string;
  sort_order: number;
  attrs: Record<string, string>;
  created_at: string;
  updated_at: string;
};

export type NoteRow = {
  id: number;
  story_id: number;
  title: string;
  body: string;
  category: string;
  note_state: "open" | "used" | "discarded" | string;
  created_at: string;
  updated_at: string;
};

export type StoryLink = {
  id: number;
  story_id: number;
  from_kind: string;
  from_id: number;
  to_kind: string;
  to_id: number;
  link_role: string;
};

export type IndexCategory = {
  id: string;
  name: string;
  feature_type: "character" | "location" | "note";
  items: number[];
};

export type StoryBrief = { premise: string; promise: string; ending: string };

export type PublishStrip = {
  status: string;
  checklist_done: number;
  checklist_total: number;
  items?: { label: string; done: boolean }[];
  blockers: string[];
  warnings: string[];
  care: string[];
  is_import: boolean;
  support_url: string;
};

export type AttentionItem = {
  id: string;
  label: string;
  reason: string;
  action: string;
  target: "details" | "chapter" | string;
  target_id?: number;
};

export type RecentItem = {
  kind: string;
  id: number;
  title: string;
  updated_at: string;
};

export type StoryProgress = {
  published: number;
  draft: number;
  scheduled: number;
  unpublished: number;
  planned: number;
  words: number;
  total_chapters: number;
};

export type TermOption = { id: number; name: string; slug?: string };

export type ChoiceOption = { slug: string; label: string };

export type StoryDetails = {
  title: string;
  synopsis: string;
  cover_url: string;
  cover_id: number;
  publication: string;
  story_status: string;
  content_rating: string;
  content_warnings: string[];
  genres: TermOption[];
  tags: TermOption[];
  genre_options: TermOption[];
  tag_options: TermOption[];
  warning_presets: string[];
  story_status_options: ChoiceOption[];
  rating_options: ChoiceOption[];
};

export type StoryManagerPayload = {
  story: {
    id: number;
    title: string;
    status: string;
    author: string;
    story_status: string;
    chapter_count: number;
    genres: string[];
    cover_url: string;
    permalink: string;
    synopsis: string;
    format_label?: string;
  };
  brief: StoryBrief;
  guide_seen?: boolean;
  strip: PublishStrip;
  tree: StoryTree;
  continue_chapter: ChapterRow | null;
  progress: StoryProgress;
  attention: AttentionItem[];
  recent: RecentItem[];
  details: StoryDetails;
  world_categories: string[];
  index_categories?: IndexCategory[];
  entities: EntityRow[];
  notes: NoteRow[];
  links: StoryLink[];
  release?: {
    every_days: number;
    time: string;
  };
  exits: {
    stories: string;
    analytics: string;
    chapter_performance: string;
    community: string;
    details: string;
    chapters: string;
    public: string;
    manage?: string;
    focus?: string;
  };
};

export type SearchHit = { kind: string; id: number; title: string; snippet: string };

export type SaveState = "saved" | "unsaved" | "saving" | "failed";

export type CreateKind =
  | "chapter"
  | "character"
  | "location"
  | "plot_thread"
  | "note"
  | "outline_stage"
  | "outline_item"
  | "world_entry"
  | "timeline_event";

export const NOTE_CATEGORIES = [
  "general",
  "character_idea",
  "plot_idea",
  "dialogue",
  "research",
  "scene",
] as const;

/** Desk modes swap the center only. Home is the story overview; Write opens a chapter. Pieces is the whole codex. */
export type DeskMode = "overview" | "write" | "outline" | "timeline" | "map" | "pieces";

export const DESK_MODES: { id: DeskMode; label: string }[] = [
  { id: "overview", label: "Home" },
  { id: "write", label: "Write" },
  { id: "outline", label: "Outline" },
  { id: "timeline", label: "Timeline" },
  { id: "map", label: "Map" },
  { id: "pieces", label: "Pieces" },
];
