import { useId } from "react";

type RoomLampProps = {
  className?: string;
};

/**
 * Brass desk lamp that stands at the end of the Popular shelf, in its own slot.
 * The beam and the pool on the plank both start at the shade, so the light
 * reads as coming from the lamp head. The beam is allowed to spill left over the
 * last covers as light only (pointer-events none). Tokens only.
 */
export function RoomLamp({ className = "" }: RoomLampProps) {
  const beamId = useId();
  const poolId = useId();
  const bulbId = useId();
  return (
    <svg className={`hw-room-lamp ${className}`.trim()} viewBox="0 0 160 200" aria-hidden="true">
      <defs>
        <linearGradient id={beamId} x1="0.75" y1="0.15" x2="0.2" y2="1">
          <stop offset="0" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0.55" />
          <stop offset="0.55" stopColor="var(--hw-room-lamp-mid)" stopOpacity="0.2" />
          <stop offset="1" stopColor="var(--hw-room-lamp-mid)" stopOpacity="0" />
        </linearGradient>
        <radialGradient id={poolId} cx="0.5" cy="0.5" r="0.5">
          <stop offset="0" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0.5" />
          <stop offset="1" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0" />
        </radialGradient>
        <radialGradient id={bulbId} cx="0.5" cy="0.5" r="0.5">
          <stop offset="0" stopColor="var(--hw-room-paper)" stopOpacity="1" />
          <stop offset="0.35" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0.85" />
          <stop offset="1" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0" />
        </radialGradient>
      </defs>
      {/* Beam: from the shade mouth down-left onto the plank. */}
      <path d="M86 70 L112 58 L96 198 L-40 198 Z" fill={`url(#${beamId})`} />
      <ellipse cx="40" cy="196" rx="80" ry="10" fill={`url(#${poolId})`} />
      {/* Stand. */}
      <ellipse cx="128" cy="195" rx="22" ry="4.5" fill="var(--hw-room-wood-hi)" />
      <path d="M128 194 L134 120 L104 60" fill="none" stroke="var(--hw-room-wood-hi)" strokeWidth="3.2" strokeLinecap="round" strokeLinejoin="round" />
      <circle cx="134" cy="120" r="3.6" fill="var(--hw-room-lamp-mid)" />
      {/* Shade, tilted so its mouth faces down-left. */}
      <path d="M78 44 Q100 26 124 44 L112 58 L86 70 Z" fill="var(--hw-room-lamp-mid)" />
      <path d="M80 46 Q100 32 120 45" fill="none" stroke="var(--hw-room-lamp-hi)" strokeWidth="1.6" opacity="0.8" />
      <circle cx="99" cy="64" r="16" fill={`url(#${bulbId})`} />
    </svg>
  );
}
