import type { ElementType, ReactNode } from "react";
import type { TypeVariant } from "../tokens/tokens";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";
import "./text.css";

export type RoomTypeVariant = "display" | "subtitle";

const ROOM_TYPE_CLASS: Record<RoomTypeVariant, string> = {
  display: "hw-pg-type-display",
  subtitle: "hw-pg-type-title",
};

type TextProps = {
  variant?: TypeVariant | RoomTypeVariant;
  as?: ElementType;
  className?: string;
  id?: string;
  /** Native title tooltip — used by StoryCard for the full name when the label is ellipsized. */
  title?: string;
  children: ReactNode;
};

function isRoomVariant(variant: string): variant is RoomTypeVariant {
  return variant === "display" || variant === "subtitle";
}

export function Text({ variant = "body", as, className = "", id, title, children }: TextProps) {
  const room = isRoomVariant(variant);
  const Tag = as ?? (variant === "hero" || variant === "title" || variant === "display" || variant === "subtitle" ? "h2" : "p");
  const roomClass = room ? ROOM_TYPE_CLASS[variant] : "";
  return (
    <Tag id={id} title={title} className={`hw-text hw-text--${variant} ${roomClass} ${className}`.trim()}>
      {children}
    </Tag>
  );
}
