import { useMemo } from "react";
import { useDesk } from "../deskContext";
import { kindLabel } from "../format";
import { auditStoryBible } from "./bibleGraph";
import "./bible-tools.css";

export function CrossRefAudit({ onOpenEntity }: { onOpenEntity: (kind: string, id: number) => void }) {
  const { payload } = useDesk();
  const findings = useMemo(() => auditStoryBible(payload.entities, payload.links), [payload.entities, payload.links]);

  const groups = [
    { kind: "orphan" as const, title: "Unlinked entries", items: findings.filter((f) => f.kind === "orphan") },
    { kind: "thread" as const, title: "Unanchored plot threads", items: findings.filter((f) => f.kind === "thread") },
    { kind: "summary" as const, title: "Missing summaries", items: findings.filter((f) => f.kind === "summary") },
  ];

  return (
    <section className="hw-sm-audit" aria-label="Cross-reference audit">
      {findings.length === 0 ? (
        <p className="hw-sm-meta">All Story Bible entries are linked and summarized.</p>
      ) : (
        <div className="hw-sm-audit-grid">
          {groups.map((group) => (
            <div key={group.kind} className="hw-sm-audit-card">
              <h3>{group.title} <small>{group.items.length}</small></h3>
              {group.items.length === 0 ? (
                <p className="hw-sm-meta">None</p>
              ) : (
                <ul>
                  {group.items.map((item) => (
                    <li key={item.id}>
                      <button
                        type="button"
                        className="hw-sm-textbtn"
                        onClick={() => onOpenEntity(item.entity.entity_type, item.entity.id)}
                      >
                        {item.entity.name || "Untitled"}
                      </button>
                      <small>{item.entity.entity_type === "location" ? "Place" : kindLabel(item.entity.entity_type)}</small>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
