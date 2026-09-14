import type { CollectionsPeriod } from "../types/collections";
import "./period-filter.css";

const PERIODS: Array<{ id: CollectionsPeriod; label: string }> = [
  { id: "daily", label: "Daily" },
  { id: "weekly", label: "Weekly" },
  { id: "all_time", label: "All Time" },
];

type PeriodFilterProps = {
  value: CollectionsPeriod;
  onChange: (period: CollectionsPeriod) => void;
};

export function PeriodFilter({ value, onChange }: PeriodFilterProps) {
  return (
    <div className="hw-period-filter" role="group" aria-label="Ranking period">
      {PERIODS.map((period) => {
        const active = period.id === value;
        return (
          <button
            key={period.id}
            type="button"
            className={`hw-period-filter__btn${active ? " is-active" : ""}`}
            aria-pressed={active}
            onClick={() => onChange(period.id)}
          >
            {period.label}
          </button>
        );
      })}
    </div>
  );
}
