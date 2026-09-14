import type { Preview } from "@storybook/react-vite";
import "../../wp-content/themes/kadence-child/CSS/HearthWriteFonts.css";
import "../src/index.css";
import { applyThemePack, THEME_PACKS, type ThemePack } from "../src/theme";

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
  },
  initialGlobals: {
    theme: "ember",
  },
  decorators: [
    (Story, context) => {
      applyThemePack((context.globals.theme as ThemePack) || "ember");
      return Story();
    },
  ],
  parameters: {
    layout: "fullscreen",
    backgrounds: { disable: true },
    a11y: { test: "todo" },
  },
};

export default preview;