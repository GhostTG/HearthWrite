import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { READER_THEME_SWATCHES, type ReaderThemeId } from "../../tokens/readerThemeSwatches";
import { applyTheme, currentTheme } from "./reader-theme";

/** Phone top bar: keep dots off the wordmark row (≤720). */
function phoneChrome(): boolean {
  return typeof window !== "undefined" && window.matchMedia("(max-width: 720px)").matches;
}

function ThemesRadiogroup({
  theme,
  setTheme,
  phone,
}: {
  theme: ReaderThemeId;
  setTheme: (t: ReaderThemeId) => void;
  phone: boolean;
}) {
  return (
    <div
      className={`hw-h3-themes${phone ? " hw-h3-themes--phone-row" : ""}`}
      role="radiogroup"
      aria-label="Reading theme"
    >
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
    </div>
  );
}

export function ThemeDots() {
  const [phone, setPhone] = useState(phoneChrome);
  const [host, setHost] = useState<HTMLElement | null>(null);
  const [theme, setTheme] = useState<ReaderThemeId>(currentTheme);

  useEffect(() => {
    const syncPhone = () => setPhone(phoneChrome());
    syncPhone();
    const mq = window.matchMedia("(max-width: 720px)");
    mq.addEventListener("change", syncPhone);
    return () => mq.removeEventListener("change", syncPhone);
  }, []);

  useEffect(() => {
    if (phone) {
      setHost((prev) => {
        prev?.remove();
        return null;
      });
      return;
    }
    const place = () => {
      const actions = document.querySelector<HTMLElement>(".hw-global-nav__actions");
      if (!actions) {
        setHost(null);
        return;
      }
      setHost((prev) => {
        const el =
          prev ??
          Object.assign(document.createElement("div"), {
            className: "hw-h3-themes-host",
          });
        el.classList.remove("hw-h3-themes-host--phone-row");
        const user = actions.querySelector(
          ".hw-global-nav__user, .hw-global-nav__account, [data-hw-nav-user]",
        );
        if (user) actions.insertBefore(el, user);
        else actions.appendChild(el);
        return el;
      });
    };
    place();
    return () => {
      setHost((prev) => {
        prev?.remove();
        return null;
      });
    };
  }, [phone]);

  /* Phone: render in page flow (own row under sticky header) — never beside the wordmark. */
  if (phone) {
    return (
      <div className="hw-h3-themes-host hw-h3-themes-host--phone-row">
        <ThemesRadiogroup theme={theme} setTheme={setTheme} phone />
      </div>
    );
  }

  if (!host) return null;
  return createPortal(<ThemesRadiogroup theme={theme} setTheme={setTheme} phone={false} />, host);
}
