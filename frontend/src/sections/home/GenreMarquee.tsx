import { GenreChip } from "../../components/GenreChip";
import { Text } from "../../primitives/Text";
import type { GenreTileDTO } from "../../types/home";
import "./genre-marquee.css";

type GenreMarqueeProps = {
  genres: GenreTileDTO[];
};

export function GenreMarquee({ genres }: GenreMarqueeProps) {
  if (!genres.length) return null;
  return (
    <section data-hw-section="home.genres" className="hw-genre-marquee">
      <Text variant="label" as="p">
        Shelves
      </Text>
      <div className="hw-genre-marquee__track">
        {genres.map((genre) => (
          <GenreChip key={genre.slug} genre={genre} />
        ))}
      </div>
    </section>
  );
}
