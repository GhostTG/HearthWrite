import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteControls.css";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";

const meta = {
  title: "Primitives/Room forms",
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

function Forms() {
  return (
    <div
      className="hw-room-forms"
      style={{
        boxSizing: "border-box",
        padding: "1.5rem",
        background: "var(--hw-pg-bg, var(--hw-bg))",
        color: "var(--hw-pg-text, var(--hw-text))",
      }}
    >
      <form className="hw-auth__form" aria-label="Sign in" onSubmit={(event) => event.preventDefault()}>
        <p className="hw-auth__notice hw-auth__notice--err" role="alert">
          That email or password does not match.
        </p>
        <p className="hw-auth__field">
          <label className="hw-auth__label" htmlFor="hw-room-form-user">
            Email or username
          </label>
          <input className="hw-auth__input" id="hw-room-form-user" type="text" name="user_login" autoComplete="username" />
        </p>
        <p className="hw-auth__field">
          <label className="hw-auth__label" htmlFor="hw-room-form-pass">
            Password
          </label>
          <input
            className="hw-auth__input"
            id="hw-room-form-pass"
            type="password"
            name="user_pass"
            autoComplete="current-password"
          />
        </p>
        <p className="hw-auth__field hw-auth__remember">
          <label className="hw-auth__check" htmlFor="hw-room-form-remember">
            <input id="hw-room-form-remember" type="checkbox" name="remember" />
            Keep me signed in
          </label>
        </p>
      </form>

      <div className="hw-field">
        <label className="hw-field__label" htmlFor="hw-room-form-name">
          Display name
        </label>
        <input className="hw-input" id="hw-room-form-name" type="text" name="display_name" defaultValue="Hearth" />
        <p className="hw-field__help" id="hw-room-form-name-help">
          Shown on your profile.
        </p>
      </div>

      <div className="hw-field">
        <label className="hw-field__label" htmlFor="hw-room-form-email">
          Email
        </label>
        <input
          className="hw-input is-invalid"
          id="hw-room-form-email"
          type="email"
          name="email"
          defaultValue="not-an-email"
          aria-invalid="true"
          aria-describedby="hw-room-form-email-error"
        />
        <p className="hw-field__help" id="hw-room-form-email-error">
          Enter a valid email address before you continue.
        </p>
      </div>

      <div className="hw-field">
        <label className="hw-field__label" htmlFor="hw-room-form-handle">
          Username
        </label>
        <input
          className="hw-input is-valid"
          id="hw-room-form-handle"
          type="text"
          name="username"
          defaultValue="hearth"
          aria-invalid="false"
        />
      </div>

      <div className="hw-field">
        <label className="hw-field__label" htmlFor="hw-room-form-closed">
          Pen name
        </label>
        <input className="hw-input" id="hw-room-form-closed" type="text" name="pen_name" defaultValue="Closed" disabled />
      </div>

      <div className="hw-field">
        <label className="hw-field__label" htmlFor="hw-room-form-note">
          Note
        </label>
        <textarea className="hw-input" id="hw-room-form-note" name="note" rows={4} defaultValue="A short note." />
      </div>

      <div className="hw-field">
        <label className="hw-field__label" htmlFor="hw-room-form-genre">
          Genre
        </label>
        <select className="hw-input" id="hw-room-form-genre" name="genre" defaultValue="fantasy">
          <option value="fantasy">Fantasy</option>
          <option value="mystery">Mystery</option>
        </select>
      </div>

      <fieldset className="hw-settings__fieldset">
        <legend>Profile visibility</legend>
        <label className="hw-settings__choice">
          <input type="radio" name="hw-room-form-visibility" value="public" defaultChecked />
          <span>
            <strong>Public</strong>
            <small>Anyone can view your profile.</small>
          </span>
        </label>
        <label className="hw-settings__choice">
          <input type="radio" name="hw-room-form-visibility" value="private" />
          <span>
            <strong>Only me</strong>
            <small>Hide the profile shell from everyone else.</small>
          </span>
        </label>
      </fieldset>

      <label className="hw-settings__label">
        <span>New email</span>
        <input type="email" name="new_email" autoComplete="email" aria-describedby="hw-room-form-settings-error" />
      </label>
      <p className="hw-settings__msg is-error" id="hw-room-form-settings-error" role="alert">
        That email is already in use.
      </p>
      <p className="hw-settings__msg is-ok" role="status">
        Password updated.
      </p>
    </div>
  );
}

function lookStory(theme: string, scheme: string, room: "on" | "off"): Story {
  return {
    globals: { theme, scheme, room },
    render: () => <Forms />,
  };
}

async function assertLabels(root: ParentNode) {
  const controls = root.querySelectorAll("input, textarea, select");
  await expect(controls.length).toBeGreaterThan(0);
  for (const node of controls) {
    const field = node as HTMLInputElement;
    const named = (field.labels?.length ?? 0) > 0 || field.closest("label") != null;
    await expect(named, field.id || field.name || field.type).toBe(true);
  }
}

async function assertNoOverflow(root: HTMLElement) {
  const previous = root.style.maxWidth;
  root.style.maxWidth = "11.25rem";
  await expect(root.scrollWidth).toBeLessThanOrEqual(root.clientWidth + 1);
  root.style.maxWidth = previous;
}

export const EmberDay: Story = {
  ...lookStory("ember", "light", "on"),
  play: async ({ canvasElement }) => {
    const root = canvasElement.querySelector(".hw-room-forms");
    if (!(root instanceof HTMLElement)) throw new Error("Missing forms root");
    await assertLabels(root);
    await assertNoOverflow(root);
    const errorIcon = getComputedStyle(root.querySelector("#hw-room-form-email-error") as Element, "::before").content;
    await expect(errorIcon).not.toBe("none");
    const validMark = getComputedStyle(root.querySelector("#hw-room-form-handle")?.closest(".hw-field") as Element, "::after").content;
    await expect(validMark).not.toBe("none");
    const disabled = root.querySelector("#hw-room-form-closed");
    await expect(disabled instanceof HTMLInputElement && disabled.disabled).toBe(true);
  },
};

export const EmberDark: Story = lookStory("ember", "dark", "on");
export const Cinder: Story = lookStory("cinder", "dark", "on");
export const Midnight: Story = lookStory("midnight", "dark", "on");
export const Parchment: Story = lookStory("parchment", "dark", "on");

export const FlagOff: Story = {
  ...lookStory("ember", "light", "off"),
  parameters: { a11y: { test: "off" } },
  play: async ({ canvasElement }) => {
    await expect(document.documentElement.getAttribute("data-hw-room")).not.toBe("1");
    const root = canvasElement.querySelector(".hw-room-forms");
    if (!(root instanceof HTMLElement)) throw new Error("Missing forms root");
    await assertLabels(root);
    const errorIcon = getComputedStyle(root.querySelector("#hw-room-form-email-error") as Element, "::before").content;
    await expect(errorIcon).toBe("none");
    const validMark = getComputedStyle(root.querySelector("#hw-room-form-handle")?.closest(".hw-field") as Element, "::after").content;
    await expect(validMark).toBe("none");
  },
};
