import { PACE_OPTIONS, UPDATED_OPTIONS } from "../exploreLabels";
import { Chip, ClaySlider, Group } from "../exploreFilterPanelBits";
import type { SectionProps } from "./panelTypes";

export function RatingSection({ draft, onChange }: Omit<SectionProps, "schema">) {
  return (
    <>
      <Group
        title="Minimum rating"
        summary={draft.ratingMin > 0 ? `${draft.ratingMin}+` : "Any"}
      >
        <ClaySlider
          label="Minimum rating"
          min={0}
          max={5}
          step={0.5}
          value={Math.min(5, Math.max(0, Math.round((draft.ratingMin || 0) * 2) / 2))}
          valueText={draft.ratingMin > 0 ? `${draft.ratingMin} and up` : "Any rating"}
          ticks={["Any", "1", "2", "3", "4", "5"]}
          onChange={(ratingMin) => onChange({ ...draft, ratingMin })}
        />
      </Group>

      <Group
        title="Update frequency"
        summary={draft.updatesMin > 0 ? `${draft.updatesMin}+ ch/wk` : "Any"}
      >
        <ClaySlider
          label="Update frequency"
          min={0}
          max={PACE_OPTIONS.length}
          step={1}
          value={[0, ...PACE_OPTIONS].reduce((best, stop, index) => (draft.updatesMin >= stop ? index : best), 0)}
          valueText={draft.updatesMin > 0 ? `${draft.updatesMin} or more chapters a week` : "Any update frequency"}
          ticks={["Any", ...PACE_OPTIONS.map((n) => `${n}+`)]}
          onChange={(index) => onChange({ ...draft, updatesMin: [0, ...PACE_OPTIONS][index] ?? 0 })}
        />
      </Group>

      <Group
        title="Updated within"
        summary={UPDATED_OPTIONS.find((o) => o.key === (draft.updatedWithin || ""))?.label || "Any time"}
      >
        <div className="hw-e7-panel__chips">
          {UPDATED_OPTIONS.map((opt) => (
            <Chip
              key={opt.key || "any"}
              label={opt.label}
              on={(draft.updatedWithin || "") === opt.key}
              onClick={() => onChange({ ...draft, updatedWithin: opt.key })}
            />
          ))}
        </div>
      </Group>
    </>
  );
}
