import type { Meta, StoryObj } from "@storybook/react-vite";
import { GenreDiscoveryChip } from "./GenreDiscoveryChip";
import { GenreIcon } from "./GenreIcon";
import { GENRE_BUCKETS } from "../types/genre";
import type { GenreTileDTO } from "../types/home";

const meta: Meta<typeof GenreIcon> = {
  title: "Components/GenreIcon",
  component: GenreIcon,
  parameters: {
    layout: "centered",
    backgrounds: { default: "ember" },
  },
};

export default meta;

type Story = StoryObj<typeof GenreIcon>;

const labels: Record<string, string> = {
  action: "Action",
  adventure: "Adventure",
  fantasy: "Fantasy",
  sci_fi: "Science Fiction",
  romance: "Romance",
  mystery: "Mystery",
  thriller: "Thriller",
  horror: "Horror",
  drama: "Drama",
  comedy: "Comedy",
};

export const AllGenres: Story = {
  render: () => (
    <div
      style={{
        display: "grid",
        gridTemplateColumns: "repeat(5, minmax(5rem, 1fr))",
        gap: "var(--hw-space-lg)",
        padding: "var(--hw-space-xl)",
        background: "var(--hw-bg)",
      }}
    >
      {GENRE_BUCKETS.map((bucket) => (
        <div
          key={bucket}
          style={{
            display: "flex",
            flexDirection: "column",
            alignItems: "center",
            gap: "var(--hw-space-xs)",
          }}
        >
          <span
            style={{
              display: "inline-flex",
              alignItems: "center",
              justifyContent: "center",
              width: "4.25rem",
              height: "4.25rem",
              borderRadius: "50%",
              background: `color-mix(in srgb, var(--hw-genre-chip-accent, var(--hw-accent)) 22%, var(--hw-elevated))`,
              border: `1.5px solid color-mix(in srgb, var(--hw-genre-chip-accent, var(--hw-accent)) 58%, var(--hw-border))`,
              color: "var(--hw-genre-chip-accent, var(--hw-accent))",
            }}
            className={`hw-genre-icon-wrap hw-genre-icon-wrap--${bucket}`}
          >
            <GenreIcon bucket={bucket} size="lg" />
          </span>
          <span style={{ fontSize: "var(--hw-type-meta)", color: "var(--hw-text-soft)" }}>
            {labels[bucket]}
          </span>
        </div>
      ))}
      <style>{`
        ${GENRE_BUCKETS.map(
          (b) => `
        .hw-genre-icon-wrap--${b} {
          --hw-genre-chip-accent: var(--hw-genre-${b === "sci_fi" ? "scifi" : b === "drama" ? "literary" : b === "action" ? "thriller" : b});
        }`,
        ).join("")}
      `}</style>
    </div>
  ),
};

const mockGenres: GenreTileDTO[] = GENRE_BUCKETS.map((bucket) => ({
  slug: bucket === "sci_fi" ? "science-fiction" : bucket.replace("_", "-"),
  bucket,
  name: labels[bucket],
  count: 128,
  url: "#",
}));

export const DiscoveryChips: Story = {
  render: () => (
    <div
      style={{
        display: "flex",
        flexWrap: "wrap",
        gap: "var(--hw-space-md)",
        padding: "var(--hw-space-xl)",
        background: "var(--hw-bg)",
        maxWidth: "36rem",
      }}
    >
      {mockGenres.map((genre) => (
        <GenreDiscoveryChip key={genre.slug} genre={genre} />
      ))}
    </div>
  ),
};
