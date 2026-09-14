import type { Meta, StoryObj } from "@storybook/react-vite";
import { GenreDiscoveryChip } from "./GenreDiscoveryChip";
import { GenreShowcaseIcon } from "./GenreShowcaseIcon";
import { GENRE_BUCKETS } from "../types/genre";
import type { GenreTileDTO } from "../types/home";

const meta: Meta<typeof GenreShowcaseIcon> = {
  title: "Components/GenreShowcaseIcon",
  component: GenreShowcaseIcon,
  parameters: {
    layout: "centered",
    backgrounds: { default: "parchment" },
  },
};

export default meta;

type Story = StoryObj<typeof GenreShowcaseIcon>;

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
        gridTemplateColumns: "repeat(5, minmax(7rem, 1fr))",
        gap: "var(--hw-space-xl)",
        padding: "var(--hw-space-xl)",
        background: "var(--hw-bg)",
        maxWidth: "56rem",
      }}
    >
      {GENRE_BUCKETS.map((bucket) => (
        <div
          key={bucket}
          style={{
            display: "flex",
            flexDirection: "column",
            alignItems: "center",
            gap: "var(--hw-space-sm)",
          }}
        >
          <GenreShowcaseIcon bucket={bucket} title={labels[bucket]} />
          <span style={{ fontFamily: "var(--hw-font-display)", fontSize: "0.95rem", color: "var(--hw-text-strong)" }}>
            {labels[bucket]}
          </span>
        </div>
      ))}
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

export const DiscoveryShowcase: Story = {
  render: () => (
    <div
      style={{
        display: "grid",
        gridTemplateColumns: "repeat(auto-fill, minmax(8.5rem, 1fr))",
        gap: "var(--hw-space-lg)",
        padding: "var(--hw-space-xl)",
        background: "var(--hw-bg)",
        maxWidth: "48rem",
      }}
    >
      {mockGenres.map((genre) => (
        <GenreDiscoveryChip key={genre.slug} genre={genre} />
      ))}
    </div>
  ),
};
