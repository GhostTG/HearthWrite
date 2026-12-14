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

export type ChapterEventTag = {
  id: number;
  name: string;
  axisStart: number;
  axisEnd: number;
  era: string;
};

export type ChapterEntityTag = {
  id: number;
  name: string;
  kind: string;
  featureTag: string;
  swatch: string;
};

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
  events: ChapterEventTag[];
  tags: ChapterEntityTag[];
  timelinePct: number;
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
  const chapterEvents = new Map<number, Map<number, ChapterEventTag>>();
  const chapterTags = new Map<number, Map<number, ChapterEntityTag>>();
  for (const link of links) {
    const chId = link.from_kind === "chapter" ? link.from_id : link.to_kind === "chapter" ? link.to_id : 0;
    const otherKind = link.from_kind === "chapter" ? link.to_kind : link.from_kind;
    const otherId = link.from_kind === "chapter" ? link.to_id : link.from_id;
    if (!chId || otherKind !== "entity") continue;
    const target = entityMap.get(otherId);
    if (!target) continue;
    if (target.entity_type === "timeline_event") {
      eventLinkCounts.set(chId, (eventLinkCounts.get(chId) ?? 0) + 1);
      const evMap = chapterEvents.get(chId) ?? new Map<number, ChapterEventTag>();
      if (!evMap.has(target.id)) {
        const start = Number(target.attrs?.axis_start ?? 0) || 0;
        const end = Number(target.attrs?.axis_end ?? start) || start;
        evMap.set(target.id, {
          id: target.id,
          name: target.name || "Untitled event",
          axisStart: start,
          axisEnd: end,
          era: (target.attrs?.era || "").trim(),
        });
        chapterEvents.set(chId, evMap);
      }
    } else if (target.entity_type !== "map" && target.entity_type !== "map_marker") {
      entityLinkCounts.set(chId, (entityLinkCounts.get(chId) ?? 0) + 1);
      const tagMap = chapterTags.get(chId) ?? new Map<number, ChapterEntityTag>();
      if (!tagMap.has(target.id)) {
        tagMap.set(target.id, {
          id: target.id,
          name: target.name || "Untitled",
          kind: target.entity_type,
          featureTag: (target.attrs?.feature_tag || "").trim(),
          swatch: (target.attrs?.feature_tag_swatch || "").trim(),
        });
        chapterTags.set(chId, tagMap);
      }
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

    const events = [...(chapterEvents.get(chapter.id)?.values() ?? [])].sort((a, b) => a.axisStart - b.axisStart);
    const tags = [...(chapterTags.get(chapter.id)?.values() ?? [])];
    const fallbackPct = chapters.length > 1 ? Math.round((idx / (chapters.length - 1)) * 100) : 0;
    const timelinePct = events.length > 0 ? Math.round(events[0].axisStart) : fallbackPct;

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
      events,
      tags,
      timelinePct,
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
