import type { ReactNode } from "react";
import { EmberField } from "../components/EmberField";
import "./surface.css";

type SurfaceProps = {
  tone?: "default" | "solid" | "soft" | "hearth";
  embers?: "panel" | "hearth";
  className?: string;
  children: ReactNode;
};

export function Surface({ tone = "default", embers = "panel", className = "", children }: SurfaceProps) {
  const extra = tone === "default" ? "" : `hw-surface--${tone}`;
  return (
    <div className={`hw-surface ${extra} ${className}`.trim()}>
      {tone === "hearth" ? <EmberField density={embers} /> : null}
      {children}
    </div>
  );
}
