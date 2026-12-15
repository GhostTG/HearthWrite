import { useId, useRef, useState } from "react";

/**
 * Right-flush half-oval rainy-night arched window & sculpted stoneware incense censer.
 * Designed as a modular alcove scene slot resting on the Hero's pronounced 3D shelf.
 * Subtle ambient motion (rain streaks, curling smoke, breathing ember) is GPU-composited
 * and pauses under prefers-reduced-motion. Clicking the censer triggers a brief ember flare.
 */
export function HeroWindowAlcove() {
  const uid = useId().replace(/:/g, "");
  const id = (name: string) => `hw-alcove-${uid}-${name}`;
  const [flaring, setFlaring] = useState(false);
  const timerRef = useRef<number | null>(null);

  const triggerFlare = () => {
    setFlaring(false);
    if (timerRef.current !== null) window.clearTimeout(timerRef.current);
    requestAnimationFrame(() => {
      setFlaring(true);
      timerRef.current = window.setTimeout(() => {
        setFlaring(false);
        timerRef.current = null;
      }, 1250);
    });
  };

  return (
    <div
      className={`alcove-scene${flaring ? " is-flaring" : ""}`}
      data-hw-alcove-scene="rainy-night"
      data-hw-alcove-prop="incense"
      aria-hidden="true"
    >
      <svg
        className="alcove-scene-svg"
        viewBox="0 0 226 354"
        width="226"
        height="354"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <defs>
          <linearGradient id={id("sky")} x1="0" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#0b111a" />
            <stop offset="58%" stopColor="#131d2a" />
            <stop offset="100%" stopColor="#1c2737" />
          </linearGradient>
          <radialGradient id={id("moonB")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#f2dec0" stopOpacity="0.32" />
            <stop offset="46%" stopColor="#f2dec0" stopOpacity="0.09" />
            <stop offset="100%" stopColor="#f2dec0" stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("moonD")} cx="38%" cy="35%" r="65%">
            <stop offset="0%" stopColor="#fffaf0" />
            <stop offset="72%" stopColor="#f5ead6" />
            <stop offset="100%" stopColor="#d6c4a6" />
          </radialGradient>
          <linearGradient id={id("mist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#192332" stopOpacity="0.74" />
            <stop offset="100%" stopColor="#192332" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("pot")} x1="0" y1="0" x2="1" y2="0.2">
            <stop offset="0%" stopColor="#2a1811" />
            <stop offset="32%" stopColor="#6b4634" />
            <stop offset="68%" stopColor="#482c1f" />
            <stop offset="100%" stopColor="#22120c" />
          </linearGradient>
          <linearGradient id={id("stick")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#3c281e" />
            <stop offset="70%" stopColor="#5d4234" />
            <stop offset="100%" stopColor="#877264" />
          </linearGradient>
          <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#ffe5a3" stopOpacity="0.98" />
            <stop offset="30%" stopColor="#e87747" stopOpacity="0.54" />
            <stop offset="65%" stopColor="#c84f26" stopOpacity="0.16" />
            <stop offset="100%" stopColor="#c84f26" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("smoke")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#f3e2cf" stopOpacity="0.38" />
            <stop offset="52%" stopColor="#e6d3be" stopOpacity="0.16" />
            <stop offset="100%" stopColor="#e6d3be" stopOpacity="0" />
          </linearGradient>
          <filter id={id("bs")} x="-80%" y="-60%" width="260%" height="220%">
            <feGaussianBlur stdDeviation="2.4" />
          </filter>
          <filter id={id("bsoft")} x="-30%" y="-30%" width="160%" height="160%">
            <feGaussianBlur stdDeviation="5" />
          </filter>
          <filter id={id("b2")} x="-30%" y="-40%" width="160%" height="180%">
            <feGaussianBlur stdDeviation="1.8" />
          </filter>
          <clipPath id={id("arch")}>
            <path d="M 110 354 L 110 208 C 110 134 158 88 226 88 L 226 354 Z" />
          </clipPath>
        </defs>

        {/* Carved right-flush arch frame */}
        <path d="M 94 354 L 94 206 C 94 120 148 68 226 68 L 226 354 Z" fill="var(--ledge-drop)" opacity="0.85" />
        <path
          d="M 96 354 L 96 206 C 96 122 149 70 226 70"
          stroke="var(--ledge-edge)"
          strokeWidth="1.5"
          opacity="0.42"
        />
        <path d="M 102 354 L 102 207 C 102 127 153 78 226 78 L 226 354 Z" fill="var(--ledge-shade)" />
        <path d="M 107 354 L 107 208 C 107 131 156 84 226 84 L 226 354 Z" fill="var(--ledge-drop)" />

        {/* Rainy night smoked-glass scene */}
        <g clipPath={`url(#${id("arch")})`}>
          <rect x="108" y="84" width="120" height="272" fill={`url(#${id("sky")})`} />
          <circle className="alcove-moon-halo" cx="182" cy="148" r="50" fill={`url(#${id("moonB")})`} />
          <circle cx="182" cy="148" r="18" fill={`url(#${id("moonD")})`} opacity="0.9" />
          <g className="alcove-rain alcove-rain--a" stroke="#dce8f5" strokeLinecap="round" strokeWidth="1.25">
            <line x1="138" y1="88" x2="126" y2="128" />
            <line x1="168" y1="112" x2="156" y2="154" />
            <line x1="204" y1="94" x2="192" y2="134" />
            <line x1="130" y1="178" x2="116" y2="222" />
            <line x1="176" y1="186" x2="163" y2="230" />
            <line x1="214" y1="172" x2="201" y2="216" />
          </g>
          <g className="alcove-rain alcove-rain--b" stroke="#dce8f5" strokeLinecap="round" strokeWidth="1.05">
            <line x1="150" y1="96" x2="139" y2="134" />
            <line x1="190" y1="124" x2="179" y2="164" />
            <line x1="146" y1="202" x2="134" y2="242" />
            <line x1="198" y1="204" x2="186" y2="244" />
            <line x1="122" y1="136" x2="112" y2="172" />
          </g>
          <rect x="108" y="256" width="120" height="100" fill={`url(#${id("mist")})`} />
          <path
            d="M 108 354 L 108 310 L 124 310 L 124 296 L 140 296 L 140 314 L 156 314 L 156 288 L 172 288 L 172 312 L 186 312 L 196 248 L 206 312 L 226 312 L 226 354 Z"
            fill="#090d14"
            opacity="0.84"
          />
          <path
            d="M 110 354 L 110 208 C 110 134 158 88 226 88"
            stroke="#060302"
            strokeWidth="14"
            opacity="0.56"
            filter={`url(#${id("bsoft")})`}
          />
        </g>

        {/* Gossamer blurred curling smoke */}
        <g filter={`url(#${id("bs")})`}>
          <path
            className="alcove-smoke alcove-smoke--a"
            d="M 38 184 C 24 158 52 134 36 106 C 24 84 48 60 36 38"
            stroke={`url(#${id("smoke")})`}
            strokeWidth="7.5"
            strokeLinecap="round"
          />
          <path
            className="alcove-smoke alcove-smoke--b"
            d="M 36 178 C 50 152 28 128 44 100 C 54 80 34 58 42 36"
            stroke={`url(#${id("smoke")})`}
            strokeWidth="3.8"
            strokeLinecap="round"
            opacity="0.78"
          />
          <path
            className="alcove-smoke alcove-smoke--c"
            d="M 38 186 C 30 162 46 142 34 118 C 28 100 44 82 38 64"
            stroke={`url(#${id("smoke")})`}
            strokeWidth="5"
            strokeLinecap="round"
            opacity="0.52"
          />
        </g>

        {/* Sculpted stoneware incense censer (interactive flare hitbox) */}
        <g className="alcove-incense-hit" onClick={triggerFlare}>
          <rect x="18" y="176" width="66" height="178" fill="transparent" />
          <ellipse cx="54" cy="353" rx="28" ry="4.5" fill="#060302" opacity="0.72" filter={`url(#${id("b2")})`} />
          <path d="M 31 323 C 31 342 38 352 54 352 C 70 352 77 342 77 323 Z" fill={`url(#${id("pot")})`} />
          <path d="M 32.5 330 Q 54 336 75.5 330" stroke="#c99558" strokeWidth="1.3" opacity="0.58" fill="none" />
          <ellipse cx="54" cy="323" rx="23" ry="5.5" fill="#23130d" stroke="#c99558" strokeWidth="1.2" strokeOpacity="0.65" />
          <ellipse cx="54" cy="323.5" rx="15" ry="3.2" fill="#7a685b" opacity="0.82" />

          {/* Hand-rolled tapered incense stick + warm breathing ember bloom */}
          <path d="M 50.5 323 L 56 323 L 40.5 190 L 35.5 190 Z" fill={`url(#${id("stick")})`} />
          <circle className="alcove-ember-halo" cx="38" cy="189" r="20" fill={`url(#${id("ember")})`} />
          <ellipse className="alcove-ember-core" cx="38" cy="189" rx="3.4" ry="4.8" transform="rotate(-6 38 189)" fill="#e87747" />
          <circle className="alcove-ember-core" cx="38" cy="187.5" r="1.8" fill="#ffe8a8" />
        </g>
      </svg>
    </div>
  );
}
