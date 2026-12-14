import type { ChapterRow, EntityRow, StoryLink, StoryTree } from "../types";

export const EDITORIAL_STAGES = [
  { id: "idea", label: "Idea" },
  { id: "outline", label: "Outline" },
  { id: "draft", label: "Draft" },
  { id: "revising", label: "Revising" },
  { id: "ready", label: "Ready" },
] as const;

export type EditorialStage = typeof EDITORIAL_STAGES[number]["id"] | "";

export type ChapterCraft = {
  stage: EditorialStage;
  pov_id: number;
};

export type ChapterCraftMap = Record<number, ChapterCraft>;

export type EnrichedChapter = {
  chapter: ChapterRow;
  order: number;
  volumeTitle: string;
  arcTitle: string;
  sectionLabel: string;
  stage: string;
  stageLabel: string;
  povId: number;
  povName: string;
  words: number;
  wordRatio: number;
  readMinutes: number;
  entityLinks: number;
  eventLinks: number;
  threadIds: number[];
  threadNames: string[];
};

export type ThreadTrack = {
  id: number;
  name: string;
  chapterIds: Set<number>;
};

export type PovShare = {
  id: number;
  name: string;
  chapters: number;
  words: number;
  pct: number;
};

export type PacingSummary = {
  totalChapters: number;
  totalWords: number;
  avgWords: number;
  minWords: number;
  maxWords: number;
  totalReadMinutes: number;
  povShares: PovShare[];
  threadTracks: ThreadTrack[];
  stageCounts: Record<string, number>;
  rows: EnrichedChapter[];
};

export function stageLabel(stage: string, wpStatus: string): string {
  if (wpStatus === "publish") return "Published";
  if (wpStatus === "future") return "Scheduled";
  const match = EDITORIAL_STAGES.find((s) => s.id === stage);
  return match ? match.label : "Draft";
}

export function buildSectionLookup(tree: StoryTree): Map<number, { volumeTitle: string; arcTitle: string }> {
  const map = new Map<number, { volumeTitle: string; arcTitle: string }>();
  for (const vol of tree.volumes) {
    for (const ch of vol.volume_only) {
      map.set(ch.id, { volumeTitle: vol.title || "Volume", arcTitle: "" });
    }
    for (const arc of vol.arcs) {
      for (const ch of arc.chapters) {
        map.set(ch.id, { volumeTitle: vol.title || "Volume", arcTitle: arc.title || "Arc" });
      }
    }
  }
  for (const ch of tree.ungrouped) {
    map.set(ch.id, { volumeTitle: "", arcTitle: "" });
  }
  return map;
}

