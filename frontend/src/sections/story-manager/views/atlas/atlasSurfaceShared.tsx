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
export function ModeToggle({ label, pressed, onClick, disabled }: {
  label: string; pressed: boolean; onClick: () => void; disabled?: boolean;
}) {
  return <button type="button" className={pressed ? "on" : ""} aria-pressed={pressed} disabled={disabled} onClick={onClick}>{label}</button>;
}
