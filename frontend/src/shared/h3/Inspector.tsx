import { useState, type ReactNode } from "react";
import { ChevronIcon } from "./desk-icons";

export type InspectorSection = {
  id: string;
  title: string;
  count?: number;
  defaultOpen?: boolean;
  children: ReactNode;
};

export type InspectorLink = {
  id: string;
  label: ReactNode;
  kind?: string;
};

export function InspectorLinks({ items }: { items: InspectorLink[] }) {
  if (items.length === 0) return <p className="empty-note">None yet</p>;
  return (
    <ul className="links">
      {items.map((item) => (
        <li key={item.id}>
          {item.label}
          {item.kind ? <span className="kind">{item.kind}</span> : null}
        </li>
      ))}
    </ul>
  );
}

function InspectorBlock({ section }: { section: InspectorSection }) {
  const [open, setOpen] = useState(section.defaultOpen !== false);
  return (
    <details
      className="ins-sec"
      open={open}
      onToggle={(event) => setOpen(event.currentTarget.open)}
    >
      <summary>
        {section.title}
        {typeof section.count === "number" ? <span className="count">{section.count}</span> : null}
        <ChevronIcon />
      </summary>
      <div className="ins-body">{section.children}</div>
    </details>
  );
}

export function Inspector({
  title,
  badge,
  before,
  sections,
  children,
}: {
  title: string;
  badge?: string;
  before?: ReactNode;
  sections?: InspectorSection[];
  children?: ReactNode;
}) {
  return (
    <div className="inspector">
      <div className="ins-head">
        <h2>{title}</h2>
        {badge ? (
          <span className="pill">
            <i className="dot" />
            {badge}
          </span>
        ) : null}
      </div>
      {before}
      {sections?.map((section) => (
        <InspectorBlock key={section.id} section={section} />
      ))}
      {children}
    </div>
  );
}