export function computePacingSummary(
  chapters: ChapterRow[],
  tree: StoryTree,
  craftMap: ChapterCraftMap,
  entities: EntityRow[],
  links: StoryLink[],
): PacingSummary {
  const sectionMap = buildSectionLookup(tree);
  const entityMap = new Map(entities.map((e) => [e.id, e]));
  const wordsList = chapters.map((ch) => ch.word_count ?? 0);
  const totalWords = wordsList.reduce((sum, n) => sum + n, 0);
  const maxWords = wordsList.length ? Math.max(...wordsList, 1) : 1;
  const nonZero = wordsList.filter((n) => n > 0);
  const minWords = nonZero.length ? Math.min(...nonZero) : 0;
  const avgWords = chapters.length ? Math.round(totalWords / chapters.length) : 0;

  const entityLinkCounts = new Map<number, number>();
  const eventLinkCounts = new Map<number, number>();
  const chapterThreads = new Map<number, Map<number, string>>();
  const threadChapters = new Map<number, Set<number>>();
  for (const link of links) {
    const chId = link.from_kind === "chapter" ? link.from_id : link.to_kind === "chapter" ? link.to_id : 0;
    const otherKind = link.from_kind === "chapter" ? link.to_kind : link.from_kind;
    const otherId = link.from_kind === "chapter" ? link.to_id : link.from_id;
    if (!chId || otherKind !== "entity") continue;
    const target = entityMap.get(otherId);
    if (!target) continue;
    if (target.entity_type === "timeline_event") {
      eventLinkCounts.set(chId, (eventLinkCounts.get(chId) ?? 0) + 1);
    } else if (target.entity_type !== "map" && target.entity_type !== "map_marker") {
      entityLinkCounts.set(chId, (entityLinkCounts.get(chId) ?? 0) + 1);
      if (target.entity_type === "plot_thread") {
        const map = chapterThreads.get(chId) ?? new Map<number, string>();
        map.set(target.id, target.name || "Thread");
        chapterThreads.set(chId, map);
        const set = threadChapters.get(target.id) ?? new Set<number>();
        set.add(chId);
        threadChapters.set(target.id, set);
      }
    }
  }

  const stageCounts: Record<string, number> = {};
  const povTotals = new Map<number, { name: string; chapters: number; words: number }>();

  const rows: EnrichedChapter[] = chapters.map((chapter, idx) => {
    const craft = craftMap[chapter.id];
    const effectiveStage = chapter.status === "publish"
      ? "published"
      : chapter.status === "future"
        ? "scheduled"
        : craft?.stage || "draft";
    stageCounts[effectiveStage] = (stageCounts[effectiveStage] ?? 0) + 1;

    const povId = craft?.pov_id || 0;
    const povEntity = povId ? entityMap.get(povId) : undefined;
    const povName = povEntity?.name || (povId ? "Character" : "Unassigned");
    const words = chapter.word_count ?? 0;

    const povBucket = povTotals.get(povEntity ? povEntity.id : 0) ?? {
      name: povEntity?.name || "Unassigned",
      chapters: 0,
      words: 0,
    };
    povBucket.chapters += 1;
    povBucket.words += words;
    povTotals.set(povEntity ? povEntity.id : 0, povBucket);

    const sec = sectionMap.get(chapter.id) ?? { volumeTitle: "", arcTitle: "" };
    const sectionLabel = [sec.volumeTitle, sec.arcTitle].filter(Boolean).join(" › ") || "Ungrouped";

    return {
      chapter,
      order: idx + 1,
      volumeTitle: sec.volumeTitle,
      arcTitle: sec.arcTitle,
      sectionLabel,
      stage: effectiveStage,
      stageLabel: stageLabel(craft?.stage || "", chapter.status),
      povId: povEntity ? povEntity.id : 0,
      povName,
      words,
      wordRatio: Math.round((words / maxWords) * 100),
      readMinutes: Math.max(1, Math.ceil(words / 250)),
      entityLinks: entityLinkCounts.get(chapter.id) ?? 0,
      eventLinks: eventLinkCounts.get(chapter.id) ?? 0,
      threadIds: [...(chapterThreads.get(chapter.id)?.keys() ?? [])],
      threadNames: [...(chapterThreads.get(chapter.id)?.values() ?? [])],
    };
  });

  const threadTracks: ThreadTrack[] = entities
    .filter((e) => e.entity_type === "plot_thread")
    .map((e) => ({ id: e.id, name: e.name || "Thread", chapterIds: threadChapters.get(e.id) ?? new Set<number>() }))
    .sort((a, b) => b.chapterIds.size - a.chapterIds.size || a.name.localeCompare(b.name));

  const povShares: PovShare[] = [...povTotals.entries()]
    .map(([id, data]) => ({
      id,
      name: data.name,
      chapters: data.chapters,
      words: data.words,
      pct: chapters.length ? Math.round((data.chapters / chapters.length) * 100) : 0,
    }))
    .sort((a, b) => (a.id === 0 ? 1 : b.id === 0 ? -1 : b.chapters - a.chapters || b.words - a.words));

  return {
    totalChapters: chapters.length,
    totalWords,
    avgWords,
    minWords,
    maxWords,
    totalReadMinutes: Math.ceil(totalWords / 250),
    povShares,
    threadTracks,
    stageCounts,
    rows,
  };
}
