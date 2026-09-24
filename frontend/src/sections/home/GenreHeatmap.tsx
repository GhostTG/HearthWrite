import { useId, useMemo, useState, type CSSProperties } from "react";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { GenreStageArt } from "../../components/GenreStageArt";
import { genreColorToken } from "../../components/genreColors";
import { hwBootUrl } from "../../lib/siteHref";
import { usePhone } from "../../phone";
import {
  buildGenreHeatmap,
  formatViewCount,
  type GenreHeatRange,
} from "../../lib/buildGenreHeatmap";
import type { CardDTO } from "../../types/card";
import type { GenreTileDTO, PopularTagDTO } from "../../types/home";
import "./genre-heatmap.css";

type GenreHeatmapProps = {
  genres: GenreTileDTO[];
  stories: CardDTO[];
  tags?: PopularTagDTO[];
};

const RANGES: { id: GenreHeatRange; label: string }[] = [
  { id: "today", label: "Today" },
  { id: "7d", label: "7 days" },
  { id: "30d", label: "30 days" },
  { id: "all", label: "All time" },
];

export function GenreHeatmap({ genres, stories, tags = [] }: GenreHeatmapProps) {
  const titleId = useId();
  const phone = usePhone();
  const [range, setRange] = useState<GenreHeatRange>("7d");
  const cells = useMemo(
    () => buildGenreHeatmap(genres, stories, tags, range, phone ? genres.length : 9),
    [genres, stories, tags, range, phone],
  );
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");

  if (!cells.length) return null;

  return (
    <section
      data-hw-section="home.genre-heatmap"
      className="hw-genre-heatmap"
      aria-labelledby={titleId}
    >
      <div className="hw-genre-heatmap__layout">
        <aside className="hw-genre-heatmap__intro">
          <Text variant="label" as="p" className="hw-genre-heatmap__kicker">
            The hearth pulse
          </Text>
          <Text variant="title" as="h2" id={titleId} className="hw-genre-heatmap__title">
            What&apos;s burning right now?
          </Text>
          <div className="hw-genre-heatmap__ranges" role="group" aria-label="Heatmap time range">
            {RANGES.map((item) => (
              <button
                key={item.id}
                type="button"
                className={`hw-genre-heatmap__range${range === item.id ? " is-active" : ""}`}
                aria-pressed={range === item.id}
                onClick={() => setRange(item.id)}
              >
                {item.label}
              </button>
            ))}
          </div>
          <Text variant="body" as="p" className="hw-genre-heatmap__body">
            A live look at the genres and tags capturing the most attention on Hearthwrite. The
            more it glows, the more the community is reading.
          </Text>
          <Button href={exploreUrl} variant="primary" size="small" className="hw-genre-heatmap__cta">
            Explore all genres
            <Icon name="chevron" />
          </Button>
          <p className="hw-genre-heatmap__motto">Stories move people.</p>
        </aside>

        <div className="hw-genre-heatmap__map" role="list">
          {cells.map((cell) => {
            const dye = genreColorToken(cell.bucket);
            const sharePct = Math.max(1, Math.round(cell.share * 100));
            const genreHref = cell.url || exploreUrl;
            return (
              <div
                key={cell.slug}
                className={`hw-genre-heatmap__cell hw-genre-heatmap__cell--${cell.span}`}
                style={{ ["--hw-heat-dye" as string]: dye } as CSSProperties}
                role="listitem"
              >
                <a
                  className="hw-genre-heatmap__cell-hit"
                  href={genreHref}
                  aria-label={`${cell.name}. ${formatViewCount(cell.views)} views, ${sharePct}% of site views.`}
                />
                <div className="hw-genre-heatmap__art" aria-hidden="true">
                  <GenreStageArt bucket={cell.bucket} />
                  <span className="hw-genre-heatmap__grain" />
                  <span className="hw-genre-heatmap__scrim" />
                </div>
                <span className="hw-genre-heatmap__views">{formatViewCount(cell.views)}</span>
                <span className="hw-genre-heatmap__name">{cell.name}</span>
                <span className="hw-genre-heatmap__share">{sharePct}% of site views</span>
                {cell.tags.length ? (
                  <ul className="hw-genre-heatmap__tags">
                    {cell.tags.map((tag) => (
                      <li key={tag.slug}>
                        <a className="hw-genre-heatmap__tag" href={tag.url}>
                          {tag.name}
                        </a>
                      </li>
                    ))}
                  </ul>
                ) : null}
                <span className="hw-genre-heatmap__go" aria-hidden="true">
                  →
                </span>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}
