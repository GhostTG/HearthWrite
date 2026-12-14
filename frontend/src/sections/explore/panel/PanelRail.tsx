import { RailIcon, type RailSection } from "./RailIcon";
import type { RailItem } from "./panelSummary";

type PanelRailProps = {
  railItems: RailItem[];
  section: RailSection;
  onSelect: (section: RailSection) => void;
  genreSummary: string;
  statusSummary: string;
  lengthSummary: string;
  sortSummary: string;
};

export function PanelRail({
  railItems,
  section,
  onSelect,
  genreSummary,
  statusSummary,
  lengthSummary,
  sortSummary,
}: PanelRailProps) {
  return (
    <nav className="hw-e7-panel__rail" role="tablist" aria-label="Filter sections">
      {railItems.map((item) => {
        const active = section === item.key;
        return (
          <button
            key={item.key}
            type="button"
            role="tab"
            aria-selected={active}
            className={`hw-e7-panel__rail-btn${active ? " is-active" : ""}`}
            onClick={() => onSelect(item.key)}
          >
            <RailIcon section={item.key} />
            <span className="hw-e7-panel__rail-lbl">{item.label}</span>
            {item.count ? (
              <span className={`hw-e7-panel__rail-cnt${active ? "" : " is-lit"}`}>{item.count}</span>
            ) : item.value ? (
              <span className="hw-e7-panel__rail-val">{item.value}</span>
            ) : null}
          </button>
        );
      })}

      <div className="hw-e7-panel__rail-sum" aria-hidden="true">
        <div className="hw-e7-panel__rail-row">
          <span>Genres</span>
          <strong>{genreSummary}</strong>
        </div>
        <div className="hw-e7-panel__rail-row">
          <span>Status</span>
          <strong>{statusSummary}</strong>
        </div>
        <div className="hw-e7-panel__rail-row">
          <span>Length</span>
          <strong>{lengthSummary}</strong>
        </div>
        <div className="hw-e7-panel__rail-row">
          <span>Sort</span>
          <strong>{sortSummary}</strong>
        </div>
      </div>
    </nav>
  );
}
