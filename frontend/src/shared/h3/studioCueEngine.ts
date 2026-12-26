export type StudioCue = "tick" | "deal" | "ok" | "bad" | "streak" | "complete" | "forge";
type CueApi = { on(): boolean; set(v: boolean): void; play(c: StudioCue): void };
const api = () => (typeof window !== "undefined" ? (window as unknown as { hwStudioCue?: CueApi }).hwStudioCue : undefined);
export const isStudioSoundEnabled = (): boolean => api()?.on() ?? true;
export const setStudioSoundEnabled = (enabled: boolean): void => api()?.set(enabled);
export const playStudioCue = (cue: StudioCue): void => api()?.play(cue);

