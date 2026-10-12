import type { Meta, StoryObj } from "@storybook/react-vite";
import { useLayoutEffect } from "react";

const meta = {
  title: "Tokens/Room heading font",
  tags: ["room"],
  parameters: { layout: "fullscreen" },
} satisfies Meta;

export default meta;

type Story = StoryObj;

const roomStack = "var(--hw-font-heading-room)";

/**
 * Three Cormorant Garamond faces under the Room flag, plus the Lora Italic
 * fallback used when the family file is missing. The page palette reads
 * --hw-font-heading-room as --hw-pg-font-display.
 */
function Specimen() {
  useLayoutEffect(() => {
    const root = document.documentElement;
    const previous = root.getAttribute("data-hw-room");
    root.setAttribute("data-hw-room", "1");
    return () => {
      if (previous == null) root.removeAttribute("data-hw-room");
      else root.setAttribute("data-hw-room", previous);
    };
  }, []);

  return (
    <article
      style={{
        background: "var(--hw-bg)",
        color: "var(--hw-text)",
        padding: "var(--hw-page-pad)",
        maxWidth: "42rem",
      }}
    >
      <p
        style={{
          fontFamily: "var(--hw-font-ui)",
          fontSize: "var(--hw-type-xs)",
          letterSpacing: "var(--hw-tracking-kicker)",
          textTransform: "uppercase",
          color: "var(--hw-text-muted)",
          margin: "0 0 var(--hw-space-md)",
        }}
      >
        Room heading specimen
      </p>
      <h1
        style={{
          fontFamily: roomStack,
          fontWeight: 500,
          fontStyle: "normal",
          fontSize: "var(--hw-type-hero)",
          lineHeight: "var(--hw-leading-tight)",
          margin: "0 0 var(--hw-space-lg)",
        }}
      >
        The hearth keeps what the night forgets
      </h1>
      <h2
        style={{
          fontFamily: roomStack,
          fontWeight: 600,
          fontStyle: "normal",
          fontSize: "var(--hw-type-xl)",
          lineHeight: "var(--hw-leading-tight)",
          margin: "0 0 var(--hw-space-md)",
        }}
      >
        Emberwright, in semibold
      </h2>
      <p
        style={{
          fontFamily: roomStack,
          fontWeight: 400,
          fontStyle: "italic",
          fontSize: "var(--hw-type-lg)",
          lineHeight: "var(--hw-leading-body)",
          margin: "0 0 var(--hw-space-lg)",
        }}
      >
        a story told by the fire, café, naïve, façade
      </p>
      <p
        style={{
          fontFamily: roomStack,
          fontWeight: 500,
          fontStyle: "normal",
          fontSize: "var(--hw-type-lg)",
          lineHeight: "var(--hw-leading-body)",
          margin: "0 0 var(--hw-space-lg)",
        }}
      >
        Zażółć gęślą jaźń · Árvíztűrő · Șița · Đặng
      </p>
      <p
        style={{
          fontFamily: '"Cormorant Garamond Unavailable", "Lora", Georgia, serif',
          fontWeight: 400,
          fontStyle: "italic",
          fontSize: "var(--hw-type-lg)",
          lineHeight: "var(--hw-leading-body)",
          margin: "0 0 var(--hw-space-sm)",
        }}
      >
        Lora Italic, when Cormorant is missing
      </p>
      <p
        style={{
          fontFamily: "var(--hw-font-display)",
          fontWeight: 500,
          fontSize: "var(--hw-type-md)",
          lineHeight: "var(--hw-leading-body)",
          color: "var(--hw-text-muted)",
          margin: 0,
        }}
      >
        Flag-off display stays Playfair.
      </p>
    </article>
  );
}

export const ThreeFaces: Story = {
  render: () => <Specimen />,
};
