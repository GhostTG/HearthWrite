import type { ReactNode } from "react";
import "./segmented.css";
import "./room-controls.css";

export type SegmentedOption<T extends string = string> = {
  value: T;
  label: ReactNode;
};

type SegmentedProps<T extends string = string> = {
  options: SegmentedOption<T>[];
  value: T;
  onChange: (value: T) => void;
  className?: string;
  ariaLabel?: string;
};

export function Segmented<T extends string = string>({
  options,
  value,
  onChange,
  className = "",
  ariaLabel = "Options",
}: SegmentedProps<T>) {
  return (
    <div className={`hw-seg ${className}`.trim()} role="group" aria-label={ariaLabel}>
      {options.map((opt) => {
        const on = opt.value === value;
        return (
          <button
            key={opt.value}
            type="button"
            className={`hw-seg__btn ${on ? "is-on" : ""}`.trim()}
            aria-pressed={on}
            onClick={() => onChange(opt.value)}
          >
            {opt.label}
          </button>
        );
      })}
    </div>
  );
}
