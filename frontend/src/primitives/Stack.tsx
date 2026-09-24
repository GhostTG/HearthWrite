import type { ReactNode } from "react";
import "./stack.css";

type StackProps = {
  gap?: "xs" | "sm" | "md" | "lg" | "xl";
  className?: string;
  children: ReactNode;
};

export function Stack({ gap = "md", className = "", children }: StackProps) {
  return <div className={`hw-stack hw-stack--${gap} ${className}`.trim()}>{children}</div>;
}
