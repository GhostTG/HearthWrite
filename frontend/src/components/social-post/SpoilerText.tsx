import { useState, type MouseEvent, type ReactNode } from "react";

import { tokenizeSpoilers } from "./spoilerTokens";

function InlineSpoilerSpan({ text }: { text: string }) {
  const [revealed, setRevealed] = useState(false);
  const toggle = (e: MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    setRevealed((prev) => !prev);
  };
  return (
    <span
      role="button"
      tabIndex={0}
      className={`hw-spoiler-inline${revealed ? " is-revealed" : ""}`}
      aria-expanded={revealed}
      aria-label="Reveal spoiler"
      onClick={toggle}
      onKeyDown={(e) => {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          e.stopPropagation();
          setRevealed((prev) => !prev);
        }
      }}
    >
      <span className="hw-spoiler-inline__text">{text}</span>
    </span>
  );
}

export function SpoilerText({ text }: { text: string }): ReactNode {
  const segments = tokenizeSpoilers(text);
  if (segments.length <= 1 && !segments[0]?.spoiler) {
    return text;
  }
  return segments.map((seg, idx) =>
    seg.spoiler ? <InlineSpoilerSpan key={idx} text={seg.text} /> : seg.text,
  );
}
