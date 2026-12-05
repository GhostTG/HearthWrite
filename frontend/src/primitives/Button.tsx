import type { ButtonHTMLAttributes, MouseEvent, ReactNode } from "react";
import "./button.css";
import "./room-controls.css";

export type ButtonVariant = "primary" | "secondary" | "quiet" | "danger" | "ghost" | "link";
export type ButtonSize = "md" | "small" | "lg";

type ButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, "onClick"> & {
  variant?: ButtonVariant;
  size?: ButtonSize;
  href?: string;
  onClick?: (event: MouseEvent<HTMLElement>) => void;
  children: ReactNode;
};

export function Button({
  variant = "primary",
  size = "md",
  href,
  className = "",
  children,
  ...rest
}: ButtonProps) {
  const sizeClass = size === "md" ? "" : `hw-btn--${size}`;
  const cls = `hw-btn hw-btn--${variant} ${sizeClass} ${className}`.trim();
  if (href) {
    return (
      <a className={cls} href={href} onClick={rest.onClick}>
        {children}
      </a>
    );
  }
  return (
    <button type="button" className={cls} {...rest}>
      {children}
    </button>
  );
}
