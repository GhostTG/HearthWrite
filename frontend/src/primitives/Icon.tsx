import "./icon.css";

const FILL_PATHS = {
  flame:
    "M12 2s4 4.2 4 8.2c0 2.4-1.4 4.4-3.4 5.4.6-.8 1-1.8 1-2.9 0-3.2-2.6-4.8-2.6-4.8S8 10.2 8 13.4c0 2.4 1.8 4.4 4 4.6-3.4.4-6-2.2-6-5.8C6 7.4 12 2 12 2z",
} as const;

const STROKE_PATHS = {
  chevron: "M9 6l6 6-6 6",
  clock: "M12 5.5a6.5 6.5 0 1 1 0 13 6.5 6.5 0 0 1 0-13z M12 8.2v4.1l2.6 1.5",
  target: "M12 5.2a6.8 6.8 0 1 1 0 13.6 6.8 6.8 0 0 1 0-13.6z M12 8.4a3.6 3.6 0 1 1 0 7.2 3.6 3.6 0 0 1 0-7.2z M12 11.2a.8.8 0 1 1 0 1.6.8.8 0 0 1 0-1.6z",
  flameLine:
    "M12 3.5c2.4 3.2 3.6 5.6 3.6 8.1 0 2.1-1.2 3.8-3 4.7.5-.7.8-1.6.8-2.6 0-2.6-2.2-4.1-2.2-4.1S8.8 11 8.8 13.8c0 2.1 1.5 3.8 3.4 4.1-2.9.3-5.2-1.9-5.2-5 0-3.6 5-9.4 5-9.4z M9.8 19.4h4.4",
  people:
    "M9.2 11.2a2.6 2.6 0 1 1 0-5.2 2.6 2.6 0 0 1 0 5.2z M14.8 11.8a2.2 2.2 0 1 0-0.2-4.4 M4.6 18.4c.4-2.6 2.4-4 4.6-4s4.2 1.4 4.6 4 M13.4 14.8c1.8.2 3.4 1.2 3.8 3.2",
  envelope:
    "M4.5 7.2h15v10.2h-15z M4.5 7.2l7.5 5.4 7.5-5.4",
  user:
    "M12 12.2a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M6.2 19c.5-2.8 2.7-4.3 5.8-4.3s5.3 1.5 5.8 4.3",
} as const;

type FillName = keyof typeof FILL_PATHS;
type StrokeName = keyof typeof STROKE_PATHS;
type IconName = FillName | StrokeName;

type IconProps = {
  name: IconName;
  className?: string;
  title?: string;
};

export function Icon({ name, className = "", title }: IconProps) {
  const stroke = name in STROKE_PATHS ? STROKE_PATHS[name as StrokeName] : null;
  const fill = name in FILL_PATHS ? FILL_PATHS[name as FillName] : null;

  return (
    <svg
      className={`hw-icon hw-icon--md ${stroke ? "hw-icon--stroke" : ""} ${className}`.trim()}
      viewBox="0 0 24 24"
      aria-hidden={title ? undefined : true}
      role={title ? "img" : undefined}
    >
      {title ? <title>{title}</title> : null}
      {stroke ? (
        <path
          d={stroke}
          fill="none"
          stroke="currentColor"
          strokeWidth="1.25"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      ) : (
        <path d={fill ?? ""} />
      )}
    </svg>
  );
}
