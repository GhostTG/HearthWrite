import type { ElementType, ReactNode } from "react";
import type { TypeVariant } from "../tokens/tokens";
import "./text.css";

type TextProps = {
  variant?: TypeVariant;
  as?: ElementType;
  className?: string;
  id?: string;
  children: ReactNode;
};

export function Text({ variant = "body", as, className = "", id, children }: TextProps) {
  const Tag = as ?? (variant === "hero" || variant === "title" ? "h2" : "p");
  return (
    <Tag id={id} className={`hw-text hw-text--${variant} ${className}`.trim()}>
      {children}
    </Tag>
  );
}
