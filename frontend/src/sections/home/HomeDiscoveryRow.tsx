import { GenreDiscoveryChip } from "../../components/GenreDiscoveryChip";
import { Text } from "../../primitives/Text";
import type { GenreTileDTO } from "../../types/home";
import "./home-discovery-row.css";

type HomeDiscoveryRowProps = {
  genres: GenreTileDTO[];
};

export function HomeDiscoveryRow({ genres }: HomeDiscoveryRowProps) {
  if (!genres.length) return null;

  return (
    <section
      data-hw-section="home.discovery"
      className="hw-home-discovery-row"
      aria-label="Shelves"
    >
      <Text variant="label" as="p" className="hw-home-discovery-row__heading">
        Shelves
      </Text>
      <div className="hw-home-discovery-row__track">
        {genres.map((genre) => (
          <GenreDiscoveryChip key={genre.slug} genre={genre} />
        ))}
      </div>
    </section>
  );
}
