import type { Meta, StoryObj } from "@storybook/react-vite";
import { useState } from "react";
import { Button } from "./Button";
import { Chip } from "./Chip";
import { Cluster } from "./Cluster";
import { Icon } from "./Icon";
import { IconButton } from "./IconButton";
import { Segmented } from "./Segmented";
import { Stack } from "./Stack";
import { Surface } from "./Surface";
import { Text } from "./Text";

function PrimitiveGallery() {
  const [seg, setSeg] = useState<"all" | "mine" | "saved">("all");
  const [chipOn, setChipOn] = useState(true);

  return (
    <div style={{ padding: "var(--hw-page-pad)", background: "var(--hw-bg)" }}>
      <Stack gap="lg">
        <Text variant="title">Controls kit</Text>
        <Surface>
          <div style={{ padding: "var(--hw-space-lg)" }}>
            <Stack gap="lg">
              <Stack gap="sm">
                <Text variant="label">Buttons</Text>
                <Cluster>
                  <Button>Primary</Button>
                  <Button variant="secondary">Secondary</Button>
                  <Button variant="quiet">Quiet</Button>
                  <Button variant="danger">Danger</Button>
                  <Button variant="ghost">Ghost (alias)</Button>
                  <Button size="small">Small</Button>
                  <Button size="lg">Hero</Button>
                  <Button disabled>Disabled</Button>
                </Cluster>
              </Stack>
              <Stack gap="sm">
                <Text variant="label">Icon buttons</Text>
                <Cluster>
                  <IconButton label="More">
                    <Icon name="more" />
                  </IconButton>
                  <IconButton label="Active" pressed>
                    <Icon name="heart" />
                  </IconButton>
                  <IconButton label="Send" variant="primary">
                    <Icon name="send" />
                  </IconButton>
                  <IconButton label="Upvote">
                    <Icon name="chevron-up" />
                  </IconButton>
                  <IconButton label="Downvote">
                    <Icon name="chevron-down" />
                  </IconButton>
                </Cluster>
              </Stack>
              <Stack gap="sm">
                <Text variant="label">Chips</Text>
                <Cluster>
                  <Chip selected={chipOn} count={12} onClick={() => setChipOn((v) => !v)}>
                    Fantasy
                  </Chip>
                  <Chip>Romance</Chip>
                  <Chip count={3}>Mystery</Chip>
                </Cluster>
              </Stack>
              <Stack gap="sm">
                <Text variant="label">Segmented</Text>
                <Segmented
                  value={seg}
                  onChange={setSeg}
                  options={[
                    { value: "all", label: "All" },
                    { value: "mine", label: "Mine" },
                    { value: "saved", label: "Saved" },
                  ]}
                />
              </Stack>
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
