import type { ButtonHTMLAttributes, ReactNode } from "react";
import "./chip.css";
import "./room-controls.css";

type ChipProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, "children"> & {
  selected?: boolean;
  count?: number | string;
  children: ReactNode;
};

export function Chip({
  selected = false,
  count,
  className = "",
  children,
  ...rest
}: ChipProps) {
  const cls = `hw-chip ${selected ? "is-on" : ""} ${className}`.trim();
  return (
    <button
      type="button"
      className={cls}
      aria-pressed={selected}
      {...rest}
    >
      {children}
      {count != null ? <span className="hw-chip__count">{count}</span> : null}
    </button>
  );
}
