import { HERO_ALCOVE_SVG_COLORS as HWA } from "../../../tokens/palettes/heroWindowAlcove";
import type { AlcoveC9Palette, AlcoveThemeKey } from "./HeroWindowAlcoveDefs";

export function HeroWindowAlcoveLedgeProps({
  id,
  propTheme,
  isLight,
  c9,
  triggerProp,
  triggerJar,
}: {
  id: (name: string) => string;
  propTheme: AlcoveThemeKey;
  isLight: boolean;
  c9: AlcoveC9Palette;
  triggerProp: () => void;
  triggerJar: () => void;
}) {
  return (
    <>
        {propTheme === "obsidian" && (
          <g className="alcove-incense-hit alcove-prop--candle" onClick={triggerProp}>
            <rect x="14" y="196" width="68" height="158" fill="transparent" />
            <ellipse cx="46" cy="353" rx="35" ry="6" fill={`url(#${id("softShadow")})`} opacity="0.72" />
            <ellipse cx="48" cy="352.5" rx="23" ry="3.2" fill={HWA.c24} opacity="0.92" />
            {/* Stepped hammered-iron & copper dish */}
            <path d="M 18 338 L 78 338 L 71 350 C 60 353 36 353 25 350 Z" fill={`url(#${id("obDish")})`} />
            <path d="M 21 343.5 Q 48 347.5 75 343.5" stroke={`url(#${id("obCopper")})`} strokeWidth="1.4" fill="none" />
            <circle cx="34" cy="345.4" r="1.0" fill={HWA.c194} opacity="0.82" />
            <circle cx="48" cy="346.2" r="1.15" fill={HWA.c195} opacity="0.92" />
            <circle cx="62" cy="345.4" r="1.0" fill={HWA.c194} opacity="0.82" />
            <ellipse cx="48" cy="338" rx="30" ry="4.5" fill={HWA.c196} stroke={`url(#${id("obCopper")})`} strokeOpacity="0.68" strokeWidth="1.25" />
            <ellipse cx="48" cy="338" rx="22" ry="3" fill={HWA.c197} />
            {/* Expanding melted wax pool at base on click */}
            <ellipse className="alcove-wax-puddle" cx="38" cy="338" rx="8" ry="2.2" fill={HWA.c198} />
            {/* Fluted basalt wax body */}
            <path
              d="M 31 256 C 31 253 65 253 65 256 L 65 337 C 56 340 40 340 31 337 Z"
              fill={`url(#${id("obWax")})`}
              stroke={HWA.c199}
              strokeWidth="0.9"
            />
            <path
              d="M 31 256 C 31 253 65 253 65 256 L 65 288 L 31 288 Z"
              fill={`url(#${id("obWaxGlow")})`}
              opacity="0.55"
            />
            {/* Carved vertical flutes */}
            <line x1="38" y1="262" x2="38" y2="335" stroke={HWA.c45} strokeOpacity="0.10" strokeWidth="1.1" />
            <line x1="48" y1="264" x2="48" y2="336" stroke={HWA.c45} strokeOpacity="0.07" strokeWidth="1.1" />
            <line x1="58" y1="262" x2="58" y2="335" stroke={HWA.c24} strokeOpacity="0.5" strokeWidth="1.2" />
            {/* Melted wax crater rim & existing static drips */}
            <ellipse cx="48" cy="256" rx="17" ry="4.2" fill={HWA.c200} stroke={HWA.c201} strokeOpacity="0.48" strokeWidth="0.9" />
            <ellipse cx="48" cy="256.5" rx="11" ry="2.4" fill={HWA.c202} opacity="0.85" />
            <path
              d="M 34 258 C 34 270 36 278 35 286 C 34 289 37 289 37 285 C 37 276 39 268 39 259 Z"
              fill={HWA.c203}
              opacity="0.92"
            />
            <path
              d="M 55 259 C 55 267 57 273 56 277 C 56 279 59 279 59 275 C 59 268 60 264 60 258 Z"
              fill={HWA.c204}
              opacity="0.9"
            />
            {/* Animated melting wax trail + rolling droplet on click */}
            <rect className="alcove-wax-trail" x="38.5" y="258" width="3.2" height="78" rx="1.6" fill={HWA.c205} />
            <path
              className="alcove-wax-drop"
              d="M 40.1 255 C 42.4 258.5 42.6 262 40.1 263.5 C 37.6 262 37.8 258.5 40.1 255 Z"
              fill={HWA.c206}
              stroke={HWA.c207}
              strokeOpacity="0.5"
              strokeWidth="0.6"
            />
            {/* Curled charred wick */}
            <path d="M 48 256 Q 47 250 49 245" stroke={HWA.c208} strokeWidth="1.7" strokeLinecap="round" />
            {/* Quiet flame (dips & recovers on click instead of generic glow blast) */}
            <g className="alcove-candle-flame">
              <path d="M 48 216 C 55 228 56 239 48 248 C 40 239 41 228 48 216 Z" fill={HWA.c122} />
              <path d="M 48 224 C 52.5 231 52.5 239 48 245 C 43.5 239 43.5 231 48 224 Z" fill={HWA.c209} />
              <ellipse cx="48" cy="242" rx="2.4" ry="3" fill={HWA.c210} opacity="0.62" />
              <ellipse cx="48" cy="237" rx="2.0" ry="4.2" fill={HWA.c09} />
            </g>
            {/* Subtle rising warm ember sparks */}
            <circle className="alcove-ember-spark alcove-ember-spark--a" cx="44" cy="212" r="1.5" fill={HWA.c211} />
            <circle className="alcove-ember-spark alcove-ember-spark--b" cx="52" cy="216" r="1.2" fill={HWA.c212} />
            <circle className="alcove-ember-spark alcove-ember-spark--c" cx="48" cy="208" r="1.1" fill={HWA.c213} />
          </g>
        )}

        {/* 2. MIDNIGHT SLATE — Turned-Steel & Blown-Glass Hourglass (click → 180° physical flip + sand reset, zero glow) */}
        {propTheme === "midnight" && (
          <g className="alcove-incense-hit alcove-prop--hourglass" onClick={triggerProp}>
            <rect x="14" y="230" width="70" height="124" fill="transparent" />
            <ellipse className="alcove-hg-shadow" cx="47" cy="353" rx="34" ry="5.8" fill={`url(#${id("softShadow")})`} opacity="0.72" />
            <ellipse className="alcove-hg-shadow" cx="49" cy="352.5" rx="23" ry="3" fill={HWA.c215} opacity="0.92" />
            <g className="alcove-hg-body">
              <path d="M 20 344 L 78 344 L 75 351 L 23 351 Z" fill={`url(#${id("msMetal")})`} />
              <rect x="23" y="339" width="52" height="5.5" rx="2" fill={`url(#${id("msMetal")})`} stroke={HWA.c216} strokeOpacity="0.34" strokeWidth="0.8" />
              <rect x="23" y="247" width="52" height="5.5" rx="2" fill={`url(#${id("msMetal")})`} stroke={HWA.c216} strokeOpacity="0.34" strokeWidth="0.8" />
              <path d="M 20 242 L 78 242 L 75 247 L 23 247 Z" fill={`url(#${id("msMetal")})`} />
              {/* Turned finial knobs on top plate */}
              <circle cx="27" cy="240.5" r="2.2" fill={`url(#${id("msMetal")})`} />
              <circle cx="71" cy="240.5" r="2.2" fill={`url(#${id("msMetal")})`} />
              <rect x="25.6" y="252" width="2.8" height="87" fill={`url(#${id("msMetal")})`} />
              <rect x="69.6" y="252" width="2.8" height="87" fill={`url(#${id("msMetal")})`} />
              <circle cx="27" cy="295" r="2.4" fill={`url(#${id("msMetal")})`} />
              <circle cx="71" cy="295" r="2.4" fill={`url(#${id("msMetal")})`} />
              <path
                d="M 32 252 C 32 276 45.5 287 46 295 C 45.5 303 32 314 32 339 L 66 339 C 66 314 52.5 303 52 295 C 52.5 287 66 276 66 252 Z"
                fill={`url(#${id("msGlass")})`}
                stroke={HWA.c217}
                strokeOpacity="0.52"
                strokeWidth="1.2"
              />
              <path d="M 36.5 272 Q 49 276 61.5 272 C 58 282 52 288 49 294 C 46 288 40 282 36.5 272 Z" fill={`url(#${id("msSand")})`} />
              <ellipse cx="49" cy="272" rx="12.5" ry="2.2" fill={HWA.c218} opacity="0.82" />
              <line className="alcove-sand-stream" x1="49" y1="295" x2="49" y2="332" stroke={HWA.c219} strokeWidth="1.6" strokeDasharray="2 3" />
              <path d="M 34 338 C 39 322 45 316 49 316 C 53 316 59 322 64 338 Z" fill={`url(#${id("msSand")})`} />
              <path d="M 36 258 C 36 270 40 278 43 283" stroke={HWA.c45} strokeOpacity="0.38" strokeWidth="1.5" strokeLinecap="round" />
              <path d="M 36 332 C 36 320 40 312 43 307" stroke={HWA.c45} strokeOpacity="0.28" strokeWidth="1.3" strokeLinecap="round" />
            </g>
          </g>
        )}

        {/* 3. BOTANICAL STUDY — Chained Hanging Fern Planter (dense 4-layer foliage) + Blown-Glass Bell-Jar Terrarium */}
        {propTheme === "botanical" && (
          <g className="alcove-prop--fern">
            {/* Ceiling-hung terracotta & brass fern planter (tight hitbox around foliage + bowl only) */}
            <g className="alcove-hanging-planter alcove-incense-hit" onClick={triggerProp}>
              <rect x="8" y="40" width="90" height="76" fill="transparent" />
              <g transform="translate(52, 0)">
                {/* Continuous linked brass chain up to y=-140 so it always anchors cleanly to the top edge of the Hero Alcove container */}
                <g stroke={`url(#${id("bsBrass")})`} strokeWidth="1.9" fill="none">
                  {Array.from({ length: 24 }, (_, idx) => -134 + idx * 7).map((cy) => (
                    <rect key={cy} x="-2.1" y={cy} width="4.2" height="8" rx="2.1" />
                  ))}
                  <circle cx="0" cy="34" r="3.6" />
                </g>
                <path d="M 0 37.5 L -23 72 M 0 37.5 L 0 72 M 0 37.5 L 23 72" stroke={`url(#${id("bsBrass")})`} strokeOpacity="0.82" strokeWidth="1.25" />

                {/* Dense 4-layer hanging fern foliage (zero floating orbs) */}
                <g className="alcove-fern-fronds">
                  <g fill={HWA.c220}>
                    <ellipse cx="0" cy="65" rx="23" ry="11" />
                    <ellipse cx="-18" cy="64" rx="13" ry="7.5" transform="rotate(-18 -18 64)" />
                    <ellipse cx="18" cy="64" rx="13" ry="7.5" transform="rotate(18 18 64)" />
                    <ellipse cx="-8" cy="56" rx="11" ry="6.5" transform="rotate(-12 -8 56)" />
                    <ellipse cx="9" cy="56" rx="11" ry="6.5" transform="rotate(14 9 56)" />
                  </g>
                  <g stroke={HWA.c221} strokeWidth="1.6" strokeLinecap="round" fill="none">
                    <path d="M -12 70 C -31 54 -48 61 -58 82" />
                    <path d="M -15 72 C -34 73 -46 90 -43 114" />
                    <path d="M -8 67 C -22 42 -38 39 -50 52" />
                    <path d="M -2 65 C -6 38 5 32 13 45" />
                    <path d="M 8 67 C 24 42 42 44 53 62" />
                    <path d="M 13 70 C 33 64 49 76 54 98" />
                    <path d="M 15 73 C 28 81 34 98 28 118" />
                    <path d="M -5 72 C -16 83 -20 99 -14 116" />
                  </g>
                  <g fill={HWA.c222}>
                    <ellipse cx="-26" cy="62" rx="6.5" ry="2.8" transform="rotate(-24 -26 62)" />
                    <ellipse cx="-36" cy="61" rx="6" ry="2.6" transform="rotate(-12 -36 61)" />
                    <ellipse cx="-46" cy="66" rx="5.5" ry="2.4" transform="rotate(-38 -46 66)" />
                    <ellipse cx="-52" cy="74" rx="4.8" ry="2.2" transform="rotate(-52 -52 74)" />
                    <ellipse cx="-28" cy="76" rx="6" ry="2.6" transform="rotate(-56 -28 76)" />
                    <ellipse cx="-37" cy="86" rx="5.8" ry="2.4" transform="rotate(-70 -37 86)" />
                    <ellipse cx="-41" cy="100" rx="5.2" ry="2.2" transform="rotate(-82 -41 100)" />
                    <ellipse cx="-20" cy="50" rx="6" ry="2.6" transform="rotate(14 -20 50)" />
                    <ellipse cx="-31" cy="45" rx="5.5" ry="2.4" transform="rotate(6 -31 45)" />
                    <ellipse cx="-41" cy="47" rx="4.8" ry="2.2" transform="rotate(-16 -41 47)" />
                    <ellipse cx="-3" cy="48" rx="5.6" ry="2.6" transform="rotate(-68 -3 48)" />
                    <ellipse cx="5" cy="42" rx="5.2" ry="2.4" transform="rotate(-40 5 42)" />
                    <ellipse cx="21" cy="54" rx="6.5" ry="2.8" transform="rotate(24 21 54)" />
                    <ellipse cx="32" cy="50" rx="6" ry="2.6" transform="rotate(16 32 50)" />
                    <ellipse cx="43" cy="55" rx="5.2" ry="2.3" transform="rotate(34 43 55)" />
                    <ellipse cx="29" cy="69" rx="6.5" ry="2.8" transform="rotate(18 29 69)" />
                    <ellipse cx="40" cy="74" rx="5.8" ry="2.4" transform="rotate(38 40 74)" />
                    <ellipse cx="48" cy="86" rx="5.2" ry="2.3" transform="rotate(56 48 86)" />
                    <ellipse cx="26" cy="88" rx="5.6" ry="2.4" transform="rotate(74 26 88)" />
                    <ellipse cx="29" cy="101" rx="5.2" ry="2.2" transform="rotate(86 29 101)" />
                    <ellipse cx="-14" cy="90" rx="5.2" ry="2.3" transform="rotate(-74 -14 90)" />
                    <ellipse cx="-17" cy="103" rx="4.8" ry="2.1" transform="rotate(-84 -17 103)" />
                  </g>
                  <g fill={HWA.c223}>
                    <ellipse cx="-13" cy="65" rx="7.5" ry="3.3" transform="rotate(-22 -13 65)" />
                    <ellipse cx="0" cy="62" rx="8.2" ry="3.5" />
                    <ellipse cx="13" cy="65" rx="7.5" ry="3.3" transform="rotate(22 13 65)" />
                    <ellipse cx="-7" cy="57" rx="6.2" ry="2.8" transform="rotate(-35 -7 57)" />
                    <ellipse cx="7" cy="57" rx="6.2" ry="2.8" transform="rotate(35 7 57)" />
                    <ellipse cx="-31" cy="66" rx="5.2" ry="2.3" transform="rotate(-28 -31 66)" />
                    <ellipse cx="-34" cy="93" rx="4.8" ry="2.1" transform="rotate(-76 -34 93)" />
                    <ellipse cx="28" cy="60" rx="5.2" ry="2.3" transform="rotate(24 28 60)" />
                    <ellipse cx="38" cy="65" rx="4.8" ry="2.1" transform="rotate(36 38 65)" />
                    <ellipse cx="23" cy="94" rx="4.6" ry="2" transform="rotate(78 23 94)" />
                  </g>
                </g>

                {/* Ribbed terracotta planter bowl with brass rim */}
                <path d="M -25 72 H 25 C 23 91 13 101 0 101 C -13 101 -23 91 -25 72 Z" fill={`url(#${id("bsPot")})`} stroke={HWA.c224} strokeOpacity="0.48" strokeWidth="0.9" />
                <path d="M -15 74 C -14 87 -9 96 -5 99 M 0 74 V 100 M 15 74 C 14 87 9 96 5 99" stroke={HWA.c225} strokeOpacity="0.42" strokeWidth="1.1" />
                <rect x="-27" y="69" width="54" height="4.5" rx="2.2" fill={`url(#${id("bsBrass")})`} />
              </g>
            </g>

            {/* Blown-glass bell-jar terrarium resting on alcove ledge (own click → sprig rustle, firefly flight, rising motes, glass glint) */}
            <ellipse cx="50" cy="353" rx="31" ry="5.6" fill={`url(#${id("softShadow")})`} opacity="0.72" />
            <ellipse cx="52" cy="352.5" rx="21" ry="2.8" fill={HWA.c227} opacity="0.92" />
            <g className="alcove-incense-hit alcove-prop--jar" onClick={triggerJar}>
              <rect x="27" y="280" width="50" height="74" fill="transparent" />
              <g transform="translate(52, 351)">
                <rect x="-25" y="-7" width="50" height="7" rx="2.2" fill={HWA.c228} stroke={`url(#${id("bsBrass")})`} strokeOpacity="0.68" strokeWidth="1.0" />
                <line x1="-22" y1="-3.5" x2="22" y2="-3.5" stroke={`url(#${id("bsBrass")})`} strokeOpacity="0.45" strokeWidth="0.8" />
                <circle cx="-16" cy="-3.5" r="0.9" fill={HWA.c100} opacity="0.82" />
                <circle cx="0" cy="-3.5" r="1.0" fill={HWA.c186} opacity="0.9" />
                <circle cx="16" cy="-3.5" r="0.9" fill={HWA.c100} opacity="0.82" />
                <path d="M -19 -7 C -14 -17 12 -19 19 -7 Z" fill={HWA.c229} />
                <g className="alcove-jar-sprig">
                  <path d="M 0 -12 C -8 -27 -12 -40 -8 -49 M 0 -12 C 7 -29 13 -39 10 -47 M 0 -12 C 0 -25 2 -39 0 -54" stroke={HWA.c230} strokeWidth="1.8" strokeLinecap="round" />
                  <ellipse cx="-8" cy="-49" rx="3.2" ry="1.6" transform="rotate(-40 -8 -49)" fill={HWA.c223} />
                  <ellipse cx="10" cy="-47" rx="3.2" ry="1.6" transform="rotate(40 10 -47)" fill={HWA.c223} />
                  <ellipse cx="0" cy="-54" rx="1.6" ry="3.2" fill={HWA.c231} />
                </g>
                <g className="alcove-terrarium-glow">
                  <g className="alcove-jar-firefly">
                    <circle cx="-3" cy="-32" r="9" fill={`url(#${id("bsFly")})`} />
                    <circle cx="-3" cy="-32" r="1.9" fill={HWA.c232} />
                  </g>
                </g>
                <circle className="alcove-jar-mote alcove-jar-mote--a" cx="-9" cy="-18" r="1.2" fill={HWA.c233} />
                <circle className="alcove-jar-mote alcove-jar-mote--b" cx="7" cy="-16" r="1" fill={HWA.c234} />
                <circle className="alcove-jar-mote alcove-jar-mote--c" cx="2" cy="-22" r="0.9" fill={HWA.c232} />
                <path d="M -21 -7 V -37 C -21 -56 -12 -66 0 -66 C 12 -66 21 -56 21 -37 V -7 Z" fill="rgba(220, 245, 228, 0.08)" stroke={HWA.c235} strokeOpacity="0.34" strokeWidth="1.2" />
                <path d="M -15 -39 C -15 -51 -10 -58 -4 -60" stroke={HWA.c45} strokeOpacity="0.36" strokeWidth="1.5" strokeLinecap="round" />
                <path className="alcove-jar-glint" d="M 8 -60 C 14 -55 17 -47 17 -38 V -14" stroke={HWA.c45} strokeOpacity="0.7" strokeWidth="1.6" strokeLinecap="round" />
                <circle cx="0" cy="-69.5" r="3.4" fill={`url(#${id("bsBrass")})`} />
              </g>
            </g>

            {/* Detached fern leaflets that flutter down on click */}
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--a" cx="30" cy="96" rx="5" ry="2.1" fill={HWA.c236} />
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--b" cx="72" cy="94" rx="4.8" ry="2" fill={HWA.c237} />
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--c" cx="54" cy="108" rx="4.5" ry="1.9" fill={HWA.c238} />
          </g>
        )}

        {/* 4. ALABASTER (TRUE WHITE) — Sculpted Glazed Porcelain Tea Vessel & Brass Saucer */}
        {propTheme === "alabaster" && (
          <g className="alcove-incense-hit" onClick={triggerProp}>
            <rect x="14" y="264" width="84" height="92" fill="transparent" />
            {/* Soft daylight ambient shadow on marble ledge */}
            <ellipse cx="56" cy="352.5" rx="36" ry="5.8" fill={`url(#${id("softShadow")})`} opacity="0.22" />
            <ellipse cx="56" cy="351.8" rx="24" ry="2.8" fill={HWA.c239} opacity="0.22" />
            {/* Gentle rising tea steam wisps */}
            <path
              className="alcove-smoke alcove-smoke--a"
              d="M 52 308 C 48 294 56 284 52 270 C 49 260 55 250 53 240"
              stroke={HWA.c240}
              strokeOpacity="0.52"
              strokeWidth="2.0"
              strokeLinecap="round"
              fill="none"
            />
            <path
              className="alcove-smoke alcove-smoke--b"
              d="M 60 309 C 64 296 58 286 62 274 C 65 264 60 255 62 246"
              stroke={HWA.c241}
              strokeOpacity="0.44"
              strokeWidth="1.6"
              strokeLinecap="round"
              fill="none"
            />
            {/* Carrara saucer with brushed-brass rim */}
            <ellipse cx="56" cy="348.5" rx="28" ry="5.2" fill={`url(#${id("alPorc")})`} stroke={`url(#${id("alBrass")})`} strokeWidth="1.2" />
            <ellipse cx="56" cy="347.5" rx="20" ry="3.0" fill={HWA.c242} opacity="0.65" />
            {/* Fluted porcelain vessel handle */}
            <path
              d="M 73 324 C 85 322 86 339 72 341"
              stroke={`url(#${id("alPorc")})`}
              strokeWidth="3.6"
              strokeLinecap="round"
              fill="none"
            />
            <path
              d="M 73 324 C 85 322 86 339 72 341"
              stroke={HWA.c243}
              strokeOpacity="0.45"
              strokeWidth="0.9"
              fill="none"
            />
            {/* Porcelain vessel body */}
            <path
              d="M 35 318 C 34 338 41 347 56 347 C 71 347 78 338 77 318 Z"
              fill={`url(#${id("alPorc")})`}
              stroke={HWA.c244}
              strokeWidth="0.9"
            />
            {/* Delicate vertical porcelain flutes + bright glaze highlight */}
            <path d="M 45 323 C 44 333 46 341 49 345 M 56 323 V 346 M 67 323 C 68 333 66 341 63 345" stroke={HWA.c245} strokeOpacity="0.45" strokeWidth="0.9" fill="none" />
            <path d="M 42 323 C 41 331 43 338 46 342" stroke={HWA.c45} strokeOpacity="0.9" strokeWidth="2.0" strokeLinecap="round" fill="none" />
            {/* Brushed-brass collar & lid with finial */}
            <path d="M 35.4 321.5 Q 56 326.5 76.6 321.5" stroke={`url(#${id("alBrass")})`} strokeWidth="1.6" fill="none" />
            <ellipse cx="56" cy="318" rx="21.5" ry="4.6" fill={`url(#${id("alPorc")})`} stroke={`url(#${id("alBrass")})`} strokeWidth="1.2" />
            <path d="M 42 317.5 C 46 310.5 66 310.5 70 317.5" fill={`url(#${id("alPorc")})`} stroke={HWA.c244} strokeWidth="0.8" />
            <circle cx="56" cy="310.2" r="2.8" fill={`url(#${id("alBrass")})`} />
            <circle cx="55.2" cy="309.4" r="0.9" fill={HWA.c45} opacity="0.9" />
          </g>
        )}

        {/* 4b. CRIMSON ARCHIVE — Single Sculpted Cut-Ruby Glass Inkwell & Crimson-Plumed Quill */}
        {propTheme === "crimson" && (
          <g className="alcove-incense-hit alcove-prop--fern" onClick={triggerProp}>
            <rect x="18" y="232" width="66" height="122" fill="transparent" />
            {/* 2-stage grounded cast shadow on shelf deck */}
            <ellipse cx="51" cy="353" rx="30" ry="5.4" fill={`url(#${id("softShadow")})`} opacity="0.72" />
            <ellipse cx="51" cy="352.4" rx="18" ry="2.6" fill={HWA.c24} opacity="0.92" />

            {/* Crimson-plumed feather quill rising cleanly from the inkwell neck */}
            <g className="alcove-fern-canopy">
              <path
                d="M 48 300 C 38 282 28 258 26 236 C 37 241 46 253 50 265 L 44 268 L 52 273 C 54 283 53 292 50 300 Z"
                fill={`url(#${id("crQuill")})`}
                stroke={HWA.crQuillDark}
                strokeWidth="0.65"
              />
              <path
                d="M 48 298 C 40 284 33 266 29 246 L 35 249 L 30 241 C 36 246 41 254 45 264"
                stroke={HWA.crRoseCore}
                strokeOpacity="0.30"
                strokeWidth="0.7"
                fill="none"
              />
              <g stroke={HWA.crQuillDark} strokeOpacity="0.45" strokeWidth="0.6" strokeLinecap="round">
                <line x1="32" y1="249" x2="40" y2="254" />
                <line x1="35" y1="259" x2="44" y2="263" />
                <line x1="39" y1="270" x2="48" y2="275" />
                <line x1="43" y1="281" x2="50" y2="285" />
              </g>
              <path
                d="M 51 317 C 48 297 38 268 26 236"
                stroke={HWA.crQuillShaft}
                strokeWidth="1.5"
                strokeLinecap="round"
                fill="none"
              />
            </g>

            {/* Faceted Cut-Ruby Glass Inkwell Bottle */}
            <path d="M 35 347.5 H 67 L 69 352 H 33 Z" fill={HWA.crRubyDeep} stroke={`url(#${id("crBrass")})`} strokeWidth="0.9" />
            <path
              d="M 38 320 L 64 320 L 69 329 L 67 347.5 L 35 347.5 L 33 329 Z"
              fill={`url(#${id("crRuby")})`}
              stroke={HWA.crRubyDeep}
              strokeWidth="0.9"
            />
            <path
              d="M 34.8 336 H 67.2 L 65.8 346.2 H 36.2 Z"
              fill={HWA.crInkDark}
              opacity="0.58"
            />
            <g stroke={HWA.crRoseCore} strokeOpacity="0.28" strokeWidth="0.75" fill="none">
              <line x1="41.5" y1="320.5" x2="40" y2="347" />
              <line x1="60.5" y1="320.5" x2="62" y2="347" />
              <line x1="34" y1="329" x2="68" y2="329" strokeOpacity="0.22" />
            </g>
            <path
              d="M 39 322.5 L 37.6 341"
              stroke={HWA.c45}
              strokeOpacity="0.52"
              strokeWidth="1.8"
              strokeLinecap="round"
            />
            {/* Turned antique-brass bottle neck & collar */}
            <rect x="44" y="312" width="14" height="8" rx="1.4" fill={`url(#${id("crBrass")})`} stroke={HWA.crBrassLo} strokeWidth="0.6" />
            <ellipse cx="51" cy="312" rx="8.4" ry="2.2" fill={HWA.crInkDark} stroke={`url(#${id("crBrass")})`} strokeWidth="1.5" />
          </g>
        )}

        {/* 5. DEFAULT — Sculpted Stoneware & Burnished Brass Tripod Incense Censer */}
        {propTheme === "ember" && (
          <>
            {/* Layered silky CSS-animated SVG smoke wisps (no live feGaussianBlur filter) */}
            <g pointerEvents="none">
              <path
                className="alcove-smoke alcove-smoke--a"
                d="M 38 184 C 24 158 52 134 36 106 C 24 84 48 60 36 38"
                stroke={`url(#${id("smoke")})`}
                strokeWidth="7.5"
                strokeLinecap="round"
                opacity="0.62"
              />
              <path
                className="alcove-smoke alcove-smoke--b"
                d="M 37 180 C 50 154 28 130 43 102 C 53 82 34 58 42 36"
                stroke={`url(#${id("smoke")})`}
                strokeWidth="3.4"
                strokeLinecap="round"
                opacity="0.84"
              />
              <path
                className="alcove-smoke alcove-smoke--c"
                d="M 38 186 C 31 162 45 142 34 118 C 28 100 44 82 38 64"
                stroke={`url(#${id("smoke")})`}
                strokeWidth="4.6"
                strokeLinecap="round"
                opacity="0.58"
              />
            </g>
            <path
              className="alcove-smoke alcove-smoke--b"
              d="M 38 186 C 34 170 43 156 37 140 C 33 128 41 116 38 104"
              stroke={isLight ? HWA.c243 : HWA.c246}
              strokeOpacity={isLight ? "0.42" : "0.36"}
              strokeWidth="1.2"
              strokeLinecap="round"
              fill="none"
              pointerEvents="none"
            />

            <g className="alcove-incense-hit" onClick={triggerProp}>
              <rect x="14" y="172" width="76" height="182" fill="transparent" />

              {/* 2-stage grounded shadow (adapts to Dark walnut & Light oak shelf deck) */}
              <ellipse cx="49" cy="353" rx="35" ry="5.8" fill={`url(#${id("softShadow")})`} opacity={c9.censerShadowOp} />
              <ellipse cx="54" cy="352.4" rx="22" ry="3" fill={c9.censerShadow} opacity={c9.censerCoreOp} />

              {/* Hammered-brass tripod feet & ear handles */}
              <g>
                <path d="M 35 344 L 32 352.5 C 32 353.5 36.5 353.5 37.5 352 L 40 345 Z" fill={`url(#${id("censerBrass")})`} />
                <path d="M 51.5 346 L 51 353 C 51 354 57 354 57 353 L 56.5 346 Z" fill={`url(#${id("censerBrass")})`} />
                <path d="M 73 344 L 76 352.5 C 76 353.5 71.5 353.5 70.5 352 L 68 345 Z" fill={`url(#${id("censerBrass")})`} />
                <path
                  d="M 31 324 C 22.5 323 22 332 29 334 C 31 334.5 32 333 32 331"
                  stroke={`url(#${id("censerBrass")})`}
                  strokeWidth="2.5"
                  strokeLinecap="round"
                  fill="none"
                />
                <path
                  d="M 77 324 C 85.5 323 86 332 79 334 C 77 334.5 76 333 76 331"
                  stroke={`url(#${id("censerBrass")})`}
                  strokeWidth="2.5"
                  strokeLinecap="round"
                  fill="none"
                />
              </g>

              {/* Sculpted stoneware censer belly with warm ember catchlight */}
              <path
                d="M 30 321 C 29 339 37 349 54 349 C 71 349 79 339 78 321 Z"
                fill={`url(#${id("pot")})`}
                stroke={HWA.c270}
                strokeOpacity="0.45"
                strokeWidth="0.85"
              />
              <path d="M 41 329 C 40 338 43 345 46 348 M 54 330 V 349 M 67 329 C 68 338 65 345 62 348" stroke={HWA.c271} strokeOpacity="0.42" strokeWidth="1.15" fill="none" />
              <path d="M 37 327 C 35 334 37 341 42 345" stroke={HWA.c272} strokeOpacity="0.34" strokeWidth="2.2" strokeLinecap="round" fill="none" />

              {/* Hammered-brass collar, studs & rim */}
              <g>
                <path d="M 30.8 327.5 Q 54 333.6 77.2 327.5" stroke={`url(#${id("censerBrass")})`} strokeWidth="2.2" fill="none" />
                <path d="M 31.4 330.3 Q 54 336.1 76.6 330.3" stroke={HWA.c251} strokeOpacity="0.6" strokeWidth="0.9" fill="none" />
                <circle cx="42" cy="329.8" r="1.15" fill={HWA.c273} />
                <circle cx="54" cy="330.8" r="1.35" fill={HWA.c274} />
                <circle cx="66" cy="329.8" r="1.15" fill={HWA.c273} />
                <ellipse cx="54" cy="321" rx="24.2" ry="5.8" fill={HWA.c253} stroke={`url(#${id("censerBrass")})`} strokeWidth="1.9" />
              </g>
              <ellipse cx="54" cy="321.8" rx="18.6" ry="3.8" fill={`url(#${id("ashBed")})`} />
              <path d="M 42 322.5 Q 54 316.2 66 322.5 Z" fill={HWA.c275} opacity="0.82" />
              <circle cx="48" cy="321.5" r="0.9" fill={HWA.c276} opacity="0.84" />
              <circle cx="59" cy="322.1" r="0.8" fill={HWA.c276} opacity="0.76" />

              {/* Bamboo base + sandalwood incense stick + pale ash tip + glowing ember */}
              <path d="M 52.4 321.5 L 54.6 321.5 L 51.8 294 L 49.8 294 Z" fill={HWA.c277} />
              <path d="M 49.4 295 L 52.3 295 L 40.0 191.5 L 36.4 191.5 Z" fill={`url(#${id("stick")})`} />
              <path d="M 36.4 191.5 L 40.0 191.5 L 39.3 186.8 L 36.8 186.8 Z" fill={HWA.c278} />
              <circle className="alcove-ember-halo" cx="38" cy="189" r="24" fill={`url(#${id("ember")})`} />
              <ellipse className="alcove-ember-core" cx="38" cy="190" rx="2.6" ry="3.4" fill={HWA.c122} />
              <circle className="alcove-ember-core" cx="38" cy="188.8" r="1.9" fill={HWA.c259} />
              <circle className="alcove-ember-spark alcove-ember-spark--a" cx="35" cy="184" r="1.3" fill={HWA.c260} />
              <circle className="alcove-ember-spark alcove-ember-spark--b" cx="41" cy="182" r="1.1" fill={HWA.c261} />
              <circle className="alcove-ember-spark alcove-ember-spark--c" cx="38" cy="179" r="1.0" fill={HWA.c262} />
              <g className="alcove-prop-sparks" pointerEvents="none">
                <circle cx="34" cy="182" r="1.5" fill={HWA.c260} />
                <circle cx="42" cy="180" r="1.3" fill={HWA.c261} />
                <circle cx="38" cy="176" r="1.15" fill={HWA.c262} />
              </g>
            </g>
          </>
        )}
    </>
  );
}
