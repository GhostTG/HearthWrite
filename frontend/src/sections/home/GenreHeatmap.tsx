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
import { useRoomWall } from "./roomWallContext";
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
  const wall = useRoomWall();
  const pulseCells = useMemo(() => {
    if (!room || !phone) return cells;
    const sized = cells.filter((cell) => cell.stories > 0).sort((a, b) => b.stories - a.stories);
    if (sized.length <= 5) return sized;
    const head = sized.slice(0, 5);
    const rest = sized.slice(5);
    const stories = rest.reduce((sum, cell) => sum + cell.stories, 0);
    return [
      ...head,
      {
        slug: "more-genres",
        name: `${rest.length} more genres`,
        url: exploreUrl,
        bucket: head[0]?.bucket ?? "fantasy",
        views: 0,
        stories,
        tags: [],
        span: "small" as const,
      },
    ];
  }, [cells, room, phone, exploreUrl]);

  if (!cells.length) return null;

  if (wall) {
    return (
      <section
        data-hw-section="home.genre-heatmap"
        className="hw-genre-heatmap hw-room-pulse-section hw-room-pulse-section--wall"
        aria-labelledby={titleId}
      >
        <header className="hw-room-pulse__head">
          <div>
            <p className="hw-room-kicker">The hearth pulse</p>
            <h2 id={titleId} className="hw-room-title">
              Hearth Pulse
            </h2>
            <p className="hw-room-sub">Sized by how many stories each genre holds</p>
          </div>
          <a className="hw-room-viewall hw-room-viewall--arrow" href={exploreUrl}>
            Explore genres
          </a>
        </header>
        <div className="hw-room-pulse hw-room-pulse--gilt">
          <RoomPulseMap cells={pulseCells} fallbackUrl={exploreUrl} aspect={1.86} />
        </div>
      </section>
    );
  }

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
              ? "Every genre on the shelves, sized by how many stories it holds. The bigger the patch, the more stories live there."
              : "The genres and tags drawing readers on Hearthwrite. The bigger the tile, the more the community is reading."}
          </Text>
          {room ? <p className="hw-room-pulse-key">1 patch = 1 genre · size = number of stories</p> : null}
          <Button href={exploreUrl} variant="primary" size="small" className="hw-genre-heatmap__cta">
            Explore all genres
            <Icon name="chevron" />
          </Button>
          <p className="hw-genre-heatmap__motto">Stories move people.</p>
        </aside>

        <HeatFrame room={room}>
        {room ? (
          <RoomPulseMap cells={pulseCells} fallbackUrl={exploreUrl} aspect={phone ? 0.74 : 1.76} />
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
