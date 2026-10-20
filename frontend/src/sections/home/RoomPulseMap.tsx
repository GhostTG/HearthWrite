import { useMemo, type CSSProperties } from "react";
import { genreColorToken } from "../../components/genreColors";
import { GenreStageArt } from "../../components/GenreStageArt";
import type { GenreHeatCell } from "../../lib/buildGenreHeatmap";
import { squarify } from "./roomTreemap";

type RoomPulseMapProps = {
  cells: GenreHeatCell[];
  fallbackUrl: string;
  /** Box width / height used for the layout (match the CSS aspect-ratio). */
  aspect: number;
};

function storiesLabel(n: number): string {
  return `${n.toLocaleString()} ${n === 1 ? "story" : "stories"}`;
}

/**
 * Room Hearth Pulse: a true treemap. One unit only, published stories per genre
 * (the one number every genre has), and tile area follows it. Each tile is a
 * CSS mosaic of little covers in the genre dye. No images.
 */
export function RoomPulseMap({ cells, fallbackUrl, aspect }: RoomPulseMapProps) {
  const rects = useMemo(
    () => squarify(cells.filter((cell) => cell.stories > 0), (cell) => cell.stories, aspect),
    [cells, aspect],
  );
  if (!rects.length) return null;
  const top = rects[0]?.item.stories ?? 1;

  return (
    <ul className="hw-room-pulse__map" style={{ ["--hw-room-pulse-aspect" as string]: String(aspect) } as CSSProperties}>
      {rects.map(({ item, x, y, w, h }, index) => {
        const area = w * h;
        const size = area > 1400 ? "xl" : area > 600 ? "lg" : area > 220 ? "md" : "sm";
        return (
          <li
            key={item.slug}
            className={`hw-room-pulse__tile hw-room-pulse__tile--${size}`}
            style={
              {
                left: `${x}%`,
                top: `${y}%`,
                width: `${w}%`,
                height: `${h}%`,
                ["--hw-room-pulse-dye" as string]: genreColorToken(item.bucket),
                ["--hw-room-pulse-heat" as string]: String(Math.round((item.stories / top) * 100)),
                ["--hw-room-pulse-shift" as string]: `${(index * 37) % 100}%`,
                ["--hw-room-pulse-ch" as string]: String(Math.max(4, ...item.name.split(/\s+/).map((word) => word.length))),
              } as CSSProperties
            }
          >
            <a className="hw-room-pulse__hit" href={item.url || fallbackUrl}>
              <span className="hw-room-pulse__art" aria-hidden="true">
                <GenreStageArt bucket={item.bucket} />
              </span>
              <span className="hw-room-pulse__scrim" aria-hidden="true" />
              <span className="hw-room-pulse__label">
                <span className="hw-room-pulse__name">{item.name}</span>
                <span className="hw-room-pulse__count">{storiesLabel(item.stories)}</span>
              </span>
            </a>
          </li>
        );
      })}
    </ul>
  );
}
