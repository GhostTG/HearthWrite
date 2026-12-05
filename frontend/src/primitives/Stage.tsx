import type { CSSProperties, ReactNode } from "react";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";
import "./stage.css";

export type StageDensity = "wide" | "content" | "cozy" | "rail";
export type StageVariant = "plain" | "room";

export type RoomPaletteOverride = {
  bg?: string;
  tint?: string;
  accent?: string;
  onAccent?: string;
};

type StageProps = {
  density?: StageDensity;
  /** Room page root. Styles apply only under html[data-hw-room="1"]. */
  variant?: StageVariant;
  /** One .hw-pg-glow layer. Ignored unless variant is room. */
  glow?: boolean;
  /** Inline --hw-pg-* override. Ignored unless variant is room. Six-digit hex only. */
  palette?: RoomPaletteOverride;
  /** When true, applies ≥1680px ad-rail content cap. */
  adAware?: boolean;
  /** When false, Stage does not add horizontal padding (parent owns gutters). */
  pad?: boolean;
  className?: string;
  children: ReactNode;
  as?: "div" | "main" | "section";
};

const ROOM_HEX = /^#([0-9a-fA-F]{6})$/;

function roomChannel(hex: string): string {
  const digits = hex.slice(1);
  return [0, 2, 4].map((index) => String(parseInt(digits.slice(index, index + 2), 16))).join(", ");
}

function roomPaletteStyle(palette: RoomPaletteOverride | undefined): CSSProperties | undefined {
  if (!palette) return undefined;
  const style: Record<string, string> = {};
  const map: Array<[keyof RoomPaletteOverride, string]> = [
    ["bg", "bg"],
    ["tint", "tint"],
    ["accent", "accent"],
    ["onAccent", "on-accent"],
  ];
  for (const [key, name] of map) {
    const raw = palette[key];
    if (!raw) continue;
    const match = raw.trim().match(ROOM_HEX);
    if (!match) continue;
    const hex = `#${match[1]}`;
    style[`--hw-pg-${name}`] = hex;
    style[`--hw-pg-${name}-rgb`] = roomChannel(hex);
  }
  return Object.keys(style).length > 0 ? (style as CSSProperties) : undefined;
}

export function Stage({
  density = "wide",
  variant = "plain",
  glow = false,
  palette,
  adAware = false,
  pad = true,
  className = "",
  children,
  as: Tag = "div",
}: StageProps) {
  const room = variant === "room";
  const classes = [
    "hw-stage",
    `hw-stage--${density}`,
    pad ? "hw-stage--pad" : "",
    adAware ? "hw-stage--ad-aware" : "",
    room ? "hw-stage--room hw-pg-root" : "",
    className,
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <Tag className={classes} style={room ? roomPaletteStyle(palette) : undefined}>
      {room && glow ? <div className="hw-pg-glow" aria-hidden="true" /> : null}
      {children}
    </Tag>
  );
}
