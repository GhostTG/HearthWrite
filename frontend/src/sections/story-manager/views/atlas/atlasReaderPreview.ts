import type { ChapterRow, EntityRow, StoryLink, StoryTree } from "../../types";
import { resolveMarkerAtTime } from "./temporal";

export interface OrderedStoryChapter {
  id: number;
  order: number;
  title: string;
  published: boolean;
}

/**
 * Flatten Story Manager's volume/arc/ungrouped chapter tree into 1-based ordered chapters.
 */
export function flattenStoryChapters(tree: StoryTree): OrderedStoryChapter[] {
  const raw: ChapterRow[] = [];
  for (const vol of tree.volumes) {
    for (const arc of vol.arcs) {
      for (const ch of arc.chapters) raw.push(ch);
    }
    for (const ch of vol.volume_only) raw.push(ch);
  }
  for (const ch of tree.ungrouped) raw.push(ch);

  const published = raw.filter((ch) => ch.status === "publish");
  const list = published.length > 0 ? published : raw;
  return list.map((ch, idx) => ({
    id: ch.id,
    order: idx + 1,
    title: ch.title || `Chapter ${idx + 1}`,
    published: ch.status === "publish",
  }));
}

/**
 * Client-side mirror of `HearthWriteReaderAtlas.php` spoiler-gating rules so
 * authors can verify what readers see at Chapter X directly inside Atlas Studio.
 */
export function isMarkerRevealedAtChapter(
  marker: EntityRow,
  effectiveChapter: number,
  totalChapters: number,
  orderByChapterId: ReadonlyMap<number, number>,
  links: readonly StoryLink[],
  entitiesById: ReadonlyMap<number, EntityRow>,
): boolean {
  const attrs = marker.attrs || {};

  for (const key of ["reveal_chapter", "first_chapter", "min_chapter", "spoiler_chapter", "chapter_order"]) {
    const val = Number(attrs[key]);
    if (attrs[key] !== undefined && attrs[key] !== "" && Number.isFinite(val) && val > effectiveChapter) {
      return false;
    }
  }
  const fcid = Number(attrs.first_chapter_id || 0);
  if (fcid > 0) {
    const ord = orderByChapterId.get(fcid);
    if (!ord || ord > effectiveChapter) return false;
  }

  const effectiveT = totalChapters > 0 ? Math.round((effectiveChapter / totalChapters) * 1000) / 10 : 0;
  const resolved = resolveMarkerAtTime(marker, effectiveT, false);
  if (!resolved.visible) return false;

  const linkedChapterIds = new Set<number>();
  const linkedLocations = new Set<number>();
  for (const l of links) {
    if (l.from_kind === "entity" && l.from_id === marker.id && l.to_kind === "chapter") {
      linkedChapterIds.add(l.to_id);
    } else if (l.to_kind === "entity" && l.to_id === marker.id && l.from_kind === "chapter") {
      linkedChapterIds.add(l.from_id);
    } else if (l.from_kind === "entity" && l.from_id === marker.id && l.to_kind === "entity") {
      if (entitiesById.get(l.to_id)?.entity_type === "location") linkedLocations.add(l.to_id);
    } else if (l.to_kind === "entity" && l.to_id === marker.id && l.from_kind === "entity") {
      if (entitiesById.get(l.from_id)?.entity_type === "location") linkedLocations.add(l.from_id);
    }
  }
  for (const locId of linkedLocations) {
    for (const l of links) {
      if (l.from_kind === "entity" && l.from_id === locId && l.to_kind === "chapter") {
        linkedChapterIds.add(l.to_id);
      } else if (l.to_kind === "entity" && l.to_id === locId && l.from_kind === "chapter") {
        linkedChapterIds.add(l.from_id);
      }
    }
  }
  if (linkedChapterIds.size > 0) {
    for (const cid of linkedChapterIds) {
      const ord = orderByChapterId.get(cid);
      if (ord !== undefined && ord <= effectiveChapter) return true;
    }
    return false;
  }

  return true;
}
