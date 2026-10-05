import type { ChapterRow, StoryTree } from "./types";

export type Slot = { volumeId: number; arcId: number };

export function chapterSlot(tree: StoryTree, id: number): Slot | null {
  for (const volume of tree.volumes || []) {
    for (const arc of volume.arcs || []) {
      if ((arc.chapters || []).some((row) => row.id === id)) return { volumeId: volume.id, arcId: arc.id };
    }
    if ((volume.volume_only || []).some((row) => row.id === id)) return { volumeId: volume.id, arcId: 0 };
  }
  if ((tree.ungrouped || []).some((row) => row.id === id)) return { volumeId: 0, arcId: 0 };
  return null;
}

function bucket(tree: StoryTree, slot: Slot): ChapterRow[] | null {
  if (!slot.volumeId) return tree.ungrouped;
  const volume = tree.volumes.find((row) => row.id === slot.volumeId);
  if (!volume) return null;
  if (!slot.arcId) return volume.volume_only;
  const arc = volume.arcs.find((row) => row.id === slot.arcId);
  return arc ? arc.chapters : null;
}

function cloneTree(tree: StoryTree): StoryTree {
  return {
    volumes: (tree.volumes || []).map((volume) => ({
      ...volume,
      arcs: (volume.arcs || []).map((arc) => ({ ...arc, chapters: (arc.chapters || []).slice() })),
      volume_only: (volume.volume_only || []).slice(),
    })),
    ungrouped: (tree.ungrouped || []).slice(),
  };
}

/**
 * Move one chapter in the binder tree. `target` is either another chapter
 * (drop before / after it) or a group slot (drop at the end of that group).
 * Returns the new tree, or null if nothing moves.
 */
export function moveChapter(
  tree: StoryTree,
  id: number,
  target: { beforeId?: number; afterId?: number; slot?: Slot },
): StoryTree | null {
  const from = chapterSlot(tree, id);
  if (!from) return null;
  const next = cloneTree(tree);
  const source = bucket(next, from);
  if (!source) return null;
  const index = source.findIndex((row) => row.id === id);
  const [row] = source.splice(index, 1);
  const anchorId = target.beforeId || target.afterId || 0;
  if (anchorId) {
    if (anchorId === id) return null;
    const slot = chapterSlot(next, anchorId);
    if (!slot) return null;
    const dest = bucket(next, slot);
    if (!dest) return null;
    const at = dest.findIndex((item) => item.id === anchorId);
    dest.splice(target.beforeId ? at : at + 1, 0, { ...row, volume_id: slot.volumeId, arc_id: slot.arcId });
    return next;
  }
  if (target.slot) {
    const dest = bucket(next, target.slot);
    if (!dest) return null;
    dest.push({ ...row, volume_id: target.slot.volumeId, arc_id: target.slot.arcId });
    return next;
  }
  return null;
}

/** Neighbour chapter in flattened order, for keyboard moves. */
export function neighbourMove(flat: ChapterRow[], id: number, direction: -1 | 1) {
  const index = flat.findIndex((row) => row.id === id);
  const other = flat[index + direction];
  if (index < 0 || !other) return null;
  return direction < 0 ? { beforeId: other.id } : { afterId: other.id };
}
