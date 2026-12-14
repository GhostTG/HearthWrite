import type { RefObject } from "react";

const COMPOSER_TYPES: Array<[string, string]> = [
  ["writing_update", "Writing update"],
  ["reading_update", "Reading update"],
  ["discussion", "Discussion"],
  ["poll", "Poll"],
];

type FeedComposerProps = {
  mine: string;
  fieldRef: RefObject<HTMLTextAreaElement | null>;
  body: string;
  onBodyChange: (value: string) => void;
  type: string;
  onTypeChange: (value: string) => void;
  posting: boolean;
  onSubmit: () => void;
};

export function FeedComposer({
  mine,
  fieldRef,
  body,
  onBodyChange,
  type,
  onTypeChange,
  posting,
  onSubmit,
}: FeedComposerProps) {
  return (
    <div className="md-well m2f-comp" aria-label="Create a post">
      {mine ? <span className="md-ini" aria-hidden="true">{mine}</span> : <span className="md-ini" aria-hidden="true" />}
      <div>
        <label>
          <span className="hw-feed-app__sr-only">Share a writing update</span>
          <textarea
            className="e-in"
            ref={fieldRef}
            value={body}
            onChange={(event) => onBodyChange(event.target.value)}
            placeholder="Share a writing update…"
            rows={2}
          />
        </label>
        <div className="m2-chips" role="group" aria-label="Post type">
          {COMPOSER_TYPES.map(([value, label]) => (
            <button
              key={value}
              type="button"
              className="md-chip"
              aria-pressed={type === value}
              onClick={() => onTypeChange(value)}
            >
              {label}
            </button>
          ))}
        </div>
      </div>
      <button
        type="button"
        className="cbtn pri"
        disabled={posting || !body.trim()}
        onClick={onSubmit}
      >
        {posting ? "Posting…" : "Post"}
      </button>
    </div>
  );
}
