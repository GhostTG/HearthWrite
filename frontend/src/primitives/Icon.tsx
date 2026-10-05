import "./icon.css";
import {
  FILL_ICONS,
  STROKE_ICONS,
  type FillIconName,
  type IconName,
  type StrokeIconName,
} from "./iconPaths";

export type { IconName };

type IconProps = {
  name: IconName;
  className?: string;
  title?: string;
  /** Visual size — default md (18–20px chrome). */
  size?: "sm" | "md" | "lg";
};

export function Icon({ name, className = "", title, size = "md" }: IconProps) {
  const stroke = name in STROKE_ICONS ? STROKE_ICONS[name as StrokeIconName] : null;
  const fill = name in FILL_ICONS ? FILL_ICONS[name as FillIconName] : null;
  const sizeClass = size === "md" ? "hw-icon--md" : `hw-icon--${size}`;

  return (
    <svg
      className={`hw-icon ${sizeClass} ${stroke ? "hw-icon--stroke" : ""} ${className}`.trim()}
      viewBox="0 0 24 24"
      aria-hidden={title ? undefined : true}
      role={title ? "img" : undefined}
      focusable="false"
    >
      {title ? <title>{title}</title> : null}
      {stroke ? (
        <g
          fill="none"
          stroke="currentColor"
          strokeWidth="1.8"
          strokeLinecap="round"
          strokeLinejoin="round"
          dangerouslySetInnerHTML={{ __html: stroke }}
        />
      ) : (
        <path d={fill ?? ""} />
      )}
    </svg>
  );
}
