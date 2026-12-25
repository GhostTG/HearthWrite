/**
 * HearthWrite Procedural Web Audio Cue Engine (Zero external audio assets).
 * Synthesizes subtle, warm tactile foley & harmonic completion cues for
 * Craft Studies & Solo Studio. Respects user mute toggle (persisted in localStorage).
 */

export type StudioCueName =
  | "tick"
  | "deal"
  | "ok"
  | "bad"
  | "streak"
  | "complete"
  | "forge";

const STORAGE_KEY = "hw_studio_sound";

let sharedCtx: AudioContext | null = null;

function getAudioContext(): AudioContext | null {
  if (typeof window === "undefined") return null;
  const Ctor =
    window.AudioContext ||
    (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
  if (!Ctor) return null;
  if (!sharedCtx) {
    try {
      sharedCtx = new Ctor();
    } catch {
      return null;
    }
  }
  if (sharedCtx.state === "suspended") {
    void sharedCtx.resume().catch(() => {});
  }
  return sharedCtx;
}

export function isStudioSoundEnabled(): boolean {
  if (typeof window === "undefined") return true;
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY);
    return raw === null ? true : raw === "1";
  } catch {
    return true;
  }
}

export function setStudioSoundEnabled(enabled: boolean): void {
  if (typeof window === "undefined") return;
  try {
    window.localStorage.setItem(STORAGE_KEY, enabled ? "1" : "0");
  } catch {
    // Ignore private-mode storage errors
  }
}

function playTone(
  ctx: AudioContext,
  freq: number,
  startOffset: number,
  duration: number,
  peakGain: number,
  type: OscillatorType = "sine",
  endFreq?: number,
): void {
  const now = ctx.currentTime + startOffset;
  const osc = ctx.createOscillator();
  const gain = ctx.createGain();
  osc.type = type;
  osc.frequency.setValueAtTime(freq, now);
  if (typeof endFreq === "number") {
    osc.frequency.exponentialRampToValueAtTime(Math.max(40, endFreq), now + duration);
  }
  gain.gain.setValueAtTime(0.0001, now);
  gain.gain.linearRampToValueAtTime(peakGain, now + Math.min(0.014, duration * 0.2));
  gain.gain.exponentialRampToValueAtTime(0.0001, now + duration);
  osc.connect(gain);
  gain.connect(ctx.destination);
  osc.start(now);
  osc.stop(now + duration + 0.02);
}

export function playStudioCue(cue: StudioCueName): void {
  if (!isStudioSoundEnabled()) return;
  const ctx = getAudioContext();
  if (!ctx) return;

  switch (cue) {
    case "tick":
      // Crisp, warm ceramic/wood tactile click
      playTone(ctx, 540, 0, 0.045, 0.06, "triangle", 260);
      break;

    case "deal":
      // Gentle soft tonal swell on stage/card transition
      playTone(ctx, 330, 0, 0.11, 0.045, "sine", 415);
      break;

    case "ok":
      // Warm clean two-note harmonic chime (D5 -> A5)
      playTone(ctx, 587.33, 0, 0.22, 0.08, "triangle");
      playTone(ctx, 880.0, 0.065, 0.32, 0.075, "sine");
      break;

    case "bad":
      // Calm low damped wood thud (never a harsh buzzer)
      playTone(ctx, 185, 0, 0.16, 0.09, "triangle", 112);
      break;

    case "streak":
      // Rising warm pentatonic shimmer (D5 -> F#5 -> A5)
      playTone(ctx, 587.33, 0, 0.18, 0.07, "triangle");
      playTone(ctx, 739.99, 0.06, 0.22, 0.075, "triangle");
      playTone(ctx, 880.0, 0.12, 0.34, 0.08, "sine");
      break;

    case "complete":
      // Resonant warm Hearth major triad (D4 + F#4 + A4 + D5)
      playTone(ctx, 293.66, 0, 0.55, 0.07, "triangle");
      playTone(ctx, 369.99, 0.05, 0.55, 0.065, "sine");
      playTone(ctx, 440.0, 0.1, 0.6, 0.07, "sine");
      playTone(ctx, 587.33, 0.16, 0.72, 0.065, "sine");
      break;

    case "forge":
      // Deep resonant bell + shimmering ember overtone for Seal Unlock
      playTone(ctx, 220.0, 0, 0.95, 0.085, "triangle");
      playTone(ctx, 440.0, 0.04, 0.85, 0.07, "sine");
      playTone(ctx, 659.25, 0.1, 0.9, 0.065, "sine");
      playTone(ctx, 880.0, 0.18, 1.05, 0.06, "sine");
      playTone(ctx, 1318.5, 0.28, 0.85, 0.035, "sine");
      break;
  }
}
