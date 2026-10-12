import type { Meta, StoryObj } from "@storybook/react-vite";
import { useLayoutEffect } from "react";

const meta = {
  title: "Tokens/Room page palette",
  tags: ["room"],
  parameters: { layout: "padded" },
} satisfies Meta;

export default meta;

type Story = StoryObj;

const LOOKS = [
  { id: "ember-day", theme: "ember", scheme: "light", label: "Ember Day" },
  { id: "ember-dark", theme: "ember", scheme: "dark", label: "Ember Dark" },
  { id: "cinder", theme: "cinder", scheme: "dark", label: "Cinder" },
  { id: "midnight", theme: "midnight", scheme: "dark", label: "Midnight" },
  { id: "parchment", theme: "parchment", scheme: "dark", label: "Parchment" },
] as const;

function useRoomFlag(on: boolean) {
  useLayoutEffect(() => {
    const root = document.documentElement;
    const previous = root.getAttribute("data-hw-room");
    if (on) root.setAttribute("data-hw-room", "1");
    else root.removeAttribute("data-hw-room");
    return () => {
      if (previous == null) root.removeAttribute("data-hw-room");
      else root.setAttribute("data-hw-room", previous);
    };
  }, [on]);
}

function channel(hex: string) {
  const n = hex.trim().replace("#", "");
  return [0, 2, 4].map((i) => parseInt(n.slice(i, i + 2), 16));
}

function lin(v: number) {
  const c = v / 255;
  return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
}

function contrast(a: number[], b: number[]) {
  const lum = (rgb: number[]) => 0.2126 * lin(rgb[0]) + 0.7152 * lin(rgb[1]) + 0.0722 * lin(rgb[2]);
  const l1 = lum(a);
  const l2 = lum(b);
  const [hi, lo] = l1 > l2 ? [l1, l2] : [l2, l1];
  return (hi + 0.05) / (lo + 0.05);
}

function readRatios(node: HTMLElement): string {
  const raw = (name: string) => getComputedStyle(node).getPropertyValue(name).trim();
  const bg = channel(raw("--hw-pg-bg"));
  const text = channel(raw("--hw-pg-text"));
  const accent = channel(raw("--hw-pg-accent"));
  const onAccent = channel(raw("--hw-pg-on-accent"));
  const textRgb = raw("--hw-pg-text-rgb")
    .split(",")
    .map((part) => Number(part.trim()));
  const faintAlpha = Number((raw("--hw-pg-faint").match(/,\s*([0-9.]+)\s*\)/) ?? [])[1]);
  const mutedAlpha = Number((raw("--hw-pg-muted").match(/,\s*([0-9.]+)\s*\)/) ?? [])[1]);
  const over = (alpha: number) =>
    textRgb.map((v, i) => Math.round(v * alpha + bg[i] * (1 - alpha)));
  const ratio = (value: number) => (Number.isFinite(value) ? value.toFixed(2) : "—");
  return [
    `text ${ratio(contrast(text, bg))}`,
    `muted ${ratio(contrast(over(mutedAlpha), bg))}`,
    `faint ${ratio(contrast(over(faintAlpha), bg))}`,
    `accent ${ratio(contrast(accent, bg))}`,
    `on-accent ${ratio(contrast(onAccent, accent))}`,
  ].join(" · ");
}

function Swatches() {
  useRoomFlag(true);

  useLayoutEffect(() => {
    document.querySelectorAll<HTMLElement>("[data-hw-pg-look]").forEach((node) => {
      const out = node.querySelector("[data-hw-pg-ratios]");
      if (out) out.textContent = readRatios(node);
    });
  }, []);

  return (
    <div style={{ display: "grid", gap: "1rem", fontFamily: "var(--hw-pg-font-ui)" }}>
      <p style={{ margin: 0, maxWidth: "46rem", lineHeight: 1.5 }}>
        Five Room looks (D1). Numbers are text, muted, faint and accent on the page
        background, then on-accent on accent. The gate is 7:1 for text and 4.5:1
        for the rest. Sticky offset stays <code>--hw-global-nav-h</code>.
      </p>
      <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(14rem, 1fr))", gap: "1rem" }}>
        {LOOKS.map((look) => (
          <article
            key={look.id}
            className="hw-pg-swatch"
            data-hw-pg-look={look.id}
            data-hw-theme={look.theme}
            data-hw-scheme={look.scheme}
            style={{
              background: "var(--hw-pg-bg)",
              color: "var(--hw-pg-text)",
              padding: "1rem",
              border: "1px solid var(--hw-pg-line)",
            }}
          >
            <h2
              style={{
                fontFamily: "var(--hw-pg-font-display)",
                fontWeight: 500,
                fontSize: "var(--hw-pg-type-title)",
                lineHeight: "var(--hw-pg-leading-display)",
                margin: "0 0 0.35rem",
              }}
            >
              {look.label}
            </h2>
            <p style={{ color: "var(--hw-pg-muted)", margin: "0 0 0.25rem" }}>Muted secondary</p>
            <p style={{ color: "var(--hw-pg-faint)", margin: "0 0 0.75rem", fontSize: "var(--hw-pg-type-ui)" }}>
              Faint label
            </p>
            <p style={{ color: "var(--hw-pg-accent)", margin: "0 0 0.75rem" }}>Accent</p>
            <span
              style={{
                display: "inline-block",
                background: "var(--hw-pg-accent)",
                color: "var(--hw-pg-on-accent)",
                padding: "0.4rem 0.75rem",
              }}
            >
              On accent
            </span>
            <p data-hw-pg-ratios style={{ margin: "0.75rem 0 0", fontSize: "var(--hw-pg-type-ui)", lineHeight: 1.45 }}>…</p>
          </article>
        ))}
      </div>
    </div>
  );
}

function FlagOffProbe() {
  useRoomFlag(false);

  useLayoutEffect(() => {
    const node = document.querySelector<HTMLElement>("[data-hw-pg-flag-off]");
    const out = node?.querySelector("[data-hw-pg-flag-report]");
    const page = node ? getComputedStyle(node).getPropertyValue("--hw-pg-bg").trim() : "";
    const room = document.documentElement.getAttribute("data-hw-room");
    if (out) {
      out.textContent =
        page === "" && room == null
          ? "unchanged: --hw-pg-bg is unset"
          : `unexpected: room=${room ?? "null"} bg=${page || "empty"}`;
    }
  }, []);

  return (
    <div data-hw-pg-flag-off className="hw-pg-swatch" data-hw-theme="ember" data-hw-scheme="light">
      <p data-hw-pg-flag-report style={{ fontFamily: "var(--hw-font-ui)", margin: 0 }}>…</p>
    </div>
  );
}

export const FiveLooks: Story = { render: () => <Swatches /> };
export const FlagOff: Story = { render: () => <FlagOffProbe /> };
