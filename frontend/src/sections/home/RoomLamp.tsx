import { useId } from "react";

type RoomLampProps = {
  className?: string;
};

/**
 * Desk lamp at the end of the Popular shelf. The shade aims down-left and the
 * cone polygon starts on the shade mouth, then washes across the books.
 * Tokens only. The beam is light, not a hit target.
 */
export function RoomLamp({ className = "" }: RoomLampProps) {
  const uid = useId().replace(/:/g, "");
  const shade = `hwLampShade${uid}`;
  const brass = `hwLampBrass${uid}`;
  const bulb = `hwLampBulb${uid}`;
  const cone = `hwLampCone${uid}`;
  const pool = `hwLampPool${uid}`;
  const blur = `hwLampBlur${uid}`;

  return (
    <svg
      className={`hw-room-lamp ${className}`.trim()}
      viewBox="0 0 230 250"
      overflow="visible"
      aria-hidden="true"
    >
      <defs>
        <linearGradient id={shade} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="var(--hw-room-desk-body)" />
          <stop offset="0.5" stopColor="var(--hw-room-near)" />
          <stop offset="1" stopColor="var(--hw-room-back)" />
        </linearGradient>
        <linearGradient id={brass} x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stopColor="var(--hw-room-wood)" />
          <stop offset="0.5" stopColor="var(--hw-room-lamp-hi)" />
          <stop offset="1" stopColor="var(--hw-room-wood)" />
        </linearGradient>
        <radialGradient id={bulb} cx="0.5" cy="0.5" r="0.5">
          <stop offset="0" stopColor="var(--hw-room-paper)" />
          <stop offset="0.3" stopColor="var(--hw-room-lamp-hi)" />
          <stop offset="1" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0" />
        </radialGradient>
        <linearGradient id={cone} x1="104" y1="72" x2="40" y2="220" gradientUnits="userSpaceOnUse">
          <stop offset="0" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0.55" />
          <stop offset="0.35" stopColor="var(--hw-room-lamp-mid)" stopOpacity="0.2" />
          <stop offset="1" stopColor="var(--hw-room-lamp-mid)" stopOpacity="0" />
        </linearGradient>
        <radialGradient id={pool} cx="0" cy="0" r="1" gradientUnits="userSpaceOnUse" gradientTransform="translate(70 236) scale(220 16)">
          <stop offset="0" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0.55" />
          <stop offset="1" stopColor="var(--hw-room-lamp-mid)" stopOpacity="0" />
        </radialGradient>
        <filter id={blur} x="-20%" y="-20%" width="140%" height="140%">
          <feGaussianBlur stdDeviation="10" />
        </filter>
      </defs>
      {/* Cone: the lip of the rotated shade is the first edge of the beam. */}
      <path d="M70 96 L138 78 L200 236 L-520 236 Z" fill={`url(#${cone})`} filter={`url(#${blur})`} />
      <rect x="-360" y="226" width="560" height="16" fill={`url(#${pool})`} />
      <ellipse cx="160" cy="248" rx="44" ry="5" fill="var(--hw-room-near)" opacity="0.65" />
      <path d="M120 248 Q120 232 160 232 Q200 232 200 248 Z" fill={`url(#${shade})`} />
      <path d="M126 236 Q160 228 194 236" stroke="var(--hw-room-lamp-hi)" strokeWidth="1.2" fill="none" opacity="0.35" />
      <path d="M160 234 L178 140 L104 72" stroke="var(--hw-room-near)" strokeWidth="6" fill="none" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M158 233 L176 140 L103 74" stroke={`url(#${brass})`} strokeWidth="1.6" fill="none" opacity="0.7" />
      <circle cx="178" cy="140" r="6" fill="var(--hw-room-near)" stroke="var(--hw-room-lamp-mid)" strokeWidth="1.4" />
      <circle cx="104" cy="72" r="5" fill="var(--hw-room-near)" stroke="var(--hw-room-lamp-mid)" strokeWidth="1.2" />
      <g transform="translate(92 66) rotate(32)">
        <path d="M-14 -16 L14 -16 L34 30 L-34 30 Z" fill={`url(#${shade})`} />
        <path d="M-14 -16 L14 -16" stroke="var(--hw-room-lamp-hi)" strokeWidth="1.4" opacity="0.5" />
        <path d="M-34 30 L34 30" stroke="var(--hw-room-lamp-mid)" strokeWidth="2.2" />
        <ellipse cx="0" cy="30" rx="33" ry="6" fill="var(--hw-room-lamp-hi)" />
        <ellipse cx="0" cy="28" rx="14" ry="5" fill="var(--hw-room-paper)" />
      </g>
      <circle cx="72" cy="100" r="34" fill={`url(#${bulb})`} opacity="0.9" />
    </svg>
  );
}

/** Phone: a brass picture sconce above the shelf, with a short downward cone. */
export function RoomSconce({ className = "" }: { className?: string }) {
  const uid = useId().replace(/:/g, "");
  const cone = `hwSconceCone${uid}`;
  const blur = `hwSconceBlur${uid}`;
  return (
    <svg className={className} viewBox="0 0 300 200" aria-hidden="true">
      <defs>
        <linearGradient id={cone} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="var(--hw-room-lamp-hi)" stopOpacity="0.38" />
          <stop offset="1" stopColor="var(--hw-room-lamp-mid)" stopOpacity="0" />
        </linearGradient>
        <filter id={blur}>
          <feGaussianBlur stdDeviation="8" />
        </filter>
      </defs>
      <path d="M8 18 V28 Q8 34 18 34 H30" stroke="var(--hw-room-wood)" strokeWidth="3" fill="none" />
      <path d="M112 18 V28 Q112 34 102 34 H90" stroke="var(--hw-room-wood)" strokeWidth="3" fill="none" />
      <rect x="14" y="31" width="92" height="9" rx="4.5" fill="var(--hw-room-wood)" />
      <rect x="18" y="38" width="84" height="2.5" rx="1" fill="var(--hw-room-lamp-hi)" />
      <path d="M46 42 L130 42 L210 190 L-30 190 Z" fill={`url(#${cone})`} filter={`url(#${blur})`} />
    </svg>
  );
}
