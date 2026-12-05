import type { ButtonHTMLAttributes, ReactNode } from "react";
import "./button.css";
import "./room-controls.css";

type IconButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
  /** Visual size — default quiet (36), sm (32), lg (40). */
  size?: "md" | "small" | "lg";
  /** Solid circular primary (e.g. send). */
  variant?: "default" | "primary";
  pressed?: boolean;
  label: string;
  children: ReactNode;
};

export function IconButton({
  size = "md",
  variant = "default",
  pressed = false,
  label,
  className = "",
  children,
  ...rest
}: IconButtonProps) {
  const sizeClass =
    size === "small" ? "hw-btn--small" : size === "lg" ? "hw-btn--lg" : "";
  const variantClass = variant === "primary" ? "hw-btn--primary" : "";
  const cls = [
    "hw-btn",
    "hw-btn--icon",
    sizeClass,
    variantClass,
    pressed ? "is-on" : "",
    className,
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <button
      type="button"
      className={cls}
      aria-label={label}
      aria-pressed={pressed || undefined}
      {...rest}
    >
      {children}
    </button>
  );
}
