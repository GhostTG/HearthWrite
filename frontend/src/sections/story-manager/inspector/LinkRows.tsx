import { linkBetween } from "../format";
import type { StoryLink } from "../types";

export type LinkRow = {
  key: string;
  label: string;
  kind?: string;
  mention?: boolean;
  openKind: string;
  openId: number;
  /** Kind stored on the link row: chapter, note, or entity. */
  linkKind: string;
};

export function LinkRows({
  ownerKind,
  ownerId,
  items,
  links,
  onOpen,
  onUnlink,
}: {
  ownerKind: string;
  ownerId: number;
  items: LinkRow[];
  links: StoryLink[];
  onOpen: (kind: string, id: number) => void;
  onUnlink: (id: number) => void;
}) {
  if (items.length === 0) return <p className="empty-note">None yet</p>;
  return (
    <ul className="links">
      {items.map((item) => {
        const row = linkBetween(links, ownerKind, ownerId, item.linkKind, item.openId);
        return (
          <li key={item.key}>
            <button type="button" className="link" onClick={() => onOpen(item.openKind, item.openId)}>
              {item.mention ? <span className="mention">@{item.label}</span> : item.label}
            </button>
            {item.kind ? <span className="kind">{item.kind}</span> : null}
            {row ? (
              <button type="button" className="unlink" onClick={() => onUnlink(row.id)}>Unlink</button>
            ) : null}
          </li>
        );
      })}
    </ul>
  );
}

export function LinkPicker({
  label,
  options,
  onPick,
}: {
  label: string;
  options: { id: string; label: string }[];
  onPick: (id: string) => void;
}) {
  if (options.length === 0) return null;
  return (
    <label className="field">
      <span>{label}</span>
      <select
        aria-label={label}
        value=""
        onChange={(event) => {
          const next = event.target.value;
          if (next) onPick(next);
        }}
      >
        <option value="">{label}</option>
        {options.map((option) => (
          <option key={option.id} value={option.id}>{option.label}</option>
        ))}
      </select>
    </label>
  );
}
