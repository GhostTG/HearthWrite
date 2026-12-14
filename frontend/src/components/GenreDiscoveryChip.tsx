import { genreBucketFromSlug } from "./genreBucket";
import { GenreIcon } from "./GenreIcon";
import { GENRE_SHOWCASE_TAGLINES } from "./genreShowcaseAssets";
import { Text } from "../primitives/Text";
import type { GenreTileDTO } from "../types/home";
import "./genre-discovery-chip.css";

type GenreDiscoveryChipProps = {
  genre: GenreTileDTO;
};

export function GenreDiscoveryChip({ genre }: GenreDiscoveryChipProps) {
  const bucket = genreBucketFromSlug(genre.slug, genre.bucket);
  const tagline = GENRE_SHOWCASE_TAGLINES[bucket];

  return (
    <a
      className="hw-genre-discovery-chip hw-genre-discovery-chip--mark"
      href={genre.url}
      data-genre-bucket={bucket}
      aria-label={`Browse ${genre.name}. ${tagline}`}
    >
      <span className={`hw-genre-discovery-chip__mark hw-genre-discovery-chip__mark--${bucket}`}>
        <GenreIcon bucket={bucket} size="lg" title={genre.name} />
      </span>
      <Text variant="label" as="span" className="hw-genre-discovery-chip__title">
        {genre.name}
      </Text>
      <Text variant="meta" as="span" className="hw-genre-discovery-chip__tagline">
        {tagline}
      </Text>
    </a>
  );
}
