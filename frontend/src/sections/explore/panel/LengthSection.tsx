import { LANGUAGE_OPTIONS, LENGTH_OPTIONS, MATURITY_OPTIONS } from "../exploreLabels";
import { Check, Chip, Group } from "../exploreFilterPanelBits";
import { toggleInList } from "../exploreFilterPanelHelpers";
import type { ExploreLengthPreset } from "../../../types/explore";
import type { SectionProps } from "./panelTypes";

export function LengthSection({
  draft,
  lengthSummary,
  onChange,
}: Omit<SectionProps, "schema"> & { lengthSummary: string }) {
  return (
    <>
      <Group title="Length" summary={lengthSummary}>
        <div className="hw-e7-panel__chips">
          {LENGTH_OPTIONS.map((opt) => {
            const on = draft.lengths.includes(opt.key);
            return (
              <Chip
                key={opt.key}
                label={opt.chip}
                hint={opt.label.replace(/^[^·]+·\s*/, "")}
                on={on}
                onClick={() => {
                  const lengths = toggleInList(draft.lengths, opt.key) as ExploreLengthPreset[];
                  onChange({ ...draft, lengths, lengthMin: 0, lengthMax: 0 });
                }}
              />
            );
          })}
        </div>
        <div className="hw-e7-panel__range">
          <label>
            <i>Min words</i>
            <input
              type="number"
              min={0}
              step={1000}
              value={draft.lengths.length ? "" : draft.lengthMin || ""}
              placeholder="—"
              disabled={draft.lengths.length > 0}
              onChange={(event) => {
                const v = Math.max(0, Number(event.target.value) || 0);
                onChange({ ...draft, lengths: [], lengthMin: v });
              }}
            />
          </label>
          <span>–</span>
          <label>
            <i>Max words</i>
            <input
              type="number"
              min={0}
              step={1000}
              value={draft.lengths.length ? "" : draft.lengthMax || ""}
              placeholder="—"
              disabled={draft.lengths.length > 0}
              onChange={(event) => {
                const v = Math.max(0, Number(event.target.value) || 0);
                onChange({ ...draft, lengths: [], lengthMax: v });
              }}
            />
          </label>
        </div>
      </Group>

      <Group
        title="Maturity"
        summary={
          (draft.contentRatings?.length ?? 0)
            ? (draft.contentRatings ?? [])
                .map((key) => MATURITY_OPTIONS.find((o) => o.key === key)?.label || key)
                .join(", ")
            : "Any"
        }
      >
        <div className="hw-e7-panel__cbs hw-e7-panel__cbs--two">
          {MATURITY_OPTIONS.map((opt) => {
            const on = (draft.contentRatings ?? []).includes(opt.key);
            return (
              <button
                key={opt.key}
                type="button"
                className={`hw-e7-panel__cb${on ? " is-on" : ""}`}
                aria-pressed={on}
                onClick={() =>
                  onChange({ ...draft, contentRatings: toggleInList(draft.contentRatings, opt.key) })
                }
              >
                <i>{on ? <Check /> : null}</i>
                <span>{opt.label}</span>
              </button>
            );
          })}
        </div>
      </Group>

      <Group
        title="Language"
        summary={
          (draft.languages?.length ?? 0)
            ? (draft.languages ?? [])
                .map((key) => LANGUAGE_OPTIONS.find((o) => o.key === key)?.label || key)
                .join(", ")
            : "Any"
        }
      >
        <div className="hw-e7-panel__cbs hw-e7-panel__cbs--two">
          {LANGUAGE_OPTIONS.map((opt) => {
            const on = (draft.languages ?? []).includes(opt.key);
            return (
              <button
                key={opt.key}
                type="button"
                className={`hw-e7-panel__cb${on ? " is-on" : ""}`}
                aria-pressed={on}
                onClick={() => onChange({ ...draft, languages: toggleInList(draft.languages, opt.key) })}
              >
                <i>{on ? <Check /> : null}</i>
                <span>{opt.label}</span>
              </button>
            );
          })}
        </div>
      </Group>
    </>
  );
}
