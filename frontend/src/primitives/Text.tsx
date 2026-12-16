import type { ElementType, ReactNode } from "react";
import type { TypeVariant } from "../tokens/tokens";
import "./text.css";

type TextProps = {
  variant?: TypeVariant;
  as?: ElementType;
  className?: string;
  id?: string;
  /** Native title tooltip — used by StoryCard for the full name when the label is ellipsized. */
  title?: string;
  children: ReactNode;
};

export function Text({ variant = "body", as, className = "", id, title, children }: TextProps) {
  const Tag = as ?? (variant === "hero" || variant === "title" ? "h2" : "p");
  return (
    <Tag id={id} title={title} className={`hw-text hw-text--${variant} ${className}`.trim()}>
      {children}
    </Tag>
  );
}
