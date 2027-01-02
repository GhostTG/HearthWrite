import { useMemo } from "react";
import { ChevronIcon } from "../../../shared/h3/desk-icons";
import { InspectorLinks } from "../../../shared/h3/Inspector";
import type { EntityRow, StoryLink } from "../types";
import { checkContinuity, type ContinuityFinding } from "../views/atlas/continuity";
import "./continuity-radar.css";

export function ContinuityRadar({ entities, links, onJump }: {
  entities: EntityRow[];
  links: StoryLink[];
  onJump: (finding: ContinuityFinding) => void;
}) {
  const findings = useMemo(() => checkContinuity(entities, links), [entities, links]);
  if (!findings.length) return null;
  return (
    <div className="inspector hw-sm-continuity">
      <details className="ins-sec">
        <summary>
          Continuity <span className="count">{findings.length}</span>
          <ChevronIcon />
        </summary>
          <div className="ins-body">
            <InspectorLinks items={findings.map((finding) => ({
              id: finding.id,
              label: (
                <button type="button" className="link" onClick={() => onJump(finding)}>
                  <strong>{finding.title}</strong>
                  <span>{finding.detail}</span>
                </button>
              ),
              kind: finding.kind === "travel" ? "Travel" : finding.severity === "warn" ? "Warning" : "Info",
            }))} />
          </div>
      </details>
    </div>
  );
}
