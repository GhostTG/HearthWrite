import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { READER_THEME_SWATCHES, type ReaderThemeId } from "../../tokens/readerThemeSwatches";
import { applyTheme, currentTheme } from "./reader-theme";

/** Phone top bar has no room for theme dots beside the wordmark (≤720). */
function phoneChrome(): boolean {
  return typeof window !== "undefined" && window.matchMedia("(max-width: 720px)").matches;
}

export function ThemeDots() {
  const [host, setHost] = useState<HTMLElement | null>(null);
  const [theme, setTheme] = useState<ReaderThemeId>(currentTheme);
  useEffect(() => {
    const place = () => {
      if (phoneChrome()) {
        setHost((prev) => {
          prev?.remove();
          return null;
        });
        return;
      }
      const actions = document.querySelector<HTMLElement>(".hw-global-nav__actions");
      if (!actions) {
        setHost(null);
        return;
      }
      setHost((prev) => {
        const el = prev ?? Object.assign(document.createElement("div"), { className: "hw-h3-themes-host" });
        const user = actions.querySelector(".hw-global-nav__user, .hw-global-nav__account, [data-hw-nav-user]");
        if (user) actions.insertBefore(el, user);
        else actions.appendChild(el);
        return el;
      });
    };
    place();
    const mq = window.matchMedia("(max-width: 720px)");
    mq.addEventListener("change", place);
    return () => {
      mq.removeEventListener("change", place);
      setHost((prev) => {
        prev?.remove();
        return null;
      });
    };
  }, []);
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