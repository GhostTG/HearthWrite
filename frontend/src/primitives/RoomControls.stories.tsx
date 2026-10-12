import type { ReactNode } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { useState } from "react";
import { Button } from "./Button";
import { Chip } from "./Chip";
import { Icon } from "./Icon";
import { IconButton } from "./IconButton";
import { Segmented } from "./Segmented";

const meta = {
  title: "Primitives/Room controls",
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

function Row({ children }: { children: ReactNode }) {
  return (
    <div style={{ display: "flex", flexWrap: "wrap", gap: "0.75rem", alignItems: "center" }}>
      {children}
    </div>
  );
}

function Label({ children }: { children: ReactNode }) {
  return (
    <p
      style={{
        margin: "1.25rem 0 0.5rem",
        color: "inherit",
        font: "600 var(--hw-pg-type-ui, 0.75rem)/1.3 var(--hw-pg-font-ui, var(--hw-font-ui))",
        letterSpacing: "0.08em",
        textTransform: "uppercase",
      }}
    >
      {children}
    </p>
  );
}

function Kit() {
  const [seg, setSeg] = useState("following");
  const [chip, setChip] = useState(true);
  const [pressed, setPressed] = useState(false);
  const [checked, setChecked] = useState(true);

  return (
    <div
      style={{
        padding: "1.5rem",
        background: "var(--hw-pg-bg, var(--hw-bg))",
        color: "var(--hw-pg-text, var(--hw-text))",
      }}
    >
      <Label>Primary</Label>
      <Row>
        <Button>Continue</Button>
        <Button disabled>Continue</Button>
        <Button aria-busy="true">Saving</Button>
      </Row>
      <Label>Outline</Label>
      <Row>
        <Button variant="secondary">Add to shelf</Button>
        <Button variant="ghost">Add to shelf</Button>
        <Button variant="secondary" disabled>
          Add to shelf
        </Button>
      </Row>
      <Label>Text</Label>
      <Row>
        <Button variant="quiet">Share</Button>
        <Button variant="link">Share</Button>
        <Button variant="danger">Remove</Button>
        <Button variant="quiet" disabled>
          Share
        </Button>
      </Row>
      <Label>Icon</Label>
      <Row>
        <IconButton label="Follow">
          <Icon name="user" />
        </IconButton>
        <IconButton label="Following" pressed>
          <Icon name="user" />
        </IconButton>
        <IconButton label="Send" variant="primary">
          <Icon name="send" />
        </IconButton>
        <IconButton label="Follow" disabled>
          <Icon name="user" />
        </IconButton>
      </Row>
      <Label>Chips</Label>
      <Row>
        <Chip selected={chip} count={12} onClick={() => setChip((on) => !on)}>
          Fantasy
        </Chip>
        <Chip>Romance</Chip>
        <Chip disabled>Mystery</Chip>
      </Row>
      <Label>Segmented</Label>
      <Segmented
        ariaLabel="Library"
        value={seg}
        onChange={setSeg}
        options={[
          { value: "all", label: "All" },
          { value: "following", label: "Following" },
          { value: "saved", label: "Saved" },
        ]}
      />
      <Label>Tabs</Label>
      <div className="hw-tabs" style={{ maxWidth: "28rem" }}>
        <button type="button" className="hw-tabs__btn is-on" aria-pressed="true">
          Chapters
        </button>
        <button type="button" className="hw-tabs__btn" aria-pressed="false">
          Overview
        </button>
        <button type="button" className="hw-tabs__btn" aria-pressed="false">
          Reviews
        </button>
      </div>
      <Label>Follow</Label>
      <Row>
        <button
          type="button"
          className="hw-toggle"
          aria-pressed={pressed}
          onClick={() => setPressed((on) => !on)}
        >
          {pressed ? "Following" : "Follow"}
        </button>
        <button type="button" className="hw-toggle" aria-pressed="true" disabled>
          Following
        </button>
        <label className="hw-toggle">
          Follow stories
          <input
            type="checkbox"
            checked={checked}
            onChange={(event) => setChecked(event.target.checked)}
          />
        </label>
      </Row>
    </div>
  );
}

function lookStory(theme: string, scheme: string, room: "on" | "off"): Story {
  return {
    globals: { theme, scheme, room },
    render: () => <Kit />,
  };
}

export const EmberDay: Story = lookStory("ember", "light", "on");
export const EmberDark: Story = lookStory("ember", "dark", "on");
export const Cinder: Story = lookStory("cinder", "dark", "on");
export const Midnight: Story = lookStory("midnight", "dark", "on");
export const Parchment: Story = lookStory("parchment", "dark", "on");
export const FlagOff: Story = {
  ...lookStory("ember", "light", "off"),
  parameters: { a11y: { test: "off" } },
};
