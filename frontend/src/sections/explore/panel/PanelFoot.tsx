type PanelFootProps = {
  failed: boolean;
  countNum: number | null;
  matchPending: boolean;
  showLabel: string;
  onReset: () => void;
  onApply: () => void;
};

export function PanelFoot({ failed, countNum, matchPending, showLabel, onReset, onApply }: PanelFootProps) {
  return (
    <div className="hw-e7-panel__foot">
      <button
        type="button"
        className={`hw-e7-panel__reset${countNum === 0 ? " is-emph" : ""}`}
        onClick={onReset}
      >
        Reset all
      </button>
      <div className="hw-e7-panel__pl" aria-live="polite">
        {failed ? (
          <span className="hw-e7-panel__fail">Could not count</span>
        ) : (
          <div className="hw-e7-panel__count">
            <b className={matchPending && countNum != null ? "is-pending" : undefined}>
              {countNum != null ? countNum.toLocaleString() : "—"}
            </b>
            <span> stories match</span>
          </div>
        )}
      </div>
      <button
        type="button"
        className="hw-e7-btn hw-e7-btn--pri hw-e7-hit hw-e7-panel__apply"
        disabled={countNum === 0 && !failed}
        onClick={onApply}
      >
        {showLabel}
      </button>
    </div>
  );
}
