import { genreBucketFromSlug } from "../components/genreBucket";
import type { CardDTO } from "../types/card";
import type { GenreBucket } from "../types/genre";
import type { GenreTileDTO, PopularTagDTO } from "../types/home";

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
  /** Real views only (genre.views, else summed real story views). 0 = unknown — never synthesized. */
  views: number;
  /** Real published story count for the genre term (0 = unknown). */
  stories: number;
  tags: GenreHeatTag[];
  span: "hero" | "large" | "mid" | "small";
};

function storyGenreKeys(story: CardDTO): string[] {
  return [story.genre, ...(story.genres ?? [])]
    .map((g) => (g || "").trim().toLowerCase())
    .filter(Boolean);
}

/**
 * Build treemap cells from homepage genres + story/tag pools.
 *
 * Batch J: no placeholder stats. Views come from `genre.views` when the server
 * sends them, else the sum of real (non-dummy, de-duplicated) story views.
 * No count-based view proxy, no time-range scaling, no borrowed tags.
 */
export function buildGenreHeatmap(
  genres: GenreTileDTO[],
  stories: CardDTO[],
  tags: PopularTagDTO[],
  limit = 9,
): GenreHeatCell[] {
  if (!genres.length) return [];

  const seen = new Set<string>();
  const viewsByGenre = new Map<string, number>();
  for (const story of stories) {
    if (!story || story.is_dummy) continue;
    const id = String(story.id ?? story.url ?? "");
    if (id && seen.has(id)) continue;
    if (id) seen.add(id);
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

  const cells = genres.map((genre) => {
    const key = genre.name.trim().toLowerCase();
    const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
    const fromStories = Math.round(viewsByGenre.get(key) ?? 0);
    const views =
      typeof genre.views === "number" && genre.views > 0 ? Math.round(genre.views) : fromStories;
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
    return {
      slug: genre.slug,
      name: genre.name,
      url: genre.url,
      bucket,
      views: Math.max(0, views),
      stories: Math.max(0, Math.round(Number(genre.count) || 0)),
      tags: ownTags,
      span: "small" as GenreHeatCell["span"],
    };
  });

  cells.sort((a, b) => b.views - a.views || b.stories - a.stories || a.name.localeCompare(b.name));
  cells.forEach((cell, i) => {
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
