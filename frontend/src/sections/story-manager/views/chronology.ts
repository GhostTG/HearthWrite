import type { ChapterRow, EntityRow, IndexCategory, StoryLink, StoryTree } from "../types";
import { roundAxis, type MarkerDraft } from "./storyMapMarkers";

export const tick = (value: number) => `T${roundAxis(value)}`;
export const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));
export type TimelineEvent = MarkerDraft & { id: number };

export function causalDirection({ from_kind, from_id, to_kind, to_id, link_role }: StoryLink) {
  if (from_kind !== "entity" || to_kind !== "entity") return;
  if (!["triggers", "follows", "flow", "timeline_flow"].includes(link_role)) return;
  const follows = link_role === "follows";
  return { from: follows ? to_id : from_id, to: follows ? from_id : to_id, follows };
}

const defaults = [
  { key: "character", label: "Characters", type: "Character" },
  { key: "location", label: "Places", type: "Place" },
  { key: "note", label: "Notes", type: "Note" },
];

export function chronology(markers: TimelineEvent[], chapters: ChapterRow[], tree: StoryTree | undefined, entities: EntityRow[], links: StoryLink[], categories: IndexCategory[]) {
  const lanes = new Map(defaults.map((lane) => [lane.key, lane]));
  const membership = new Map<string, string>();
  for (const { id, name, feature_type, items } of categories) {
    const key = `index:${id}`;
    lanes.set(key, { key, label: name, type: defaults.find((lane) => lane.key === feature_type)?.type || "Index" });
    for (const item of items) {
      const member = `${feature_type}:${item}`;
      if (!membership.has(member)) membership.set(member, key);
    }
  }
  const rows = new Map(entities.map((row) => [row.id, row]));
  const events = new Map(markers.map((event) => [event.id, event]));
  const details = new Map(markers.map((event) => [event.id, { lane: "", character: "", map: false }]));
  const anchors = new Map<number, number>();
  const edges: { id: number; from: number; to: number; follows: boolean }[] = [];
  function relate(id: number, kind: string, other: number, role: string) {
    const info = details.get(id);
    const event = events.get(id);
    if (!info || !event) return;
    if (kind === "chapter") {
      anchors.set(other, Math.min(anchors.get(other) ?? 100, event.axis_start));
    } else if (kind === "entity" || kind === "note") {
      const row = kind === "entity" ? rows.get(other) : undefined;
      const type = row?.entity_type ?? kind;
      if (type === "character" && !info.character) info.character = row?.name || "";
      if (role === "placed" && type === "location" || type === "map_marker" || type === "map") info.map = true;
      const key = membership.get(`${type}:${other}`) ?? (type === "world_entry" && row?.attrs.category ? `world:${row.attrs.category}` : type.startsWith("outline_") ? "outline" : type);
      if (!info.lane && (lanes.has(key) || key.startsWith("world:") || key === "outline" || key === "plot_thread")) info.lane = key;
    }
  }
  for (const link of links) {
    const { id, from_kind, from_id, to_kind, to_id, link_role } = link;
    if (from_kind === "entity") relate(from_id, to_kind, to_id, link_role);
    if (to_kind === "entity") relate(to_id, from_kind, from_id, link_role);
    const edge = causalDirection(link);
    if (edge && events.has(edge.from) && events.has(edge.to)) edges.push({ id, ...edge });
  }
  const eras = new Map<string, { label: string; start: number; end: number }>();
  const byLane = new Map<string, TimelineEvent[]>();
  for (const event of markers) {
    const info = details.get(event.id)!;
    const key = event.attrs?.lane?.trim() || info.lane || "unassigned";
    info.lane = key;
    const visibility = event.attrs?.show_on_map;
    info.map = visibility === "1" || (visibility !== "0" && info.map);
    if (!lanes.has(key)) lanes.set(key, {
      key, type: "Legacy",
      label: key.startsWith("world:") ? key.slice(6) : key === "plot_thread" ? "Threads" : key === "outline" ? "Outline" : key === "unassigned" ? "Unassigned" : key,
    });
    const group = byLane.get(key) || [];
    if (!byLane.has(key)) byLane.set(key, group);
    group.push(event);
    const label = event.attrs?.era?.trim();
    if (label) {
      const prior = eras.get(label);
      eras.set(label, { label, start: Math.min(event.axis_start, prior?.start ?? 100), end: Math.max(event.axis_end, prior?.end ?? 0) });
    }
  }
  const step = 100 / Math.max(chapters.length, 1);
  const chapterTicks = chapters.map((chapter, i) => ({
    ...chapter, number: chapter.chapter_number || i + 1, axis: anchors.get(chapter.id) ?? i * step,
  })).sort((a, b) => a.axis - b.axis);
  const bands = [...eras.values()].sort((a, b) => a.start - b.start);
  if (bands.length) {
    bands.forEach((band, i) => { if (band.start === band.end) band.end = bands[i + 1]?.start ?? 100; });
  } else {
    const volumes = new Map(tree?.volumes.map((volume) => [volume.id, volume]));
    chapters.forEach((chapter, i) => {
      const volume = volumes.get(chapter.volume_id ?? 0) ?? tree?.volumes.find((row) => row.volume_only.some(({ id }) => id === chapter.id) || row.arcs.some((arc) => arc.chapters.some(({ id }) => id === chapter.id)));
      const arc = volume?.arcs.find((row) => row.id === chapter.arc_id || row.chapters.some(({ id }) => id === chapter.id));
      const label = arc?.title || volume?.title || "Book";
      const last = bands.at(-1);
      if (last?.label === label) last.end = (i + 1) * step;
      else bands.push({ label, start: i * step, end: (i + 1) * step });
    });
  }
  if (!bands.length) bands.push({ label: "Book", start: 0, end: 100 });
  return { lanes: [...lanes.values()], byLane, details, chapterTicks, bands, edges };
}

export function pacing(markers: TimelineEvent[]) {
  const bins = Array<number>(40).fill(0);
  for (const event of markers) bins[Math.min(39, Math.floor(event.axis_start / 2.5))]++;
  const peak = Math.max(1, ...bins);
  const points = bins.map((_, i) => [i * 10 + 5, 31 - 25 * ((bins[i - 1] ?? 0) + bins[i] * 2 + (bins[i + 1] ?? 0)) / (peak * 4)]);
  const curve = points.slice(1).reduce((path, [x, y], i) => {
    const [px, py] = points[i];
    return `${path} C${px + 5} ${py} ${x - 5} ${y} ${x} ${y}`;
  }, `M${points[0].join(" ")}`);
  return { bins, peak, curve };
}
