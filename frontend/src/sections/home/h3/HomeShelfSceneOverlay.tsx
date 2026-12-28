import { useEffect, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical" | "crimson";

function parseThemeKey(val: string | null): RoomThemeKey | null {
  if (!val) return null;
  const low = val.toLowerCase();
  if (
    low === "ember" ||
    low === "obsidian" ||
    low === "alabaster" ||
    low === "midnight" ||
    low === "botanical" ||
    low === "crimson"
  ) {
    return low;
  }
  return null;
}

function resolveRoomTheme(): RoomThemeKey {
  if (typeof document === "undefined") return "ember";
  const h = document.documentElement;
  const base: RoomThemeKey = parseThemeKey(h.getAttribute("data-hw-theme")) || "ember";
  const shelfAttr = h.getAttribute("data-hw-theme-shelf");
  return shelfAttr === "0" ? "ember" : parseThemeKey(shelfAttr) || base;
}

function resolveIsLightMode(): boolean {
  if (typeof document === "undefined") return false;
  const el = document.documentElement;
  return (
    el.getAttribute("data-theme") === "light" ||
    el.getAttribute("data-hw-palette") === "light" ||
    el.getAttribute("data-hw-scheme") === "light"
  );
}

function useRoomTheme(): RoomThemeKey {
  const [theme, setTheme] = useState<RoomThemeKey>(resolveRoomTheme);
  useEffect(() => {
    const obs = new MutationObserver(() => setTheme(resolveRoomTheme()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-theme", "data-hw-theme-shelf"],
    });
    return () => obs.disconnect();
  }, []);
  return theme;
}

function useIsLightMode(): boolean {
  const [light, setLight] = useState<boolean>(resolveIsLightMode);
  useEffect(() => {
    const obs = new MutationObserver(() => setLight(resolveIsLightMode()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-theme", "data-hw-palette", "data-hw-scheme"],
    });
    return () => obs.disconnect();
  }, []);
  return light;
}

function resolveAssetBase(): string {
  if (typeof document !== "undefined") {
    const link = document.querySelector<HTMLLinkElement>('link[href*="/wp-content/themes/kadence-child/"]');
    if (link?.href) {
      const idx = link.href.indexOf("/wp-content/themes/kadence-child/");
      if (idx >= 0) {
        return link.href.slice(0, idx) + "/wp-content/themes/kadence-child/assets/home-scenes/";
      }
    }
  }
  return "/wp-content/themes/kadence-child/assets/home-scenes/";
}

/**
 * Oversized top-edge corner borders behind books remain retired.
 */
export function HomeShelfCorners(_props: { compact?: boolean }) {
  void _props;
  return null;
}

export function HomeShelfLedgeDecor() {
  const theme = useRoomTheme();
  const isLight = useIsLightMode();
  const mode = isLight ? "light" : "dark";
  const base = resolveAssetBase();

  return (
    <div className={`hw-shelf-ledge-decor hw-shelf-ledge-decor--${theme}`} aria-hidden="true">
      {theme === "obsidian" && <div className="hw-shelf-obsidian-hearth" />}
      {theme === "crimson" && <div className="hw-shelf-crimson-glow" />}
      {theme === "midnight" && (
        <img
          className="hw-shelf-lunar-bezel hw-anim-lunar"
          src={`${base}lunar-${mode}.svg`}
          width={880}
          height={12}
          alt=""
          draggable={false}
        />
      )}
      {(["left", "right"] as const).map((side) => (
        <img
          key={side}
          className={`hw-shelf-bracket hw-shelf-bracket--${side}`}
          src={`${base}bracket-${theme}-${mode}-${side}.svg`}
          width={130}
          height={76}
          alt=""
          draggable={false}
        />
      ))}
    </div>
  );
}
