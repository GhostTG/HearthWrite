import { NodeViewWrapper, type NodeViewProps } from "@tiptap/react";
import type { MouseEvent } from "react";
import { kindLabel } from "./format";
import type { MentionOptions } from "./mention";
import type { EntityRow } from "./types";
import type { MentionChoice } from "./mention";

export function MentionChip({ node, extension }: NodeViewProps) {
  const options = extension.options as MentionOptions;
  const id = Number(node.attrs.id || 0);
  const entity = options.entities().find((row) => row.id === id);
  const label = entity?.name || String(node.attrs.label || "Untitled");
  return (
    <NodeViewWrapper
      as="span"
      className="mention"
      data-hw-mention={id || undefined}
      data-hw-kind={entity?.entity_type || node.attrs.kind || undefined}
      onMouseDown={(event: MouseEvent<HTMLSpanElement>) => event.preventDefault()}
      onMouseEnter={(event: MouseEvent<HTMLSpanElement>) => {
        if (entity) options.onPreview(entity, event.currentTarget.getBoundingClientRect());
      }}
      onMouseLeave={() => options.onPreview(null, null)}
      onClick={(event: MouseEvent<HTMLSpanElement>) => {
        event.preventDefault();
        if (entity) options.onOpen(entity.entity_type, entity.id);
      }}
    >
      @{label}
    </NodeViewWrapper>
  );
}

export function MentionMenu({
  items,
  index,
  top,
  left,
  onPick,
  onHover,
}: {
  items: MentionChoice[];
  index: number;
  top: number;
  left: number;
  onPick: (item: MentionChoice) => void;
  onHover: (index: number) => void;
}) {
  if (!items.length) return null;
  return (
    <div className="pop anchor hw-sm-mention-menu" role="listbox" aria-label="Codex entries" style={{ top, left }}>
      {items.map((item, i) => (
        <button
          key={item.id}
          type="button"
          role="option"
          aria-selected={i === index}
          className={i === index ? "on" : ""}
          onMouseDown={(event) => event.preventDefault()}
          onMouseEnter={() => onHover(i)}
          onClick={() => onPick(item)}
        >
          <span className="mention">@{item.label}</span>
          <span className="kind">{item.kind}</span>
        </button>
      ))}
    </div>
  );
}

export function MentionCard({
  entity,
  rect,
  onOpen,
  onEnter,
  onLeave,
}: {
  entity: EntityRow;
  rect: DOMRect;
  onOpen: () => void;
  onEnter: () => void;
  onLeave: () => void;
}) {
  const kind = entity.entity_type === "location" ? "Place" : kindLabel(entity.entity_type);
  return (
    <button
      type="button"
      className="pop hw-sm-mention-card"
      style={{ top: rect.bottom + 6, left: Math.max(8, rect.left) }}
      onMouseDown={(event) => event.preventDefault()}
      onMouseEnter={onEnter}
      onMouseLeave={onLeave}
      onClick={onOpen}
    >
      <strong>{entity.name}</strong>
      <span className="kind">{kind}</span>
      {entity.summary ? <span className="hw-sm-mention-summary">{entity.summary}</span> : null}
    </button>
  );
}
