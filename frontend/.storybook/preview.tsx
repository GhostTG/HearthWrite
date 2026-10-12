import type { Preview } from "@storybook/react-vite";
import "../../wp-content/themes/kadence-child/CSS/HearthWriteFonts.css";
import "../src/index.css";
import { applyThemePack, THEME_PACKS, type ThemePack, type ThemeScheme } from "../src/theme";

type RoomFlag = "off" | "on";
type RoomTime = "day" | "dusk" | "night";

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
      description: "Light or dark scheme. Under the Room, only Ember uses light (D1).",
      toolbar: {
        title: "Scheme",
        icon: "circlehollow",
        items: [
          { value: "light", title: "light" },
          { value: "dark", title: "dark" },
        ],
      },
    },
    room: {
      description: "Room flag. Off leaves legacy packs, including the cinder fold.",
      toolbar: {
        title: "Room",
        icon: "lightning",
        items: [
          { value: "off", title: "off" },
          { value: "on", title: "on" },
        ],
      },
    },
    time: {
      description: "Room time of day. Scene pages use it; page tokens use the scheme.",
      toolbar: {
        title: "Time",
        icon: "time",
        items: [
          { value: "day", title: "day" },
          { value: "dusk", title: "dusk" },
          { value: "night", title: "night" },
        ],
      },
    },
  },
  initialGlobals: {
    theme: "ember",
    scheme: "light",
    room: "off",
    time: "dusk",
  },
  decorators: [
    (Story, context) => {
      const pack = (context.globals.theme as ThemePack) || "ember";
      const roomOn = (context.globals.room as RoomFlag) === "on";
      let scheme = (context.globals.scheme as ThemeScheme) || "light";
      if (roomOn && pack !== "ember") scheme = "dark";
      if (!roomOn && pack === "cinder") scheme = "dark";
      applyThemePack(pack, scheme, roomOn);
      const root = document.documentElement;
      if (roomOn) {
        root.setAttribute("data-hw-room", "1");
        root.setAttribute("data-hw-time", (context.globals.time as RoomTime) || "dusk");
      } else {
        root.removeAttribute("data-hw-room");
        root.removeAttribute("data-hw-time");
      }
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
