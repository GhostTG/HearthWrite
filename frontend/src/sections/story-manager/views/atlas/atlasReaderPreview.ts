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

export function markerMentionSlug(name: string, markerId = 0): string {
  const slug = name
    .normalize("NFKD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
  if (!slug && markerId > 0) return `pin-${markerId}`;
  return slug;
}

export function markerMentionToken(name: string, markerId = 0): string {
  const label = name.trim() || (markerId > 0 ? `Pin ${markerId}` : "Pin");
  const slug = markerMentionSlug(label, markerId);
  return `[[map:${slug}|${label}]]`;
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
    const raw = attrs[key];
    const val = Number(raw);
    if (raw !== undefined && raw !== "" && Number.isFinite(val) && Math.trunc(val) > effectiveChapter) {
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

  const entityToEntities = new Map<number, Set<number>>();
  const entityToChapters = new Map<number, Set<number>>();
  const addMap = (m: Map<number, Set<number>>, k: number, v: number) => {
    let set = m.get(k);
    if (!set) {
      set = new Set<number>();
      m.set(k, set);
    }
    set.add(v);
  };
  for (const l of links) {
    if (l.from_kind === "entity" && l.to_kind === "entity") {
      addMap(entityToEntities, l.from_id, l.to_id);
      addMap(entityToEntities, l.to_id, l.from_id);
    } else if (l.from_kind === "entity" && l.to_kind === "chapter") {
      addMap(entityToChapters, l.from_id, l.to_id);
    } else if (l.from_kind === "chapter" && l.to_kind === "entity") {
      addMap(entityToChapters, l.to_id, l.from_id);
    }
  }

  const linkedChapterIds = new Set<number>(entityToChapters.get(marker.id) ?? []);
  const linkedEventIds = new Set<number>();
  let linkedLocationId: number | null = null;

  for (const otherId of entityToEntities.get(marker.id) ?? []) {
    const other = entitiesById.get(otherId);
    if (!other) continue;
    if (linkedLocationId === null && other.entity_type === "location") {
      linkedLocationId = otherId;
      for (const cid of entityToChapters.get(otherId) ?? []) linkedChapterIds.add(cid);
      for (const locOther of entityToEntities.get(otherId) ?? []) {
        if (entitiesById.get(locOther)?.entity_type === "timeline_event") {
          linkedEventIds.add(locOther);
        }
      }
    } else if (other.entity_type === "timeline_event") {
      linkedEventIds.add(otherId);
    }
  }

  for (const eventId of linkedEventIds) {
    for (const cid of entityToChapters.get(eventId) ?? []) {
      linkedChapterIds.add(cid);
    }
  }

  if (linkedChapterIds.size > 0) {
    for (const cid of linkedChapterIds) {
      const ord = orderByChapterId.get(cid);
      if (ord !== undefined && ord <= effectiveChapter) return true;
    }
    return false;
  }

  if (linkedEventIds.size > 0) {
    let anyEventRevealed = false;
    let hasEventAxis = false;
    for (const eventId of linkedEventIds) {
      const evAttrs = entitiesById.get(eventId)?.attrs || {};
      const rawAxis = evAttrs.axis_start;
      const num = Number(rawAxis);
      if (rawAxis !== undefined && rawAxis !== "" && Number.isFinite(num)) {
        hasEventAxis = true;
        const clamped = Math.round(Math.max(0, Math.min(100, num)) * 10) / 10;
        if (clamped <= effectiveT) {
          anyEventRevealed = true;
          break;
        }
      } else {
        anyEventRevealed = true;
      }
    }
    if (hasEventAxis && !anyEventRevealed) return false;
  }

  return true;
}
