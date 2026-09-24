import { genreBucketFromSlug } from "../components/GenreIcon";
import type { CardDTO } from "../types/card";
import type { GenreBucket } from "../types/genre";
import type { GenreTileDTO, PopularTagDTO } from "../types/home";

export type GenreHeatRange = "today" | "7d" | "30d" | "all";

export type GenreHeatTag = {
  name: string;
  slug: string;
  url: string;
};

export type GenreHeatCell = {
  slug: string;
  name: string;
  url: string;
  bucket: GenreBucket;
  views: number;
  share: number;
  tags: GenreHeatTag[];
  span: "hero" | "large" | "mid" | "small";
};

const RANGE_SCALE: Record<GenreHeatRange, number> = {
  today: 0.08,
  "7d": 0.42,
  "30d": 0.78,
  all: 1,
};

function storyGenreKeys(story: CardDTO): string[] {
  return [story.genre, ...(story.genres ?? [])]
    .map((g) => (g || "").trim().toLowerCase())
    .filter(Boolean);
}

function formatViewsProxy(count: number, index: number): number {
  const base = Math.max(1, count) * 2400;
  const wobble = ((index * 137) % 900) * 11;
  return base + wobble;
}

/**
 * Build treemap cells from homepage genres + story/tag pools.
 * Views prefer explicit genre.views, else sum matching story views, else count proxy.
 */
export function buildGenreHeatmap(
  genres: GenreTileDTO[],
  stories: CardDTO[],
  tags: PopularTagDTO[],
  range: GenreHeatRange = "7d",
  limit = 9,
): GenreHeatCell[] {
  if (!genres.length) return [];

  const viewsByGenre = new Map<string, number>();
  for (const story of stories) {
    const keys = storyGenreKeys(story);
    if (!keys.length || !(story.views > 0)) continue;
    const share = story.views / keys.length;
    for (const key of keys) {
      viewsByGenre.set(key, (viewsByGenre.get(key) ?? 0) + share);
    }
  }

  const tagPool = tags
    .filter((t) => t?.name && t?.slug)
    .map((t) => ({
      name: t.name,
      slug: t.slug,
      url: t.url || `/explore/?tag=${encodeURIComponent(t.slug)}`,
    }));
  const scale = RANGE_SCALE[range] ?? 1;

  const cells = genres.map((genre, index) => {
    const key = genre.name.trim().toLowerCase();
    const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
    const fromStories = Math.round(viewsByGenre.get(key) ?? 0);
    const viewsRaw =
      typeof genre.views === "number" && genre.views > 0
        ? genre.views
        : fromStories > 0
          ? fromStories
          : formatViewsProxy(genre.count, index);
    const views = Math.max(1, Math.round(viewsRaw * scale));
    const ownTags: GenreHeatTag[] = (genre.tags ?? [])
      .filter(Boolean)
      .slice(0, 4)
      .map((name) => {
        const match = tagPool.find((t) => t.name.toLowerCase() === name.toLowerCase());
        const slug = match?.slug || name.toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
        return {
          name,
          slug,
          url: match?.url || `/explore/?tag=${encodeURIComponent(slug)}`,
        };
      });
    const fallbackTags: GenreHeatTag[] = [];
    if (tagPool.length) {
      for (let i = 0; i < 4; i += 1) {
        fallbackTags.push(tagPool[(index + i) % tagPool.length]);
      }
    }
    return {
      slug: genre.slug,
      name: genre.name,
      url: genre.url,
      bucket,
      views,
      share: 0,
      tags: (ownTags.length ? ownTags : fallbackTags).slice(0, 4),
      span: "small" as GenreHeatCell["span"],
    };
  });

  cells.sort((a, b) => b.views - a.views || a.name.localeCompare(b.name));
  const total = cells.reduce((sum, cell) => sum + cell.views, 0) || 1;
  cells.forEach((cell, i) => {
    cell.share = cell.views / total;
    if (i === 0) cell.span = "hero";
    else if (i === 1) cell.span = "large";
    else if (i <= 3) cell.span = "mid";
    else cell.span = "small";
  });

  const cap = limit > 0 ? limit : cells.length;
  return cells.slice(0, cap);
}

export function formatViewCount(views: number): string {
  if (views >= 1_000_000) return `${(views / 1_000_000).toFixed(1).replace(/\.0$/, "")}M`;
  if (views >= 10_000) return `${Math.round(views / 1000)}k`;
  if (views >= 1000) return `${(views / 1000).toFixed(1).replace(/\.0$/, "")}k`;
  return String(Math.round(views));
}
