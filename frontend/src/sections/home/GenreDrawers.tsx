import { useId, useMemo, type CSSProperties } from "react";
import { Text } from "../../primitives/Text";
import { genreBucketFromSlug } from "../../components/GenreIcon";
import { GENRE_ICON_ART } from "../../components/genreIconAssets";
import { genreColorToken } from "../../components/genreColors";
import { hwBootUrl } from "../../lib/siteHref";
import type { GenreBucket } from "../../types/genre";
import type { GenreTileDTO } from "../../types/home";
import "./genre-drawers.css";

type GenreDrawersProps = {
  genres: GenreTileDTO[];
};

type DrawerItem = GenreTileDTO & {
  bucket: GenreBucket;
};

function formatWarm(count: number): string {
  if (!Number.isFinite(count) || count <= 0) return "Open";
  if (count >= 1000) return `${(count / 1000).toFixed(count >= 10000 ? 0 : 1)}k warm`;
  return `${Math.round(count)} warm`;
}

export function GenreDrawers({ genres }: GenreDrawersProps) {
  const titleId = useId();
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");

  const items = useMemo<DrawerItem[]>(() => {
    const seen = new Set<string>();
    const next: DrawerItem[] = [];
    for (const genre of genres ?? []) {
      if (!genre?.slug || seen.has(genre.slug)) continue;
      seen.add(genre.slug);
      next.push({
        ...genre,
        bucket: genreBucketFromSlug(genre.slug, genre.bucket),
      });
    }
    return next.slice(0, 8);
  }, [genres]);

  if (!items.length) return null;

  return (
    <section
      data-hw-section="home.genre-drawers"
      className="hw-genre-drawers"
      aria-labelledby={titleId}
    >
      <header className="hw-genre-drawers__header">
        <Text variant="label" as="h2" id={titleId} className="hw-genre-drawers__title">
          Genre drawers
        </Text>
        <a className="hw-genre-drawers__all" href={exploreUrl}>
          View all →
        </a>
      </header>

      <nav className="hw-genre-drawers__grid" aria-label="Genres">
        {items.map((item) => {
          const dye = genreColorToken(item.bucket);
          const cellStyle = {
            ["--hw-genre-chip-accent" as string]: dye,
          } as CSSProperties;
          const glyphStyle = {
            backgroundColor: dye,
            WebkitMaskImage: `url("${GENRE_ICON_ART[item.bucket]}")`,
            maskImage: `url("${GENRE_ICON_ART[item.bucket]}")`,
          } as CSSProperties;
          return (
            <a
              key={item.slug}
              className="hw-genre-drawers__cell"
              href={item.url || exploreUrl}
              style={cellStyle}
            >
              <span
                className="hw-genre-drawers__glyph"
                style={glyphStyle}
                aria-hidden="true"
              />
              <span className="hw-genre-drawers__copy">
                <strong>{item.name}</strong>
                <small>{formatWarm(item.count)}</small>
              </span>
            </a>
          );
        })}
      </nav>
    </section>
  );
}
