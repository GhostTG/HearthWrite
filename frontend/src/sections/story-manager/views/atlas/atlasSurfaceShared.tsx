import type { PinIcon } from "../mapMarkers";
import type { Tool } from "./atlasSurfaceTypes";

export function ToolIcon({ id }: { id: Tool }) {
  switch (id) {
    case "select":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 3l14 9-6.5 1.5L9 20z" /></svg>;
    case "pin":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 21s-6-5.3-6-10a6 6 0 1 1 12 0c0 4.7-6 10-6 10z" /><circle cx="12" cy="11" r="2.2" /></svg>;
    case "region":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><polygon points="12 3 20 8 17 19 7 19 4 8" /></svg>;
    case "route":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="5" cy="18" r="2" /><circle cx="19" cy="6" r="2" /><path d="M7 17c3-5 7-2 10-9" /></svg>;
    case "label":
      return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 6h14M12 6v13M9 19h6" /></svg>;
  }
}

export function PinGlyph({ icon }: { icon: PinIcon }) {
  const props = {
    width: 13,
    height: 13,
    viewBox: "0 0 16 16",
    fill: "none",
    stroke: "currentColor",
    strokeWidth: 1.5,
    strokeLinecap: "round" as const,
    strokeLinejoin: "round" as const,
    "aria-hidden": true as const,
  };
  switch (icon) {
    case "city":
      return (
        <svg {...props}>
          <path d="M2 13.5h12M3.5 13.5V7l2-2 2 2v6.5M8.5 13.5V4.5l2-2 2 2v9" />
          <path d="M5.5 9.5v.5M10.5 7.5v.5M10.5 10.5v.5" />
        </svg>
      );
    case "keep":
      return (
        <svg {...props}>
          <path d="M3 13.5h10M4 13.5V5h2v1.8h4V5h2v8.5" />
          <path d="M4 5V3h2v2M10 5V3h2v2M7 13.5v-3a1 1 0 0 1 2 0v3" />
        </svg>
      );
    case "port":
      return (
        <svg {...props}>
          <circle cx="8" cy="3.5" r="1.5" />
          <path d="M8 5v8.5M5 7.5h6M3.5 10.5a4.5 4.5 0 0 0 9 0" />
        </svg>
      );
    case "ruin":
      return (
        <svg {...props}>
          <path d="M2.5 13.5h11M4 13.5V6l1.5-1.5L7 6v7.5M10 13.5V8.5l2-1.5v6.5" />
          <path d="M4 9h3" />
        </svg>
      );
    case "camp":
      return (
        <svg {...props}>
          <path d="M2 13.5h12M3 13.5 8 4l5 9.5M8 4V2l2.5 1L8 4M6.5 13.5 8 10l1.5 3.5" />
        </svg>
      );
    case "peak":
      return (
        <svg {...props}>
          <path d="M1.5 13.5 6.5 4.5l3 5.2 1.8-2.7 3.2 6.5z" />
          <path d="M5.1 7l1.4 1 1.4-1" />
        </svg>
      );
    case "shrine":
      return (
        <svg {...props}>
          <path d="M8 2 10 6l4 2-4 2-2 4-2-4-4-2 4-2z" />
        </svg>
      );
    case "hazard":
      return (
        <svg {...props}>
          <path d="M8 2.2 14 13H2z" />
          <path d="M8 6.5v3M8 11.2v.2" />
        </svg>
      );
  }
}

export function ModeToggle({ label, pressed, onClick, disabled }: {
  label: string; pressed: boolean; onClick: () => void; disabled?: boolean;
}) {
  return <button type="button" className={pressed ? "on" : ""} aria-pressed={pressed} disabled={disabled} onClick={onClick}>{label}</button>;
}
