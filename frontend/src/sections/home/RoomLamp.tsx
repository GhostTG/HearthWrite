type RoomLampProps = {
  className?: string;
};

/** Desk lamp drawn with room tokens. Shade points left, over the books. */
export function RoomLamp({ className = "" }: RoomLampProps) {
  return (
    <svg className={`hw-room-lamp ${className}`.trim()} viewBox="0 0 96 112" aria-hidden="true">
      <ellipse cx="34" cy="62" rx="42" ry="30" fill="var(--hw-room-lamp-hi)" opacity="0.34" />
      <rect x="64" y="100" width="26" height="7" rx="2" fill="var(--hw-room-desk-front)" />
      <rect x="74" y="54" width="4" height="48" rx="1.5" fill="var(--hw-room-wood-hi)" />
      <path d="M76 54 L50 36" fill="none" stroke="var(--hw-room-desk-top)" strokeWidth="3.5" strokeLinecap="round" />
      <path d="M8 44 L54 24 L60 46 L16 62 Z" fill="var(--hw-room-near)" />
      <path d="M14 44 L50 28 L54 40 L20 54 Z" fill="var(--hw-room-lamp-mid)" />
      <circle cx="32" cy="48" r="3.2" fill="var(--hw-room-lamp-hi)" />
    </svg>
  );
}
