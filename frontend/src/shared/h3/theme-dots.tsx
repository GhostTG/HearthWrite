import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { READER_THEME_SWATCHES, type ReaderThemeId } from "../../tokens/readerThemeSwatches";
import { applyTheme, currentTheme } from "./reader-theme";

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
    const user = actions.querySelector(".hw-global-nav__user, .hw-global-nav__account, [data-hw-nav-user]");
    if (user) actions.insertBefore(host, user);
    else actions.appendChild(host);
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