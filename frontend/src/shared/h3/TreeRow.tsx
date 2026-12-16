import { useRef, type KeyboardEvent, type ReactNode } from "react";

export type TreeStatus = "published" | "draft";

export function Tree({ label, children }: { label: string; children: ReactNode }) {
  const ref = useRef<HTMLUListElement>(null);

  function onKeyDown(event: KeyboardEvent<HTMLUListElement>) {
    const items = [...(ref.current?.querySelectorAll<HTMLElement>('[role="treeitem"]') ?? [])];
    const index = items.indexOf(document.activeElement as HTMLElement);
    if (index < 0) return;
    if (event.key === "ArrowDown") {
      event.preventDefault();
      items[Math.min(items.length - 1, index + 1)]?.focus();
    }
    if (event.key === "ArrowUp") {
      event.preventDefault();
      items[Math.max(0, index - 1)]?.focus();
    }
    if (event.key === "Home") {
      event.preventDefault();
      items[0]?.focus();
    }
    if (event.key === "End") {
      event.preventDefault();
      items[items.length - 1]?.focus();
    }
  }

  return (
    <ul className="tree" role="tree" aria-label={label} ref={ref} onKeyDown={onKeyDown}>
      {children}
    </ul>
  );
}

export function TreePart({ title, count, children }: { title: string; count?: number; children?: ReactNode }) {
  return (
    <li role="none">
      <div className="part">
        {title}
        {typeof count === "number" ? <b>{count}</b> : null}
      </div>
      {children ? <ul className="kids">{children}</ul> : null}
    </li>
  );
}

export function TreeRow({
  title,
  number,
  selected = false,
  grip = false,
  leaf = false,
  mark = false,
  status,
  swatch,
  meta,
  trailing,
  tabIndex = -1,
  onSelect,
}: {
  title: string;
  number?: string;
  selected?: boolean;
  grip?: boolean;
  leaf?: boolean;
  mark?: boolean;
  status?: TreeStatus;
  swatch?: "accent" | "ok" | "gold" | "info";
  meta?: string;
  trailing?: ReactNode;
  tabIndex?: number;
  onSelect?: () => void;
}) {
  const classes = ["tr", selected ? "cur" : "", grip ? "grip" : "", leaf ? "leaf" : "", mark ? "mark" : ""]
    .filter(Boolean)
    .join(" ");
  return (
    <li role="none">
      <button type="button" role="treeitem" aria-selected={selected} className={classes} tabIndex={tabIndex} onClick={onSelect}>
        {grip || (!leaf && !mark) ? <span className="gr" aria-hidden="true">⋮⋮</span> : null}
        {mark ? <span className={`sdot${swatch ? ` sw-${swatch}` : ""}${status === "draft" ? " draft" : ""}`} /> : null}
        {number ? <span className="no">{number}</span> : null}
        <span className="ti">{title}</span>
        {trailing}
        {meta || status ? (
          <span className="meta">
            {status && !mark ? <span className={`sdot${status === "draft" ? " draft" : ""}`} /> : null}
            {meta}
          </span>
        ) : null}
      </button>
    </li>
  );
}
