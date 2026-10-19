import { useId, useMemo, type CSSProperties, type ReactNode } from "react";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { GenreStageArt } from "../../components/GenreStageArt";
import { genreColorToken } from "../../components/genreColors";
import { hwBootUrl } from "../../lib/siteHref";
import { roomUiEnabled } from "../../lib/roomUi";
import { usePhone } from "../../phone";
import { buildGenreHeatmap, formatViewCount, type GenreHeatCell } from "../../lib/buildGenreHeatmap";
import type { CardDTO } from "../../types/card";
import type { GenreTileDTO, PopularTagDTO } from "../../types/home";
import { RoomPulseMap } from "./RoomPulseMap";
import "./genre-heatmap.css";

type GenreHeatmapProps = {
  genres: GenreTileDTO[];
  stories: CardDTO[];
  tags?: PopularTagDTO[];
};

function storiesLabel(n: number): string {
  return `${n.toLocaleString()} ${n === 1 ? "story" : "stories"}`;
}

/** Batch J: only real numbers — views when known, else story count, else nothing. */
function cellStats(cell: GenreHeatCell): { primary: string; secondary: string; aria: string } {
  const stories = cell.stories > 0 ? storiesLabel(cell.stories) : "";
  if (cell.views > 0) {
    return {
      primary: formatViewCount(cell.views),
      secondary: stories ? `views · ${stories}` : "views",
      aria: [`${formatViewCount(cell.views)} views`, stories].filter(Boolean).join(", "),
    };
  }
  if (cell.stories > 0) {
    return {
      primary: cell.stories.toLocaleString(),
      secondary: cell.stories === 1 ? "story" : "stories",
      aria: stories,
    };
  }
  return { primary: "", secondary: "", aria: "" };
}

function HeatFrame({ room, children }: { room: boolean; children: ReactNode }) {
  if (!room) return children;
  return <div className="hw-room-pulse">{children}</div>;
}

export function GenreHeatmap({ genres, stories, tags = [] }: GenreHeatmapProps) {
  const titleId = useId();
  const phone = usePhone();
  const cells = useMemo(
    () => buildGenreHeatmap(genres, stories, tags, phone ? genres.length : 9),
    [genres, stories, tags, phone],
  );
  const exploreUrl = hwBootUrl("exploreUrl", "/explore/");
  const room = roomUiEnabled();

  if (!cells.length) return null;

  return (
    <section
      data-hw-section="home.genre-heatmap"
      className={room ? "hw-genre-heatmap hw-room-pulse-section" : "hw-genre-heatmap"}
      aria-labelledby={titleId}
    >
      <div className="hw-genre-heatmap__layout">
        <aside className="hw-genre-heatmap__intro">
          <Text variant="label" as="p" className="hw-genre-heatmap__kicker">
            The hearth pulse
          </Text>
          <Text variant="title" as="h2" id={titleId} className="hw-genre-heatmap__title">
            {room ? "Hearth Pulse" : "What's burning right now?"}
          </Text>
          <Text variant="body" as="p" className="hw-genre-heatmap__body">
            {room
              ? "Every genre on the shelves. The bigger the patch, the more stories it holds."
              : "The genres and tags drawing readers on Hearthwrite. The bigger the tile, the more the community is reading."}
          </Text>
          <Button href={exploreUrl} variant="primary" size="small" className="hw-genre-heatmap__cta">
            Explore all genres
            <Icon name="chevron" />
          </Button>
          <p className="hw-genre-heatmap__motto">Stories move people.</p>
        </aside>

        <HeatFrame room={room}>
        {room ? (
          <RoomPulseMap cells={cells} fallbackUrl={exploreUrl} aspect={phone ? 1 : 1.6} />
        ) : (
        <div className="hw-genre-heatmap__map" role="list">
          {cells.map((cell) => {
            const dye = genreColorToken(cell.bucket);
            const stats = cellStats(cell);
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
                  aria-label={stats.aria ? `${cell.name}. ${stats.aria}.` : cell.name}
                />
                <div className="hw-genre-heatmap__art" aria-hidden="true">
                  <GenreStageArt bucket={cell.bucket} />
                  <span className="hw-genre-heatmap__grain" />
                  <span className="hw-genre-heatmap__scrim" />
                </div>
                {stats.primary ? <span className="hw-genre-heatmap__views">{stats.primary}</span> : null}
                <span className="hw-genre-heatmap__name">{cell.name}</span>
                {stats.secondary ? <span className="hw-genre-heatmap__share">{stats.secondary}</span> : null}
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
        )}
        </HeatFrame>
      </div>
    </section>
  );
}
