import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { READER_THEME_SWATCHES, type ReaderThemeId } from "../../tokens/readerThemeSwatches";

export function currentTheme(): ReaderThemeId {
  const t = document.documentElement.getAttribute("data-hw-palette");
  return t === "ember" || t === "light" || t === "sepia" ? t : "dark";
}

export function applyTheme(t: ReaderThemeId) {
  const html = document.documentElement;
  html.setAttribute("data-hw-palette", t);
  html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
  try {
    window.localStorage.setItem("hw:readerTheme", t === "ember" ? "hw-reader-theme-ember" : t === "light" || t === "sepia" ? "hw-reader-theme-light" : "");
    const raw = window.localStorage.getItem("hw:roomReader:v1");
    const st = (raw ? JSON.parse(raw) : {}) || {};
    st.paper = t === "sepia" ? "sepia" : "";
    window.localStorage.setItem("hw:roomReader:v1", JSON.stringify(st));
  } catch {
    /* storage blocked */
  }
}

export function ThemeDots() {
  const [host] = useState<HTMLElement | null>(() => {
    if (!document.querySelector(".hw-global-nav__actions")) return null;
    const el = document.createElement("div");
    el.className = "hw-h3-themes-host";
    return el;
  });
  const [theme, setTheme] = useState<ReaderThemeId>(currentTheme);
  useEffect(() => {
    const actions = document.querySelector<HTMLElement>(".hw-global-nav__actions");
    if (!actions || !host) return;
    actions.insertBefore(host, actions.firstChild);
    return () => host.remove();
  }, [host]);
  if (!host) return null;
  return createPortal(
    <div className="hw-h3-themes" role="radiogroup" aria-label="Reading theme">
      {READER_THEME_SWATCHES.map((t) => (
        <button
          key={t.id}
          type="button"
          role="radio"
          aria-checked={theme === t.id}
          aria-label={t.label}
          title={t.label}
          className={theme === t.id ? "on" : undefined}
          onClick={() => {
            applyTheme(t.id);
            setTheme(t.id);
          }}
        >
          <b style={{ background: t.swatch }} />
        </button>
      ))}
    </div>,
    host,
  );
}