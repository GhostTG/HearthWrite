import type { ReactNode } from "react";

export function Check() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" aria-hidden="true">
      <path d="M5 12.5l4.2 4.2L19 7" />
    </svg>
  );
}

export function Group({
  title,
  summary,
  action,
  children,
}: {
  title: string;
  summary: string;
  action?: ReactNode;
  children: ReactNode;
}) {
  return (
    <section className="hw-e7-panel__g" aria-label={title}>
      <div className="hw-e7-panel__gh">
        <span className="hw-e7-panel__gt">{title}</span>
        <span className="hw-e7-panel__sum">{summary || "Any"}</span>
        {action ? <div className="hw-e7-panel__gact">{action}</div> : null}
      </div>
      {children}
    </section>
  );
}

/** One-thumb slider. Values stay on the existing query fields (rating_min, updates_per_week_min). */
export function ClaySlider({
  label,
  min,
  max,
  step,
  value,
  valueText,
  ticks,
  onChange,
}: {
  label: string;
  min: number;
  max: number;
  step: number;
  value: number;
  valueText: string;
  ticks: string[];
  onChange: (value: number) => void;
}) {
  const span = max > min ? max - min : 1;
  const pct = Math.min(100, Math.max(0, ((value - min) / span) * 100));
  const at = (n: number) => `${((n - min) / span) * 100}%`;
  return (
    <div className="hw-e7-slider">
      <div className="hw-e7-slider__range">
        <span className="hw-e7-slider__track" />
        <span className="hw-e7-slider__fill" style={{ width: `${pct}%` }} />
        <span className="hw-e7-slider__dots" aria-hidden="true">
          {ticks.map((tick, i) => {
            const stopVal = min + (span * i) / Math.max(1, ticks.length - 1);
            const passed = value >= stopVal - 0.001;
            return (
              <i
                key={tick}
                className={passed ? "is-passed" : undefined}
                style={{ left: at(stopVal) }}
              />
            );
          })}
        </span>
        <input
          type="range"
          min={min}
          max={max}
          step={step}
          value={value}
          aria-label={label}
          aria-valuetext={valueText}
          onChange={(event) => onChange(Number(event.target.value))}
        />
      </div>
      <div className="hw-e7-slider__ticks" aria-hidden="true">
        {ticks.map((tick, i) => {
          const stopVal = min + (span * i) / Math.max(1, ticks.length - 1);
          const isCurrent = Math.abs(value - stopVal) < 0.01;
          return (
            <button
              key={tick}
              type="button"
              tabIndex={-1}
              className={`hw-e7-slider__tick${isCurrent ? " is-on" : ""}`}
              style={{ left: at(stopVal) }}
              onClick={() => onChange(stopVal)}
            >
              {tick}
            </button>
          );
        })}
      </div>
    </div>
  );
}

export function Seg({
  label,
  value,
  options,
  onChange,
}: {
  label: string;
  value: string;
  options: Array<{ key: string; label: string }>;
  onChange: (key: string) => void;
}) {
  return (
    <div className="hw-e7-panel__seg" role="radiogroup" aria-label={label}>
      {options.map((opt) => (
        <button
          key={opt.key}
          type="button"
          role="radio"
          aria-checked={value === opt.key}
          className={value === opt.key ? "is-on" : undefined}
          onClick={() => onChange(opt.key)}
        >
          {opt.label}
        </button>
      ))}
    </div>
  );
}

export function Chip({
  label,
  on,
  out,
  ariaLabel,
  onClick,
  hint,
}: {
  label: string;
  on?: boolean;
  out?: boolean;
  ariaLabel?: string;
  onClick: () => void;
  hint?: string;
}) {
  return (
    <button
      type="button"
      className={`hw-e7-panel__xo${on ? " is-on" : ""}${out ? " is-out" : ""}`}
      aria-pressed={on || out ? true : false}
      aria-label={ariaLabel || (out ? `${label}, excluded` : label)}
      onClick={onClick}
    >
      {out ? <s>Not</s> : null}
      {label}
      {hint ? <em>{hint}</em> : null}
    </button>
  );
}
