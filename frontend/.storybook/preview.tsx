import type { Preview } from "@storybook/react-vite";
import "../../wp-content/themes/kadence-child/CSS/HearthWriteFonts.css";
import "../src/index.css";
import { applyThemePack, THEME_PACKS, type ThemePack, type ThemeScheme } from "../src/theme";

const preview: Preview = {
  globalTypes: {
    theme: {
      description: "Hearthwrite UI theme pack",
      toolbar: {
        title: "Theme",
        icon: "paintbrush",
        items: THEME_PACKS.map((id) => ({ value: id, title: id })),
      },
    },
    scheme: {
      description: "Light or dark scheme. Cinder is always dark (D1).",
      toolbar: {
        title: "Scheme",
        icon: "circlehollow",
        items: [
          { value: "light", title: "light" },
          { value: "dark", title: "dark" },
        ],
      },
    },
  },
  initialGlobals: {
    theme: "ember",
    scheme: "light",
  },
  decorators: [
    (Story, context) => {
      const pack = (context.globals.theme as ThemePack) || "ember";
      let scheme = (context.globals.scheme as ThemeScheme) || "light";
      if (pack === "cinder") scheme = "dark";
      applyThemePack(pack, scheme);
      return Story();
    },
  ],
  parameters: {
    layout: "fullscreen",
    backgrounds: { disable: true },
    // Stories stay on todo (or their own story-level override).
    a11y: { test: "todo" },
  },
};

export default preview;
