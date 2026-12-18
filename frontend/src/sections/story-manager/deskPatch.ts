import { flattenChapters } from "./format";
import type { ChapterRow, EntityRow, NoteRow, StoryLink, StoryManagerPayload, StoryTree } from "./types";

export function upsertById<T extends { id: number }>(rows: T[], row: T): T[] {
  const index = rows.findIndex((item) => item.id === row.id);
  if (index < 0) return [...rows, row];
  const next = rows.slice();
  next[index] = row;
  return next;
}

export function withoutId<T extends { id: number }>(rows: T[], id: number): T[] {
  return rows.filter((row) => row.id !== id);
}

export function linksWithout(links: StoryLink[], kind: string, id: number): StoryLink[] {
  return links.filter((link) => !((link.from_kind === kind && link.from_id === id) || (link.to_kind === kind && link.to_id === id)));
}

export function mapChapters(tree: StoryTree, fn: (row: ChapterRow) => ChapterRow): StoryTree {
  return {
    ...tree,
    volumes: (tree.volumes || []).map((volume) => ({
      ...volume,
      arcs: (volume.arcs || []).map((arc) => ({
        ...arc,
        chapters: (arc.chapters || []).map(fn),
      })),
      volume_only: (volume.volume_only || []).map(fn),
    })),
    ungrouped: (tree.ungrouped || []).map(fn),
  };
}

/** Copy server chapter fields onto the tree the desk already placed. Keeps link names and order. */
export function applyChapterFields(tree: StoryTree, rows: unknown): StoryTree {
  if (!Array.isArray(rows)) return tree;
  const byId = new Map<number, Partial<ChapterRow>>();
  for (const row of rows) {
    if (!row || typeof row !== "object") continue;
    const item = row as ChapterRow;
    if (typeof item.id !== "number" || item.id <= 0) continue;
    byId.set(item.id, {
      title: item.title,
      status: item.status,
      chapter_number: item.chapter_number,
      word_count: item.word_count,
      scheduled: item.scheduled,
      released_at: item.released_at,
      summary: item.summary,
      purpose: item.purpose,
      pre_note: item.pre_note,
      post_note: item.post_note,
      poll_question: item.poll_question,
      poll_options: item.poll_options,
      modified_gmt: item.modified_gmt,
      view_url: item.view_url,
    });
  }
  return mapChapters(tree, (row) => {
    const patch = byId.get(row.id);
    return patch ? { ...row, ...patch, links: row.links } : row;
  });
}

export function patchChapter(tree: StoryTree, id: number, patch: Partial<ChapterRow>): StoryTree {
  return mapChapters(tree, (row) => (row.id === id ? { ...row, ...patch } : row));
}

/** Volume and arc saves return a structure tree without the link names bootstrap attaches. */
export function keepChapterLinks(next: StoryTree, prev: StoryTree): StoryTree {
  const prior = new Map(flattenChapters(prev).map((row) => [row.id, row.links]));
  return mapChapters(next, (row) => (prior.has(row.id) ? { ...row, links: prior.get(row.id) } : row));
}

export function insertChapter(tree: StoryTree, row: ChapterRow): StoryTree {
  if (flattenChapters(tree).some((item) => item.id === row.id)) return tree;
  return { ...tree, ungrouped: [...(tree.ungrouped || []), row] };
}

export function asTree(value: unknown): StoryTree | null {
  if (!value || typeof value !== "object") return null;
  const tree = value as StoryTree;
  if (!Array.isArray(tree.volumes) && !Array.isArray(tree.ungrouped)) return null;
  return { volumes: tree.volumes || [], ungrouped: tree.ungrouped || [] };
}

export function clearWorldCategory(entities: EntityRow[], name: string): EntityRow[] {
  return entities.map((row) => {
    if (row.entity_type !== "world_entry" || (row.attrs?.category || "") !== name) return row;
    return { ...row, attrs: { ...row.attrs, category: "" } };
  });
}

export function asEntity(data: Record<string, unknown>): EntityRow | null {
  const entity = data.entity;
  if (!entity || typeof entity !== "object") return null;
  const row = entity as EntityRow;
  return typeof row.id === "number" && row.id > 0 ? row : null;
}

export function asNote(data: Record<string, unknown>): NoteRow | null {
  const note = data.note;
  if (!note || typeof note !== "object") return null;
  const row = note as NoteRow;
  return typeof row.id === "number" && row.id > 0 ? row : null;
}

export function asLinks(data: Record<string, unknown>): StoryLink[] | null {
  return Array.isArray(data.links) ? (data.links as StoryLink[]) : null;
}

function asList<T>(v: unknown): T[] {
  return Array.isArray(v) ? (v as T[]) : v && typeof v === "object" ? Object.values(v as Record<string, T>) : [];
}

function asObj(v: unknown): Record<string, unknown> {
  return v && typeof v === "object" && !Array.isArray(v) ? (v as Record<string, unknown>) : {};
}

export function normalizePayload(raw: StoryManagerPayload): StoryManagerPayload {
  const out: Record<string, unknown> = { ...asObj(raw) };
  for (const k of ["brief", "progress", "details", "release", "exits"]) out[k] = asObj(out[k]);
  for (const k of ["attention", "recent", "world_categories", "index_categories", "entities", "notes", "links"]) out[k] = asList(out[k]);
  const story = asObj(out.story);
  out.story = { ...story, genres: asList<string>(story.genres) };
  const strip = asObj(out.strip);
  out.strip = { ...strip, items: asList(strip.items), blockers: asList<string>(strip.blockers), warnings: asList<string>(strip.warnings), care: asList<string>(strip.care) };
  const tree = asObj(out.tree);
  out.tree = {
    volumes: asList<Record<string, unknown>>(tree.volumes).map((v) => ({
      ...v,
      arcs: asList<Record<string, unknown>>(v?.arcs).map((a) => ({ ...a, chapters: asList<ChapterRow>(a?.chapters) })),
      volume_only: asList<ChapterRow>(v?.volume_only),
    })),
    ungrouped: asList<ChapterRow>(tree.ungrouped),
  };
  return out as unknown as StoryManagerPayload;
}

export function asPayload(data: Record<string, unknown>): StoryManagerPayload | null {
  return data.story && typeof data.story === "object" ? normalizePayload(data as unknown as StoryManagerPayload) : null;
}
