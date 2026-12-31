import type { OrderedStoryChapter } from "./atlasReaderPreview";

export function AtlasReaderPreviewBar({
  chapters,
  previewChapter,
  visibleCount,
  totalCount,
  readerVisible,
  onChangeChapter,
  onShareWithReaders,
  onExit,
}: {
  chapters: readonly OrderedStoryChapter[];
  previewChapter: number;
  visibleCount: number;
  totalCount: number;
  readerVisible: boolean;
  onChangeChapter: (ch: number) => void;
  onShareWithReaders: () => void;
  onExit: () => void;
}) {
  const maxCh = Math.max(1, chapters.length);
  const current = chapters[Math.min(chapters.length - 1, Math.max(0, previewChapter - 1))];
  const hiddenCount = Math.max(0, totalCount - visibleCount);

  return (
    <div className="atlas-reader-preview-bar" role="region" aria-label="Preview as Reader">
      <div className="atlas-rpb-lead">
        <span className="atlas-rpb-badge">Reader Preview</span>
        <strong>
          At Ch. {previewChapter}
          {current ? ` · ${current.title}` : ""}
        </strong>
        <span className="atlas-rpb-stats">
          {visibleCount} of {totalCount} markers visible
          {hiddenCount > 0 ? ` (${hiddenCount} hidden as future spoilers)` : ""}
        </span>
      </div>
      <div className="atlas-rpb-controls">
        {maxCh > 1 ? (
          <label className="atlas-rpb-slider">
            <span className="screen-reader-text">Preview chapter</span>
            <button
              type="button"
              className="btn sm"
              disabled={previewChapter <= 1}
              onClick={() => onChangeChapter(Math.max(1, previewChapter - 1))}
            >
              −
            </button>
            <input
              type="range"
              min={1}
              max={maxCh}
              step={1}
              value={previewChapter}
              aria-label="Preview chapter number"
              onChange={(e) => onChangeChapter(Number(e.target.value))}
            />
            <button
              type="button"
              className="btn sm"
              disabled={previewChapter >= maxCh}
              onClick={() => onChangeChapter(Math.min(maxCh, previewChapter + 1))}
            >
              +
            </button>
          </label>
        ) : null}
        {!readerVisible ? (
          <button type="button" className="btn sm pri" onClick={onShareWithReaders}>
            Share with Readers
          </button>
        ) : null}
        <button type="button" className="btn sm" onClick={onExit}>
          Exit Preview
        </button>
      </div>
    </div>
  );
}

const ATLAS_GUIDEBOOK_URL = "/guidebook/topic/story-manager-and-atlas/";

export function AtlasOnboardingChecklist({
  markerCount,
  readerVisible,
  onShareWithReaders,
  onDismiss,
}: {
  markerCount: number;
  readerVisible: boolean;
  onShareWithReaders: () => void;
  onDismiss: () => void;
}) {
  const step2Done = markerCount >= 3;
  const allDone = step2Done && readerVisible;
  return (
    <aside className="atlas-checklist" aria-label="First map checklist">
      <div className="atlas-checklist-steps">
        <span className="atlas-check-step is-done">✓ 1. Create map</span>
        <span className={`atlas-check-step${step2Done ? " is-done" : ""}`}>
          {step2Done ? "✓" : "2."} Place 3 pins or routes ({Math.min(3, markerCount)}/3)
        </span>
        {readerVisible ? (
          <span className="atlas-check-step is-done">✓ 3. Shared with Readers</span>
        ) : (
          <button type="button" className="atlas-check-action" onClick={onShareWithReaders}>
            3. Share with Readers →
          </button>
        )}
      </div>
      <div className="atlas-checklist-right">
        <a href={ATLAS_GUIDEBOOK_URL} target="_blank" rel="noopener noreferrer" className="atlas-check-link">
          Guidebook ↗
        </a>
        <button
          type="button"
          className="atlas-check-dismiss"
          aria-label="Dismiss checklist"
          onClick={onDismiss}
        >
          {allDone ? "Done" : "×"}
        </button>
      </div>
    </aside>
  );
}
