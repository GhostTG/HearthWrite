import { HERO_ALCOVE_SVG_COLORS as HWA } from "../../../tokens/palettes/heroWindowAlcove";
import { useCallback, useEffect, useId, useRef, useState } from "react";
import { HeroAlcoveWebGL } from "./HeroAlcoveWebGL";
import { HeroWindowAlcoveDefs } from "./HeroWindowAlcoveDefs";
import { HeroWindowAlcoveWindow } from "./HeroWindowAlcoveWindow";
import { HeroWindowAlcoveLedgeProps } from "./HeroWindowAlcoveLedgeProps";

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
  isLight: boolean;
} {
  if (typeof document === "undefined") {
    return { windowTheme: "ember", propTheme: "ember", isLight: false };
  }
  const h = document.documentElement;
  const base: RoomThemeKey = parseThemeKey(h.getAttribute("data-hw-theme")) || "ember";
  const winAttr = h.getAttribute("data-hw-theme-window");
  const propAttr = h.getAttribute("data-hw-theme-prop");
  const windowTheme: RoomThemeKey =
    winAttr === "0" ? "ember" : parseThemeKey(winAttr) || base;
  const propTheme: RoomThemeKey =
    propAttr === "0" ? "ember" : parseThemeKey(propAttr) || base;
  const isLight =
    h.getAttribute("data-hw-scheme") === "light" ||
    h.getAttribute("data-theme") === "light" ||
    h.getAttribute("data-hw-palette") === "light";
  return { windowTheme, propTheme, isLight };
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
  const [glActive, setGlActive] = useState(false);
  const [propActive, setPropActive] = useState(false);
  const [winActive, setWinActive] = useState(false);
  const [jarActive, setJarActive] = useState(false);
  const propTimer = useRef<number | null>(null);
  const winTimer = useRef<number | null>(null);
  const jarTimer = useRef<number | null>(null);
  const handleGlStatus = useCallback((active: boolean) => setGlActive(active), []);

  useEffect(() => {
    const obs = new MutationObserver(() => setState(resolveThemeState()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: [
        "data-hw-theme",
        "data-hw-theme-window",
        "data-hw-theme-prop",
        "data-hw-scheme",
        "data-theme",
        "data-hw-palette",
      ],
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

  const { windowTheme, propTheme, isLight } = state;
  const showGlGlass = windowTheme === "ember";
  const showGlAtmo = propTheme === "ember";
  const useC9Bay = showGlGlass && glActive;
  const useGlAtmo = showGlAtmo && glActive;
  const c9 = isLight
    ? {
        archOut0: HWA.c279,
        archOut1: HWA.c280,
        archOut2: HWA.c281,
        archOut3: HWA.c282,
        archIn0: HWA.c283,
        archIn1: HWA.c284,
        archIn2: HWA.c285,
        jambL0: HWA.c286,
        jambL1: HWA.c287,
        jambL2: HWA.c288,
        jambL3: HWA.c289,
        jambA0: HWA.c290,
        jambA1: HWA.c291,
        jambA2: HWA.c292,
        jambA3: HWA.c293,
        mulV0: HWA.c294,
        mulV1: HWA.c295,
        mulV2: HWA.c296,
        mulV3: HWA.c297,
        mulH0: HWA.c294,
        mulH1: HWA.c295,
        mulH2: HWA.c298,
        mulH3: HWA.c299,
        mulSpec: HWA.c300,
        mulJoint: HWA.c284,
        bay0: HWA.c301,
        bay1: HWA.c302,
        bay2: HWA.c303,
        bay3: HWA.c304,
        glassEdge: HWA.c305,
        archShadow: HWA.c306,
        archShadowOp: "0.26",
        bevelStroke: HWA.c307,
        censerShadow: HWA.c308,
        censerShadowOp: "0.34",
        censerCoreOp: "0.42",
      }
    : {
        archOut0: HWA.c309,
        archOut1: HWA.c310,
        archOut2: HWA.c311,
        archOut3: HWA.c312,
        archIn0: HWA.c313,
        archIn1: HWA.c311,
        archIn2: HWA.c312,
        jambL0: HWA.c314,
        jambL1: HWA.c315,
        jambL2: HWA.c311,
        jambL3: HWA.c316,
        jambA0: HWA.c317,
        jambA1: HWA.c318,
        jambA2: HWA.c319,
        jambA3: HWA.c320,
        mulV0: HWA.c321,
        mulV1: HWA.c310,
        mulV2: HWA.c322,
        mulV3: HWA.c323,
        mulH0: HWA.c321,
        mulH1: HWA.c310,
        mulH2: HWA.c324,
        mulH3: HWA.c325,
        mulSpec: HWA.c326,
        mulJoint: HWA.c327,
        bay0: HWA.c316,
        bay1: HWA.c312,
        bay2: HWA.c322,
        bay3: HWA.c311,
        glassEdge: HWA.c328,
        archShadow: HWA.c329,
        archShadowOp: "0.62",
        bevelStroke: HWA.c330,
        censerShadow: HWA.c329,
        censerShadowOp: "0.78",
        censerCoreOp: "0.94",
      };

  return (
    <div
      className={`alcove-scene${propActive ? " is-flaring" : ""}${winActive ? " is-win-burst" : ""}${jarActive ? " is-jar" : ""}`}
      data-hw-alcove-scene={windowTheme}
      data-hw-alcove-prop={propTheme}
    >
      <HeroAlcoveWebGL
        showGlass={showGlGlass}
        showAtmo={showGlAtmo}
        flaring={propActive}
        isLight={isLight}
        onStatusChange={handleGlStatus}
      />
      <svg
        className="alcove-scene-svg"
        viewBox="0 0 226 354"
        width="226"
        height="354"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <HeroWindowAlcoveDefs id={id} isLight={isLight} c9={c9} />
        <HeroWindowAlcoveWindow id={id} windowTheme={windowTheme} isLight={isLight} glActive={glActive} useC9Bay={useC9Bay} c9={c9} triggerWindow={triggerWindow} />
        <HeroWindowAlcoveLedgeProps id={id} propTheme={propTheme} isLight={isLight} useGlAtmo={useGlAtmo} c9={c9} triggerProp={triggerProp} triggerJar={triggerJar} />
      </svg>
    </div>
  );
}
