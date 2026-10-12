import { useState, type ReactNode } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect, userEvent, waitFor, within } from "storybook/test";
import { Button } from "./Button";
import { Dialog } from "./Dialog";

const meta = {
  title: "Primitives/Room overlay",
  tags: ["room"],
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

const roomOn = { room: "on", theme: "ember", scheme: "light", time: "day" } as const;

async function setViewport(width: number, height: number) {
  try {
    const { page } = await import("vitest/browser");
    await page.viewport(width, height);
  } catch {
    // Storybook dev has no Vitest page. Interaction tests resize; browsing does not.
  }
}

function Fixture({
  initial = false,
  previewId = "lantern-stair",
  children,
}: {
  initial?: boolean;
  previewId?: string | null;
  children?: ReactNode;
}) {
  const [open, setOpen] = useState(initial);
  const titleId = "hw-overlay-title";
  const descId = "hw-overlay-desc";
  return (
    <div
      style={{
        minHeight: "200vh",
        background: "var(--hw-pg-bg, var(--hw-bg))",
        color: "var(--hw-pg-text, var(--hw-text))",
      }}
    >
      <div aria-hidden="true" style={{ height: "35vh" }} />
      <div data-hw-shift-sentinel="" style={{ padding: "1.5rem" }}>
        <button type="button" data-hw-overlay-opener="" className="hw-btn hw-btn--primary" onClick={() => setOpen(true)}>
          Open preview
        </button>
      </div>
      <Dialog
        open={open}
        onClose={() => setOpen(false)}
        labelledBy={titleId}
        describedBy={descId}
        previewId={previewId ?? undefined}
        closeLabel="Close preview"
      >
        <p
          style={{
            margin: "0 0 0.35rem",
            color: "var(--hw-pg-muted, var(--hw-text))",
            font: "600 var(--hw-pg-type-ui, 0.75rem)/1.3 var(--hw-pg-font-ui, var(--hw-font-ui))",
            letterSpacing: "0.08em",
            textTransform: "uppercase",
          }}
        >
          Fantasy
        </p>
        <h2
          id={titleId}
          style={{
            margin: "0 0 0.5rem",
            color: "var(--hw-pg-text)",
            font: "600 1.75rem/1.2 var(--hw-pg-font-display, var(--hw-font-heading-room, serif))",
          }}
        >
          The Lantern Stair
        </h2>
        <p id={descId} style={{ margin: "0 0 1rem", color: "var(--hw-pg-text)", font: "1rem/1.5 var(--hw-pg-font-body, serif)" }}>
          A quiet ascent through a house that keeps its own hours.
        </p>
        <div style={{ display: "flex", flexWrap: "wrap", gap: "0.75rem" }}>
          <Button>Read</Button>
          <Button variant="secondary">Add to shelf</Button>
          <Button variant="secondary" aria-pressed={false}>
            Follow
          </Button>
          <Button variant="quiet">Share</Button>
          <Button variant="link">View story page</Button>
        </div>
        {children}
      </Dialog>
    </div>
  );
}

function openerOf(root: HTMLElement) {
  const opener = root.querySelector<HTMLButtonElement>("[data-hw-overlay-opener]");
  if (!opener) throw new Error("missing opener");
  return opener;
}

async function openPreview(root: HTMLElement) {
  await userEvent.click(openerOf(root));
  return waitFor(() => {
    const dialog = within(root).getByRole("dialog");
    expect(dialog).toBeTruthy();
    return dialog;
  });
}

export const DialogDesktop: Story = {
  globals: roomOn,
  render: () => <Fixture />,
  play: async ({ canvasElement }) => {
    await setViewport(1440, 900);
    const root = document.documentElement;
    window.scrollTo(0, 48);
    const sentinel = canvasElement.querySelector("[data-hw-shift-sentinel]");
    if (!sentinel) throw new Error("missing sentinel");
    const before = {
      width: root.clientWidth,
      left: sentinel.getBoundingClientRect().left,
      top: sentinel.getBoundingClientRect().top,
      scroll: window.scrollY,
    };
    expect(before.scroll).toBeGreaterThan(0);
    const dialog = await openPreview(canvasElement);
    await waitFor(() => expect(dialog.classList.contains("hw-overlay--sheet")).toBe(false));
    expect(dialog.getAttribute("aria-labelledby")).toBe("hw-overlay-title");
    expect(within(canvasElement).getByRole("dialog", { name: "The Lantern Stair" })).toBe(dialog);
    expect(dialog.textContent).toContain("Follow");
    expect(dialog.textContent).not.toMatch(/\bLike\b/);
    expect(getComputedStyle(dialog).zIndex).toBe("70");
    expect(getComputedStyle(root).scrollbarGutter).toBe("stable");
    expect(getComputedStyle(root).overflow).toBe("hidden");
    expect(root.clientWidth).toBe(before.width);
    expect(sentinel.getBoundingClientRect().left).toBe(before.left);
    expect(sentinel.getBoundingClientRect().top).toBe(before.top);
    expect(document.activeElement?.id).toBe("hw-overlay-title");
    await waitFor(() => expect(window.location.hash).toBe("#preview=lantern-stair"));

    for (let step = 0; step < 8; step += 1) {
      await userEvent.tab();
      expect(dialog.contains(document.activeElement)).toBe(true);
    }
    await userEvent.tab({ shift: true });
    expect(dialog.contains(document.activeElement)).toBe(true);

    await setViewport(720, 800);
    await waitFor(() => expect(dialog.classList.contains("hw-overlay--sheet")).toBe(true));
    expect(dialog.querySelector(".hw-overlay__grabber")).toBeTruthy();
    await setViewport(721, 800);
    await waitFor(() => expect(dialog.classList.contains("hw-overlay--sheet")).toBe(false));

    await userEvent.keyboard("{Escape}");
    await waitFor(() => expect(within(canvasElement).queryByRole("dialog")).toBeNull());
    expect(document.activeElement).toBe(openerOf(canvasElement));
    await waitFor(() => expect(window.location.hash).toBe(""));
    expect(root.classList.contains("hw-overlay-open")).toBe(false);
    expect(getComputedStyle(root).overflow).not.toBe("hidden");
    await waitFor(() => expect(window.scrollY).toBe(before.scroll));
  },
};

export const OpenDialog: Story = {
  globals: roomOn,
  render: () => <Fixture initial previewId={null} />,
  play: async ({ canvasElement }) => {
    await setViewport(1440, 900);
    const dialog = await waitFor(() => within(canvasElement).getByRole("dialog", { name: "The Lantern Stair" }));
    await waitFor(() => expect(dialog.classList.contains("hw-overlay--sheet")).toBe(false));
    const panel = dialog.querySelector(".hw-overlay__panel");
    if (!panel) throw new Error("missing panel");
    const root = document.documentElement;
    try {
      const quiet = !window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      if (quiet) expect(getComputedStyle(panel).animationName).toBe("hw-overlay-rise");
      root.setAttribute("data-hw-fx", "off");
      expect(getComputedStyle(panel).animationName).toBe("none");
    } finally {
      root.removeAttribute("data-hw-fx");
    }
  },
};

export const Sheet: Story = {
  globals: roomOn,
  render: () => <Fixture initial previewId={null} />,
  play: async ({ canvasElement }) => {
    await setViewport(360, 800);
    const dialog = await waitFor(() => within(canvasElement).getByRole("dialog"));
    await waitFor(() => expect(dialog.classList.contains("hw-overlay--sheet")).toBe(true));
    expect(dialog.querySelector(".hw-overlay__grabber")).toBeTruthy();
    expect(document.documentElement.scrollWidth).toBeLessThanOrEqual(window.innerWidth + 1);
  },
};

export const SwipeToClose: Story = {
  globals: roomOn,
  render: () => <Fixture />,
  play: async ({ canvasElement }) => {
    await setViewport(390, 844);
    expect(window.matchMedia("(max-width: 720px)").matches).toBe(true);
    const dialog = await openPreview(canvasElement);
    await waitFor(() => expect(dialog.classList.contains("hw-overlay--sheet")).toBe(true));
    await waitFor(() => expect(window.location.hash).toBe("#preview=lantern-stair"));
    const grabber = dialog.querySelector(".hw-overlay__grabber");
    if (!grabber) throw new Error("missing grabber");
    const panel = dialog.querySelector(".hw-overlay__panel");
    if (!panel) throw new Error("missing panel");
    const quiet = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (!quiet) expect(getComputedStyle(panel).animationName).toBe("hw-overlay-sheet");
    grabber.dispatchEvent(
      new PointerEvent("pointerdown", { bubbles: true, cancelable: true, clientY: 40, pointerId: 1 }),
    );
    grabber.dispatchEvent(
      new PointerEvent("pointerup", { bubbles: true, cancelable: true, clientY: 120, pointerId: 1 }),
    );
    await waitFor(() => expect(within(canvasElement).queryByRole("dialog")).toBeNull());
    await waitFor(() => expect(window.location.hash).toBe(""));
    expect(document.documentElement.classList.contains("hw-overlay-open")).toBe(false);
  },
};

export const BackRestoresScroll: Story = {
  globals: roomOn,
  render: () => <Fixture />,
  play: async ({ canvasElement }) => {
    await setViewport(1440, 900);
    const sentinel = canvasElement.querySelector("[data-hw-shift-sentinel]");
    if (!sentinel) throw new Error("missing sentinel");
    window.scrollTo(0, 64);
    const scroll = window.scrollY;
    const top = sentinel.getBoundingClientRect().top;
    expect(scroll).toBeGreaterThan(0);
    await openPreview(canvasElement);
    await waitFor(() => expect(window.location.hash).toBe("#preview=lantern-stair"));
    expect(getComputedStyle(document.documentElement).overflow).toBe("hidden");
    expect(sentinel.getBoundingClientRect().top).toBe(top);
    await new Promise<void>((resolve) => {
      window.addEventListener("popstate", () => resolve(), { once: true });
      window.history.back();
    });
    await waitFor(() => expect(within(canvasElement).queryByRole("dialog")).toBeNull());
    expect(window.location.hash).toBe("");
    expect(document.documentElement.classList.contains("hw-overlay-open")).toBe(false);
    await waitFor(() => expect(window.scrollY).toBe(scroll));
  },
};

export const FlagOff: Story = {
  globals: { room: "off", theme: "ember", scheme: "light", time: "day" },
  render: () => <Fixture initial />,
  play: async ({ canvasElement }) => {
    expect(within(canvasElement).queryByRole("dialog")).toBeNull();
    await userEvent.click(openerOf(canvasElement));
    expect(within(canvasElement).queryByRole("dialog")).toBeNull();
    expect(document.documentElement.classList.contains("hw-overlay-open")).toBe(false);
    expect(window.location.hash).toBe("");
  },
};
