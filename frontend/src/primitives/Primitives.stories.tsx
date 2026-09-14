import type { Meta, StoryObj } from "@storybook/react-vite";
import { Button } from "./Button";
import { Cluster } from "./Cluster";
import { Stack } from "./Stack";
import { Surface } from "./Surface";
import { Text } from "./Text";

function PrimitiveGallery() {
  return (
    <div style={{ padding: "var(--hw-page-pad)", background: "var(--hw-bg)" }}>
      <Stack gap="lg">
        <Text variant="title">Primitives</Text>
        <Surface>
          <div style={{ padding: "var(--hw-space-lg)" }}>
            <Stack>
              <Text variant="body">Surface + body text</Text>
              <Cluster>
                <Button>Primary</Button>
                <Button variant="ghost">Ghost</Button>
              </Cluster>
            </Stack>
          </div>
        </Surface>
      </Stack>
    </div>
  );
}

const meta = {
  title: "Primitives/Gallery",
  component: PrimitiveGallery,
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta<typeof PrimitiveGallery>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};
