/**
 * Additive night-window vignette in continue copy leftover:
 * quarter-oval window into the card edge + incense on the ledge.
 * Inline SVG so smoke ribbons can animate (decorative only).
 * On the phone the CSS box is wider than the cover and anchored to the
 * right edge, so this ratio keeps the window on the right and the lamp to its left.
 */
export function ContinueNightWindow({
  preserveAspectRatio = "xMaxYMax meet",
}: {
  preserveAspectRatio?: string;
} = {}) {
  return (
    <svg
      className="hw-evening-desk__night-window"
      viewBox="0 0 220 300"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
      focusable="false"
      preserveAspectRatio={preserveAspectRatio}
    >
      {/* Outer frame: vertical jamb + quarter-oval arch into the right edge */}
      <path
        d="M98 270 L98 158 A122 108 0 0 1 220 50 L220 270 Z"
        fill="#4a3428"
      />
      <path
        d="M110 262 L110 162 A110 96 0 0 1 220 66 L220 262 Z"
        fill="#2a2118"
      />

      {/* Night pane */}
      <path
        d="M118 254 L118 166 A102 88 0 0 1 220 78 L220 254 Z"
        fill="#0f141c"
      />
      <path
        d="M118 254 L118 166 A102 88 0 0 1 220 78 L220 254 Z"
        fill="rgba(24, 36, 52, 0.55)"
      />

      <circle cx="176" cy="118" r="34" fill="rgba(246, 226, 196, 0.08)" />
      <circle cx="176" cy="118" r="20" fill="#f3ead8" />
      <circle cx="176" cy="118" r="20" fill="rgba(252, 250, 247, 0.35)" />
      <circle cx="170" cy="114" r="3.2" fill="rgba(184, 168, 140, 0.35)" />
      <circle cx="182" cy="122" r="2.2" fill="rgba(184, 168, 140, 0.28)" />
      <circle cx="174" cy="126" r="1.6" fill="rgba(184, 168, 140, 0.22)" />

      <path
        d="M134 96 l1.8 0.55 -1.3 1.35 0.1 1.85 -1.6 0.95 -1.6-0.95 0.1-1.85 -1.3-1.35 z"
        fill="rgba(252, 250, 247, 0.85)"
      />
      <circle cx="148" cy="132" r="1.35" fill="rgba(252, 250, 247, 0.7)" />
      <circle cx="130" cy="148" r="1.1" fill="rgba(252, 250, 247, 0.55)" />
      <path
        d="M162 150 l1.4 0.4 -1 1.05 0.05 1.4 -1.25 0.75 -1.25-0.75 0.05-1.4 -1-1.05 z"
        fill="rgba(252, 250, 247, 0.75)"
      />
      <circle cx="142" cy="172" r="1.0" fill="rgba(252, 250, 247, 0.45)" />
      <circle cx="188" cy="168" r="1.15" fill="rgba(252, 250, 247, 0.5)" />
      <circle cx="126" cy="188" r="0.9" fill="rgba(252, 250, 247, 0.4)" />
      <circle cx="158" cy="186" r="0.85" fill="rgba(252, 250, 247, 0.35)" />
      <circle cx="200" cy="148" r="1.05" fill="rgba(252, 250, 247, 0.55)" />

      <path
        d="M118 254 V230 H128 V220 H138 V230 H148 V214 H156 V230 H164 V222 H172 V230 H180 V206 L188 188 L196 206 V230 H206 V218 H220 V254 Z"
        fill="#080b10"
      />
      <path d="M180 206 L188 172 L196 206 Z" fill="#080b10" />
      <path d="M128 220 V230" stroke="rgba(252, 250, 247, 0.08)" strokeWidth="1.5" />
      <path d="M148 214 V230" stroke="rgba(252, 250, 247, 0.06)" strokeWidth="1.5" />

      <path
        d="M98 270 L98 158 A122 108 0 0 1 220 50"
        fill="none"
        stroke="rgba(246, 226, 196, 0.28)"
        strokeWidth="3.5"
        strokeLinecap="square"
      />
      <path
        d="M110 262 L110 162 A110 96 0 0 1 220 66"
        fill="none"
        stroke="rgba(33, 27, 22, 0.4)"
        strokeWidth="2"
      />

      {/* Ledge */}
      <path d="M4 270 H220 V284 H4 Z" fill="#3a2a20" />
      <path d="M0 284 H220 V300 H0 Z" fill="#241c16" />
      <path
        d="M0 284 H220"
        stroke="rgba(252, 250, 247, 0.22)"
        strokeWidth="2"
        strokeLinecap="square"
      />
      <path d="M4 270 H220" stroke="rgba(246, 226, 196, 0.12)" strokeWidth="1.5" />

      {/* Incense bowl */}
      <ellipse cx="52" cy="270" rx="22" ry="6" fill="#1c1612" />
      <path d="M32 248 H72 L68 270 H36 Z" fill="#4a3428" />
      <path d="M36 250 H68 L65 266 H39 Z" fill="#5c4030" />
      <ellipse cx="52" cy="248" rx="22" ry="7" fill="#3a2e24" />
      <ellipse cx="52" cy="248" rx="16" ry="4.5" fill="#2a2118" />
      <ellipse cx="52" cy="248" rx="12" ry="3" fill="#6b5a48" />
      <ellipse cx="52" cy="248" rx="12" ry="3" fill="rgba(246, 226, 196, 0.12)" />

      {/* Stick + ember */}
      <g transform="rotate(-8 52 248)">
        <path d="M50 118 L54 118 L55.5 248 L48.5 248 Z" fill="#3a2e24" />
        <path d="M50 118 L54 118 L53.5 160 L50.5 160 Z" fill="#5c4030" />
        <ellipse cx="52" cy="116" rx="3.2" ry="4" fill="#8b2e0a" />
        <ellipse cx="52" cy="114" rx="2" ry="2.6" fill="#c45a22" />
        <ellipse cx="52" cy="112" rx="1.1" ry="1.4" fill="#fde68a" />
      </g>

      {/* Animated smoke ribbons */}
      <g className="hw-evening-desk__incense-smoke" fill="none" strokeLinecap="round">
        <path
          className="hw-evening-desk__smoke hw-evening-desk__smoke--a"
          d="M48 108 C40 96 46 84 54 78 C62 72 58 64 50 58 C44 54 46 48 52 44"
          stroke="rgba(252, 250, 247, 0.34)"
          strokeWidth="3"
        />
        <path
          className="hw-evening-desk__smoke hw-evening-desk__smoke--b"
          d="M54 104 C62 94 58 82 50 76 C44 72 48 66 56 60 C62 56 58 50 52 46"
          stroke="rgba(246, 226, 196, 0.26)"
          strokeWidth="2.4"
        />
        <path
          className="hw-evening-desk__smoke hw-evening-desk__smoke--c"
          d="M50 100 C42 90 48 80 56 74 C64 68 60 60 52 56 C46 52 50 46 56 42"
          stroke="rgba(252, 250, 247, 0.2)"
          strokeWidth="2"
        />
        <path
          className="hw-evening-desk__smoke hw-evening-desk__smoke--d"
          d="M52 106 C58 98 54 88 46 82 C40 78 44 70 52 66 C58 62 54 56 48 52"
          stroke="rgba(246, 226, 196, 0.18)"
          strokeWidth="1.75"
        />
      </g>
    </svg>
  );
}
