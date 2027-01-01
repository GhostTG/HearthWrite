import { HERO_ALCOVE_SVG_COLORS as HWA } from "../../../tokens/palettes/heroWindowAlcove";
import type { AlcoveC9Palette, AlcoveThemeKey } from "./HeroWindowAlcoveDefs";

export function HeroWindowAlcoveWindow({
  id,
  windowTheme,
  isLight,
  c9,
  triggerWindow,
}: {
  id: (name: string) => string;
  windowTheme: AlcoveThemeKey;
  isLight: boolean;
  c9: AlcoveC9Palette;
  triggerWindow: () => void;
}) {
  return (
    <>
        {windowTheme === "ember" ? (
          /* Refined Architectural C9 Built-In Window Bay (Dark walnut & Light honeyed oak) + Pure CSS/SVG Scene */
          <g className="alcove-win-hit" onClick={triggerWindow}>
            <path d="M 111 348.5 L 111 208 A 115 119 0 0 1 226 89 L 226 348.5 Z" fill="transparent" />

            {/* Clipped Exterior Scene + Recessed Mullions */}
            <g clipPath={`url(#${id("c9GlassClip")})`}>
              {isLight ? (
                /* EMBER LIGHT — Sunlit Morning Study Window (soft daylight sky, rooftops, sunlit dust motes) */
                <>
                  <rect x="110" y="88" width="117" height="262" fill={`url(#${id("emberDaySky")})`} />
                  {/* Plane 1: Soft Morning Sun + Warm Diagonal Sunbeams + Drifting Cirrus Clouds */}
                  <circle className="alcove-moon-halo" cx="194" cy="144" r="46" fill={`url(#${id("emberDaySun")})`} />
                  <circle cx="194" cy="144" r="12.5" fill={HWA.c47} stroke={HWA.c189} strokeOpacity="0.65" strokeWidth="1" />
                  <polygon className="alcove-moonbeam" points="196,88 226,88 152,350 110,350" fill={`url(#${id("emberDayBeam")})`} />
                  <polygon className="alcove-moonbeam" points="150,88 176,88 122,282 110,242" fill={`url(#${id("emberDayBeam")})`} opacity="0.62" />
                  <g className="alcove-cloud-drift" fill={HWA.c45} opacity="0.82">
                    <path d="M 114 176 C 122 167 136 167 144 174 C 152 170 164 172 168 179 C 156 181 124 181 114 176 Z" />
                    <path d="M 170 194 C 180 186 196 186 204 192 C 212 189 220 191 226 197 C 212 199 180 199 170 194 Z" opacity="0.72" />
                  </g>

                  {/* Plane 2: Sunlit Distant Ridge + Gabled Study Rooftops & Spire */}
                  <path
                    d="M 110 286 L 136 256 L 160 272 L 190 242 L 216 264 L 227 254 V 350 H 110 Z"
                    fill={HWA.c190}
                    opacity="0.88"
                  />
                  <path
                    d="M 136 256 L 160 272 L 190 242 L 216 264 L 227 254"
                    stroke={HWA.c45}
                    strokeOpacity="0.72"
                    strokeWidth="1.1"
                    fill="none"
                  />
                  <path
                    d="M 110 350 L 110 310 L 124 310 L 124 294 L 134 282 L 144 294 L 144 312 L 158 312 L 158 286 L 172 286 L 172 310 L 186 310 L 196 248 L 206 310 L 227 306 L 227 350 Z"
                    fill={HWA.c191}
                    opacity="0.96"
                  />
                  <path
                    d="M 124 294 L 134 282 L 144 294 M 158 286 L 172 286 M 186 310 L 196 248 L 206 310"
                    stroke={HWA.c45}
                    strokeOpacity="0.65"
                    strokeWidth="0.95"
                    fill="none"
                  />
                  <rect x="110" y="252" width="117" height="98" fill={`url(#${id("emberDayMist")})`} />

                  {/* Plane 3: Gentle Sunlit Dust Motes + On-click Morning Birds & Mote Swirl */}
                  <g pointerEvents="none" fill={HWA.c47}>
                    <circle className="alcove-dust-mote alcove-dust-mote--a" cx="136" cy="186" r="1.5" />
                    <circle className="alcove-dust-mote alcove-dust-mote--b" cx="182" cy="168" r="1.25" />
                    <circle className="alcove-dust-mote alcove-dust-mote--c" cx="206" cy="238" r="1.4" />
                    <circle className="alcove-dust-mote alcove-dust-mote--a" cx="148" cy="264" r="1.15" />
                    <circle className="alcove-dust-mote alcove-dust-mote--b" cx="192" cy="296" r="1.3" />
                  </g>
                  <g className="alcove-firefly-burst" pointerEvents="none" fill={HWA.c47}>
                    <circle cx="134" cy="248" r="1.6" />
                    <circle cx="158" cy="224" r="1.3" />
                    <circle cx="184" cy="236" r="1.5" />
                    <circle cx="204" cy="212" r="1.2" />
                    <circle cx="146" cy="276" r="1.4" />
                  </g>
                  <g
                    className="alcove-day-birds"
                    pointerEvents="none"
                    stroke={HWA.c191}
                    strokeWidth="1.25"
                    strokeLinecap="round"
                    fill="none"
                  >
                    <path d="M 122 162 Q 126 157 130 162 Q 134 157 138 162" />
                    <path d="M 142 150 Q 145 146 148 150 Q 151 146 154 150" opacity="0.82" />
                  </g>
                </>
              ) : (
                /* EMBER DARK — Rainy Twilight Cathedral Study Window (stars, crescent moon, rooftops, rain) */
                <>
                  <rect x="110" y="88" width="117" height="262" fill={`url(#${id("sky")})`} />
                  {/* Plane 1: Crisp Two-Layer Starfield + Luminous Crescent Moon + Drifting Twilight Clouds */}
                  <g className="alcove-twinkle alcove-twinkle--a" fill={HWA.c126}>
                    <circle cx="136" cy="122" r="1.1" opacity="0.72" />
                    <circle cx="154" cy="106" r="1.25" opacity="0.80" />
                    <circle cx="212" cy="112" r="1.05" opacity="0.68" />
                    <circle cx="128" cy="168" r="0.9" opacity="0.54" />
                    <circle cx="214" cy="178" r="1.1" opacity="0.66" />
                  </g>
                  <g className="alcove-twinkle alcove-twinkle--b" fill={HWA.c05}>
                    <circle cx="144" cy="148" r="0.9" opacity="0.58" />
                    <circle cx="176" cy="108" r="0.95" opacity="0.62" />
                    <circle cx="122" cy="196" r="0.85" opacity="0.46" />
                  </g>
                  <circle className="alcove-moon-halo" cx="192" cy="146" r="50" fill={`url(#${id("moonB")})`} />
                  <path
                    d="M 196 130 A 15 15 0 1 0 205 157 A 11.8 11.8 0 1 1 196 130 Z"
                    fill={`url(#${id("moonD")})`}
                    opacity="0.97"
                  />
                  <g className="alcove-cloud-drift">
                    <path
                      d="M 106 184 Q 140 168 176 178 Q 204 166 228 176 V 202 H 106 Z"
                      fill={HWA.c127}
                      opacity="0.50"
                    />
                    <path
                      d="M 110 202 Q 152 190 192 200 Q 214 194 228 202 V 222 H 110 Z"
                      fill={HWA.c128}
                      opacity="0.36"
                    />
                  </g>

                  {/* Plane 2: Distant Ridge + Gabled Library Rooftops & Spire + Warm Lit Windows */}
                  <path
                    d="M 110 286 L 134 256 L 158 272 L 188 242 L 214 264 L 227 252 V 350 H 110 Z"
                    fill={HWA.c129}
                    opacity="0.84"
                  />
                  <path
                    d="M 110 350 L 110 310 L 124 310 L 124 294 L 134 282 L 144 294 L 144 312 L 158 312 L 158 286 L 172 286 L 172 310 L 186 310 L 196 248 L 206 310 L 227 306 L 227 350 Z"
                    fill={HWA.c130}
                    opacity="0.94"
                  />
                  <g className="alcove-spire-glow" fill={HWA.c131}>
                    <rect x="129" y="299" width="3.2" height="4.8" rx="0.5" />
                    <rect x="135" y="299" width="3.2" height="4.8" rx="0.5" opacity="0.58" />
                    <rect x="159" y="296" width="3.4" height="5" rx="0.5" />
                    <rect x="194.2" y="274" width="3.6" height="6" rx="1" />
                    <rect x="212" y="316" width="3.2" height="4.8" rx="0.5" />
                  </g>

                  {/* Plane 3: Atmospheric Valley Mist + Two-Speed GPU-Composited Rain Streaks */}
                  <rect x="110" y="246" width="117" height="104" fill={`url(#${id("mist")})`} />
                  <g className="alcove-rain alcove-rain--a" stroke={HWA.c132} strokeLinecap="round" strokeWidth="1.1">
                    <line x1="138" y1="88" x2="126" y2="128" />
                    <line x1="168" y1="112" x2="156" y2="154" />
                    <line x1="204" y1="94" x2="192" y2="134" />
                    <line x1="130" y1="178" x2="116" y2="222" />
                    <line x1="176" y1="186" x2="163" y2="230" />
                    <line x1="214" y1="172" x2="201" y2="216" />
                  </g>
                  <g className="alcove-rain alcove-rain--b" stroke={HWA.c132} strokeLinecap="round" strokeWidth="0.9">
                    <line x1="150" y1="96" x2="139" y2="134" />
                    <line x1="190" y1="124" x2="179" y2="164" />
                    <line x1="146" y1="202" x2="134" y2="242" />
                    <line x1="198" y1="204" x2="186" y2="244" />
                    <line x1="122" y1="136" x2="112" y2="172" />
                  </g>

                  {/* Plane 4: Soft Frost Vignette + Beading Glass Rain Droplets + On-Click Twilight Sky Reaction */}
                  <rect x="110" y="88" width="117" height="262" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
                  <rect
                    className="alcove-ember-thunder"
                    x="110"
                    y="88"
                    width="117"
                    height="156"
                    fill={`url(#${id("moonB")})`}
                    pointerEvents="none"
                  />
                  <line
                    className="alcove-shooting-star"
                    x1="176"
                    y1="96"
                    x2="118"
                    y2="148"
                    stroke={HWA.c126}
                    strokeWidth="1.6"
                    strokeLinecap="round"
                    pointerEvents="none"
                  />
                  <g pointerEvents="none">
                    <ellipse cx="144" cy="186" rx="2.2" ry="3.2" fill={HWA.c133} opacity="0.44" />
                    <ellipse cx="143.6" cy="185.3" rx="1.8" ry="2.6" fill={HWA.c134} fillOpacity="0.24" stroke={HWA.c77} strokeOpacity="0.46" strokeWidth="0.55" />
                    <circle cx="143.1" cy="184.2" r="0.68" fill={HWA.c45} opacity="0.82" />

                    <ellipse cx="204" cy="218" rx="1.9" ry="2.8" fill={HWA.c133} opacity="0.40" />
                    <ellipse cx="203.6" cy="217.4" rx="1.5" ry="2.2" fill={HWA.c134} fillOpacity="0.22" stroke={HWA.c77} strokeOpacity="0.42" strokeWidth="0.5" />
                    <circle cx="203.2" cy="216.5" r="0.6" fill={HWA.c45} opacity="0.78" />

                    <path d="M 176 238 L 174.5 258" stroke={HWA.c135} strokeOpacity="0.22" strokeWidth="0.9" strokeLinecap="round" />
                    <ellipse cx="174.5" cy="259.2" rx="1.8" ry="2.5" fill={HWA.c136} fillOpacity="0.22" stroke={HWA.c137} strokeOpacity="0.44" strokeWidth="0.5" />
                  </g>
                </>
              )}

              {/* Subtle diagonal glass reflection */}
              <polygon points="110,88 188,88 110,238" fill={`url(#${id("glassGlint")})`} pointerEvents="none" />

              {/* Plane 5: Deep Library-Matched Recess Ambient Occlusion (zero cross mullions) */}
              <g pointerEvents="none">
                <rect x="111" y="89" width="28" height="259.5" fill={`url(#${id("c9RecessL")})`} />
                <rect x="111" y="89" width="115" height="58" fill={`url(#${id("c9RecessT")})`} />
                <path d="M 111 348.5 L 111 208 A 115 119 0 0 1 226 89" stroke={HWA.c267} strokeOpacity={isLight ? "0.20" : "0.50"} strokeWidth="4.2" fill="none" />
              </g>
            </g>

            {/* Flush Bay Deck + Library-Matched 3-Step Carved Arch Moulding & Crown Keystone */}
            <path d="M 103.5 352.5 L 111 348.5 H 226 V 352.5 Z" fill={`url(#${id("c9BayDeck")})`} pointerEvents="none" />
            <path d="M 103.5 352.5 L 111 348.5 H 226 V 352.5 Z" fill={`url(#${id("c9BayMoon")})`} pointerEvents="none" />
            <line x1="111" y1="348.5" x2="226" y2="348.5" stroke={c9.glassEdge} strokeOpacity="0.34" strokeWidth="0.7" pointerEvents="none" />
            {/* Step 1: Outer carved moulding arch */}
            <path d="M 88 352.5 L 88 208 A 138 142 0 0 1 226 66 L 226 76 A 128 132 0 0 0 98 208 L 98 352.5 Z" fill={`url(#${id("c9ArchOut")})`} pointerEvents="none" />
            <path d="M 88.8 352 L 88.8 208 A 137.2 141.2 0 0 1 226 66.8" stroke={`url(#${id("c9SatinBevel")})`} strokeWidth="1.35" fill="none" pointerEvents="none" />
            {/* Step 2: Deep recessed shadow reveal channel */}
            <path d="M 98 352.5 L 98 208 A 128 132 0 0 1 226 76 L 226 82.5 A 121.5 125.5 0 0 0 104.5 208 L 104.5 352.5 Z" fill={c9.archOut3} pointerEvents="none" />
            <path d="M 98.6 352 L 98.6 208 A 127.4 131.4 0 0 1 226 76.6" stroke={c9.bevelStroke} strokeOpacity={isLight ? "0.45" : "0.38"} strokeWidth="0.9" fill="none" pointerEvents="none" />
            {/* Step 3: Continuous recessed inner jamb (single path — zero seam at y=208, zero blue sliver) */}
            <path d="M 104.5 352.5 L 104.5 208 A 121.5 125.5 0 0 1 226 82.5 L 226 89 A 115 119 0 0 0 111 208 L 111 348.5 Z" fill={`url(#${id("c9ArchInner")})`} pointerEvents="none" />
            <path d="M 226 82.5 A 121.5 125.5 0 0 0 104.5 208 L 104.5 352.2" stroke={c9.bevelStroke} strokeOpacity="0.34" strokeWidth="0.85" fill="none" pointerEvents="none" />
            {/* Crown keystone block (warm trim + subtle brass score line) */}
            <path d="M 211 64.5 L 226 64.5 L 226 82.5 L 214 82.5 Z" fill={`url(#${id("c9Keystone")})`} stroke={c9.bevelStroke} strokeOpacity={isLight ? "0.50" : "0.44"} strokeWidth="0.85" pointerEvents="none" />
            <line x1="219.5" y1="68" x2="219.5" y2="79" stroke={HWA.c273} strokeOpacity={isLight ? "0.45" : "0.38"} strokeWidth="0.85" pointerEvents="none" />
          </g>
        ) : (
          <>
            {/* Carved right-flush arch frame (non-ember Room Theme Packs) */}
            <path d="M 94 354 L 94 206 C 94 120 148 68 226 68 L 226 354 Z" fill="var(--ledge-drop)" opacity="0.85" />
            <path
              d="M 96 354 L 96 206 C 96 122 149 70 226 70"
              stroke="var(--ledge-edge)"
              strokeWidth="1.5"
              opacity="0.46"
            />
            <path d="M 102 354 L 102 207 C 102 127 153 78 226 78 L 226 354 Z" fill="var(--ledge-shade)" />
            <path d="M 107 354 L 107 208 C 107 131 156 84 226 84 L 226 354 Z" fill="var(--ledge-drop)" />

            {/* Interactive Sculpted Vector Window Scene */}
            <g clipPath={`url(#${id("arch")})`} className="alcove-win-hit" onClick={triggerWindow}>

          {/* 2. OBSIDIAN — 5-Plane Sculpted Total Eclipse, Citadel Peaks & Leaded Gothic Panes */}
          {windowTheme === "obsidian" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("obSky")})`} />
              {/* Plane 1: Dual-layer crisp starfield + eclipse corona + solar streamers */}
              <g className="alcove-twinkle alcove-twinkle--a" fill={HWA.c138}>
                <circle cx="130" cy="112" r="1.35" />
                <circle cx="154" cy="98" r="1.0" />
                <circle cx="212" cy="108" r="1.4" />
                <circle cx="122" cy="172" r="1.1" />
                <circle cx="216" cy="186" r="1.05" />
              </g>
              <g className="alcove-twinkle alcove-twinkle--b" fill={HWA.c139}>
                <circle cx="144" cy="136" r="1.0" />
                <circle cx="164" cy="196" r="0.9" />
                <circle cx="198" cy="204" r="1.1" />
                <circle cx="128" cy="212" r="0.9" />
              </g>
              {/* Soft eclipse corona halo + delicate solar streamers (unobstructed disc) */}
              <circle className="alcove-eclipse-pulse" cx="182" cy="148" r="60" fill={`url(#${id("obCorona")})`} />
              <g stroke={HWA.c140} strokeOpacity="0.22" strokeWidth="1" strokeLinecap="round">
                <line x1="182" y1="112" x2="182" y2="122" />
                <line x1="182" y1="174" x2="182" y2="184" />
                <line x1="146" y1="148" x2="156" y2="148" />
                <line x1="208" y1="148" x2="218" y2="148" />
                <line x1="158" y1="124" x2="165" y2="131" />
                <line x1="199" y1="165" x2="206" y2="172" />
              </g>
              <circle cx="182" cy="148" r="23.2" stroke={HWA.c141} strokeOpacity="0.42" strokeWidth="3.2" />
              <circle cx="182" cy="148" r="20.2" stroke={HWA.c138} strokeWidth="2.0" opacity="0.96" />
              <circle cx="182" cy="148" r="18.6" fill={HWA.c142} />
              {/* Backlit horizontal cloud wisps with warm copper under-rim */}
              <path
                d="M 108 186 Q 146 174 182 182 T 226 176 L 226 196 L 108 196 Z"
                fill={HWA.c143}
                opacity="0.54"
              />
              <path
                d="M 114 185 Q 148 175 182 182 T 224 177"
                stroke={HWA.c144}
                strokeOpacity="0.28"
                strokeWidth="0.8"
              />
              {/* Plane 2: Distant jagged peaks with eclipse-lit facets + distant citadel spire */}
              <path d="M 108 354 L 108 272 L 134 242 L 156 266 L 186 222 L 212 254 L 226 236 L 226 354 Z" fill={HWA.c145} />
              <path d="M 186 222 L 198 264 L 212 254 Z" fill={HWA.c146} opacity="0.76" />
              <path d="M 134 242 L 146 274 L 156 266 Z" fill={HWA.c147} opacity="0.68" />
              <path d="M 134 242 L 156 266 L 186 222 L 212 254 L 226 236" stroke={HWA.c148} strokeOpacity="0.30" strokeWidth="1" />
              {/* Valley volcanic mist */}
              <rect x="108" y="250" width="120" height="104" fill={`url(#${id("obMist")})`} />
              {/* Plane 3: Mid peaks with gothic watchtower & warm ember windows */}
              <path d="M 108 354 L 108 296 L 142 266 L 170 294 L 188 276 L 192 252 L 196 276 L 204 256 L 226 280 L 226 354 Z" fill={HWA.c149} />
              <path d="M 204 256 L 214 298 L 226 280 Z" fill={HWA.c143} opacity="0.72" />
              <path d="M 142 266 L 154 298 L 170 294 Z" fill={HWA.c150} opacity="0.68" />
              <path d="M 142 266 L 170 294 L 204 256 L 226 280" stroke={HWA.c151} strokeOpacity="0.28" strokeWidth="0.95" />
              <g fill={HWA.c152} opacity="0.86">
                <rect x="190.8" y="266" width="2.4" height="4.4" rx="0.5" />
                <rect x="140" y="284" width="2.2" height="3.6" rx="0.4" opacity="0.72" />
              </g>
              {/* Foreground obsidian crags */}
              <path d="M 108 354 L 108 318 L 136 298 L 164 318 L 196 290 L 226 312 L 226 354 Z" fill={HWA.c142} />
              {/* Plane 4: Frost vignette + subtle condensation catchlights */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              {/* Plane 5: Token-driven gothic leaded mullions (auto-adapt Dark/Light, clear of eclipse disc) */}
              <g pointerEvents="none">
                <path d="M 110 212 H 226" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 110 212 H 226" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 110 210.7 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />
                <path d="M 110 286 H 226" stroke="var(--ledge-drop)" strokeWidth="4.4" />
                <path d="M 110 286 H 226" stroke="var(--ledge-shade)" strokeWidth="2.5" />
                <path d="M 110 284.8 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.85" />
                <path d="M 168 212 V 354" stroke="var(--ledge-drop)" strokeWidth="4.6" />
                <path d="M 168 212 V 354" stroke="var(--ledge-shade)" strokeWidth="2.6" />
                <path d="M 166.7 212 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.85" />
              </g>
              {/* On-click shooting star (high upper-left sky, clear of the eclipse disc) + diamond-ring flare */}
              <line
                className="alcove-shooting-star"
                x1="164"
                y1="92"
                x2="112"
                y2="138"
                stroke={HWA.c153}
                strokeWidth="1.8"
                strokeLinecap="round"
              />
              <circle className="alcove-diamond-ring" cx="198" cy="136" r="20" fill={`url(#${id("obCorona")})`} />
            </>
          )}

          {/* 3. MIDNIGHT SLATE — 5-Plane Storm Harbor, Clock Steeple, Sailboat & Beading Rain */}
          {windowTheme === "midnight" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("msSky")})`} />
              {/* Plane 1: Crisp coastal stars + sculpted crescent moon + silver-rimmed storm clouds */}
              <g className="alcove-twinkle alcove-twinkle--a" fill={HWA.c154}>
                <circle cx="134" cy="108" r="1.05" opacity="0.68" />
                <circle cx="158" cy="96" r="1.2" opacity="0.76" />
                <circle cx="212" cy="106" r="1.0" opacity="0.62" />
                <circle cx="122" cy="144" r="0.9" opacity="0.48" />
              </g>
              <circle className="alcove-moon-halo" cx="186" cy="136" r="48" fill={`url(#${id("msMoonHalo")})`} />
              <path
                d="M 190 120 A 15 15 0 1 0 197 149 A 11.5 11.5 0 1 1 190 120 Z"
                fill={`url(#${id("msMoonDisc")})`}
                opacity="0.96"
              />
              <path d="M 108 164 Q 134 148 164 158 T 226 150 L 226 184 L 108 184 Z" fill={HWA.c155} opacity="0.60" />
              <path d="M 112 162 Q 136 149 164 158 T 224 151" stroke={HWA.c156} strokeOpacity="0.24" strokeWidth="0.85" />
              <path d="M 108 192 Q 142 180 184 190 T 226 184 L 226 208 L 108 208 Z" fill={HWA.c157} opacity="0.48" />
              {/* Plane 2: Distant clock-tower steeple, rooftops & harbor mist */}
              <path
                d="M 108 316 L 108 262 L 126 252 L 144 262 L 144 274 L 164 274 L 174 214 L 184 274 L 204 274 L 214 254 L 226 262 L 226 316 Z"
                fill={HWA.c158}
              />
              <circle cx="174" cy="254" r="3.6" fill={HWA.c159} opacity="0.92" />
              <path d="M 174 254 L 174 251.8 M 174 254 L 175.8 254.6" stroke={HWA.c158} strokeWidth="0.8" strokeLinecap="round" />
              <rect x="108" y="256" width="120" height="64" fill={`url(#${id("msHarborMist")})`} />
              {/* Foreground stepped gables & chimneys */}
              <path
                d="M 108 318 L 108 278 L 114 278 L 114 270 L 118 270 L 118 276 L 126 268 L 138 278 L 138 286 L 154 272 L 170 286 L 170 262 L 194 250 L 212 262 L 212 282 L 226 274 L 226 318 Z"
                fill={HWA.c160}
              />
              {/* Wet roof specular highlights (brighten during lightning click!) */}
              <path
                className="alcove-roof-glint"
                d="M 126 268 L 138 278 M 154 272 L 170 286 M 194 250 L 212 262"
                stroke={HWA.c161}
                strokeOpacity="0.38"
                strokeWidth="1.2"
              />
              {/* Warm amber & cool slate lit windows + harbor quay streetlamps */}
              <g fill={HWA.c162} opacity="0.92">
                <rect x="116" y="284" width="3.5" height="5" rx="0.5" />
                <rect x="124" y="284" width="3.5" height="5" rx="0.5" />
                <rect x="150" y="290" width="3.5" height="5" rx="0.5" />
                <rect x="158" y="290" width="3.5" height="5" rx="0.5" />
                <rect x="180" y="268" width="4" height="5.5" rx="0.5" />
                <rect x="190" y="268" width="4" height="5.5" rx="0.5" />
                <rect x="180" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="190" y="294" width="4" height="5.5" rx="0.5" />
                <rect x="216" y="288" width="3.5" height="5" rx="0.5" />
                <circle cx="142" cy="312" r="2.1" />
                <circle cx="204" cy="312" r="2.1" />
              </g>
              <g fill={HWA.c163} opacity="0.50">
                <rect x="124" y="296" width="3.5" height="5" rx="0.5" />
                <rect x="190" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="158" y="302" width="3.5" height="5" rx="0.5" />
              </g>
              {/* Plane 3: Harbor water, moored sailboat with rigging & animated reflections */}
              <rect x="108" y="316" width="120" height="38" fill={`url(#${id("msWater")})`} />
              <line x1="108" y1="316" x2="226" y2="316" stroke={HWA.c164} strokeOpacity="0.34" strokeWidth="1" />
              <path d="M 122 332 L 148 332 L 144 338 L 126 338 Z M 135 332 L 135 304" fill={HWA.c165} stroke={HWA.c166} strokeWidth="1.1" />
              <path d="M 135 306 L 125 332 M 135 308 L 145 332" stroke={HWA.c167} strokeOpacity="0.42" strokeWidth="0.65" />
              <circle cx="138" cy="334.2" r="1" fill={HWA.c162} opacity="0.88" />
              <g className="alcove-harbor-glint" stroke={HWA.c162} strokeLinecap="round" strokeWidth="1.4">
                <line x1="118" y1="324" x2="130" y2="324" />
                <line x1="178" y1="326" x2="196" y2="326" />
                <line x1="150" y1="334" x2="164" y2="334" />
                <line x1="182" y1="340" x2="194" y2="340" />
                <line x1="202" y1="324" x2="214" y2="324" />
              </g>
              {/* Two-layer diagonal rain streaks */}
              <g className="alcove-rain alcove-rain--a" stroke={HWA.c168} strokeLinecap="round" strokeWidth="1.2">
                <line x1="138" y1="88" x2="124" y2="134" />
                <line x1="172" y1="106" x2="158" y2="152" />
                <line x1="208" y1="92" x2="194" y2="138" />
                <line x1="130" y1="184" x2="116" y2="230" />
                <line x1="182" y1="190" x2="168" y2="236" />
                <line x1="216" y1="170" x2="202" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke={HWA.c169} strokeLinecap="round" strokeWidth="1.0">
                <line x1="154" y1="98" x2="142" y2="140" />
                <line x1="194" y1="126" x2="182" y2="168" />
                <line x1="146" y1="212" x2="134" y2="254" />
                <line x1="198" y1="218" x2="186" y2="260" />
              </g>
              {/* Plane 4: Frost vignette + beading glass rain droplets */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="142" cy="182" rx="2.1" ry="3.1" fill={HWA.c170} opacity="0.46" />
                <ellipse cx="141.6" cy="181.3" rx="1.7" ry="2.5" fill={HWA.c171} fillOpacity="0.24" stroke={HWA.c172} strokeOpacity="0.48" strokeWidth="0.55" />
                <circle cx="141.1" cy="180.3" r="0.65" fill={HWA.c45} opacity="0.86" />
                <ellipse cx="206" cy="218" rx="1.9" ry="2.8" fill={HWA.c170} opacity="0.42" />
                <ellipse cx="205.6" cy="217.4" rx="1.5" ry="2.2" fill={HWA.c171} fillOpacity="0.22" stroke={HWA.c172} strokeOpacity="0.44" strokeWidth="0.5" />
                <circle cx="205.2" cy="216.5" r="0.6" fill={HWA.c45} opacity="0.82" />
              </g>
              {/* Plane 5: Token-driven harbor casement mullions (auto-adapt Dark/Light) */}
              <g pointerEvents="none">
                <path d="M 164 92 V 354" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 164 92 V 354" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 162.7 204 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.85" />
                <path d="M 110 206 H 226" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 110 206 H 226" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 110 204.7 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.44" strokeWidth="0.85" />
                <path d="M 110 282 H 226" stroke="var(--ledge-drop)" strokeWidth="4.2" />
                <path d="M 110 282 H 226" stroke="var(--ledge-shade)" strokeWidth="2.4" />
                <path d="M 110 280.9 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.8" />
              </g>
              {/* On-click forked lightning bolt + sheet flash */}
              <path
                className="alcove-lightning-bolt"
                d="M 164 88 L 154 134 L 166 142 L 150 198 L 158 202 L 146 244"
                stroke={HWA.c173}
                strokeWidth="2.1"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <rect className="alcove-lightning-flash" x="108" y="84" width="120" height="272" fill={HWA.c174} />
            </>
          )}

          {/* 4. BOTANICAL STUDY — 5-Plane Victorian Conservatory, Moonbeams, Layered Vines & Dew */}
          {windowTheme === "botanical" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("bsSky")})`} />
              {/* Plane 1: Starry night sky + volumetric moonlight shafts */}
              <g className="alcove-twinkle alcove-twinkle--a" fill={HWA.c175}>
                <circle cx="136" cy="110" r="1.0" opacity="0.62" />
                <circle cx="162" cy="98" r="1.15" opacity="0.72" />
                <circle cx="208" cy="116" r="1.0" opacity="0.58" />
              </g>
              <polygon className="alcove-moonbeam" points="196,84 226,84 156,354 108,354" fill={`url(#${id("bsBeam")})`} />
              <polygon className="alcove-moonbeam" points="148,84 174,84 118,286 108,244" fill={`url(#${id("bsBeam")})`} opacity="0.65" />
              {/* Plane 2: Distant forest ridge + conservatory canopy + emerald valley mist */}
              <path
                d="M 108 354 L 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250 L 226 354 Z"
                fill={HWA.c176}
              />
              <path
                d="M 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250"
                stroke={HWA.c177}
                strokeOpacity="0.22"
                strokeWidth="0.9"
              />
              <rect x="108" y="250" width="120" height="104" fill={`url(#${id("bsMist")})`} />
              {/* Plane 3: Hanging ivy vines with split-toned veined leaves */}
              <g className="alcove-vine-sway">
                <path
                  d="M 146 88 C 138 122 154 156 144 198 M 196 88 C 204 124 188 160 198 210 M 124 148 C 120 178 130 202 122 228"
                  stroke={HWA.c178}
                  strokeWidth="2.1"
                  strokeLinecap="round"
                />
                <g fill={HWA.c179} stroke={HWA.c180} strokeOpacity="0.46" strokeWidth="0.65">
                  <ellipse cx="139" cy="116" rx="8.5" ry="4" transform="rotate(-28 139 116)" />
                  <ellipse cx="154" cy="134" rx="8.5" ry="4" transform="rotate(24 154 134)" />
                  <ellipse cx="141" cy="158" rx="7.5" ry="3.8" transform="rotate(-22 141 158)" />
                  <ellipse cx="152" cy="182" rx="7" ry="3.5" transform="rotate(26 152 182)" />
                  <ellipse cx="190" cy="122" rx="8.5" ry="4" transform="rotate(28 190 122)" />
                  <ellipse cx="206" cy="146" rx="8.5" ry="4" transform="rotate(-20 206 146)" />
                  <ellipse cx="192" cy="174" rx="7.5" ry="3.8" transform="rotate(24 192 174)" />
                  <ellipse cx="204" cy="198" rx="6.8" ry="3.4" transform="rotate(-24 204 198)" />
                </g>
              </g>
              {/* Foreground conservatory foliage */}
              <path
                d="M 108 354 C 124 316 144 304 162 324 C 180 296 204 294 226 318 L 226 354 Z"
                fill={HWA.c181}
              />
              {/* Drifting golden fireflies */}
              <g className="alcove-firefly alcove-firefly--a">
                <circle cx="142" cy="242" r="10" fill={`url(#${id("bsFly")})`} />
                <circle cx="142" cy="242" r="2.1" fill={HWA.c182} />
              </g>
              <g className="alcove-firefly alcove-firefly--b">
                <circle cx="192" cy="186" r="11" fill={`url(#${id("bsFly")})`} />
                <circle cx="192" cy="186" r="2.2" fill={HWA.c182} />
              </g>
              <g className="alcove-firefly alcove-firefly--c">
                <circle cx="176" cy="286" r="9" fill={`url(#${id("bsFly")})`} />
                <circle cx="176" cy="286" r="1.9" fill={HWA.c182} />
              </g>
              {/* Plane 4: Frost vignette + greenhouse glass dew beads */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="136" cy="224" rx="1.9" ry="2.7" fill={HWA.c183} opacity="0.40" />
                <ellipse cx="135.6" cy="223.4" rx="1.5" ry="2.2" fill={HWA.c184} fillOpacity="0.24" stroke={HWA.c185} strokeOpacity="0.46" strokeWidth="0.5" />
                <circle cx="135.2" cy="222.5" r="0.6" fill={HWA.c45} opacity="0.82" />
                <ellipse cx="204" cy="252" rx="1.8" ry="2.5" fill={HWA.c183} opacity="0.38" />
                <ellipse cx="203.6" cy="251.4" rx="1.4" ry="2.0" fill={HWA.c184} fillOpacity="0.22" stroke={HWA.c185} strokeOpacity="0.42" strokeWidth="0.45" />
                <circle cx="203.2" cy="250.6" r="0.55" fill={HWA.c45} opacity="0.80" />
              </g>
              {/* Plane 5: Token-driven Victorian conservatory mullions + gilded boss medallions */}
              <g pointerEvents="none">
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-drop)" strokeWidth="4.4" />
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-shade)" strokeWidth="2.4" />
                <line x1="166.9" y1="88" x2="166.9" y2="354" stroke="var(--ledge-edge)" strokeOpacity="0.55" strokeWidth="0.85" />
                <line x1="110" y1="204" x2="226" y2="204" stroke="var(--ledge-drop)" strokeWidth="4.4" />
                <line x1="110" y1="204" x2="226" y2="204" stroke="var(--ledge-shade)" strokeWidth="2.4" />
                <line x1="110" y1="202.9" x2="226" y2="202.9" stroke="var(--ledge-edge)" strokeOpacity="0.52" strokeWidth="0.85" />
                <line x1="110" y1="280" x2="226" y2="280" stroke="var(--ledge-drop)" strokeWidth="4.0" />
                <line x1="110" y1="280" x2="226" y2="280" stroke="var(--ledge-shade)" strokeWidth="2.2" />
                <line x1="110" y1="278.9" x2="226" y2="278.9" stroke="var(--ledge-edge)" strokeOpacity="0.50" strokeWidth="0.8" />
                <path d="M 110 176 C 138 144 190 144 226 176" stroke="var(--ledge-edge)" strokeOpacity="0.46" strokeWidth="1.35" />
                <path d="M 134 132 C 154 124 184 124 204 134" stroke="var(--ledge-edge)" strokeOpacity="0.30" strokeWidth="1.1" />
                <circle cx="168" cy="204" r="3.2" fill="var(--ledge-drop)" stroke={`url(#${id("bsBrass")})`} strokeWidth="1.1" />
                <circle cx="168" cy="204" r="1.2" fill={HWA.c186} opacity="0.85" />
                <circle cx="168" cy="280" r="3.2" fill="var(--ledge-drop)" stroke={`url(#${id("bsBrass")})`} strokeWidth="1.1" />
                <circle cx="168" cy="280" r="1.2" fill={HWA.c186} opacity="0.85" />
              </g>
              {/* On-click rising firefly scatter */}
              <g className="alcove-firefly-burst">
                <circle cx="132" cy="272" r="2.2" fill={HWA.c187} />
                <circle cx="154" cy="252" r="2.6" fill={HWA.c188} />
                <circle cx="174" cy="268" r="2.0" fill={HWA.c187} />
                <circle cx="196" cy="246" r="2.5" fill={HWA.c188} />
                <circle cx="212" cy="278" r="2.1" fill={HWA.c187} />
                <circle cx="164" cy="232" r="2.3" fill={HWA.c187} />
              </g>
            </>
          )}

          {/* 5. ALABASTER (TRUE WHITE) — Sunlit Alpine Gallery Window with Cirrus Clouds & Limestone Peaks */}
          {windowTheme === "alabaster" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("alSky")})`} />
              {/* Plane 1: Morning sun halo + warm sunbeams */}
              <circle cx="186" cy="144" r="46" fill={`url(#${id("alSun")})`} />
              <circle cx="186" cy="144" r="13" fill={HWA.c47} stroke={HWA.c189} strokeWidth="1" opacity="0.94" />
              <polygon className="alcove-moonbeam" points="194,84 226,84 150,354 108,354" fill={`url(#${id("alBeam")})`} />
              <polygon className="alcove-moonbeam" points="146,84 172,84 116,278 108,238" fill={`url(#${id("alBeam")})`} opacity="0.6" />
              {/* Soft drifting daylight clouds */}
              <g fill={HWA.c45} opacity="0.88">
                <path d="M 114 176 C 122 167 136 167 144 174 C 152 170 164 172 168 179 C 156 181 124 181 114 176 Z" />
                <path d="M 164 206 C 174 198 190 198 198 204 C 208 201 218 203 224 209 C 210 211 176 211 164 206 Z" opacity="0.78" />
              </g>
              {/* Plane 2: Layered Carrara-limestone alpine peaks + valley mist */}
              <path
                d="M 108 354 L 108 266 L 136 236 L 164 260 L 194 222 L 226 248 L 226 354 Z"
                fill={HWA.c190}
              />
              <path
                d="M 136 236 L 164 260 L 194 222 L 226 248"
                stroke={HWA.c45}
                strokeOpacity="0.82"
                strokeWidth="1.2"
                fill="none"
              />
              <path
                d="M 108 354 L 108 286 L 146 258 L 180 282 L 214 252 L 226 262 L 226 354 Z"
                fill={HWA.c191}
              />
              <rect x="108" y="256" width="120" height="98" fill={`url(#${id("alMist")})`} />
              <path
                d="M 108 354 L 108 312 L 142 296 L 176 314 L 212 292 L 226 302 L 226 354 Z"
                fill={HWA.c192}
              />
              {/* Plane 3: Clean gallery mullions with brushed-brass center boss */}
              <g pointerEvents="none">
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-drop)" strokeWidth="4.0" />
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-edge)" strokeWidth="2.2" />
                <line x1="110" y1="208" x2="226" y2="208" stroke="var(--ledge-drop)" strokeWidth="4.0" />
                <line x1="110" y1="208" x2="226" y2="208" stroke="var(--ledge-edge)" strokeWidth="2.2" />
                <line x1="110" y1="286" x2="226" y2="286" stroke="var(--ledge-drop)" strokeWidth="3.6" />
                <line x1="110" y1="286" x2="226" y2="286" stroke="var(--ledge-edge)" strokeWidth="2.0" />
                <circle cx="168" cy="208" r="2.8" fill={`url(#${id("alBrass")})`} />
                <circle cx="168" cy="286" r="2.6" fill={`url(#${id("alBrass")})`} />
              </g>
            </>
          )}

          {/* 6. CRIMSON ARCHIVE — 5-Plane Pure CSS/SVG Crimson Nocturne Study Window */}
          {windowTheme === "crimson" && (
            <>
              {/* Plane 1: Deep velvet-crimson twilight sky, crisp stars, backlit cloud wisps & crescent moon */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("crSky")})`} />
              <g className="alcove-twinkle alcove-twinkle--a" fill={HWA.crRoseCore} opacity="0.72">
                <circle cx="134" cy="116" r="1.05" />
                <circle cx="156" cy="100" r="1.2" />
                <circle cx="208" cy="112" r="0.95" />
                <circle cx="126" cy="166" r="0.9" opacity="0.54" />
                <circle cx="214" cy="176" r="1.0" opacity="0.6" />
              </g>
              <circle className="alcove-moon-halo" cx="182" cy="146" r="52" fill={`url(#${id("crRoseGlow")})`} />
              <path
                d="M 186 130 A 15.5 15.5 0 1 0 196 157 A 12 12 0 1 1 186 130 Z"
                fill={HWA.crRoseCore}
                opacity="0.95"
              />
              {/* Layered twilight cloud banks */}
              <path
                d="M 106 184 Q 140 170 176 180 Q 204 168 228 178 V 202 H 106 Z"
                fill={HWA.crRoseDeep}
                opacity="0.55"
              />
              <path
                d="M 110 202 Q 152 190 192 200 Q 214 194 228 202 V 220 H 110 Z"
                fill={HWA.crMist1}
                opacity="0.38"
              />

              {/* Plane 2: Distant ridge, gothic library gables & warm candlelit windows */}
              <path
                d="M 108 286 L 134 258 L 158 272 L 188 244 L 214 264 L 228 252 V 354 H 108 Z"
                fill={HWA.crCourtyardFar}
                opacity="0.86"
              />
              <path
                d="M 108 354 L 108 310 L 124 310 L 124 294 L 134 282 L 144 294 L 144 312 L 158 312 L 158 286 L 172 286 L 172 310 L 186 310 L 196 248 L 206 310 L 226 306 L 226 354 Z"
                fill={HWA.crCourtyardNear}
                opacity="0.94"
              />
              <g fill={HWA.crWindowGlow} opacity="0.86">
                <rect x="129" y="299" width="3.2" height="4.8" rx="0.5" />
                <rect x="135" y="299" width="3.2" height="4.8" rx="0.5" opacity="0.55" />
                <rect x="162" y="296" width="3.4" height="5" rx="0.5" />
                <rect x="194.2" y="274" width="3.6" height="6" rx="1" />
                <rect x="212" y="316" width="3.2" height="4.8" rx="0.5" />
              </g>

              {/* Plane 3: Atmospheric crimson mist + fine two-speed rain streaks */}
              <rect x="108" y="248" width="120" height="106" fill={`url(#${id("crMist")})`} />
              <g className="alcove-rain alcove-rain--a" stroke={HWA.crRoseCore} strokeOpacity="0.46" strokeLinecap="round" strokeWidth="1.05">
                <line x1="138" y1="88" x2="126" y2="128" />
                <line x1="168" y1="112" x2="156" y2="154" />
                <line x1="204" y1="94" x2="192" y2="134" />
                <line x1="130" y1="178" x2="116" y2="222" />
                <line x1="176" y1="186" x2="163" y2="230" />
                <line x1="214" y1="172" x2="201" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke={HWA.crRoseGold} strokeOpacity="0.34" strokeLinecap="round" strokeWidth="0.9">
                <line x1="150" y1="96" x2="139" y2="134" />
                <line x1="190" y1="124" x2="179" y2="164" />
                <line x1="146" y1="202" x2="134" y2="242" />
                <line x1="198" y1="204" x2="186" y2="244" />
              </g>

              {/* Plane 4: Soft frost vignette + subtle glass rain droplets */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="144" cy="186" rx="2.1" ry="3.1" fill={HWA.crCourtyardNear} opacity="0.42" />
                <ellipse cx="143.6" cy="185.4" rx="1.7" ry="2.5" fill={HWA.crRoseCore} fillOpacity="0.22" stroke={HWA.crRoseCore} strokeOpacity="0.42" strokeWidth="0.5" />
                <circle cx="143.1" cy="184.4" r="0.65" fill={HWA.c45} opacity="0.82" />
                <ellipse cx="204" cy="212" rx="1.9" ry="2.8" fill={HWA.crCourtyardNear} opacity="0.38" />
                <ellipse cx="203.6" cy="211.4" rx="1.5" ry="2.2" fill={HWA.crRoseCore} fillOpacity="0.20" stroke={HWA.crRoseCore} strokeOpacity="0.38" strokeWidth="0.45" />
                <circle cx="203.2" cy="210.5" r="0.6" fill={HWA.c45} opacity="0.78" />
              </g>

              {/* Plane 5: Token-driven 3-layer carved mullions */}
              <g pointerEvents="none">
                <path d="M 168 92 V 354" stroke="var(--ledge-drop)" strokeWidth="5.2" />
                <path d="M 168 92 V 354" stroke="var(--ledge-shade)" strokeWidth="3.0" />
                <path d="M 166.6 92 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />
                <path d="M 110 206 H 226" stroke="var(--ledge-drop)" strokeWidth="5.2" />
                <path d="M 110 206 H 226" stroke="var(--ledge-shade)" strokeWidth="3.0" />
                <path d="M 110 204.6 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />
                <path d="M 110 282 H 226" stroke="var(--ledge-drop)" strokeWidth="4.6" />
                <path d="M 110 282 H 226" stroke="var(--ledge-shade)" strokeWidth="2.6" />
                <path d="M 110 280.8 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.85" />
              </g>
            </>
          )}

          {/* Subtle diagonal glass reflection + recessed arch vignette */}
          <polygon points="108,84 186,84 108,236" fill={`url(#${id("glassGlint")})`} pointerEvents="none" />
          <path
            d="M 110 354 L 110 208 C 110 134 158 88 226 88"
            stroke={HWA.c193}
            strokeWidth="10"
            opacity="0.36"
          />
        </g>
          </>
        )}

        {/* ========== SCULPTED LEDGE PROPS (built to react physically with their animations) ========== */}

        {/* 1. OBSIDIAN — Sculpted Fluted Basalt Pillar Candle (click → physical molten wax drip down side + pooling) */}
    </>
  );
}
