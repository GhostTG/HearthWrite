import type { ReactNode } from "react";
import "./bookshelf-row.css";

export type BookshelfSize = "default" | "featured";

type BookshelfRowProps = {
  children: ReactNode;
  /** `featured` = continue-reading (slightly larger than shelf defaults). */
  size?: BookshelfSize;
  className?: string;
  "aria-label"?: string;
};

/**
 * Studio-style wood shelf chrome. Children are book covers; captions hang under the plank.
 */
export function BookshelfRow({
  children,
  size = "default",
  className = "",
  "aria-label": ariaLabel,
}: BookshelfRowProps) {
  const classes = [
    "hw-bookshelf-row",
    `hw-bookshelf-row--${size}`,
    className.trim(),
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <div className={classes} aria-label={ariaLabel}>
      <div className="hw-bookshelf-row__books">{children}</div>
      <div className="hw-bookshelf-row__contact" aria-hidden="true" />
      <div className="hw-bookshelf-row__top" aria-hidden="true" />
      <div className="hw-bookshelf-row__front" aria-hidden="true" />
      <div className="hw-bookshelf-row__shadow" aria-hidden="true" />
    </div>
  );
}

type BookshelfBookProps = {
  children: ReactNode;
  className?: string;
};

export function BookshelfBook({ children, className = "" }: BookshelfBookProps) {
  return (
    <div className={`hw-bookshelf-row__book${className ? ` ${className}` : ""}`}>
      {children}
    </div>
  );
}
