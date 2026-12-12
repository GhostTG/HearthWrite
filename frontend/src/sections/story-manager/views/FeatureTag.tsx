import { DESK_SWATCHES } from "../../../shared/h3/desk-swatches";
import "./feature-tag.css";

const colors = [...DESK_SWATCHES.map(({ id }) => id), "bad", "muted"];
const labels = ["Accent", "Green", "Gold", "Blue", "Red", "Muted"];

function swatch(attrs: Record<string, string>) {
  return colors.includes(attrs.feature_tag_swatch) ? attrs.feature_tag_swatch : "muted";
}

export function FeatureTag({ attrs }: { attrs?: Record<string, string> }) {
  const label = attrs?.feature_tag?.trim();
  if (!attrs || !label) return null;
  return <span className="hw-sm-feature-tag" data-swatch={swatch(attrs)} title={label}>{label[0].toLocaleUpperCase()}{label.slice(1).toLocaleLowerCase()}</span>;
}

export function FeatureTagFields({ attrs, onChange }: { attrs: Record<string, string>; onChange: (attrs: Record<string, string>) => void }) {
  return (
    <div className="hw-sm-feature-fields">
      <label className="hw-sm-field">
        <span>Feature tag</span>
        <input maxLength={40} value={attrs.feature_tag || ""} onChange={(event) => onChange({ ...attrs, feature_tag: event.target.value })} />
      </label>
      <fieldset aria-label="Feature tag color">
        {colors.map((color, i) => (
          <label key={color} data-swatch={color} title={labels[i]}>
            <input type="radio" name="feature-tag-color" aria-label={labels[i]} checked={swatch(attrs) === color} onChange={() => onChange({ ...attrs, feature_tag_swatch: color })} />
          </label>
        ))}
      </fieldset>
    </div>
  );
}
