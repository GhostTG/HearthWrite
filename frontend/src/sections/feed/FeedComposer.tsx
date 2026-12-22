import { useState, type RefObject } from "react";
import { StoryTagPicker, type TaggedStoryOption } from "../../components/StoryTagPicker";
import { useMediaMax } from "../../lib/useSwipeNav";

const COMPOSER_TYPES: Array<[string, string]> = [
  ["writing_update", "Writing update"],
  ["reading_update", "Reading update"],
  ["discussion", "Discussion"],
  ["poll", "Poll"],
];

type FeedComposerProps = {
  restUrl?: string;
  mine: string;
  fieldRef: RefObject<HTMLTextAreaElement | null>;
  body: string;
  onBodyChange: (value: string) => void;
  type: string;
  onTypeChange: (value: string) => void;
  story: TaggedStoryOption | null;
  onStoryChange: (story: TaggedStoryOption | null) => void;
  posting: boolean;
  onSubmit: () => void;
};

export function FeedComposer({
  restUrl,
  mine,
  fieldRef,
  body,
  onBodyChange,
  type,
  onTypeChange,
  story,
  onStoryChange,
  posting,
  onSubmit,
}: FeedComposerProps) {
  const phone = useMediaMax("(max-width: 720px), (max-height: 500px) and (max-width: 960px)");
  const [expanded, setExpanded] = useState(false);

  if (phone && !expanded && !body.trim() && !story) {
    return (
      <button
        type="button"
        className="md-well m2f-comp m2f-comp--collapsed"
        aria-label="Share a writing update"
        onClick={() => {
          setExpanded(true);
          window.setTimeout(() => fieldRef.current?.focus(), 30);
        }}
      >
        <span className="md-ini" aria-hidden="true">{mine || ""}</span>
        <span className="m2f-comp__prompt">Share a writing update…</span>
        <span className="cbtn pri sm m2f-comp__cta" aria-hidden="true">Post</span>
      </button>
    );
  }

  return (
    <div className={`md-well m2f-comp${phone ? " m2f-comp--expanded" : ""}`} aria-label="Create a post">
      {mine ? <span className="md-ini" aria-hidden="true">{mine}</span> : <span className="md-ini" aria-hidden="true" />}
      <div>
        <label>
          <span className="hw-feed-app__sr-only">Share a writing update</span>
          <textarea
            className="e-in"
            ref={fieldRef}
            value={body}
            onChange={(event) => onBodyChange(event.target.value)}
            onInput={(event) => {
              if (typeof CSS !== "undefined" && typeof CSS.supports === "function" && CSS.supports("field-sizing", "content")) {
                return;
              }
              event.currentTarget.style.height = "auto";
              event.currentTarget.style.height = `${Math.min(event.currentTarget.scrollHeight, 256)}px`;
            }}
            placeholder="Share a writing update…"
            rows={phone ? 3 : 2}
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
          <StoryTagPicker restUrl={restUrl} value={story} onChange={onStoryChange} />
        </div>
      </div>
      <div className="m2f-comp__actions">
        {phone ? (
          <button
            type="button"
            className="cbtn sm"
            onClick={() => setExpanded(false)}
          >
            Cancel
          </button>
        ) : null}
        <button
          type="button"
          className="cbtn pri"
          disabled={posting || !body.trim()}
          onClick={onSubmit}
        >
          {posting ? "Posting…" : "Post"}
        </button>
      </div>
    </div>
  );
}
