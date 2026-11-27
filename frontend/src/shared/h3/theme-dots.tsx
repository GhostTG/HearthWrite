import { useEffect, useState, useSyncExternalStore } from "react";
import { createPortal } from "react-dom";
import { READER_THEME_SWATCHES, type ReaderThemeId } from "../../tokens/readerThemeSwatches";
import { applyTheme, currentTheme } from "./reader-theme";

const PHONE_MQ = "(max-width: 720px)";

function subscribePhone(onChange: () => void) {
  const mq = window.matchMedia(PHONE_MQ);
  mq.addEventListener("change", onChange);
  return () => mq.removeEventListener("change", onChange);
}

function phoneSnapshot() {
  return window.matchMedia(PHONE_MQ).matches;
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
  const phone = useSyncExternalStore(subscribePhone, phoneSnapshot, () => false);
  const [host] = useState<HTMLElement | null>(() => {
    if (typeof document === "undefined") return null;
    const el = document.createElement("div");
    el.className = "hw-h3-themes-host";
    return el;
  });
  const [theme, setTheme] = useState<ReaderThemeId>(currentTheme);

  useEffect(() => {
    if (!host) return;
    if (phone) {
      host.remove();
      return;
    }
    const actions = document.querySelector<HTMLElement>(".hw-global-nav__actions");
    if (!actions) return;
    host.classList.remove("hw-h3-themes-host--phone-row");
    const user = actions.querySelector(
      ".hw-global-nav__user, .hw-global-nav__account, [data-hw-nav-user]",
    );
    if (user) actions.insertBefore(host, user);
    else actions.appendChild(host);
    return () => {
      host.remove();
    };
  }, [phone, host]);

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
