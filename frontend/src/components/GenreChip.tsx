import { Text } from "../primitives/Text";
import type { GenreTileDTO } from "../types/home";
import "./genre-chip.css";
import "./room-cards.css";

type GenreChipProps = {
  genre: GenreTileDTO;
};

export function GenreChip({ genre }: GenreChipProps) {
  return (
    <a className="hw-genre-chip" href={genre.url}>
      <Text variant="label" as="span">
        {genre.name}
      </Text>
      <Text variant="meta" as="span" className="hw-genre-chip__count">
        {genre.count}
      </Text>
    </a>
  );
}
