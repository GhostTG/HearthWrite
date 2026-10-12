import type { ElementType, ReactNode } from "react";
import type { TypeVariant } from "../tokens/tokens";
import "../../../wp-content/themes/kadence-child/CSS/HearthWriteRoom.css";
import "./text.css";

export type RoomTypeVariant = "display" | "subtitle" | "kicker";

const ROOM_TYPE_CLASS: Record<RoomTypeVariant, string> = {
  display: "hw-pg-type-display",
  subtitle: "hw-pg-type-title",
  kicker: "hw-pg-type-label",
};

type TextProps = {
  variant?: TypeVariant | RoomTypeVariant;
  as?: ElementType;
  className?: string;
  id?: string;
  children: ReactNode;
};

function isRoomVariant(variant: string): variant is RoomTypeVariant {
  return variant === "display" || variant === "subtitle" || variant === "kicker";
}

export function Text({ variant = "body", as, className = "", id, children }: TextProps) {
  const room = isRoomVariant(variant);
  const Tag = as ?? (variant === "hero" || variant === "title" || variant === "display" || variant === "subtitle" ? "h2" : "p");
  const roomClass = room ? ROOM_TYPE_CLASS[variant] : "";
  return (
    <Tag id={id} className={`hw-text hw-text--${variant} ${roomClass} ${className}`.trim()}>
      {children}
    </Tag>
  );
}
