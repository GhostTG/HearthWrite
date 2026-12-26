import { HeroWindowAlcoveLedgeProps } from "./HeroWindowAlcoveLedgeProps";
import { HeroWindowAlcoveDefs } from "./HeroWindowAlcoveDefs";
import { HERO_ALCOVE_SVG_COLORS } from "../../../tokens/palettes/heroWindowAlcove";
import { useEffect, useId, useRef, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical";

function parseThemeKey(val: string | null): RoomThemeKey | null {
  if (!val) return null;
  const low = val.toLowerCase();
  if (low === "ember" || low === "obsidian" || low === "alabaster" || low === "midnight" || low === "botanical") {
    return low;
  }
  return null;
}

function resolveThemeState(): {
  windowTheme: RoomThemeKey;
  propTheme: RoomThemeKey;
} {
  if (typeof document === "undefined") {
    return { windowTheme: "ember", propTheme: "ember" };
  }
  const h = document.documentElement;
  const base: RoomThemeKey = parseThemeKey(h.getAttribute("data-hw-theme")) || "ember";
  const winAttr = h.getAttribute("data-hw-theme-window");
  const propAttr = h.getAttribute("data-hw-theme-prop");
  const windowTheme: RoomThemeKey =
    winAttr === "0" ? "ember" : parseThemeKey(winAttr) || base;
  const propTheme: RoomThemeKey =
    propAttr === "0" ? "ember" : parseThemeKey(propAttr) || base;
  return { windowTheme, propTheme };
}

/**
 * Right-flush arched window & shelf ledge prop resting on the Hero's 3D shelf.
 * High-craft sculpted vector SVG scenes & physical props across all Room Theme
 * Packs, designed so each ambient animation & click interaction physically
 * illuminates and reacts with the scene and prop geometry.
 */
export function HeroWindowAlcove() {
  const uid = useId().replace(/:/g, "");
  const id = (name: string) => `hw-alcove-${uid}-${name}`;

  const [state, setState] = useState(resolveThemeState);
  const [propActive, setPropActive] = useState(false);
  const [winActive, setWinActive] = useState(false);
  const [jarActive, setJarActive] = useState(false);
  const propTimer = useRef<number | null>(null);
  const winTimer = useRef<number | null>(null);
  const jarTimer = useRef<number | null>(null);

  useEffect(() => {
    const obs = new MutationObserver(() => setState(resolveThemeState()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-theme", "data-hw-theme-window", "data-hw-theme-prop"],
    });
    return () => obs.disconnect();
  }, []);

  const triggerProp = () => {
    setPropActive(false);
    if (propTimer.current !== null) window.clearTimeout(propTimer.current);
    requestAnimationFrame(() => {
      setPropActive(true);
      propTimer.current = window.setTimeout(() => {
        setPropActive(false);
        propTimer.current = null;
      }, 2400);
    });
  };

  const triggerJar = () => {
    setJarActive(false);
    if (jarTimer.current !== null) window.clearTimeout(jarTimer.current);
    requestAnimationFrame(() => {
      setJarActive(true);
      jarTimer.current = window.setTimeout(() => {
        setJarActive(false);
        jarTimer.current = null;
      }, 2200);
    });
  };

  const triggerWindow = () => {
    setWinActive(false);
    if (winTimer.current !== null) window.clearTimeout(winTimer.current);
    requestAnimationFrame(() => {
      setWinActive(true);
      winTimer.current = window.setTimeout(() => {
        setWinActive(false);
        winTimer.current = null;
      }, 1500);
    });
  };

  const { windowTheme, propTheme } = state;

  return (
    <div
      className={`alcove-scene${propActive ? " is-flaring" : ""}${winActive ? " is-win-burst" : ""}${jarActive ? " is-jar" : ""}`}
      data-hw-alcove-scene={windowTheme}
      data-hw-alcove-prop={propTheme}
    >
      <svg
        className="alcove-scene-svg"
        viewBox="0 0 226 354"
        width="226"
        height="354"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <HeroWindowAlcoveDefs id={id} />

        {/* Carved right-flush arch frame */}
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
          {/* 1. DEFAULT — 5-Plane Rainy Night Cathedral Study Window */}
          {windowTheme === "ember" && (
            <>
              {/* Plane 1: Storm Sky + Crisp Starfield + Sculpted Crescent Moon */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("sky")})`} />
              <g className="alcove-twinkle alcove-twinkle--a" fill={HERO_ALCOVE_SVG_COLORS.c126}>
                <circle cx="136" cy="118" r="1.1" opacity="0.68" />
                <circle cx="158" cy="102" r="1.25" opacity="0.78" />
                <circle cx="206" cy="114" r="1.0" opacity="0.62" />
                <circle cx="128" cy="166" r="0.9" opacity="0.52" />
                <circle cx="212" cy="176" r="1.1" opacity="0.64" />
              </g>
              <circle className="alcove-moon-halo" cx="180" cy="146" r="52" fill={`url(#${id("moonB")})`} />
              <path
                d="M 184 130 A 15.5 15.5 0 1 0 194 157 A 12 12 0 1 1 184 130 Z"
                fill={`url(#${id("moonD")})`}
                opacity="0.96"
              />
              {/* Layered Storm Cloud Banks */}
              <path
                d="M 106 184 Q 140 168 176 178 Q 204 166 228 176 V 202 H 106 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c127}
                opacity="0.52"
              />
              <path
                d="M 110 202 Q 152 190 192 200 Q 214 194 228 202 V 222 H 110 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c128}
                opacity="0.38"
              />

              {/* Plane 2: Distant Mountain Ridge + Gabled Library Rooftops + Warm Lit Spire Windows */}
              <path
                d="M 108 286 L 134 256 L 158 272 L 188 242 L 214 264 L 228 252 V 354 H 108 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c129}
                opacity="0.82"
              />
              <path
                d="M 108 354 L 108 310 L 124 310 L 124 294 L 134 282 L 144 294 L 144 312 L 158 312 L 158 286 L 172 286 L 172 310 L 186 310 L 196 248 L 206 310 L 226 306 L 226 354 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c130}
                opacity="0.92"
              />
              <g fill={HERO_ALCOVE_SVG_COLORS.c131} opacity="0.84">
                <rect x="129" y="299" width="3.2" height="4.8" rx="0.5" />
                <rect x="135" y="299" width="3.2" height="4.8" rx="0.5" opacity="0.55" />
                <rect x="162" y="296" width="3.4" height="5" rx="0.5" />
                <rect x="194.2" y="274" width="3.6" height="6" rx="1" />
                <rect x="212" y="316" width="3.2" height="4.8" rx="0.5" />
              </g>

              {/* Plane 3: Atmospheric Valley Mist + Two-Speed Rain Streaks */}
              <rect x="108" y="246" width="120" height="108" fill={`url(#${id("mist")})`} />
              <g className="alcove-rain alcove-rain--a" stroke={HERO_ALCOVE_SVG_COLORS.c132} strokeLinecap="round" strokeWidth="1.15">
                <line x1="138" y1="88" x2="126" y2="128" />
                <line x1="168" y1="112" x2="156" y2="154" />
                <line x1="204" y1="94" x2="192" y2="134" />
                <line x1="130" y1="178" x2="116" y2="222" />
                <line x1="176" y1="186" x2="163" y2="230" />
                <line x1="214" y1="172" x2="201" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke={HERO_ALCOVE_SVG_COLORS.c132} strokeLinecap="round" strokeWidth="0.95">
                <line x1="150" y1="96" x2="139" y2="134" />
                <line x1="190" y1="124" x2="179" y2="164" />
                <line x1="146" y1="202" x2="134" y2="242" />
                <line x1="198" y1="204" x2="186" y2="244" />
                <line x1="122" y1="136" x2="112" y2="172" />
              </g>

              {/* Plane 4: Frost Vignette + Beading Glass Rain Droplets (refraction shadow + catchlight) */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="144" cy="186" rx="2.3" ry="3.4" fill={HERO_ALCOVE_SVG_COLORS.c133} opacity="0.44" />
                <ellipse cx="143.6" cy="185.3" rx="1.9" ry="2.8" fill={HERO_ALCOVE_SVG_COLORS.c134} fillOpacity="0.24" stroke={HERO_ALCOVE_SVG_COLORS.c77} strokeOpacity="0.46" strokeWidth="0.55" />
                <circle cx="143.1" cy="184.2" r="0.7" fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.82" />

                <ellipse cx="204" cy="212" rx="2.0" ry="3.0" fill={HERO_ALCOVE_SVG_COLORS.c133} opacity="0.40" />
                <ellipse cx="203.6" cy="211.4" rx="1.6" ry="2.4" fill={HERO_ALCOVE_SVG_COLORS.c134} fillOpacity="0.22" stroke={HERO_ALCOVE_SVG_COLORS.c77} strokeOpacity="0.42" strokeWidth="0.5" />
                <circle cx="203.2" cy="210.4" r="0.65" fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.78" />

                <path d="M 174 236 L 172.5 256" stroke={HERO_ALCOVE_SVG_COLORS.c135} strokeOpacity="0.22" strokeWidth="0.9" strokeLinecap="round" />
                <ellipse cx="172.5" cy="257.2" rx="1.9" ry="2.6" fill={HERO_ALCOVE_SVG_COLORS.c136} fillOpacity="0.22" stroke={HERO_ALCOVE_SVG_COLORS.c137} strokeOpacity="0.44" strokeWidth="0.5" />
              </g>

              {/* Plane 5: Recessed Gothic Mullions (token-driven so Dark/Light & themes match outer arch) */}
              <g pointerEvents="none">
                <path d="M 168 92 V 354" stroke="var(--ledge-drop)" strokeWidth="5.4" />
                <path d="M 168 92 V 354" stroke="var(--ledge-shade)" strokeWidth="3.2" />
                <path d="M 166.5 210 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />

                <path d="M 110 206 H 226" stroke="var(--ledge-drop)" strokeWidth="5.4" />
                <path d="M 110 206 H 226" stroke="var(--ledge-shade)" strokeWidth="3.2" />
                <path d="M 110 204.5 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.9" />

                <path d="M 110 282 H 226" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 110 282 H 226" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 110 280.8 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />
              </g>
            </>
          )}

          {/* 2. OBSIDIAN — 5-Plane Sculpted Total Eclipse, Citadel Peaks & Leaded Gothic Panes */}
          {windowTheme === "obsidian" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("obSky")})`} />
              {/* Plane 1: Dual-layer crisp starfield + eclipse corona + solar streamers */}
              <g className="alcove-twinkle alcove-twinkle--a" fill={HERO_ALCOVE_SVG_COLORS.c138}>
                <circle cx="130" cy="112" r="1.35" />
                <circle cx="154" cy="98" r="1.0" />
                <circle cx="212" cy="108" r="1.4" />
                <circle cx="122" cy="172" r="1.1" />
                <circle cx="216" cy="186" r="1.05" />
              </g>
              <g className="alcove-twinkle alcove-twinkle--b" fill={HERO_ALCOVE_SVG_COLORS.c139}>
                <circle cx="144" cy="136" r="1.0" />
                <circle cx="164" cy="196" r="0.9" />
                <circle cx="198" cy="204" r="1.1" />
                <circle cx="128" cy="212" r="0.9" />
              </g>
              {/* Soft eclipse corona halo + delicate solar streamers (unobstructed disc) */}
              <circle className="alcove-eclipse-pulse" cx="182" cy="148" r="60" fill={`url(#${id("obCorona")})`} />
              <g stroke={HERO_ALCOVE_SVG_COLORS.c140} strokeOpacity="0.22" strokeWidth="1" strokeLinecap="round">
                <line x1="182" y1="112" x2="182" y2="122" />
                <line x1="182" y1="174" x2="182" y2="184" />
                <line x1="146" y1="148" x2="156" y2="148" />
                <line x1="208" y1="148" x2="218" y2="148" />
                <line x1="158" y1="124" x2="165" y2="131" />
                <line x1="199" y1="165" x2="206" y2="172" />
              </g>
              <circle cx="182" cy="148" r="23.2" stroke={HERO_ALCOVE_SVG_COLORS.c141} strokeOpacity="0.42" strokeWidth="3.2" />
              <circle cx="182" cy="148" r="20.2" stroke={HERO_ALCOVE_SVG_COLORS.c138} strokeWidth="2.0" opacity="0.96" />
              <circle cx="182" cy="148" r="18.6" fill={HERO_ALCOVE_SVG_COLORS.c142} />
              {/* Backlit horizontal cloud wisps with warm copper under-rim */}
              <path
                d="M 108 186 Q 146 174 182 182 T 226 176 L 226 196 L 108 196 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c143}
                opacity="0.54"
              />
              <path
                d="M 114 185 Q 148 175 182 182 T 224 177"
                stroke={HERO_ALCOVE_SVG_COLORS.c144}
                strokeOpacity="0.28"
                strokeWidth="0.8"
              />
              {/* Plane 2: Distant jagged peaks with eclipse-lit facets + distant citadel spire */}
              <path d="M 108 354 L 108 272 L 134 242 L 156 266 L 186 222 L 212 254 L 226 236 L 226 354 Z" fill={HERO_ALCOVE_SVG_COLORS.c145} />
              <path d="M 186 222 L 198 264 L 212 254 Z" fill={HERO_ALCOVE_SVG_COLORS.c146} opacity="0.76" />
              <path d="M 134 242 L 146 274 L 156 266 Z" fill={HERO_ALCOVE_SVG_COLORS.c147} opacity="0.68" />
              <path d="M 134 242 L 156 266 L 186 222 L 212 254 L 226 236" stroke={HERO_ALCOVE_SVG_COLORS.c148} strokeOpacity="0.30" strokeWidth="1" />
              {/* Valley volcanic mist */}
              <rect x="108" y="250" width="120" height="104" fill={`url(#${id("obMist")})`} />
              {/* Plane 3: Mid peaks with gothic watchtower & warm ember windows */}
              <path d="M 108 354 L 108 296 L 142 266 L 170 294 L 188 276 L 192 252 L 196 276 L 204 256 L 226 280 L 226 354 Z" fill={HERO_ALCOVE_SVG_COLORS.c149} />
              <path d="M 204 256 L 214 298 L 226 280 Z" fill={HERO_ALCOVE_SVG_COLORS.c143} opacity="0.72" />
              <path d="M 142 266 L 154 298 L 170 294 Z" fill={HERO_ALCOVE_SVG_COLORS.c150} opacity="0.68" />
              <path d="M 142 266 L 170 294 L 204 256 L 226 280" stroke={HERO_ALCOVE_SVG_COLORS.c151} strokeOpacity="0.28" strokeWidth="0.95" />
              <g fill={HERO_ALCOVE_SVG_COLORS.c152} opacity="0.86">
                <rect x="190.8" y="266" width="2.4" height="4.4" rx="0.5" />
                <rect x="140" y="284" width="2.2" height="3.6" rx="0.4" opacity="0.72" />
              </g>
              {/* Foreground obsidian crags */}
              <path d="M 108 354 L 108 318 L 136 298 L 164 318 L 196 290 L 226 312 L 226 354 Z" fill={HERO_ALCOVE_SVG_COLORS.c142} />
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
                stroke={HERO_ALCOVE_SVG_COLORS.c153}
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
              <g className="alcove-twinkle alcove-twinkle--a" fill={HERO_ALCOVE_SVG_COLORS.c154}>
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
              <path d="M 108 164 Q 134 148 164 158 T 226 150 L 226 184 L 108 184 Z" fill={HERO_ALCOVE_SVG_COLORS.c155} opacity="0.60" />
              <path d="M 112 162 Q 136 149 164 158 T 224 151" stroke={HERO_ALCOVE_SVG_COLORS.c156} strokeOpacity="0.24" strokeWidth="0.85" />
              <path d="M 108 192 Q 142 180 184 190 T 226 184 L 226 208 L 108 208 Z" fill={HERO_ALCOVE_SVG_COLORS.c157} opacity="0.48" />
              {/* Plane 2: Distant clock-tower steeple, rooftops & harbor mist */}
              <path
                d="M 108 316 L 108 262 L 126 252 L 144 262 L 144 274 L 164 274 L 174 214 L 184 274 L 204 274 L 214 254 L 226 262 L 226 316 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c158}
              />
              <circle cx="174" cy="254" r="3.6" fill={HERO_ALCOVE_SVG_COLORS.c159} opacity="0.92" />
              <path d="M 174 254 L 174 251.8 M 174 254 L 175.8 254.6" stroke={HERO_ALCOVE_SVG_COLORS.c158} strokeWidth="0.8" strokeLinecap="round" />
              <rect x="108" y="256" width="120" height="64" fill={`url(#${id("msHarborMist")})`} />
              {/* Foreground stepped gables & chimneys */}
              <path
                d="M 108 318 L 108 278 L 114 278 L 114 270 L 118 270 L 118 276 L 126 268 L 138 278 L 138 286 L 154 272 L 170 286 L 170 262 L 194 250 L 212 262 L 212 282 L 226 274 L 226 318 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c160}
              />
              {/* Wet roof specular highlights (brighten during lightning click!) */}
              <path
                className="alcove-roof-glint"
                d="M 126 268 L 138 278 M 154 272 L 170 286 M 194 250 L 212 262"
                stroke={HERO_ALCOVE_SVG_COLORS.c161}
                strokeOpacity="0.38"
                strokeWidth="1.2"
              />
              {/* Warm amber & cool slate lit windows + harbor quay streetlamps */}
              <g fill={HERO_ALCOVE_SVG_COLORS.c162} opacity="0.92">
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
              <g fill={HERO_ALCOVE_SVG_COLORS.c163} opacity="0.50">
                <rect x="124" y="296" width="3.5" height="5" rx="0.5" />
                <rect x="190" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="158" y="302" width="3.5" height="5" rx="0.5" />
              </g>
              {/* Plane 3: Harbor water, moored sailboat with rigging & animated reflections */}
              <rect x="108" y="316" width="120" height="38" fill={`url(#${id("msWater")})`} />
              <line x1="108" y1="316" x2="226" y2="316" stroke={HERO_ALCOVE_SVG_COLORS.c164} strokeOpacity="0.34" strokeWidth="1" />
              <path d="M 122 332 L 148 332 L 144 338 L 126 338 Z M 135 332 L 135 304" fill={HERO_ALCOVE_SVG_COLORS.c165} stroke={HERO_ALCOVE_SVG_COLORS.c166} strokeWidth="1.1" />
              <path d="M 135 306 L 125 332 M 135 308 L 145 332" stroke={HERO_ALCOVE_SVG_COLORS.c167} strokeOpacity="0.42" strokeWidth="0.65" />
              <circle cx="138" cy="334.2" r="1" fill={HERO_ALCOVE_SVG_COLORS.c162} opacity="0.88" />
              <g className="alcove-harbor-glint" stroke={HERO_ALCOVE_SVG_COLORS.c162} strokeLinecap="round" strokeWidth="1.4">
                <line x1="118" y1="324" x2="130" y2="324" />
                <line x1="178" y1="326" x2="196" y2="326" />
                <line x1="150" y1="334" x2="164" y2="334" />
                <line x1="182" y1="340" x2="194" y2="340" />
                <line x1="202" y1="324" x2="214" y2="324" />
              </g>
              {/* Two-layer diagonal rain streaks */}
              <g className="alcove-rain alcove-rain--a" stroke={HERO_ALCOVE_SVG_COLORS.c168} strokeLinecap="round" strokeWidth="1.2">
                <line x1="138" y1="88" x2="124" y2="134" />
                <line x1="172" y1="106" x2="158" y2="152" />
                <line x1="208" y1="92" x2="194" y2="138" />
                <line x1="130" y1="184" x2="116" y2="230" />
                <line x1="182" y1="190" x2="168" y2="236" />
                <line x1="216" y1="170" x2="202" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke={HERO_ALCOVE_SVG_COLORS.c169} strokeLinecap="round" strokeWidth="1.0">
                <line x1="154" y1="98" x2="142" y2="140" />
                <line x1="194" y1="126" x2="182" y2="168" />
                <line x1="146" y1="212" x2="134" y2="254" />
                <line x1="198" y1="218" x2="186" y2="260" />
              </g>
              {/* Plane 4: Frost vignette + beading glass rain droplets */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="142" cy="182" rx="2.1" ry="3.1" fill={HERO_ALCOVE_SVG_COLORS.c170} opacity="0.46" />
                <ellipse cx="141.6" cy="181.3" rx="1.7" ry="2.5" fill={HERO_ALCOVE_SVG_COLORS.c171} fillOpacity="0.24" stroke={HERO_ALCOVE_SVG_COLORS.c172} strokeOpacity="0.48" strokeWidth="0.55" />
                <circle cx="141.1" cy="180.3" r="0.65" fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.86" />
                <ellipse cx="206" cy="218" rx="1.9" ry="2.8" fill={HERO_ALCOVE_SVG_COLORS.c170} opacity="0.42" />
                <ellipse cx="205.6" cy="217.4" rx="1.5" ry="2.2" fill={HERO_ALCOVE_SVG_COLORS.c171} fillOpacity="0.22" stroke={HERO_ALCOVE_SVG_COLORS.c172} strokeOpacity="0.44" strokeWidth="0.5" />
                <circle cx="205.2" cy="216.5" r="0.6" fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.82" />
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
                stroke={HERO_ALCOVE_SVG_COLORS.c173}
                strokeWidth="2.1"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <rect className="alcove-lightning-flash" x="108" y="84" width="120" height="272" fill={HERO_ALCOVE_SVG_COLORS.c174} />
            </>
          )}

          {/* 4. BOTANICAL STUDY — 5-Plane Victorian Conservatory, Moonbeams, Layered Vines & Dew */}
          {windowTheme === "botanical" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("bsSky")})`} />
              {/* Plane 1: Starry night sky + volumetric moonlight shafts */}
              <g className="alcove-twinkle alcove-twinkle--a" fill={HERO_ALCOVE_SVG_COLORS.c175}>
                <circle cx="136" cy="110" r="1.0" opacity="0.62" />
                <circle cx="162" cy="98" r="1.15" opacity="0.72" />
                <circle cx="208" cy="116" r="1.0" opacity="0.58" />
              </g>
              <polygon className="alcove-moonbeam" points="196,84 226,84 156,354 108,354" fill={`url(#${id("bsBeam")})`} />
              <polygon className="alcove-moonbeam" points="148,84 174,84 118,286 108,244" fill={`url(#${id("bsBeam")})`} opacity="0.65" />
              {/* Plane 2: Distant forest ridge + conservatory canopy + emerald valley mist */}
              <path
                d="M 108 354 L 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250 L 226 354 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c176}
              />
              <path
                d="M 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250"
                stroke={HERO_ALCOVE_SVG_COLORS.c177}
                strokeOpacity="0.22"
                strokeWidth="0.9"
              />
              <rect x="108" y="250" width="120" height="104" fill={`url(#${id("bsMist")})`} />
              {/* Plane 3: Hanging ivy vines with split-toned veined leaves */}
              <g className="alcove-vine-sway">
                <path
                  d="M 146 88 C 138 122 154 156 144 198 M 196 88 C 204 124 188 160 198 210 M 124 148 C 120 178 130 202 122 228"
                  stroke={HERO_ALCOVE_SVG_COLORS.c178}
                  strokeWidth="2.1"
                  strokeLinecap="round"
                />
                <g fill={HERO_ALCOVE_SVG_COLORS.c179} stroke={HERO_ALCOVE_SVG_COLORS.c180} strokeOpacity="0.46" strokeWidth="0.65">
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
                fill={HERO_ALCOVE_SVG_COLORS.c181}
              />
              {/* Drifting golden fireflies */}
              <g className="alcove-firefly alcove-firefly--a">
                <circle cx="142" cy="242" r="10" fill={`url(#${id("bsFly")})`} />
                <circle cx="142" cy="242" r="2.1" fill={HERO_ALCOVE_SVG_COLORS.c182} />
              </g>
              <g className="alcove-firefly alcove-firefly--b">
                <circle cx="192" cy="186" r="11" fill={`url(#${id("bsFly")})`} />
                <circle cx="192" cy="186" r="2.2" fill={HERO_ALCOVE_SVG_COLORS.c182} />
              </g>
              <g className="alcove-firefly alcove-firefly--c">
                <circle cx="176" cy="286" r="9" fill={`url(#${id("bsFly")})`} />
                <circle cx="176" cy="286" r="1.9" fill={HERO_ALCOVE_SVG_COLORS.c182} />
              </g>
              {/* Plane 4: Frost vignette + greenhouse glass dew beads */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="136" cy="224" rx="1.9" ry="2.7" fill={HERO_ALCOVE_SVG_COLORS.c183} opacity="0.40" />
                <ellipse cx="135.6" cy="223.4" rx="1.5" ry="2.2" fill={HERO_ALCOVE_SVG_COLORS.c184} fillOpacity="0.24" stroke={HERO_ALCOVE_SVG_COLORS.c185} strokeOpacity="0.46" strokeWidth="0.5" />
                <circle cx="135.2" cy="222.5" r="0.6" fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.82" />
                <ellipse cx="204" cy="252" rx="1.8" ry="2.5" fill={HERO_ALCOVE_SVG_COLORS.c183} opacity="0.38" />
                <ellipse cx="203.6" cy="251.4" rx="1.4" ry="2.0" fill={HERO_ALCOVE_SVG_COLORS.c184} fillOpacity="0.22" stroke={HERO_ALCOVE_SVG_COLORS.c185} strokeOpacity="0.42" strokeWidth="0.45" />
                <circle cx="203.2" cy="250.6" r="0.55" fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.80" />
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
                <circle cx="168" cy="204" r="1.2" fill={HERO_ALCOVE_SVG_COLORS.c186} opacity="0.85" />
                <circle cx="168" cy="280" r="3.2" fill="var(--ledge-drop)" stroke={`url(#${id("bsBrass")})`} strokeWidth="1.1" />
                <circle cx="168" cy="280" r="1.2" fill={HERO_ALCOVE_SVG_COLORS.c186} opacity="0.85" />
              </g>
              {/* On-click rising firefly scatter */}
              <g className="alcove-firefly-burst">
                <circle cx="132" cy="272" r="2.2" fill={HERO_ALCOVE_SVG_COLORS.c187} />
                <circle cx="154" cy="252" r="2.6" fill={HERO_ALCOVE_SVG_COLORS.c188} />
                <circle cx="174" cy="268" r="2.0" fill={HERO_ALCOVE_SVG_COLORS.c187} />
                <circle cx="196" cy="246" r="2.5" fill={HERO_ALCOVE_SVG_COLORS.c188} />
                <circle cx="212" cy="278" r="2.1" fill={HERO_ALCOVE_SVG_COLORS.c187} />
                <circle cx="164" cy="232" r="2.3" fill={HERO_ALCOVE_SVG_COLORS.c187} />
              </g>
            </>
          )}

          {/* 5. ALABASTER (TRUE WHITE) — Sunlit Alpine Gallery Window with Cirrus Clouds & Limestone Peaks */}
          {windowTheme === "alabaster" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("alSky")})`} />
              {/* Plane 1: Morning sun halo + warm sunbeams */}
              <circle cx="186" cy="144" r="46" fill={`url(#${id("alSun")})`} />
              <circle cx="186" cy="144" r="13" fill={HERO_ALCOVE_SVG_COLORS.c47} stroke={HERO_ALCOVE_SVG_COLORS.c189} strokeWidth="1" opacity="0.94" />
              <polygon className="alcove-moonbeam" points="194,84 226,84 150,354 108,354" fill={`url(#${id("alBeam")})`} />
              <polygon className="alcove-moonbeam" points="146,84 172,84 116,278 108,238" fill={`url(#${id("alBeam")})`} opacity="0.6" />
              {/* Soft drifting daylight clouds */}
              <g fill={HERO_ALCOVE_SVG_COLORS.c45} opacity="0.88">
                <path d="M 114 176 C 122 167 136 167 144 174 C 152 170 164 172 168 179 C 156 181 124 181 114 176 Z" />
                <path d="M 164 206 C 174 198 190 198 198 204 C 208 201 218 203 224 209 C 210 211 176 211 164 206 Z" opacity="0.78" />
              </g>
              {/* Plane 2: Layered Carrara-limestone alpine peaks + valley mist */}
              <path
                d="M 108 354 L 108 266 L 136 236 L 164 260 L 194 222 L 226 248 L 226 354 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c190}
              />
              <path
                d="M 136 236 L 164 260 L 194 222 L 226 248"
                stroke={HERO_ALCOVE_SVG_COLORS.c45}
                strokeOpacity="0.82"
                strokeWidth="1.2"
                fill="none"
              />
              <path
                d="M 108 354 L 108 286 L 146 258 L 180 282 L 214 252 L 226 262 L 226 354 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c191}
              />
              <rect x="108" y="256" width="120" height="98" fill={`url(#${id("alMist")})`} />
              <path
                d="M 108 354 L 108 312 L 142 296 L 176 314 L 212 292 L 226 302 L 226 354 Z"
                fill={HERO_ALCOVE_SVG_COLORS.c192}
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

          {/* Subtle diagonal glass reflection + recessed arch vignette */}
          <polygon points="108,84 186,84 108,236" fill={`url(#${id("glassGlint")})`} pointerEvents="none" />
          <path
            d="M 110 354 L 110 208 C 110 134 158 88 226 88"
            stroke={HERO_ALCOVE_SVG_COLORS.c193}
            strokeWidth="14"
            opacity="0.56"
            filter={`url(#${id("bsoft")})`}
          />
        </g>

        <HeroWindowAlcoveLedgeProps propTheme={propTheme} id={id} triggerProp={triggerProp} triggerJar={triggerJar} />
      </svg>
    </div>
  );
}
