import { useLayoutEffect } from "react";
import type { Meta, StoryObj } from "@storybook/react-vite";
import { expect } from "storybook/test";
import "../../../../wp-content/themes/kadence-child/CSS/HearthWriteGlobalNav.css";
import "../../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";

const meta = {
  title: "Visual/Room global nav desktop",
  tags: ["room"],
  parameters: { layout: "fullscreen" },
} satisfies Meta;

export default meta;

type Story = StoryObj;

function Bar({ time, fx }: { time: string | null; fx: string }) {
  useLayoutEffect(() => {
    const root = document.documentElement;
    const body = document.body;
    root.setAttribute("data-hw-room", "1");
    root.setAttribute("data-hw-theme", "ember");
    root.setAttribute("data-hw-scheme", "light");
    root.setAttribute("data-hw-fx", fx);
    if (time) root.setAttribute("data-hw-time", time);
    else root.removeAttribute("data-hw-time");
    body.classList.add("hw-room");
    return () => {
      body.classList.remove("hw-room");
    };
  }, [time, fx]);

  return (
    <>
      <header className="hw-site-header hw-global-nav" data-hw-global-nav data-hw-room-owned="nav" role="banner">
        <div className="hw-site-header__inner hw-global-nav__inner">
          <a className="hw-global-nav__brand" href="#home" aria-label="Hearthwrite home">
            <span className="hw-global-nav__brand-mark" aria-hidden="true" />
            <span className="hw-global-nav__brand-text">Hearthwrite</span>
          </a>
          <nav className="hw-global-nav__center" aria-label="Primary">
            <a className="hw-global-nav__link" href="#explore">
              Explore
            </a>
            <a className="hw-global-nav__link hw-global-nav__link--write" href="#write">
              Write
            </a>
            <div className="hw-global-nav__flyout" hidden>
              <a className="hw-global-nav__flyout-link" href="#library">
                Library
              </a>
            </div>
          </nav>
          <div className="hw-global-nav__actions">
            <button type="button" className="hw-theme-mode" aria-label="Lamp: Day. Next is Dusk.">
              <span className="hw-theme-mode__glyph" aria-hidden="true" />
              <span className="hw-theme-mode__badge">A</span>
            </button>
          </div>
        </div>
      </header>
      <h2>Section</h2>
    </>
  );
}

function barStyle(canvas: HTMLElement): CSSStyleDeclaration {
  const header = canvas.querySelector(".hw-global-nav");
  if (!(header instanceof HTMLElement)) throw new Error("nav missing");
  return getComputedStyle(header);
}

export const Solid: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "day" },
  render: () => <Bar time={null} fx="off" />,
  play: async ({ canvasElement }) => {
    await expect(document.documentElement.getAttribute("data-hw-time")).toBeNull();
    const bar = barStyle(canvasElement);
    await expect(bar.backgroundColor).not.toBe("transparent");
    await expect(bar.backgroundColor).not.toBe("rgba(0, 0, 0, 0)");
    await expect(bar.backdropFilter).not.toContain("blur");
    const word = canvasElement.querySelector(".hw-global-nav__brand-text");
    if (!(word instanceof HTMLElement)) throw new Error("wordmark missing");
    await expect(getComputedStyle(word).fontFamily.toLowerCase()).toContain("cormorant");
    const brand = canvasElement.querySelector(".hw-global-nav__brand");
    if (!(brand instanceof HTMLElement)) throw new Error("brand missing");
    brand.focus({ focusVisible: true });
    const ring = getComputedStyle(brand);
    await expect(parseFloat(ring.outlineWidth)).toBeGreaterThanOrEqual(3);
    const heading = canvasElement.querySelector("h2");
    if (!(heading instanceof HTMLElement)) throw new Error("heading missing");
    await expect(parseFloat(getComputedStyle(heading).scrollMarginTop)).toBeGreaterThan(60);
    const flyout = canvasElement.querySelector(".hw-global-nav__flyout");
    if (!(flyout instanceof HTMLElement)) throw new Error("flyout missing");
    await expect(getComputedStyle(flyout).backdropFilter).not.toContain("blur");
  },
};

export const SceneFull: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "dusk" },
  render: () => <Bar time="dusk" fx="full" />,
  play: async ({ canvasElement }) => {
    const bar = barStyle(canvasElement);
    await expect(bar.backdropFilter).toContain("blur");
  },
};

export const SceneQuiet: Story = {
  globals: { room: "on", theme: "ember", scheme: "light", time: "day" },
  render: () => <Bar time="day" fx="off" />,
  play: async ({ canvasElement }) => {
    const bar = barStyle(canvasElement);
    await expect(bar.backdropFilter).not.toContain("blur");
    await expect(bar.backgroundColor).not.toBe("rgba(0, 0, 0, 0)");
  },
};
