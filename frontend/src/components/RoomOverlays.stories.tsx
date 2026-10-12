import { useId, type ReactNode } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import "./toast.css";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";

const meta = {
  title: "Components/Room overlays",
  tags: ["room"],
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

function Stage({ children }: { children: ReactNode }) {
  return (
    <div
      style={{
        padding: "1.5rem",
        background: "var(--hw-pg-bg, var(--hw-bg))",
        color: "var(--hw-pg-text, var(--hw-text))",
      }}
    >
      {children}
    </div>
  );
}

function Label({ children }: { children: ReactNode }) {
  return (
    <p
      style={{
        margin: "0 0 0.5rem",
        font: "600 var(--hw-pg-type-ui, 0.75rem)/1.3 var(--hw-pg-font-ui, var(--hw-font-ui))",
        letterSpacing: "0.08em",
        textTransform: "uppercase",
      }}
    >
      {children}
    </p>
  );
}

function Local({ children }: { children: ReactNode }) {
  return (
    <div style={{ position: "relative", transform: "translateZ(0)", minHeight: "8.5rem", marginBottom: "1.5rem" }}>
      {children}
    </div>
  );
}

function Kit() {
  const confirmTitle = useId();
  const coverTitle = useId();

  return (
    <Stage>
      <Label>Toasts</Label>
      <Local>
        <div className="hw-toast-host" aria-live="polite">
          <div className="hw-toast hw-toast--ok is-in" role="status">
            Shelf updated
          </div>
          <div className="hw-toast hw-toast--err is-in" role="status">
            Could not save that change
          </div>
          <div className="hw-toast hw-toast--neutral is-in" role="status">
            Link copied
          </div>
        </div>
      </Local>
      <Label>Status menu</Label>
      <Local>
        <div className="hw-body-dropdown hw-status-menu" role="menu" aria-label="Reading status">
          <button type="button" role="menuitem" className="is-active">
            Want to Read
          </button>
          <button type="button" role="menuitem">
            Currently Reading
          </button>
          <button type="button" role="menuitem">
            Follow
          </button>
        </div>
      </Local>
      <Label>Confirm</Label>
      <Local>
        <div className="hw-confirm-host">
          <div className="hw-confirm" role="dialog" aria-modal="true" aria-labelledby={confirmTitle}>
            <div className="hw-confirm__panel">
              <h2 className="hw-confirm__title" id={confirmTitle}>
                Remove this shelf
              </h2>
              <p className="hw-confirm__body">The stories stay on your account. This list is deleted.</p>
              <div className="hw-confirm__actions">
                <button type="button" className="hw-btn hw-btn--quiet">
                  Cancel
                </button>
                <button type="button" className="hw-btn hw-btn--danger">
                  Remove
                </button>
              </div>
            </div>
          </div>
        </div>
      </Local>
      <Label>Cover</Label>
      <Local>
        <div className="hw-cover-modal is-open" role="dialog" aria-modal="true" aria-labelledby={coverTitle}>
          <div className="hw-cover-modal-backdrop" />
          <div className="hw-cover-modal-panel">
            <button type="button" className="hw-cover-modal-close" aria-label="Close cover">
              Close
            </button>
            <p id={coverTitle} style={{ margin: 0 }}>
              The Lantern Court
            </p>
          </div>
        </div>
      </Local>
      <Label>Account menu</Label>
      <Local>
        <div className="hw-global-nav__dropdown">
          <p className="hw-global-nav__dropdown-name" style={{ margin: "0 0 0.5rem" }}>
            Reader
          </p>
          <a className="hw-global-nav__dropdown-link" href="#library">
            Library
          </a>
          <a className="hw-global-nav__dropdown-link" href="#settings">
            Settings
          </a>
        </div>
      </Local>
    </Stage>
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
