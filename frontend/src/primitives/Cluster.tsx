import type { ReactNode } from "react";
import "./cluster.css";

type ClusterProps = {
  gap?: "xs" | "sm" | "md" | "lg";
  className?: string;
  children: ReactNode;
};

export function Cluster({ gap = "sm", className = "", children }: ClusterProps) {
  return <div className={`hw-cluster hw-cluster--${gap} ${className}`.trim()}>{children}</div>;
}
