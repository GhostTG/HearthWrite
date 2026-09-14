import type { Meta, StoryObj } from "@storybook/react-vite";
import { COLOR_TOKENS } from "../tokens/tokens";
import { COMPONENTS, HOME_SECTIONS, TOKEN_GROUPS } from "./index";
import { Text } from "../primitives/Text";
import { Stack } from "../primitives/Stack";

function CatalogIndex() {
  return (
    <div style={{ padding: "var(--hw-page-pad)", background: "var(--hw-bg)" }}>
      <Stack gap="xl">
        <Text variant="hero" as="h1">
          Hearthwrite catalog
        </Text>
        <section>
          <Text variant="title" as="h2">
            Token groups
          </Text>
          <ul>
            {TOKEN_GROUPS.map((g) => (
              <li key={g.id}>
                <Text variant="body" as="span">
                  {g.label} — {g.file}
                </Text>
              </li>
            ))}
          </ul>
        </section>
        <section>
          <Text variant="title" as="h2">
            Color tokens
          </Text>
          <div
            style={{
              display: "grid",
              gridTemplateColumns: "repeat(auto-fill, minmax(9rem, 1fr))",
              gap: "var(--hw-space-sm)",
            }}
          >
            {COLOR_TOKENS.map((name) => (
              <div key={name}>
                <div
                  style={{
                    height: "3.5rem",
                    borderRadius: "var(--hw-radius-sm)",
                    border: "1px solid var(--hw-border)",
                    background: `var(${name})`,
                  }}
                />
                <Text variant="meta" as="p">
                  {name}
                </Text>
              </div>
            ))}
          </div>
        </section>
        <section>
          <Text variant="title" as="h2">
            Type scale
          </Text>
          <Text variant="hero">Hero</Text>
          <Text variant="title">Title</Text>
          <Text variant="body">Body — Lora for reading and UI copy.</Text>
          <Text variant="meta">Meta — author, counts, timestamps</Text>
          <Text variant="label">Label kicker</Text>
        </section>
        <section>
          <Text variant="title" as="h2">
            Components
          </Text>
          <ul>
            {COMPONENTS.map((c) => (
              <li key={c.id}>
                <Text variant="body" as="span">
                  {c.id} ({c.kind})
                </Text>
              </li>
            ))}
          </ul>
        </section>
        <section>
          <Text variant="title" as="h2">
            Home sections
          </Text>
          <ul>
            {HOME_SECTIONS.map((s) => (
              <li key={s.id}>
                <Text variant="body" as="span">
                  {s.id} → {s.jsonKey}
                </Text>
              </li>
            ))}
          </ul>
        </section>
      </Stack>
    </div>
  );
}

const meta = {
  title: "Catalog/Index",
  component: CatalogIndex,
} satisfies Meta<typeof CatalogIndex>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Overview: Story = {};
