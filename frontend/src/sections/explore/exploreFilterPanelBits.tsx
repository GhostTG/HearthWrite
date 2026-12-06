import type { ReactNode } from "react";
import { H3_CLOTH_BLEND, H3_CLOTH_FALLBACK } from "../../tokens/readerThemeSwatches";
import type { ExploreCountPreview } from "../../types/explore";
import { isRealCover } from "../home/h3/h3data";

export function Check() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true">
      <path d="M5 12.5l4.2 4.2L19 7" />
    </svg>
  );
}

export function Group({
  title,
  summary,
  children,
}: {
  title: string;
  summary: string;
  children: ReactNode;
}) {
  return (
    <section className="hw-e7-panel__g" aria-label={title}>
      <div className="hw-e7-panel__gh">
        <span className="hw-e7-panel__gt">{title}</span>
        <span className="hw-e7-panel__sum">{summary || "Any"}</span>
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
  const at = (n: number) => `${((n - min) / span) * 100}%`;
  return (
    <div className="hw-e7-slider">
      <div className="hw-e7-slider__range">
        <span className="hw-e7-slider__track" />
        <span className="hw-e7-slider__fill" style={{ width: at(value) }} />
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
        {ticks.map((tick, i) => (
          <span key={tick} style={{ left: at(min + (span * i) / Math.max(1, ticks.length - 1)) }}>
            {tick}
          </span>
        ))}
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

export function PreviewCover({ item }: { item: ExploreCountPreview }) {
  const cloth = item.cloth || [...H3_CLOTH_FALLBACK];
  const [bg, fg] = cloth;
  if (isRealCover(item.cover)) {
    return (
      <div className="hw-e7-panel__cov" aria-hidden="true">
        <img src={item.cover} alt="" loading="lazy" decoding="async" />
      </div>
    );
  }
  return (
    <div
      className="hw-e7-panel__cov hw-e7-panel__cov--cloth"
      aria-hidden="true"
      style={{
        background: `radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,${H3_CLOTH_BLEND} 8%),${bg})`,
        color: fg,
      }}
    >
      <b>{item.title || "Story"}</b>
    </div>
  );
}
