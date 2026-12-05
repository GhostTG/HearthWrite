import type { ButtonHTMLAttributes, CSSProperties, ReactNode } from "react";
import type { BookPresentation } from "./types";
import "./tokens/object.css";
import "./lighting.css";
import "./materials.css";
import "./book-spine.css";
import "../components/room-cards.css";

/** Read-only slot into --hw-spine-0..11. The title is already a prop; no new field is stored. */
function roomSpineSlot(title: string): number {
  let hash = 2166136261;
  const text = title.trim();
  for (let i = 0; i < text.length; i += 1) {
    hash ^= text.charCodeAt(i);
    hash = Math.imul(hash, 16777619);
  }
  return (hash >>> 0) % 12;
}

export type BookSpineProps = {
  title: string;
  presentation: BookPresentation;
  /** Optional genre mark on the spine foot (restores shelf genre icons). */
  genreIconSrc?: string;
  className?: string;
  style?: CSSProperties;
  /** Accessible name; defaults to title. */
  "aria-label"?: string;
  children?: ReactNode;
} & Omit<ButtonHTMLAttributes<HTMLButtonElement>, "className" | "style" | "children" | "aria-label">;

/**
 * Spine-facing book object — layered geometry (ridge, headband, pages, grain),
 * not a flat genre bar. Materials/bindings come from `deriveBookPresentation`.
 */
export function BookSpine({
  title,
  presentation,
  genreIconSrc = "",
  className = "",
  style,
  "aria-label": ariaLabel,
  type = "button",
  ...rest
}: BookSpineProps) {
  const p = presentation;
  const spineSlot = roomSpineSlot(title);
  const rootClass = [
    "hw-book-spine",
    `hw-book-spine--${p.material}`,
    `hw-book-spine--binding-${p.binding}`,
    `hw-book-spine--ornament-${p.ornament}`,
    `hw-book-spine--type-${p.typeTreatment}`,
    genreIconSrc ? "hw-book-spine--has-icon" : "",
    className.trim(),
  ]
    .filter(Boolean)
    .join(" ");

  const mergedStyle = {
    ...p.styleVars,
    width: p.widthPx,
    height: p.heightPx,
    ...style,
  } as CSSProperties;

  return (
    <button
      type={type}
      className={rootClass}
      style={mergedStyle}
      aria-label={ariaLabel ?? title}
      title={title}
      {...rest}
      data-hw-spine={spineSlot}
    >
      <span className="hw-book-spine__lift">
        <span className="hw-book-spine__shadow hw-object-contact-shadow" aria-hidden="true" />
        <span className="hw-book-spine__pages" aria-hidden="true">
          <span className="hw-book-spine__pages-stack" />
        </span>
        <span className="hw-book-spine__body" aria-hidden="true">
          <span className="hw-book-spine__grain" />
          <span className="hw-book-spine__cylinder" />
          <span className="hw-book-spine__bevel" />
        </span>
        <span className="hw-book-spine__ridge" aria-hidden="true" />
        <span className="hw-book-spine__headband" aria-hidden="true" />
        <span className="hw-book-spine__footband" aria-hidden="true" />
        <span className="hw-book-spine__highlight hw-object-highlight" aria-hidden="true" />
        <span className="hw-book-spine__ao hw-object-ao" aria-hidden="true" />
        <span className="hw-book-spine__ornament" aria-hidden="true" />
        <span className="hw-book-spine__imprint">{title}</span>
        {genreIconSrc ? (
          <span className="hw-book-spine__icon-wrap" aria-hidden="true">
            <img className="hw-book-spine__icon" src={genreIconSrc} alt="" />
          </span>
        ) : null}
      </span>
    </button>
  );
}
