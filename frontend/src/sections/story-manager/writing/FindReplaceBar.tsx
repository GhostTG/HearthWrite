import { useMemo, useState } from "react";
import type { Editor } from "@tiptap/react";
import { findDocMatches, replaceAllDocMatches, replaceSingleMatch, selectMatch } from "./findReplace";

type FindReplaceBarProps = {
  editor: Editor | null;
  onClose: () => void;
};

export function FindReplaceBar({ editor, onClose }: FindReplaceBarProps) {
  const [query, setQuery] = useState("");
  const [replacement, setReplacement] = useState("");
  const [caseSensitive, setCaseSensitive] = useState(false);
  const [wholeWord, setWholeWord] = useState(false);
  const [index, setIndex] = useState(0);
  const [version, setVersion] = useState(0);

  const doc = editor?.state.doc;
  const matches = useMemo(() => {
    void version;
    if (!doc || !query) return [];
    return findDocMatches(doc, query, { caseSensitive, wholeWord });
  }, [doc, query, caseSensitive, wholeWord, version]);

  const activeIndex = matches.length ? ((index % matches.length) + matches.length) % matches.length : -1;

  function jump(nextIdx: number) {
    if (!editor || !matches.length) return;
    const clamped = ((nextIdx % matches.length) + matches.length) % matches.length;
    setIndex(clamped);
    selectMatch(editor, matches[clamped]);
  }

  function replaceOne() {
    if (!editor || activeIndex < 0) return;
    replaceSingleMatch(editor, matches[activeIndex], replacement);
    setVersion((v) => v + 1);
  }

  function replaceAll() {
    if (!editor || !query) return;
    const count = replaceAllDocMatches(editor, query, replacement, { caseSensitive, wholeWord });
    if (count > 0) {
      setIndex(0);
      setVersion((v) => v + 1);
    }
  }

  return (
    <div className="hw-sm-findbar" role="search" aria-label="Find and replace">
      <div className="hw-sm-findbar-row">
        <input
          type="search"
          aria-label="Find text"
          placeholder="Find in chapter"
          value={query}
          autoFocus
          onChange={(event) => {
            setQuery(event.target.value);
            setIndex(0);
          }}
          onKeyDown={(event) => {
            if (event.key === "Enter") {
              event.preventDefault();
              jump(event.shiftKey ? activeIndex - 1 : activeIndex + 1);
            } else if (event.key === "Escape") {
              event.preventDefault();
              onClose();
            }
          }}
        />
        <span className="hw-sm-findbar-count" aria-live="polite">
          {query ? (matches.length ? `${activeIndex + 1} / ${matches.length}` : "0 matches") : ""}
        </span>
        <button type="button" className="hw-sm-btn" disabled={!matches.length} aria-label="Previous match" onClick={() => jump(activeIndex - 1)}>↑</button>
        <button type="button" className="hw-sm-btn" disabled={!matches.length} aria-label="Next match" onClick={() => jump(activeIndex + 1)}>↓</button>
        <button
          type="button"
          className={`hw-sm-btn${caseSensitive ? " is-active" : ""}`}
          aria-pressed={caseSensitive}
          aria-label="Match case"
          onClick={() => setCaseSensitive((v) => !v)}
        >
          Aa
        </button>
        <button
          type="button"
          className={`hw-sm-btn${wholeWord ? " is-active" : ""}`}
          aria-pressed={wholeWord}
          aria-label="Whole word"
          onClick={() => setWholeWord((v) => !v)}
        >
          Word
        </button>
      </div>
      <div className="hw-sm-findbar-row">
        <input
          type="text"
          aria-label="Replace with"
          placeholder="Replace with"
          value={replacement}
          onChange={(event) => setReplacement(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter") {
              event.preventDefault();
              replaceOne();
            } else if (event.key === "Escape") {
              event.preventDefault();
              onClose();
            }
          }}
        />
        <button type="button" className="hw-sm-btn" disabled={activeIndex < 0} onClick={replaceOne}>Replace</button>
        <button type="button" className="hw-sm-btn" disabled={!matches.length} onClick={replaceAll}>Replace all</button>
        <button type="button" className="hw-sm-btn" aria-label="Close find and replace" onClick={onClose}>Close</button>
      </div>
    </div>
  );
}
