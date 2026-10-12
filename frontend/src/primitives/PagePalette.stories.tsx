import type { Meta, StoryObj } from "@storybook/react-vite";
import { useLayoutEffect } from "react";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";
import { SectionHead } from "./SectionHead";
import { Stage } from "./Stage";
import { Text } from "./Text";

const PACKS = ["ember", "cinder", "midnight", "parchment"] as const;
const SCHEMES = ["light", "dark"] as const;

function resolvedScheme(pack: (typeof PACKS)[number], scheme: (typeof SCHEMES)[number]) {
  return pack === "ember" ? scheme : "dark";
}

function accentOf(id: string) {
  const node = document.querySelector<HTMLElement>(`[data-hw-pg-look="${id}"]`);
  if (!node) throw new Error(`missing look ${id}`);
  if (node.querySelectorAll(":scope > .hw-pg-glow").length !== 1) {
    throw new Error(`${id} must paint one glow layer`);
  }
  return getComputedStyle(node).getPropertyValue("--hw-pg-accent").replace(/\s/g, "").toLowerCase();
}

function Looks() {
  useLayoutEffect(() => {
    for (const pack of PACKS) {
      for (const scheme of SCHEMES) accentOf(`${pack}-${scheme}`);
    }
    const emberLight = accentOf("ember-light");
    const emberDark = accentOf("ember-dark");
    const cinder = accentOf("cinder-dark");
    const midnight = accentOf("midnight-dark");
    const parchment = accentOf("parchment-dark");
    if (!emberLight || !emberDark || emberLight === emberDark) {
      throw new Error("ember accent did not switch with scheme");
    }
    if (!cinder || !midnight || !parchment || cinder === midnight || midnight === parchment) {
      throw new Error("accent did not switch with pack");
    }
  }, []);

  return (
    <div style={{ display: "grid", gap: "var(--hw-space-md)" }}>
      <h1 className="hw-pg-type-title" style={{ margin: 0 }}>
        Page palette
      </h1>
      <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(16rem, 1fr))", gap: "var(--hw-space-md)" }}>
        {PACKS.flatMap((pack) =>
          SCHEMES.map((scheme) => {
            const resolved = resolvedScheme(pack, scheme);
            const collapsed = resolved !== scheme;
            return (
              <article
                key={`${pack}-${scheme}`}
                className="hw-pg-root hw-pg-swatch"
                data-hw-pg-look={`${pack}-${scheme}`}
                data-hw-theme={pack}
                data-hw-scheme={resolved}
                style={{ overflow: "hidden", minHeight: "16rem", padding: "var(--hw-space-md)" }}
              >
                <div className="hw-pg-glow" aria-hidden="true" />
                <Text variant="kicker">
                  {collapsed ? `${pack} ${scheme} uses the dark scheme` : `${pack} ${scheme}`}
                </Text>
                <Text variant="display">{pack}</Text>
                <Text variant="subtitle">Scheme {resolved}</Text>
                <SectionHead kicker="Section" title="On the table" meta="Shared page palette" />
                <div className="hw-pg-hairline" />
                <Text variant="body">Body copy sits on the page background.</Text>
                <p className="hw-pg-type-meta">Meta line</p>
              </article>
            );
          }),
        )}
      </div>
    </div>
  );
}

function OverrideProbe() {
  const accent = ["#", "145028"].join("");

  useLayoutEffect(() => {
    const overridden = document.querySelector<HTMLElement>(".hw-stage--room");
    const pack = document.querySelector<HTMLElement>("[data-hw-pg-pack]");
    if (!overridden || !pack) throw new Error("missing override roots");
    if (overridden.querySelectorAll(":scope > .hw-pg-glow").length !== 1) {
      throw new Error("override root must paint one glow layer");
    }
    const next = getComputedStyle(overridden).getPropertyValue("--hw-pg-accent").replace(/\s/g, "").toLowerCase();
    const base = getComputedStyle(pack).getPropertyValue("--hw-pg-accent").replace(/\s/g, "").toLowerCase();
    if (!next || !base || next === base) {
      throw new Error("inline accent did not override the pack token");
    }
  }, [accent]);

  return (
    <div style={{ display: "grid", gap: "var(--hw-space-lg)" }}>
      <h1 className="hw-pg-type-title" style={{ margin: 0 }}>
        Inline override
      </h1>
      <div style={{ overflow: "hidden" }}>
        <Stage variant="room" glow palette={{ accent }}>
          <Text variant="kicker">Override</Text>
          <Text variant="display">Cover accent</Text>
          <SectionHead kicker="Section" title="Still one glow" meta="Inline channel" />
        </Stage>
      </div>
      <article className="hw-pg-root hw-pg-swatch" data-hw-pg-pack data-hw-theme="ember" data-hw-scheme="light" style={{ padding: "var(--hw-space-md)" }}>
        <Text variant="body">Pack accent, with no inline channel.</Text>
      </article>
    </div>
  );
}

function FlagOffProbe() {
  useLayoutEffect(() => {
    if (document.documentElement.getAttribute("data-hw-room") === "1") {
      throw new Error("flag-off story stamped the room attribute");
    }
    const node = document.querySelector<HTMLElement>("[data-hw-pg-flag-off]");
    if (!node) throw new Error("missing flag-off root");
    const bg = getComputedStyle(node).backgroundColor;
    if (bg !== "rgba(0, 0, 0, 0)" && bg !== "transparent") {
      throw new Error(`flag-off root painted a background: ${bg}`);
    }
  }, []);

  return (
    <div>
      <h1>Flag off</h1>
      <div className="hw-pg-root hw-stage--room" data-hw-pg-flag-off>
        <div className="hw-pg-glow" aria-hidden="true" />
        <p>The room classes are present and do not paint.</p>
      </div>
    </div>
  );
}

const meta = {
  title: "Primitives/Room/Page palette",
  tags: ["room"],
  globals: {
    room: "on",
    theme: "ember",
    scheme: "light",
  },
  parameters: {
    a11y: { test: "error" },
  },
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const PacksAndSchemes: Story = {
  render: () => <Looks />,
};

export const InlineOverride: Story = {
  render: () => <OverrideProbe />,
};

export const FlagOff: Story = {
  globals: { room: "off", theme: "ember", scheme: "light" },
  render: () => <FlagOffProbe />,
};
