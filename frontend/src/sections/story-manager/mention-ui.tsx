import { NodeViewWrapper, type NodeViewProps } from "@tiptap/react";
import type { KeyboardEvent, MouseEvent } from "react";
import { kindLabel } from "./format";
import type { MentionOptions } from "./mention";
import type { EntityRow } from "./types";
import type { MentionChoice } from "./mention";
import { FeatureTag } from "./views/FeatureTag";

export function MentionChip({ node, extension }: NodeViewProps) {
  const options = extension.options as MentionOptions;
  const id = Number(node.attrs.id || 0);
  const entity = options.entities().find((row) => row.id === id);
  const label = entity?.name || String(node.attrs.label || "Untitled");
  return (
    <NodeViewWrapper
      as="span"
      className="hw-sm-mention-ref"
      role={entity ? "link" : undefined}
      tabIndex={entity ? 0 : undefined}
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
      onKeyDown={(event: KeyboardEvent<HTMLSpanElement>) => {
        if (event.key !== "Enter" || !entity) return;
        event.preventDefault();
        event.stopPropagation();
        options.onOpen(entity.entity_type, entity.id);
      }}
    >
      @{label}
    </NodeViewWrapper>
  );
}

export type QuickCreateKind = "character" | "location" | "world_entry" | "plot_thread";

const QUICK_CREATE_KINDS: Array<{ kind: QuickCreateKind; label: string }> = [
  { kind: "character", label: "Character" },
  { kind: "location", label: "Location" },
  { kind: "world_entry", label: "Note" },
  { kind: "plot_thread", label: "Thread" },
];

export function MentionMenu({
  items,
  index,
  top,
  left,
  query = "",
  canCreate = false,
  creating = false,
  onPick,
  onCreate,
  onHover,
}: {
  items: MentionChoice[];
  index: number;
  top: number;
  left: number;
  query?: string;
  canCreate?: boolean;
  creating?: boolean;
  onPick: (item: MentionChoice) => void;
  onCreate?: (kind: QuickCreateKind) => void;
  onHover: (index: number) => void;
}) {
  const showCreate = Boolean(canCreate && query.trim() && onCreate);
  if (!items.length && !showCreate) return null;
  return (
    <div
      className={`pop anchor hw-sm-mention-menu${showCreate ? " has-create" : ""}`}
      role="listbox"
      aria-label="Index entries"
      style={{ top, left }}
    >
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
      {showCreate && onCreate ? (
        <div className="hw-sm-mention-create" role="group" aria-label={`Create ${query.trim()}`}>
          <div className="hw-sm-mention-create-label">+ Create “{query.trim()}”</div>
          <div className="hw-sm-mention-create-kinds">
            {QUICK_CREATE_KINDS.map(({ kind, label }) => (
              <button
                key={kind}
                type="button"
                className="hw-sm-mention-kind-btn"
                disabled={creating}
                onMouseDown={(event) => event.preventDefault()}
                onClick={() => onCreate(kind)}
              >
                {label}
              </button>
            ))}
          </div>
        </div>
      ) : null}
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
  const initials = entity.name.trim().split(/\s+/).slice(0, 2).map((part) => Array.from(part)[0]).join("").toLocaleUpperCase();
  const vertical = window.innerHeight - rect.bottom < 200 ? { bottom: window.innerHeight - rect.top + 5 } : { top: rect.bottom + 5 };
  return (
    <div
      className="pop hw-sm-mention-card"
      style={{ ...vertical, left: Math.max(8, Math.min(rect.left, window.innerWidth - 300)) }}
      onMouseEnter={onEnter}
      onMouseLeave={onLeave}
    >
      <div className="hw-sm-mention-identity">
        <b aria-hidden="true">{initials}</b>
        <div><strong>{entity.name}</strong><span className="kind">{kind}</span></div>
        <FeatureTag attrs={entity.attrs} />
      </div>
      {entity.summary ? <span className="hw-sm-mention-summary">{entity.summary}</span> : null}
      <button type="button" className="btn sm" onClick={onOpen}>Open dossier</button>
    </div>
  );
}
