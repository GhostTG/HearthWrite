import type { ReactNode } from "react";
import { DESK_SWATCHES, type DeskSwatch } from "./desk-swatches";

export function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="field">
      <span>{label}</span>
      {children}
    </label>
  );
}

export function TextField({
  label,
  value,
  onChange,
  inputMode,
}: {
  label: string;
  value: string;
  onChange: (next: string) => void;
  inputMode?: "text" | "numeric";
}) {
  return (
    <Field label={label}>
      <input value={value} inputMode={inputMode} aria-label={label} onChange={(event) => onChange(event.target.value)} />
    </Field>
  );
}

export function TextAreaField({
  label,
  value,
  onChange,
  bare = false,
}: {
  label: string;
  value: string;
  onChange: (next: string) => void;
  bare?: boolean;
}) {
  const area = <textarea aria-label={label} value={value} onChange={(event) => onChange(event.target.value)} />;
  return bare ? <div className="field">{area}</div> : <Field label={label}>{area}</Field>;
}

export function SelectField({
  label,
  value,
  options,
  onChange,
}: {
  label: string;
  value: string;
  options: { id: string; label: string }[];
  onChange: (next: string) => void;
}) {
  return (
    <Field label={label}>
      <select aria-label={label} value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map((option) => (
          <option key={option.id} value={option.id}>
            {option.label}
          </option>
        ))}
      </select>
    </Field>
  );
}

export function ChipSet({
  label,
  value,
  options,
  onChange,
}: {
  label: string;
  value: string;
  options: { id: string; label: string }[];
  onChange: (next: string) => void;
}) {
  return (
    <div className="field">
      <span className="field-label">{label}</span>
      <div className="seg" role="group" aria-label={label}>
        {options.map((option) => (
          <button key={option.id} type="button" className={option.id === value ? "on" : undefined} aria-pressed={option.id === value} onClick={() => onChange(option.id)}>
            {option.label}
          </button>
        ))}
      </div>
    </div>
  );
}

export function ToggleField({ label, pressed, onChange }: { label: string; pressed: boolean; onChange: (next: boolean) => void }) {
  return (
    <button type="button" className="toggle" aria-pressed={pressed} onClick={() => onChange(!pressed)}>
      <span>{label}</span>
      <i />
    </button>
  );
}

export function SwatchField({ value, onChange }: { value: DeskSwatch; onChange: (next: DeskSwatch) => void }) {
  return (
    <div className="field">
      <div className="swatches" role="radiogroup" aria-label="Colour">
        {DESK_SWATCHES.map((swatch) => (
          <button
            key={swatch.id}
            type="button"
            role="radio"
            aria-checked={value === swatch.id}
            aria-label={swatch.label}
            className={`sw sw-${swatch.id}${value === swatch.id ? " on" : ""}`}
            onClick={() => onChange(swatch.id)}
          />
        ))}
      </div>
    </div>
  );
}
